<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ExportOldTeachersPublicationsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'export:old-teachers-publications
                            {--source=db                                    : Data source: "db" (old_db connection) or "json"}
                            {--json-file=old_teacher.json                   : Source JSON filename (inside storage/app/public/)}
                            {--output=teachers_publications_export.json      : Output filename (inside storage/app/public/exports/)}
                            {--limit=0                                       : Limit number of teachers processed (0 = all)}
                            {--batch-size=5                                  : Teachers per AI API call}
                            {--provider=auto                                 : AI provider: auto|openrouter|vertex|gemini|groq|anthropic|deepseek|heuristic}
                            {--dry-run                                       : Parse but do not write output file}
                            {--overwrite                                     : Overwrite the output file and re-process all records}
                            {--employee=                                     : Process only a specific employee ID}';

    protected $description = 'Export and AI-parse teacher publications and citation history from old database/JSON';

    const MODELS = [
        'anthropic'  => 'claude-sonnet-4-20250514',
        'groq'       => 'llama-3.3-70b-versatile',
        'gemini'     => 'gemini-2.5-flash',
        'vertex'     => 'gemini-2.5-flash',
        'openrouter' => 'google/gemini-2.5-flash',
        'deepseek'   => 'deepseek-v4-flash',
    ];

    protected string $aiProvider = 'openrouter';
    protected array $employeeToOldId = [];
    protected array $employeeToName = [];
    protected float $totalCost = 0.0;

    public function handle(): int
    {
        $this->resolveAiProvider();
        $this->buildEmployeeIdAndNameMap();

        $rawRecords = $this->loadSourceRecords();
        if (empty($rawRecords)) {
            $this->error('No source records found.');
            return Command::FAILURE;
        }

        // Apply limit before skip (standard logic requested by user)
        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $rawRecords = array_slice($rawRecords, 0, $limit);
        }

        $this->info('Total teachers to process (before skip): ' . count($rawRecords));

        // Auto-resume check: skip already done employeeIDs unless --overwrite is set
        $existingData = [];
        if (!$this->option('overwrite')) {
            $existingData = $this->loadExistingOutput();
            if (!empty($existingData)) {
                $doneEmployeeIds = array_column($existingData, '_employee_id');
                $before = count($rawRecords);
                $rawRecords = array_values(array_filter(
                    $rawRecords,
                    fn($r) => !in_array((string)$r['employeeID'], array_map('strval', $doneEmployeeIds))
                ));
                $skippedCount = $before - count($rawRecords);
                if ($skippedCount > 0) {
                    $this->info("🔄 Found existing progress — automatically skipped {$skippedCount} already processed teachers.");
                    $this->info("💡 Use --overwrite if you want to re-process all from scratch.");
                }
            }
        }

        if (empty($rawRecords)) {
            $this->info("✅ All selected teachers have already been processed. Nothing to do.");
            return Command::SUCCESS;
        }

        $this->info('Actual teachers to send to AI: ' . count($rawRecords));

        $batchSize = max(1, (int) $this->option('batch-size'));
        $batches = array_chunk($rawRecords, $batchSize);
        $exportData = $existingData;
        $totalParsed = 0;
        $totalFailed = 0;
        $failLog = [];

        $bar = $this->output->createProgressBar(count($rawRecords));
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% — %message%');
        $bar->setMessage('Starting...');
        $bar->start();

        foreach ($batches as $batchIndex => $batch) {
            $bar->setMessage('Batch ' . ($batchIndex + 1) . '/' . count($batches) . ' — calling parser...');

            try {
                $parsed = $this->parseWithAi($batch);
            } catch (\Throwable $e) {
                $this->newLine();
                $this->error("Parser API error on batch {$batchIndex}: " . $e->getMessage());
                foreach ($batch as $record) {
                    $failLog[] = [
                        'employeeID' => $record['employeeID'],
                        'reason'     => 'parser_api_error',
                        'error'      => $e->getMessage(),
                    ];
                    $totalFailed++;
                }
                $bar->advance(count($batch));
                continue;
            }

            foreach ($parsed as $employeeId => $publications) {
                $oldTeacherId = $this->employeeToOldId[(string)$employeeId] ?? null;
                $exportData[] = [
                    '_employee_id'     => (string) $employeeId,
                    '_old_teacher_id'  => $oldTeacherId,
                    'publications'     => $publications,
                ];
                $totalParsed += count($publications);
            }

            $bar->advance(count($batch));

            // Save progress incrementally
            if (!$this->option('dry-run')) {
                $exportDir = storage_path('app/public/exports/');
                if (!is_dir($exportDir)) {
                    mkdir($exportDir, 0755, true);
                }
                $outputPath = $exportDir . $this->option('output');
                file_put_contents($outputPath, json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
            }

            if ($batchIndex < count($batches) - 1 && $this->aiProvider !== 'heuristic') {
                usleep(300_000);
            }
        }

        $bar->setMessage('Done!');
        $bar->finish();
        $this->newLine();

        $exportDir = storage_path('app/public/exports/');
        if (!is_dir($exportDir)) {
            mkdir($exportDir, 0755, true);
        }

        if (!$this->option('dry-run')) {
            $path = $exportDir . $this->option('output');
            file_put_contents($path, json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
            $this->info("✅ Export complete → {$path}");

            if (!empty($failLog)) {
                $failPath = $exportDir . 'teachers_publications_export_errors.json';
                file_put_contents($failPath, json_encode($failLog, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $this->warn("⚠️  Error log → {$failPath}");
            }
        } else {
            $this->warn('DRY RUN — output not written.');
        }

        $processed = count($rawRecords) - $totalFailed;

        if ($this->totalCost > 0) {
            $logPath = storage_path('logs/vertex_ai_cost.log');
            $logMessage = sprintf(
                "[%s] === TOTAL EXECUTION COST (%s) === Total Cost: $%f\n\n",
                date('Y-m-d H:i:s'),
                class_basename($this),
                $this->totalCost
            );
            file_put_contents($logPath, $logMessage, FILE_APPEND);
        }

        $metrics = [
            ['Teachers processed',                 count($rawRecords)],
            ['Publications extracted',             $totalParsed],
            ['Failed batches (teachers)',          $totalFailed],
            ['Avg publications / teacher',         $processed > 0 ? round($totalParsed / $processed, 1) : 0],
        ];

        if ($this->totalCost > 0) {
            $metrics[] = ['Total Estimated Cost (Vertex AI)', '$' . number_format($this->totalCost, 6)];
        }

        $this->table(['Metric', 'Count'], $metrics);

        return $totalFailed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    // ── Data Loading ──────────────────────────────────────────────────────────

    private function loadSourceRecords(): array
    {
        $data = $this->option('source') === 'db'
            ? $this->loadFromDb()
            : $this->loadFromJson();

        if (config('services.ai.process_only_assigned_department') && !$this->option('employee')) {
            $assignedEmployeeIds = \App\Models\Teacher::where(function ($query) {
                $query->whereNotNull('department_id')->orWhereHas('departments');
            })
            ->whereHas('user', fn($q) => $q->where('is_active', 1))
            ->pluck('employee_id')
            ->filter()
            ->toArray();

            $data = array_values(array_filter($data, function ($r) use ($assignedEmployeeIds) {
                return in_array((string)($r['employeeID'] ?? ''), $assignedEmployeeIds, true);
            }));

            $this->info("Filter enabled: Only processing active teachers with an assigned department. Remaining: " . count($data) . " records.");
        }

        return $data;
    }

    private function loadFromDb(): array
    {
        $query = DB::connection('old_db')
            ->table('teacher')
            ->whereNotNull('publication')
            ->where('publication', '!=', '');

        if ($employeeId = $this->option('employee')) {
            $query->where('employeeID', $employeeId);
        }

        $rows = $query->select('employeeID', 'publication')->get();

        $this->info("Loaded " . $rows->count() . " records from old DB.");
        return $rows->map(fn($r) => (array) $r)->toArray();
    }

    private function loadFromJson(): array
    {
        $filename = $this->option('json-file');
        $path = file_exists(storage_path('app/public/' . $filename))
            ? storage_path('app/public/' . $filename)
            : storage_path('app/public/exports/' . $filename);

        if (!file_exists($path)) {
            $this->error("JSON file not found: {$path}");
            return [];
        }

        $raw = json_decode(file_get_contents($path), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->error('Invalid JSON: ' . json_last_error_msg());
            return [];
        }

        $data = [];
        if (isset($raw['data']) && is_array($raw['data'])) {
            $data = $raw['data'];
        } else {
            foreach ($raw as $item) {
                if (!is_array($item)) continue;
                if (isset($item['employeeID'])) {
                    $data[] = $item;
                }
            }
        }

        $data = array_values(array_filter(
            $data,
            fn($r) => !empty(trim(strip_tags($r['publication'] ?? '')))
        ));

        if ($employeeId = $this->option('employee')) {
            $data = array_values(array_filter($data, fn($r) => (string)($r['employeeID'] ?? '') === (string)$employeeId));
        }

        $this->info("Loaded " . count($data) . " records from JSON.");
        return $data;
    }

    private function loadExistingOutput(): array
    {
        $path = storage_path('app/public/exports/' . $this->option('output'));
        if (!file_exists($path)) return [];
        $data = json_decode(file_get_contents($path), true);
        return is_array($data) ? $data : [];
    }

    // ── AI Provider Resolution ────────────────────────────────────────────────

    private function resolveAiProvider(): void
    {
        $option = strtolower(trim($this->option('provider')));

        if ($option !== 'auto') {
            if ($option === 'heuristic') {
                $this->aiProvider = 'heuristic';
                $this->info('AI provider: Heuristic (Regex-based)');
                return;
            }

            $keyMap = [
                'anthropic'  => config('services.ai.anthropic'),
                'groq'       => config('services.ai.groq'),
                'gemini'     => config('services.ai.gemini'),
                'vertex'     => config('services.ai.vertex.key_path'),
                'openrouter' => config('services.ai.openrouter'),
                'deepseek'   => config('services.ai.deepseek'),
            ];
            if (empty($keyMap[$option] ?? '')) {
                $this->warn("⚠️  --provider={$option} set but key not found in .env — trying auto-detect.");
            } else {
                $this->aiProvider = $option;
                $this->info("AI provider: {$option} (explicit)");
                return;
            }
        }

        $priority = ['gemini','deepseek','openrouter','groq','anthropic','vertex'];
        foreach ($priority as $provider) {
            $key = match($provider) {
                'deepseek'   => config('services.ai.deepseek'),
                'openrouter' => config('services.ai.openrouter'),
                'vertex'     => config('services.ai.vertex.key_path'),
                'gemini'     => config('services.ai.gemini'),
                'groq'       => config('services.ai.groq'),
                'anthropic'  => config('services.ai.anthropic'),
            };
            if (!empty($key)) {
                $this->aiProvider = $provider;
                $this->info("AI provider: {$provider} (auto-detected) | model: " . self::MODELS[$provider]);
                return;
            }
        }

        $this->aiProvider = 'heuristic';
        $this->warn('⚠️ No AI API key found. Falling back to Heuristic (Regex-based).');
    }

    private function buildEmployeeIdAndNameMap(): void
    {
        $path = storage_path('app/public/exports/teachers_export.json');
        if (file_exists($path)) {
            $teachers = json_decode(file_get_contents($path), true);
            foreach ($teachers as $t) {
                $empId = $t['teacher_profile']['employee_id'] ?? null;
                $oldId = $t['teacher_profile']['_old_teacher_id'] ?? null;
                if ($empId && $oldId) {
                    $this->employeeToOldId[(string)$empId] = (int)$oldId;
                }
            }
        }

        // Fetch Names from new DB
        $dbTeachers = \App\Models\Teacher::all();
        foreach ($dbTeachers as $t) {
            $fullName = trim($t->first_name . ' ' . $t->middle_name . ' ' . $t->last_name);
            $this->employeeToName[(string)$t->employee_id] = $fullName;
        }
    }

    // ── AI Dispatch ───────────────────────────────────────────────────────────

    private function parseWithAi(array $batch): array
    {
        return match($this->aiProvider) {
            'heuristic'  => $this->parseWithHeuristics($batch),
            'deepseek'   => $this->callDeepSeek($batch),
            'openrouter' => $this->callOpenRouter($batch),
            'groq'       => $this->callGroq($batch),
            'gemini'     => $this->callGemini($batch),
            'vertex'     => $this->callVertex($batch),
            default      => $this->callAnthropic($batch),
        };
    }

    // ── AI API Calls ──────────────────────────────────────────────────────────

    private function callDeepSeek(array $batch): array
    {
        $prompt = $this->buildPrompt($batch);

        $response = Http::timeout(90)
            ->withHeaders([
                'Authorization'     => 'Bearer ' . config('services.ai.deepseek'),
                'Content-Type'      => 'application/json',
            ])
            ->post('https://api.openmodel.ai/v1/messages', [
                'model'      => self::MODELS['deepseek'],
                'max_tokens' => 4096,
                'thinking'   => ['type' => 'disabled'],
                'messages'   => [['role' => 'user', 'content' => $prompt]],
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException("OpenModel API {$response->status()}: " . $response->body());
        }

        $content = '';
        foreach ($response->json('content', []) as $block) {
            if (($block['type'] ?? '') === 'text') {
                $content .= $block['text'] ?? '';
            }
        }
        return $this->parseAiResponse($content, $batch);
    }

    private function callOpenRouter(array $batch): array
    {
        $prompt = $this->buildPrompt($batch);

        $response = Http::timeout(90)
            ->withHeaders([
                'Authorization' => 'Bearer ' . config('services.ai.openrouter'),
                'Content-Type'  => 'application/json',
                'HTTP-Referer'  => config('app.url'),
                'X-Title'       => config('app.name'),
            ])
            ->post('https://openrouter.ai/api/v1/chat/completions', [
                'model'           => self::MODELS['openrouter'],
                'temperature'     => 0,
                'max_tokens'      => 3000,
                'messages'        => [['role' => 'user', 'content' => $prompt]],
                'response_format' => ['type' => 'json_object'],
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException("OpenRouter API {$response->status()}: " . $response->body());
        }

        return $this->parseAiResponse($response->json('choices.0.message.content', ''), $batch);
    }

    private function callAnthropic(array $batch): array
    {
        $prompt = $this->buildPrompt($batch);

        $response = Http::timeout(90)
            ->withHeaders([
                'x-api-key'         => config('services.ai.anthropic'),
                'anthropic-version' => '2023-06-01',
                'Content-Type'      => 'application/json',
            ])
            ->post('https://api.anthropic.com/v1/messages', [
                'model'      => self::MODELS['anthropic'],
                'max_tokens' => 4096,
                'messages'   => [['role' => 'user', 'content' => $prompt]],
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException("Anthropic API {$response->status()}: " . $response->body());
        }

        return $this->parseAiResponse($response->json('content.0.text', ''), $batch);
    }

    private function callGroq(array $batch): array
    {
        $prompt = $this->buildPrompt($batch);

        $response = Http::timeout(90)
            ->withHeaders([
                'Authorization' => 'Bearer ' . config('services.ai.groq'),
                'Content-Type'  => 'application/json',
            ])
            ->post('https://api.groq.com/openai/v1/chat/completions', [
                'model'           => self::MODELS['groq'],
                'temperature'     => 0,
                'messages'        => [
                    ['role' => 'system', 'content' => 'You are a structured data extraction assistant. Always respond with valid JSON only — no explanation, no markdown.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'response_format' => ['type' => 'json_object'],
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException("Groq API {$response->status()}: " . $response->body());
        }

        return $this->parseAiResponse($response->json('choices.0.message.content', ''), $batch);
    }

    private function callGemini(array $batch): array
    {
        $prompt   = $this->buildPrompt($batch);
        $model    = self::MODELS['gemini'];
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent"
            . '?key=' . config('services.ai.gemini');

        $response = Http::timeout(90)
            ->post($endpoint, [
                'contents'         => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                'generationConfig' => ['temperature' => 0, 'responseMimeType' => 'application/json'],
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException("Gemini API {$response->status()}: " . $response->body());
        }

        return $this->parseAiResponse($response->json('candidates.0.content.parts.0.text', ''), $batch);
    }

    private function callVertex(array $batch): array
    {
        $prompt          = $this->buildPrompt($batch);
        $model           = self::MODELS['vertex'];
        $vertexAIService = resolve(\App\Services\VertexAIService::class);
        $result          = $vertexAIService->generateContent($model, $prompt, 0.0, 'application/json');

        $this->totalCost += $result['cost'];

        $this->info(sprintf(
            "   [Vertex AI] Tokens used - Input: %d, Output: %d | Est. Cost: $%f",
            $result['input_tokens'],
            $result['output_tokens'],
            $result['cost']
        ));

        return $this->parseAiResponse($result['content'], $batch);
    }

    // ── Prompt Building ───────────────────────────────────────────────────────

    private function buildPrompt(array $batch): string
    {
        $teacherBlocks = '';
        foreach ($batch as $record) {
            $empId       = htmlspecialchars((string)$record['employeeID'], ENT_XML1);
            $name        = htmlspecialchars($this->employeeToName[(string)$record['employeeID']] ?? 'Unknown', ENT_XML1);
            $htmlRaw     = $record['publication'] ?? '';
            $cleanedText = $this->cleanHtmlForPrompt($htmlRaw);
            $teacherBlocks .= "\n<teacher employeeID=\"{$empId}\" name=\"{$name}\">\n{$cleanedText}\n</teacher>\n";
        }

        return <<<PROMPT
You are an academic citation extraction assistant. Parse each teacher's publications from the HTML/text below.

Return ONLY a valid JSON object — no explanation, no markdown fences.

## Output format:
{
  "EMPLOYEE_ID": [
    {
      "title": "...",
      "journal_name": "...",
      "journal_link": "...",
      "publication_year": 2017,
      "publication_type": "...",
      "linkage": "...",
      "quartile": "...",
      "author_role": "...",
      "h_index": "...",
      "citescore": 3.5,
      "impact_factor": 4.2,
      "keywords": "...",
      "abstract": "..."
    }
  ]
}

## Field rules:
- **title** (required): The title of the paper, book, book chapter, patent, or thesis. Strip quotes. Never null.
- **journal_name**: The name of the journal, conference proceedings, or book publisher. null if not found.
- **journal_link**: URL link to the journal or online copy of the publication if explicitly present. null if not.
- **publication_year**: 4-digit year of publication (e.g. 2017, 2019); null if not mentioned.
- **publication_type**: Must be exactly one of: Journal Article | Conference Proceeding | Book | Book Chapter | Review Article | Report | Thesis | Patent. Use heuristics from section headers (e.g. "Conference Papers:" means Conference Proceeding) or context. Default is "Journal Article".
- **linkage**: Must be exactly one of: Scopus | Web of Science (WoS) | Scopus & WoS | UGC Listed | Non-Indexed. Match if the text explicitly mentions indexings. If not mentioned, default to "Non-Indexed".
- **quartile**: Must be exactly one of: Q1 | Q2 | Q3 | Q4 | N/Q. Match if quartile is mentioned. If not, default to "N/Q".
- **author_role**: Role of this teacher in the publication. The teacher's full name is provided in the `name` attribute of the `<teacher>` tag (e.g., "Mahbub Parvez").
  - Analyze the authors listed in the citation text:
    - If the teacher's name (or close match/initials, e.g. "M. Parvez" or "Parvez, M.") is the **first** name listed, set to `"first"`.
    - If the teacher's name has a star `*` or mentions "corresponding", set to `"corresponding"`.
    - If the teacher is listed but not first, set to `"co_author"`.
    - If no author list can be parsed, default to `"first"`.
- **h_index**: H-Index value (e.g. "24") if explicitly mentioned in citation/metrics; null if not.
- **citescore**: CiteScore decimal value (e.g. 3.5) if explicitly mentioned; null if not.
- **impact_factor**: Impact Factor decimal value (e.g. 4.2) if explicitly mentioned; null if not.
- **keywords**: Keywords list if explicitly mentioned; null if not.
- **abstract**: Abstract summary if explicitly mentioned; null if not.

## Important rules:
- Parse EACH distinct publication listed.
- Strip all HTML tags from extracted values.
- Include ALL employeeIDs in the output even if their list is empty ([]).

{$teacherBlocks}
PROMPT;
    }

    // ── Response Parsing ──────────────────────────────────────────────────────

    private function parseAiResponse(string $content, array $batch): array
    {
        $content = preg_replace('/^```(?:json)?\s*/m', '', $content);
        $content = preg_replace('/\s*```$/m', '', $content);
        $content = trim($content);

        $decoded = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            if (preg_match('/\{.*\}/s', $content, $matches)) {
                $decoded = json_decode($matches[0], true);
            }
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException(
                'Could not parse AI response as JSON: ' . substr($content, 0, 400)
            );
        }

        $result = [];

        foreach ($decoded as $employeeId => $rawPublications) {
            if (!is_array($rawPublications)) continue;

            $result[(string)$employeeId] = [];

            foreach ($rawPublications as $pub) {
                $title = trim($pub['title'] ?? '');
                if ($title === '') continue;

                $pubType = trim($pub['publication_type'] ?? 'Journal Article');
                $validTypes = ['Journal Article', 'Conference Proceeding', 'Book', 'Book Chapter', 'Review Article', 'Report', 'Thesis', 'Patent'];
                if (!in_array($pubType, $validTypes, true)) {
                    $pubType = 'Journal Article';
                }

                $linkage = trim($pub['linkage'] ?? 'Non-Indexed');
                $validLinkages = ['Scopus', 'Web of Science (WoS)', 'Scopus & WoS', 'UGC Listed', 'Non-Indexed'];
                if (!in_array($linkage, $validLinkages, true)) {
                    $linkage = 'Non-Indexed';
                }

                $quartile = trim($pub['quartile'] ?? 'N/Q');
                $validQuartiles = ['Q1', 'Q2', 'Q3', 'Q4', 'N/Q'];
                if (!in_array($quartile, $validQuartiles, true)) {
                    $quartile = 'N/Q';
                }

                $role = trim($pub['author_role'] ?? 'first');
                $validRoles = ['first', 'corresponding', 'co_author'];
                if (!in_array($role, $validRoles, true)) {
                    $role = 'first';
                }

                $result[(string)$employeeId][] = [
                    'title'            => $title,
                    'journal_name'     => $this->cleanText($pub['journal_name'] ?? null),
                    'journal_link'     => $this->cleanText($pub['journal_link'] ?? null),
                    'publication_year' => $this->validateYear($pub['publication_year'] ?? null),
                    'publication_type' => $pubType,
                    'linkage'          => $linkage,
                    'quartile'         => $quartile,
                    'author_role'      => $role,
                    'h_index'          => $this->cleanText($pub['h_index'] ?? null),
                    'citescore'        => isset($pub['citescore']) ? (float)$pub['citescore'] : null,
                    'impact_factor'    => isset($pub['impact_factor']) ? (float)$pub['impact_factor'] : null,
                    'keywords'         => $this->cleanText($pub['keywords'] ?? null),
                    'abstract'         => $this->cleanText($pub['abstract'] ?? null),
                ];
            }
        }

        // Ensure all batch items appear in output
        foreach ($batch as $record) {
            $empId = (string)$record['employeeID'];
            if (!isset($result[$empId])) {
                $result[$empId] = [];
            }
        }

        return $result;
    }

    // ── Heuristic Fallback ────────────────────────────────────────────────────

    private function parseWithHeuristics(array $batch): array
    {
        $result = [];
        foreach ($batch as $record) {
            $empId = (string) $record['employeeID'];
            $result[$empId] = $this->parsePublicationsHeuristic($record['publication'] ?? '');
        }
        return $result;
    }

    private function parsePublicationsHeuristic(string $raw): array
    {
        if (empty(trim($raw))) return [];

        $raw     = mb_convert_encoding($raw, 'UTF-8', 'UTF-8');
        $cleaned = str_replace(['</p>', '</li>', '<br>', '<br/>', '<br />', '</div>', '</ul>', '</ol>'], "\n", $raw);
        $cleaned = strip_tags($cleaned);
        $cleaned = html_entity_decode($cleaned, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $lines = explode("\n", $cleaned);
        $publications = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strlen($line) < 15) continue;

            $passingYear = null;
            if (preg_match('/\b(19|20)\d{2}\b/', $line, $matches)) {
                $passingYear = (int)$matches[0];
            }

            // Simple title extraction (use double quotes or first segment)
            $title = $line;
            if (preg_match('/["“]([^"”]+)["”]/', $line, $titleMatches)) {
                $title = $titleMatches[1];
            } else {
                $parts = explode(',', $line);
                if (count($parts) > 0) {
                    $title = $parts[0];
                }
            }

            $publications[] = [
                'title'            => trim($title, ' ".,'),
                'journal_name'     => 'Unknown Journal',
                'journal_link'     => null,
                'publication_year' => $passingYear,
                'publication_type' => 'Journal Article',
                'linkage'          => 'Non-Indexed',
                'quartile'         => 'N/Q',
                'author_role'      => 'first',
            ];
        }

        return $publications;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function cleanText(?string $value): ?string
    {
        if ($value === null) return null;
        $value = strip_tags($value);
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = trim($value);
        return $value === '' ? null : $value;
    }

    private function validateYear($year): ?int
    {
        $y = (int) $year;
        return ($y >= 1950 && $y <= (int) date('Y') + 1) ? $y : null;
    }

    private function cleanHtmlForPrompt(string $html): string
    {
        if (empty(trim($html))) return '';
        $html    = mb_convert_encoding($html, 'UTF-8', 'UTF-8');
        $html    = preg_replace('/<!--.*?-->/s', '', $html);
        $cleaned = str_replace(['</p>', '</li>', '<br>', '<br/>', '<br />', '</div>', '</ul>', '</ol>'], "\n", $html);
        $cleaned = strip_tags($cleaned);
        $cleaned = html_entity_decode($cleaned, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $lines  = explode("\n", $cleaned);
        $result = [];
        foreach ($lines as $line) {
            $line = trim($line, " \t\n\r\0\x0B\xc2\xa0-•*");
            if (!empty($line)) {
                $result[] = mb_convert_encoding($line, 'UTF-8', 'UTF-8');
            }
        }
        return implode("\n", $result);
    }
}
