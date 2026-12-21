<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\MergesTeacherProfiles;
use App\Filament\Resources\Teachers\TeacherResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Teacher;
use App\Services\DuplicateTeacherFinder;
use App\Services\ErpEmailComparison;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Teachers' login emails beside the ERP's, to cut down bounced mail.
 *
 * Read-only until somebody presses a button, and then it writes users.email
 * and nothing else.
 */
class ErpEmailComparisonPage extends Page implements HasTable
{
    use InteractsWithTable;
    use MergesTeacherProfiles;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static UnitEnum|string|null $navigationGroup = 'User Management';

    protected static ?string $navigationLabel = 'ERP Email Check';

    protected static ?string $title = 'ERP Email Check';

    protected static ?string $slug = 'erp-email-check';

    protected string $view = 'filament.pages.erp-email-comparison';

    /**
     * Super admin only. Changing a login email decides where password resets
     * and activation links go, so it is not handed out by permission.
     */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    /** The comparison for this request; rebuilt after anything changes it. */
    protected ?array $rowsMemo = null;

    protected function comparison(): ErpEmailComparison
    {
        return app(ErpEmailComparison::class);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function rows(): array
    {
        return $this->rowsMemo ??= $this->comparison()->rows();
    }

    protected function forgetRows(): void
    {
        $this->rowsMemo = null;
        $this->resetTable();
    }

    public function fetchedAt(): ?string
    {
        $at = $this->comparison()->snapshot()['fetched_at'] ?? null;

        return $at ? Carbon::parse($at)->timezone(config('app.timezone'))->format('d M Y, h:i A') : null;
    }

    /**
     * @return array<string, int>
     */
    public function counts(): array
    {
        return collect($this->rows())->countBy('status')->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Refresh from ERP')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    try {
                        $count = $this->comparison()->refresh();
                    } catch (\Throwable $e) {
                        report($e);

                        Notification::make()->danger()
                            ->title('Could not read the ERP')
                            ->body($e->getMessage())
                            ->send();

                        return;
                    }

                    $this->forgetRows();

                    Notification::make()->success()
                        ->title('ERP directory refreshed')
                        ->body(number_format($count) . ' employees read.')
                        ->send();
                }),

            Action::make('apply_all')
                ->label('Update all in this list')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('warning')
                ->visible(fn (): bool => $this->applicableIds() !== [])
                ->requiresConfirmation()
                ->modalHeading('Replace login emails with the ERP\'s?')
                ->modalDescription(fn (): string => count($this->applicableIds())
                    . ' accounts in the filtered list will get the ERP email as their login email. Only the users table is changed. '
                    . 'Rows where the ERP email already belongs to another account are skipped.')
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    $done = 0;
                    $failed = [];

                    $rows = $this->rows();

                    foreach ($this->applicableIds() as $teacherId) {
                        try {
                            $this->comparison()->applyRow($rows[$teacherId]);
                            $done++;
                        } catch (\Throwable $e) {
                            $failed[] = $e->getMessage();
                        }
                    }

                    $this->forgetRows();

                    Notification::make()
                        ->{$failed === [] ? 'success' : 'warning'}()
                        ->title("{$done} login emails updated")
                        ->body($failed === [] ? null : count($failed) . ' could not be updated: ' . implode(' ', array_slice($failed, 0, 3)))
                        ->send();
                }),
        ];
    }

    /**
     * The rows the table shows for these filters and this search. The table
     * and "Update all" both go through here, so the bulk update touches exactly
     * the list on screen and nothing outside it.
     *
     * @param array<string, mixed>|null $filters
     */
    protected function filterRows(?array $filters, ?string $search): Collection
    {
        $rows = collect($this->rows());

        $value = fn (string $name): mixed => $filters[$name]['value'] ?? null;

        if (filled($status = $value('status'))) {
            $rows = $rows->where('status', $status);
        }

        if (filled($account = $value('account'))) {
            $rows = $rows->where('activated', $account === 'activated');
        }

        $jobTypes = array_filter((array) ($filters['job_type']['values'] ?? []));
        if ($jobTypes !== []) {
            $rows = $rows->whereIn('job_type', $jobTypes);
        }

        if (filled($employment = $value('employment_status'))) {
            $rows = $rows->where('employment_status', $employment);
        }

        if (filled($search)) {
            $needle = mb_strtolower(trim($search));
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower(implode(' ', [
                $row['employee_id'], $row['name'], $row['current_email'], $row['erp_email'],
            ])), $needle));
        }

        return $rows;
    }

    /**
     * Rows that can be applied among those on screen: different, and not
     * colliding with another account.
     *
     * @return array<int, int>
     */
    protected function applicableIds(): array
    {
        return $this->filterRows($this->tableFilters, $this->getTableSearch())
            ->filter(fn (array $row): bool => $row['status'] === ErpEmailComparison::STATUS_DIFFERENT && ! $row['conflict'])
            ->keys()
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * The profile holding the address; the account itself when it has none.
     *
     * @param array<string, mixed>|null $with
     */
    protected function conflictUrl(?array $with): ?string
    {
        return match (true) {
            $with === null => null,
            $with['teacher_id'] !== null => TeacherResource::getUrl('view', ['record' => $with['teacher_id']]),
            default => UserResource::getUrl('edit', ['record' => $with['user_id']]),
        };
    }

    /**
     * The two profiles of a conflicting row, side by side, and whether the
     * duplicate finder already groups them.
     *
     * @param array<string, mixed> $record
     * @return array{profiles: array<int, array<string, mixed>>, matches: array<int, array<string, string>>, hasProfile: bool}
     */
    public function comparisonOf(array $record): array
    {
        $with = $record['conflict_with'];

        $teachers = Teacher::query()
            ->with(['user:id,email,email_verified_at,password_set_at', 'department:id,name,short_name', 'employmentStatus:id,name,color'])
            ->whereIn('id', array_filter([$record['id'], $with['teacher_id']]))
            ->get()
            ->keyBy('id');

        $profile = fn (?Teacher $t, string $role, ?string $fallbackName = null, ?string $fallbackEmail = null): array => [
            'role' => $role,
            'name' => $t ? trim(implode(' ', array_filter([$t->first_name, $t->middle_name, $t->last_name]))) : $fallbackName,
            'employee_id' => $t?->employee_id,
            'email' => $t?->user?->email ?? $fallbackEmail,
            'department' => $t ? ($t->department?->short_name ?: $t->department?->name) : null,
            'status' => $t ? DuplicateTeacherFinder::status($t) : null,
            'employment_status' => $t?->employmentStatus?->name,
            'employment_color' => $t?->employmentStatus?->color ?: 'gray',
            'activated' => $t?->user && $t->user->email_verified_at !== null && $t->user->password_set_at !== null,
            'date_of_birth' => $t?->date_of_birth?->format('d M Y'),
            'personal_phone' => $t?->personal_phone,
            'created_at' => $t?->created_at?->format('d M Y'),
            'url' => $t ? TeacherResource::getUrl('view', ['record' => $t->id]) : $this->conflictUrl($with),
        ];

        // Every reason the finder groups exactly these two for.
        $pair = array_filter([$record['id'], $with['teacher_id']]);
        $matches = [];

        if (count($pair) === 2) {
            $matches = collect(app(DuplicateTeacherFinder::class)->groups())
                ->filter(fn (array $group): bool => ! array_diff($pair, array_column($group['members'], 'id')))
                ->flatMap(fn (array $group): array => $group['matches'])
                ->unique(fn (array $m): string => $m['reason'] . $m['value'])
                ->values()
                ->all();
        }

        return [
            'profiles' => [
                $profile($teachers[$record['id']] ?? null, 'ERP gives this email to'),
                $profile($with['teacher_id'] ? ($teachers[$with['teacher_id']] ?? null) : null, 'Already signs in with it', $with['name'], $with['email']),
            ],
            'matches' => $matches,
            'hasProfile' => $with['teacher_id'] !== null,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, ?array $filters, int | string $page, int | string $recordsPerPage): LengthAwarePaginator {
                $rows = $this->filterRows($filters, $search)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
                $perPage = $recordsPerPage === 'all' ? max(1, $rows->count()) : (int) $recordsPerPage;
                $page = max(1, (int) $page);

                return new LengthAwarePaginator(
                    $rows->forPage($page, $perPage)->all(),
                    $rows->count(),
                    $perPage,
                    $page,
                );
            })
            ->columns([
                TextColumn::make('employee_id')->label('Employee ID'),
                TextColumn::make('name')
                    ->label('Teacher')
                    ->description(fn (array $record): ?string => $record['archived'] ? 'Inactive / archived' : null),
                TextColumn::make('current_email')->label('Login email (users)')->copyable(),
                TextColumn::make('erp_email')->label('ERP email')->placeholder('—')->copyable(),
                TextColumn::make('job_type')->label('Job type')->placeholder('—'),
                TextColumn::make('employment_status')
                    ->label('ERP status')
                    ->placeholder('—')
                    ->badge()
                    ->color(fn (?string $state): string => $state === 'Active' ? 'success' : 'gray'),
                IconColumn::make('activated')
                    ->label('Activated')
                    ->boolean()
                    ->tooltip(fn (array $record): string => $record['activated']
                        ? 'Email verified and password set.'
                        : 'Has not finished activation: email not verified or no password set.'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ErpEmailComparison::STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        ErpEmailComparison::STATUS_DIFFERENT => 'warning',
                        ErpEmailComparison::STATUS_SAME => 'success',
                        default => 'gray',
                    }),
                // Whose login the ERP email already is, linked, so the two
                // profiles can be compared: often one person twice.
                TextColumn::make('conflict_with')
                    ->label('ERP email used by')
                    ->state(fn (array $record): ?string => $record['conflict_with']['name'] ?? null)
                    ->placeholder('—')
                    ->icon(fn (array $record): ?string => $record['conflict_with'] ? 'heroicon-o-exclamation-triangle' : null)
                    ->iconColor('danger')
                    ->color('danger')
                    ->weight('medium')
                    ->description(fn (array $record): ?string => ($with = $record['conflict_with'])
                        ? implode(' · ', array_filter([$with['employee_id'] ? 'ID ' . $with['employee_id'] : null, $with['status']]))
                        : null)
                    ->url(fn (array $record): ?string => $this->conflictUrl($record['conflict_with']))
                    ->openUrlInNewTab()
                    ->tooltip(fn (array $record): ?string => $record['conflict_with']
                        ? 'Already the login email of this account. Open it to see whether it is the same person.'
                        : null),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Email')
                    ->options(ErpEmailComparison::STATUSES)
                    ->default(ErpEmailComparison::STATUS_DIFFERENT),
                // Bounces come from accounts that never activated, so that is
                // where the list starts.
                SelectFilter::make('account')
                    ->label('Account')
                    ->options([
                        'not_activated' => 'Not activated',
                        'activated' => 'Activated',
                    ])
                    ->default('not_activated'),
                SelectFilter::make('job_type')
                    ->label('Job type (ERP)')
                    ->multiple()
                    ->options(fn (): array => $this->comparison()->optionsFor('job_type')),
                SelectFilter::make('employment_status')
                    ->label('Employment status (ERP)')
                    ->options(fn (): array => $this->comparison()->optionsFor('employment_status')),
            ])
            ->searchable()
            ->recordActions([
                Action::make('compare')
                    ->label('Compare')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->color('gray')
                    ->visible(fn (array $record): bool => $record['conflict_with'] !== null)
                    ->modalHeading('Is this one person twice?')
                    ->modalDescription(fn (array $record): string => 'The ERP gives ' . $record['name'] . ' the email '
                        . $record['erp_email'] . ', which another account already signs in with.')
                    ->modalContent(fn (array $record) => view('filament.pages.erp-email-compare', $this->comparisonOf($record)))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalWidth('5xl'),
                // Only where the ERP email is another profile's login: that is
                // when the two may be one person.
                Action::make('merge')
                    ->label('Merge')
                    ->icon(Heroicon::OutlinedArrowsPointingIn)
                    ->color('danger')
                    ->visible(fn (array $record): bool => ($record['conflict_with']['teacher_id'] ?? null) !== null)
                    ->modalHeading('Merge two profiles of one person')
                    ->modalDescription(fn (array $record): string => 'The ERP says ' . $record['erp_email']
                        . ' belongs to employee ' . $record['employee_id'] . '. Keep one profile; the other is merged into it.')
                    ->schema(fn (array $record): array => $this->mergeFormSchema(
                        [(int) $record['id'], (int) $record['conflict_with']['teacher_id']],
                        keep: (int) $record['id'],
                        loginEmail: $record['erp_email'],
                    ))
                    ->modalSubmitActionLabel('Merge')
                    ->modalWidth('3xl')
                    ->action(function (array $data): void {
                        if ($this->runMerge($data)) {
                            $this->forgetRows();
                        }
                    }),
                Action::make('use_erp_email')
                    ->label('Use ERP email')
                    ->icon(Heroicon::OutlinedArrowDownOnSquare)
                    ->visible(fn (array $record): bool => $record['status'] === ErpEmailComparison::STATUS_DIFFERENT && ! $record['conflict'])
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => 'Change ' . $record['name'] . '\'s login email?')
                    ->modalDescription(fn (array $record): string => $record['current_email'] . ' → ' . $record['erp_email']
                        . '. Only the users table is changed; they sign in with the new address from now on.')
                    ->action(function (array $record): void {
                        abort_unless(static::canAccess(), 403);

                        try {
                            $email = $this->comparison()->apply((int) $record['id']);
                        } catch (\Throwable $e) {
                            Notification::make()->danger()->title('Not updated')->body($e->getMessage())->send();

                            return;
                        }

                        $this->forgetRows();

                        Notification::make()->success()
                            ->title('Login email updated')
                            ->body($record['name'] . ' now signs in with ' . $email . '.')
                            ->send();
                    }),
            ])
            ->emptyStateHeading(fn (): string => $this->fetchedAt() === null
                ? 'Not fetched from the ERP yet'
                : 'Nothing to show')
            ->emptyStateDescription(fn (): string => $this->fetchedAt() === null
                ? 'Press "Refresh from ERP" to read the directory and compare.'
                : 'No teacher matches the current filter.');
    }
}
