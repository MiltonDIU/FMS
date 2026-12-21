<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\MergesTeacherProfiles;
use App\Filament\Resources\Teachers\TeacherResource;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use App\Models\EmploymentStatus;
use App\Services\DuplicateTeacherFinder;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Teacher profiles that look like the same person twice, one accordion per
 * suspected person. Read-only: it finds and links; deciding which profile to
 * keep is left to a person.
 *
 * Super admin only. It lists personal details — dates of birth, phone numbers,
 * private emails — across every department.
 */
class DuplicateProfilesPage extends Page
{
    use MergesTeacherProfiles;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-duplicate';

    protected static UnitEnum|string|null $navigationGroup = 'User Management';

    protected static ?string $navigationLabel = 'Duplicate Profiles';

    protected static ?string $title = 'Duplicate Profiles';

    protected static ?string $slug = 'duplicate-profiles';

    protected string $view = 'filament.pages.duplicate-profiles';

    /** Groups shown per page; the rest come with "Show more". */
    protected const PAGE_SIZE = 25;

    protected const MIXED = 'mixed';

    public string $search = '';

    public string $strength = '';

    public string $reason = '';

    /** active / inactive / archived, or "mixed": an active profile beside one that is not. */
    public string $profileStatus = '';

    /** An employment_statuses id. */
    public string $employmentStatus = '';

    public int $limit = self::PAGE_SIZE;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    protected ?array $groupsMemo = null;

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function allGroups(): array
    {
        return $this->groupsMemo ??= app(DuplicateTeacherFinder::class)->groups();
    }

    /**
     * The groups for the current search and filters.
     *
     * @return array<int, array<string, mixed>>
     */
    public function filteredGroups(): array
    {
        $needle = mb_strtolower(trim($this->search));

        return array_values(array_filter($this->allGroups(), function (array $group) use ($needle): bool {
            if ($this->strength !== '' && $group['strength'] !== $this->strength) {
                return false;
            }

            if ($this->reason !== '' && ! in_array($this->reason, array_column($group['matches'], 'reason'), true)) {
                return false;
            }

            // A group is kept when any of its profiles matches: the point is
            // to find the pair, so both profiles stay on screen.
            $statuses = array_column($group['members'], 'status');

            if ($this->profileStatus === self::MIXED) {
                if (! in_array(DuplicateTeacherFinder::STATUS_ACTIVE, $statuses, true) || count(array_unique($statuses)) < 2) {
                    return false;
                }
            } elseif ($this->profileStatus !== '' && ! in_array($this->profileStatus, $statuses, true)) {
                return false;
            }

            if ($this->employmentStatus !== ''
                && ! in_array((int) $this->employmentStatus, array_map('intval', array_column($group['members'], 'employment_status_id')), true)) {
                return false;
            }

            if ($needle === '') {
                return true;
            }

            $haystack = implode(' ', array_merge(
                array_column($group['matches'], 'value'),
                ...array_map(fn (array $m): array => [$m['name'], (string) $m['employee_id'], (string) $m['email']], $group['members']),
            ));

            return str_contains(mb_strtolower($haystack), $needle);
        }));
    }

    /**
     * @return array<string, int> groups found for each strength, before filters
     */
    public function groupCounts(): array
    {
        return collect($this->allGroups())->countBy('strength')->all();
    }

    /**
     * @return array<string, string>
     */
    public function profileStatusOptions(): array
    {
        return collect(DuplicateTeacherFinder::STATUSES)
            ->map(fn (array $status): string => $status[0])
            ->put(self::MIXED, 'Mixed (active + archived / inactive)')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function employmentStatusOptions(): array
    {
        return EmploymentStatus::query()->orderBy('sort_order')->pluck('name', 'id')->all();
    }

    public function profileUrl(int $teacherId): string
    {
        return TeacherResource::getUrl('view', ['record' => $teacherId]);
    }

    /**
     * Merge, from inside a group's accordion. Its argument is the group key,
     * the profile ids joined with "-".
     */
    public function mergeAction(): Action
    {
        return Action::make('merge')
            ->label('Merge')
            ->icon(Heroicon::OutlinedArrowsPointingIn)
            ->color('danger')
            ->size('sm')
            ->modalHeading('Merge two profiles of one person')
            ->modalDescription('Keep one profile; the other is merged into it.')
            ->schema(fn (array $arguments): array => $this->mergeFormSchema($this->groupIds($arguments['group'] ?? '')))
            ->modalSubmitActionLabel('Merge')
            ->modalWidth('3xl')
            ->action(function (array $data): void {
                if ($this->runMerge($data)) {
                    $this->groupsMemo = null;
                }
            });
    }

    /**
     * @return array<int, int>
     */
    protected function groupIds(string $key): array
    {
        $group = collect($this->allGroups())->firstWhere('key', $key);

        abort_if($group === null, 404);

        return array_map('intval', array_column($group['members'], 'id'));
    }

    public function showMore(): void
    {
        $this->limit += self::PAGE_SIZE;
    }

    /** A new search or filter starts from the first page again. */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'strength', 'reason', 'profileStatus', 'employmentStatus'], true)) {
            $this->limit = self::PAGE_SIZE;
        }
    }
}
