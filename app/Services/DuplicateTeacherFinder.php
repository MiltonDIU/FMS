<?php

namespace App\Services;

use App\Models\Teacher;
use Illuminate\Support\Collection;

/**
 * Teacher profiles that look like the same person entered twice.
 *
 * The legacy imports and hand-made profiles left some people with two: one
 * archived from the old system, one new; or the same person under two email
 * addresses. Nothing here changes data. It groups profiles that share
 * something a person only has one of, and says what they share and how
 * strongly that suggests a duplicate.
 *
 * The office phone is left out on purpose: a department line is shared by
 * everyone in it, so it would flag whole departments.
 */
class DuplicateTeacherFinder
{
    public const STRONG = 'strong';
    public const LIKELY = 'likely';
    public const POSSIBLE = 'possible';

    public const STRENGTHS = [
        self::STRONG => 'Strong',
        self::LIKELY => 'Likely',
        self::POSSIBLE => 'Possible',
    ];

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_ACTIVE => ['Active', 'success'],
        self::STATUS_INACTIVE => ['Inactive', 'warning'],
        self::STATUS_ARCHIVED => ['Archived', 'danger'],
    ];

    /** What two profiles share => [label, how strong a sign it is]. */
    public const REASONS = [
        'employee_id' => ['Same employee ID', self::STRONG],
        'name_dob' => ['Same name and date of birth', self::STRONG],
        'secondary_email' => ['Same secondary email', self::LIKELY],
        'email_username' => ['Same email username', self::LIKELY],
        'personal_phone' => ['Same personal phone', self::LIKELY],
        'name' => ['Same name', self::POSSIBLE],
    ];

    /**
     * Titles the old import left inside the name. Removed before names are
     * compared, so "Dr. A B" and "A B" count as the same name. "Md." is not
     * here: it is part of many people's names.
     */
    protected const TITLES = ['dr', 'prof', 'professor', 'engr', 'mr', 'mrs', 'ms', 'miss'];

    /**
     * The same profiles matched on several things are one group, not one per
     * thing: "same name", "same date of birth" and "same phone" for one pair
     * is a single suspected duplicate with three reasons.
     *
     * @return array<int, array{key: string, strength: string, matches: array<int, array{reason: string, label: string, strength: string, value: string}>, members: array<int, array<string, mixed>>}>
     *         strongest first
     */
    public function groups(): array
    {
        $groups = [];

        foreach (collect($this->rows())->groupBy('group') as $rows) {
            $ids = $rows->pluck('id')->sort()->values()->all();
            $key = implode('-', $ids);
            $first = $rows->first();

            $groups[$key] ??= [
                'key' => $key,
                'strength' => $first['strength'],
                'matches' => [],
                'members' => $rows->sortBy('id')->map(fn (array $row): array => collect($row)
                    ->except(['key', 'group', 'reason', 'reason_label', 'strength', 'value', 'size'])->all())->values()->all(),
            ];

            $groups[$key]['matches'][] = [
                'reason' => $first['reason'],
                'label' => $first['reason_label'],
                'strength' => $first['strength'],
                'value' => $first['value'],
            ];

            if (self::rank($first['strength']) < self::rank($groups[$key]['strength'])) {
                $groups[$key]['strength'] = $first['strength'];
            }
        }

        foreach ($groups as &$group) {
            usort($group['matches'], fn (array $a, array $b): int => self::rank($a['strength']) <=> self::rank($b['strength']));
        }
        unset($group);

        // Strongest first; within a strength, more reasons first, then by name.
        usort($groups, fn (array $a, array $b): int => [self::rank($a['strength']), -count($a['matches']), $a['members'][0]['name']]
            <=> [self::rank($b['strength']), -count($b['matches']), $b['members'][0]['name']]);

        return $groups;
    }

    protected static function rank(string $strength): int
    {
        return array_search($strength, array_keys(self::STRENGTHS), true);
    }

    /**
     * One row per profile per shared value. groups() is built from these.
     *
     * @return array<string, array<string, mixed>> keyed "reason|value|teacher id"
     */
    public function rows(): array
    {
        $teachers = Teacher::query()
            ->with([
                'user:id,email,email_verified_at,password_set_at',
                'department:id,name,short_name',
                'employmentStatus:id,name,color',
            ])
            ->get([
                'id', 'user_id', 'department_id', 'employment_status_id', 'employee_id', 'first_name', 'middle_name', 'last_name',
                'date_of_birth', 'secondary_email', 'personal_phone', 'is_active', 'is_archived',
                'profile_score', 'created_at',
            ]);

        $keys = [
            'employee_id' => fn (Teacher $t): ?string => self::clean($t->employee_id),
            'name_dob' => fn (Teacher $t): ?string => ($name = self::name($t)) && $t->date_of_birth
                ? $name . ' · ' . $t->date_of_birth->format('d M Y')
                : null,
            'secondary_email' => fn (Teacher $t): ?string => self::email($t->secondary_email),
            'email_username' => fn (Teacher $t): ?string => self::username($t->user?->email),
            'personal_phone' => fn (Teacher $t): ?string => self::phone($t->personal_phone),
            'name' => fn (Teacher $t): ?string => self::name($t),
        ];

        $rows = [];

        foreach ($keys as $reason => $key) {
            $groups = $teachers
                ->groupBy(fn (Teacher $t): string => (string) $key($t))
                ->filter(fn (Collection $group, string $value): bool => $value !== '' && $group->count() > 1);

            // Same username on the same address is one account, not two: only
            // a username shared across different addresses is a sign.
            if ($reason === 'email_username') {
                $groups = $groups->filter(fn (Collection $group): bool => $group
                    ->map(fn (Teacher $t): ?string => self::email($t->user?->email))->unique()->count() > 1);
            }

            foreach ($groups as $value => $group) {
                foreach ($group as $teacher) {
                    $rows["{$reason}|{$value}|{$teacher->id}"] = $this->row($teacher, $reason, (string) $value, $group->count());
                }
            }
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(Teacher $teacher, string $reason, string $value, int $size): array
    {
        [$label, $strength] = self::REASONS[$reason];

        return [
            'key' => "{$reason}|{$value}|{$teacher->id}",
            'group' => "{$reason}|{$value}",
            'reason' => $reason,
            'reason_label' => $label,
            'strength' => $strength,
            'value' => $value,
            'size' => $size,
            'id' => $teacher->id,
            'name' => trim(implode(' ', array_filter([$teacher->first_name, $teacher->middle_name, $teacher->last_name]))),
            'employee_id' => $teacher->employee_id,
            'email' => $teacher->user?->email,
            'department' => $teacher->department?->short_name ?: $teacher->department?->name,
            'archived' => (bool) $teacher->is_archived || ! $teacher->is_active,
            'status' => self::status($teacher),
            'employment_status_id' => $teacher->employment_status_id,
            'employment_status' => $teacher->employmentStatus?->name,
            'employment_color' => $teacher->employmentStatus?->color ?: 'gray',
            'activated' => $teacher->user?->email_verified_at !== null && $teacher->user?->password_set_at !== null,
            'profile_score' => $teacher->profile_score,
            'created_at' => $teacher->created_at?->format('d M Y'),
        ];
    }

    /**
     * The profile's state in our database. Archived wins: an archived profile
     * is out of use whatever its active flag says.
     */
    public static function status(Teacher $teacher): string
    {
        return match (true) {
            (bool) $teacher->is_archived => self::STATUS_ARCHIVED,
            (bool) $teacher->is_active => self::STATUS_ACTIVE,
            default => self::STATUS_INACTIVE,
        };
    }

    public static function name(Teacher $teacher): ?string
    {
        $name = mb_strtolower(implode(' ', [$teacher->first_name, $teacher->middle_name, $teacher->last_name]));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_diff($words, self::TITLES));

        // One word is too little to call two people the same.
        return count($words) >= 2 ? implode(' ', $words) : null;
    }

    public static function email(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return str_contains($email, '@') ? $email : null;
    }

    public static function username(?string $email): ?string
    {
        $email = self::email($email);

        return $email === null ? null : strstr($email, '@', true);
    }

    /**
     * The last ten digits: drops +88 / 88 / 0 prefixes and spacing. Fewer than
     * ten digits is not a real mobile number, often a placeholder.
     */
    public static function phone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (strlen($digits) < 10 || preg_match('/^(\d)\1+$/', $digits)) {
            return null;
        }

        return substr($digits, -10);
    }

    protected static function clean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
