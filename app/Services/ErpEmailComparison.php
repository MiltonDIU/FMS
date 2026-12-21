<?php

namespace App\Services;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Login emails checked against the ERP.
 *
 * Activation emails bounced because the address on the account was wrong. The
 * ERP holds the address HR keeps for each employee, so this lines the two up
 * by employee ID — teachers.employee_id against the ERP's employee_id — and
 * shows where users.email differs.
 *
 * It changes nothing until somebody chooses to, and then only users.email:
 * not the teacher's secondary email, not anything else on the profile.
 */
class ErpEmailComparison
{
    public const CACHE_KEY = 'erp_email_directory';

    public const STATUS_DIFFERENT = 'different';
    public const STATUS_SAME = 'same';
    public const STATUS_NO_ERP_EMAIL = 'no_erp_email';
    public const STATUS_NOT_IN_ERP = 'not_in_erp';

    public const STATUSES = [
        self::STATUS_DIFFERENT => 'Different',
        self::STATUS_SAME => 'Same',
        self::STATUS_NO_ERP_EMAIL => 'No email in ERP',
        self::STATUS_NOT_IN_ERP => 'Not found in ERP',
    ];

    /** The directory is about 5,200 people; 1,000 a page is six requests. */
    protected const PAGE_SIZE = 1000;

    /** A ceiling, so a pagination block that never ends cannot loop forever. */
    protected const MAX_PAGES = 50;

    public function __construct(protected HrApiService $hrApi)
    {
    }

    /**
     * Fetch the whole ERP directory and keep employee ID → email.
     *
     * Kept until the next refresh, not for a fixed time: the page should keep
     * showing what it compared against, with the time it was fetched, rather
     * than going blank overnight.
     *
     * @return int how many employees were read
     *
     * @throws RuntimeException when the ERP cannot be reached
     */
    public function refresh(): int
    {
        $employees = [];
        $page = 1;

        do {
            $result = $this->hrApi->directoryPage($page, self::PAGE_SIZE);

            foreach ($result['data'] as $record) {
                $id = trim((string) ($record['employee_id'] ?? ''));

                if ($id === '') {
                    continue;
                }

                $employees[$id] = [
                    'email' => self::normalise($record['email'] ?? null),
                    'name' => trim((string) ($record['full_name'] ?? '')),
                    // Kept so the list can be narrowed the way HR groups people:
                    // Regular / Contractual / Ad hoc / Part-time, Active / Inactive.
                    'job_type' => self::label($record['employee_type'] ?? null),
                    'employment_status' => self::label($record['employment_status'] ?? null),
                ];
            }

            $lastPage = (int) ($result['pagination']['last_page'] ?? $page);
            $page++;
        } while ($page <= $lastPage && $page <= self::MAX_PAGES && $result['data'] !== []);

        Cache::forever(self::CACHE_KEY, [
            'fetched_at' => Carbon::now()->toIso8601String(),
            'employees' => $employees,
        ]);

        return count($employees);
    }

    /**
     * @return array{fetched_at: string, employees: array<string, array{email: ?string, name: string, job_type?: ?string, employment_status?: ?string}>}|null
     */
    public function snapshot(): ?array
    {
        $snapshot = Cache::get(self::CACHE_KEY);

        return is_array($snapshot) ? $snapshot : null;
    }

    /**
     * Every teacher with an account and an employee ID, beside the ERP's
     * address for them. Empty until the directory has been fetched once.
     *
     * @return array<int, array<string, mixed>> keyed by teacher id
     */
    public function rows(): array
    {
        $snapshot = $this->snapshot();

        if ($snapshot === null) {
            return [];
        }

        $employees = $snapshot['employees'];

        // Who already holds each address, so a change that would collide with
        // another account is flagged here rather than failing on save.
        $owners = User::query()->pluck('id', 'email')
            ->mapWithKeys(fn ($id, $email): array => [self::normalise($email) => (int) $id])
            ->all();

        $rows = [];

        $teachers = Teacher::query()
            ->whereNotNull('employee_id')
            ->where('employee_id', '!=', '')
            ->whereNotNull('user_id')
            ->with('user:id,email,email_verified_at,password_set_at')
            ->get(['id', 'user_id', 'employee_id', 'first_name', 'middle_name', 'last_name', 'is_active', 'is_archived']);

        foreach ($teachers as $teacher) {
            if (! $teacher->user) {
                continue;
            }

            $employeeId = trim((string) $teacher->employee_id);
            $current = self::normalise($teacher->user->email);
            $erp = $employees[$employeeId] ?? null;
            // Normalised here too, not only on refresh, so case never makes
            // two copies of one address look different.
            $erpEmail = self::normalise($erp['email'] ?? null);

            $status = match (true) {
                $erp === null => self::STATUS_NOT_IN_ERP,
                $erpEmail === null => self::STATUS_NO_ERP_EMAIL,
                $erpEmail === $current => self::STATUS_SAME,
                default => self::STATUS_DIFFERENT,
            };

            $takenBy = $erpEmail !== null ? ($owners[$erpEmail] ?? null) : null;

            $rows[$teacher->id] = [
                'id' => $teacher->id,
                'user_id' => $teacher->user_id,
                'employee_id' => $employeeId,
                'name' => trim(implode(' ', array_filter([$teacher->first_name, $teacher->middle_name, $teacher->last_name]))),
                'current_email' => $teacher->user->email,
                'erp_email' => $erpEmail,
                'status' => $status,
                'archived' => (bool) $teacher->is_archived || ! $teacher->is_active,
                'job_type' => $erp['job_type'] ?? null,
                'employment_status' => $erp['employment_status'] ?? null,
                // The same test the Account Activation widget uses: an account
                // is activated once the email is verified and a password set.
                'activated' => $teacher->user->email_verified_at !== null && $teacher->user->password_set_at !== null,
                // The ERP address is already on a different account.
                'conflict' => $conflict = $status === self::STATUS_DIFFERENT && $takenBy !== null && $takenBy !== (int) $teacher->user_id,
                'conflict_user_id' => $conflict ? $takenBy : null,
                'conflict_with' => null,
            ];
        }

        return $this->describeConflicts($rows);
    }

    /**
     * Who holds the address, for each row in conflict: the account's teacher
     * profile when it has one, so the two can be compared for a duplicate.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    protected function describeConflicts(array $rows): array
    {
        $userIds = array_values(array_unique(array_filter(array_column($rows, 'conflict_user_id'))));

        if ($userIds === []) {
            return $rows;
        }

        $users = User::query()->whereIn('id', $userIds)->get(['id', 'name', 'email'])->keyBy('id');
        $teachers = Teacher::query()
            ->whereIn('user_id', $userIds)
            ->get(['id', 'user_id', 'employee_id', 'first_name', 'middle_name', 'last_name', 'is_active', 'is_archived'])
            ->keyBy('user_id');

        foreach ($rows as &$row) {
            if (! $row['conflict_user_id']) {
                continue;
            }

            $user = $users[$row['conflict_user_id']] ?? null;
            $teacher = $teachers[$row['conflict_user_id']] ?? null;

            $row['conflict_with'] = [
                'user_id' => $row['conflict_user_id'],
                'teacher_id' => $teacher?->id,
                'name' => $teacher
                    ? trim(implode(' ', array_filter([$teacher->first_name, $teacher->middle_name, $teacher->last_name])))
                    : ($user?->name ?: 'User #' . $row['conflict_user_id']),
                'email' => $user?->email,
                'employee_id' => $teacher?->employee_id,
                'status' => match (true) {
                    $teacher === null => 'No teacher profile',
                    (bool) $teacher->is_archived => 'Archived',
                    (bool) $teacher->is_active => 'Active',
                    default => 'Inactive',
                },
            ];
        }
        unset($row);

        return $rows;
    }

    /**
     * Put the ERP's address on this teacher's account. users.email only.
     *
     * @return string the address now on the account
     *
     * @throws RuntimeException when there is nothing to apply or it would collide
     */
    public function apply(int $teacherId): string
    {
        $row = $this->rows()[$teacherId] ?? null;

        if ($row === null) {
            throw new RuntimeException('This teacher is not in the comparison. Refresh from the ERP and try again.');
        }

        return $this->applyRow($row);
    }

    /**
     * apply() for a row already in hand, so updating many does not rebuild the
     * whole comparison once per teacher.
     *
     * @param array<string, mixed> $row one of rows()
     */
    public function applyRow(array $row): string
    {
        if ($row['status'] !== self::STATUS_DIFFERENT) {
            throw new RuntimeException('There is no different ERP email to apply for this teacher.');
        }

        $email = $row['erp_email'];

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException("The ERP email \"{$email}\" is not a valid address.");
        }

        // Checked against the table as it is now, not only the flag computed
        // when the row was built: an earlier update in the same run may have
        // just given this address to somebody else.
        if ($row['conflict'] || User::where('email', $email)->where('id', '!=', $row['user_id'])->exists()) {
            throw new RuntimeException("{$email} is already the login email of another account.");
        }

        $user = User::findOrFail($row['user_id']);
        $user->email = $email;
        $user->save();

        return $email;
    }

    /**
     * The distinct values of one ERP field across the directory, for a filter.
     *
     * @return array<string, string>
     */
    public function optionsFor(string $field): array
    {
        return collect($this->snapshot()['employees'] ?? [])
            ->pluck($field)
            ->filter()
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn (string $value): array => [$value => $value])
            ->all();
    }

    protected static function label(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    public static function normalise(mixed $email): ?string
    {
        $email = strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }
}
