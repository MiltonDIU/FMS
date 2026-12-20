<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ExportOldTeachersJobExperiencesCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'export:old-teachers-job-experiences
                            {--source=db                                    : Data source: "db" (old_db connection) or "json"}
                            {--json-file=old_teacher.json                   : Source JSON filename (inside storage/app/public/)}
                            {--output=teachers_job_experiences_export.json   : Output filename (inside storage/app/public/exports/)}
                            {--limit=0                                       : Limit number of teachers processed (0 = all)}
                            {--batch-size=5                                  : Teachers per AI API call}
                            {--provider=auto                                 : AI provider: auto|openrouter|vertex|gemini|groq|anthropic|deepseek|heuristic}
                            {--dry-run                                       : Parse but do not write output file}
                            {--overwrite                                     : Overwrite the output file and re-process all records}
                            {--employee=                                     : Process only a specific employee ID}';

    protected $description = 'Export and AI-parse teacher previous employment and job experiences from old database/JSON';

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
    protected float $totalCost = 0.0;

    public function handle(): int
    {
        $this->resolveAiProvider();
        $this->buildEmployeeIdMap();

        $rawRecords = $this->loadSourceRecords();
        if (empty($rawRecords)) {
            $this->error('No source records found.');
            return Command::FAILURE;
        }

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

            foreach ($parsed as $employeeId => $jobExperiences) {
                $oldTeacherId = $this->employeeToOldId[(string)$employeeId] ?? null;
                $exportData[] = [
                    '_employee_id'     => (string) $employeeId,
                    '_old_teacher_id'  => $oldTeacherId,
                    'job_experiences'  => $jobExperiences,
                ];
                $totalParsed += count($jobExperiences);
            }

            $bar->advance(count($batch));

            // Save progress incrementally
            if (!$this->option('dry-run')) {
                $exportDir = storage_path('app/public/exports/');
                if (!is_dir($exportDir)) {
                    mkdir($exportDir, 0755, true);
                }
                $outputPath = $exportDir . $this->option('output');
                file_put_contents($outputPath, json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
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
            file_put_contents($path, json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $this->info("✅ Export complete → {$path}");

            if (!empty($failLog)) {
                $failPath = $exportDir . 'job_experiences_export_errors.json';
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
            ['Job experiences extracted',          $totalParsed],
            ['Failed batches (teachers)',          $totalFailed],
            ['Avg experiences / teacher',          $processed > 0 ? round($totalParsed / $processed, 1) : 0],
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
            ->whereNotNull('previousEmployment')
            ->where('previousEmployment', '!=', '');

        if ($employeeId = $this->option('employee')) {
            $query->where('employeeID', $employeeId);
        }

        $rows = $query->select('employeeID', 'previousEmployment')->get();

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
            fn($r) => !empty(trim(strip_tags($r['previousEmployment'] ?? '')))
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

    private function buildEmployeeIdMap(): void
    {
        $path = storage_path('app/public/exports/teachers_export.json');
        if (!file_exists($path)) {
            $this->warn('teachers_export.json not found — _old_teacher_id will be null.');
            return;
        }

        $teachers = json_decode(file_get_contents($path), true);
        foreach ($teachers as $t) {
            $empId = $t['teacher_profile']['employee_id'] ?? null;
            $oldId = $t['teacher_profile']['_old_teacher_id'] ?? null;
            if ($empId && $oldId) {
                $this->employeeToOldId[(string)$empId] = (int)$oldId;
            }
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
                'anthropic-version' => '2023-06-01',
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
                'max_tokens'      => 2000,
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
            $htmlRaw     = $record['previousEmployment'] ?? '';
            $cleanedText = $this->cleanHtmlForPrompt($htmlRaw);
            $teacherBlocks .= "\n<teacher employeeID=\"{$empId}\">\n{$cleanedText}\n</teacher>\n";
        }

        return <<<PROMPT
You are a structured data extraction assistant. Parse each teacher's previous job experience and employment history from the HTML/text below.

Return ONLY a valid JSON object — no explanation, no markdown fences.

## Output format:
{
  "EMPLOYEE_ID": [
    {
      "position": "...",
      "organization": "...",
      "department": "...",
      "location": "...",
      "country": "...",
      "start_year": 1989,
      "start_month": 10,
      "end_year": 1989,
      "end_month": 12,
      "is_current": false,
      "responsibilities": "..."
    }
  ]
}

## Field rules:
- **position** (required): The clean job title, designation, or role (e.g. "Professor & Head", "Visiting Sr. Research Fellow", "Research Officer", "Scientific Officer", "Lecturer"). Strip all HTML. Never null.
- **organization** (required): The clean name of the university, company, institute, or employer (e.g. "Daffodil International University", "University of Malaya", "Bangladesh Institute of Development Studies", "SPARRSO"). Strip all HTML. Never null.
- **department**: The specific department, division, or faculty (e.g. "Department of Real Estate", "Faculty of Business & Economics", "Department of Mass Communication and Journalism"). null if not mentioned.
- **location**: City or region of employment if mentioned (e.g. "Kuala Lumpur", "Dhaka"). null if not mentioned.
- **country**: The clean name of the country of employment. Always use standard full country names (e.g. "United Kingdom" instead of "UK" or "England", "United States" instead of "USA" or "US", "United Arab Emirates" instead of "UAE"). If not explicitly mentioned or cannot be inferred, default to "Bangladesh".
- **start_year**: 4-digit integer for start year (e.g. 2011, 2007); null if unknown.
- **start_month**: Integer between 1 and 12 for start month (e.g. 4 for April, 10 for October); null if unknown.
- **end_year**: 4-digit integer for end year; null if unknown or if the job is ongoing/current.
- **end_month**: Integer between 1 and 12 for end month; null if unknown or ongoing.
- **is_current**: Boolean. true if explicitly mentioned as current, ongoing, "till date", "present", or if end_year is missing and it represents current job. Otherwise false.
- **responsibilities**: Brief description of duties, projects, or achievements if mentioned in the text. null if not mentioned.

## Important rules:
- Parse EACH distinct job experience separately. Do NOT merge different employments.
- Strip all HTML tags from extracted values.
- If a bullet point is a membership rather than employment (e.g., "Life Member: Bangladesh Geographical Society"), skip it completely.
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

        foreach ($decoded as $employeeId => $rawExperiences) {
            if (!is_array($rawExperiences)) continue;

            $result[(string)$employeeId] = [];

            foreach ($rawExperiences as $exp) {
                $position = trim($exp['position'] ?? '');
                $organization = trim($exp['organization'] ?? '');
                if ($position === '' || $organization === '') continue;

                $result[(string)$employeeId][] = [
                    'position'         => $position,
                    'organization'     => $organization,
                    'department'       => $this->cleanText($exp['department'] ?? null),
                    'location'         => $this->cleanText($exp['location'] ?? null),
                    'country'          => $this->cleanText($exp['country'] ?? 'Bangladesh'),
                    'start_year'       => $this->validateYear($exp['start_year'] ?? null),
                    'start_month'      => $this->validateMonth($exp['start_month'] ?? null),
                    'end_year'         => $this->validateYear($exp['end_year'] ?? null),
                    'end_month'        => $this->validateMonth($exp['end_month'] ?? null),
                    'is_current'       => (bool)($exp['is_current'] ?? false),
                    'responsibilities' => $this->cleanText($exp['responsibilities'] ?? null),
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
            $result[$empId] = $this->parseJobExperiencesHeuristic($record['previousEmployment'] ?? '');
        }
        return $result;
    }

    private function parseJobExperiencesHeuristic(string $raw): array
    {
        if (empty(trim($raw))) return [];

        $raw     = mb_convert_encoding($raw, 'UTF-8', 'UTF-8');
        $cleaned = str_replace(['</p>', '</li>', '<br>', '<br/>', '<br />', '</div>', '</ul>', '</ol>'], "\n", $raw);
        $cleaned = strip_tags($cleaned);
        $cleaned = html_entity_decode($cleaned, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $lines       = explode("\n", $cleaned);
        $experiences = [];

        foreach ($lines as $line) {
            $line = preg_replace('/\s+/', ' ', $line);
            $line = str_replace("\xc2\xa0", ' ', $line);
            // Remove leading list markers
            $line = preg_replace('/^[\s]*(?:\d+[\.\)]\s*|[a-zA-Z][\.\)]\s*|[-•*►▸▹◦‣⁃]\s*)/', '', $line);
            $line = trim($line);
            if (empty($line) || strlen($line) < 8) continue;

            // Skip membership memberships listed in employment column
            if (stripos($line, 'Life Member') !== false || stripos($line, 'Member:') !== false) {
                continue;
            }

            // Extract year range
            $startYear = null;
            $endYear   = null;
            $isCurrent = false;

            if (preg_match('/\b(19|20)\d{2}\b/', $line, $matches)) {
                $startYear = (int)$matches[0];
            }
            if (preg_match('/\b(?:to|-)\s*(present|date|current|ongoing|till\s*date)\b/i', $line)) {
                $isCurrent = true;
            }

            // Simple parsing to split role and organization
            $parts = preg_split('/[,\-\b(at|in|for)\b]/i', $line, 3);
            $position = trim($parts[0] ?? 'Professional Position');
            $organization = trim($parts[1] ?? 'Employer / Organization');

            $experiences[] = [
                'position'         => mb_substr($position, 0, 255),
                'organization'     => mb_substr($organization, 0, 255),
                'department'       => null,
                'location'         => null,
                'start_year'       => $startYear,
                'start_month'      => null,
                'end_year'         => $endYear,
                'end_month'        => null,
                'is_current'       => $isCurrent,
                'responsibilities' => null,
            ];
        }

        return $experiences;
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

    private function validateMonth($month): ?int
    {
        $m = (int) $month;
        return ($m >= 1 && $m <= 12) ? $m : null;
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
