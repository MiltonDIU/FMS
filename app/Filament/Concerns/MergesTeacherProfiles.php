<?php

namespace App\Filament\Concerns;

use App\Filament\Resources\Teachers\TeacherResource;
use App\Models\Teacher;
use App\Services\DuplicateTeacherFinder;
use App\Services\TeacherMerger;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;

/**
 * The merge form, shared by Duplicate Profiles and ERP Email Check: pick the
 * profile to keep and the one to merge into it, see what would move, choose
 * the login email, confirm.
 */
trait MergesTeacherProfiles
{
    /**
     * @param array<int, int> $teacherIds the profiles to choose between
     * @return array<int, mixed> form components
     */
    protected function mergeFormSchema(array $teacherIds, ?int $keep = null, ?string $loginEmail = null): array
    {
        $teachers = Teacher::query()->with(['user:id,email', 'employmentStatus:id,name'])->whereIn('id', $teacherIds)->get()->keyBy('id');
        $label = fn (Teacher $t): string => trim(implode(' ', array_filter([$t->first_name, $t->middle_name, $t->last_name])))
            . ' (' . implode(' · ', array_filter([
                $t->employee_id ? 'ID ' . $t->employee_id : null,
                DuplicateTeacherFinder::STATUSES[DuplicateTeacherFinder::status($t)][0],
                $t->employmentStatus?->name,
                $t->user?->email ?? 'no account',
            ])) . ')';
        $options = $teachers->map($label)->all();

        // By default keep the profile in use: active first, then the fuller one.
        $keep ??= $teachers->sortBy([
            fn (Teacher $a, Teacher $b): int => (int) $b->is_active <=> (int) $a->is_active,
            fn (Teacher $a, Teacher $b): int => (int) $b->profile_score <=> (int) $a->profile_score,
        ])->keys()->first();
        $remove = count($teacherIds) === 2 ? collect($teacherIds)->first(fn (int $id): bool => $id !== $keep) : null;

        return [
            Radio::make('keep')
                ->label('Keep this profile')
                ->options($options)
                ->default($keep)
                ->required()
                ->live(),
            Radio::make('remove')
                ->label('Merge this profile into it (then archived and deleted)')
                ->options(fn (Get $get): array => collect($options)->except([(int) $get('keep')])->all())
                ->default($remove)
                ->required()
                ->live(),
            Radio::make('login_email')
                ->label('Login email afterwards')
                ->options(fn (Get $get): array => ($pair = $this->mergePair($get))
                    ? $this->emailChoices(...$pair)
                    : [])
                ->default($loginEmail)
                ->visible(fn (Get $get): bool => ($pair = $this->mergePair($get)) !== null
                    && count($this->emailChoices(...$pair)) > 1),
            Text::make(fn (Get $get): HtmlString => $this->mergePreviewHtml($get)),
        ];
    }

    /**
     * @return array<string, string> email => "email — whose"
     */
    protected function emailChoices(Teacher $keep, Teacher $remove): array
    {
        return collect(app(TeacherMerger::class)->loginEmailChoices($remove, $keep))
            ->map(fn (string $whose, string $email): string => "{$email} ({$whose})")
            ->all();
    }

    /**
     * The chosen pair as [keep, remove].
     *
     * @return array{0: Teacher, 1: Teacher}|null
     */
    protected function mergePair(Get $get): ?array
    {
        $keep = (int) $get('keep');
        $remove = (int) $get('remove');

        if (! $keep || ! $remove || $keep === $remove) {
            return null;
        }

        $keepTeacher = Teacher::with('user')->find($keep);
        $removeTeacher = Teacher::with('user')->find($remove);

        return $keepTeacher && $removeTeacher ? [$keepTeacher, $removeTeacher] : null;
    }

    protected function mergePreviewHtml(Get $get): HtmlString
    {
        $pair = $this->mergePair($get);

        if ($pair === null) {
            return new HtmlString('<span style="color: rgb(107 114 128);">Choose the profile to keep and the one to merge into it.</span>');
        }

        $preview = app(TeacherMerger::class)->preview($pair[1], $pair[0]);

        return new HtmlString(view('filament.pages.teacher-merge-preview', [
            'preview' => $preview,
            'keep' => $pair[0],
            'remove' => $pair[1],
        ])->render());
    }

    /**
     * @param array<string, mixed> $data the form's state
     */
    protected function runMerge(array $data): bool
    {
        abort_unless(static::canAccess(), 403);

        $keep = Teacher::find((int) ($data['keep'] ?? 0));
        $remove = Teacher::find((int) ($data['remove'] ?? 0));

        if (! $keep || ! $remove || $keep->is($remove)) {
            Notification::make()->danger()->title('Not merged')->body('Choose two different profiles that still exist.')->send();

            return false;
        }

        try {
            $moved = app(TeacherMerger::class)->merge($remove, $keep, $data['login_email'] ?? null);
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->danger()->title('Not merged')->body($e->getMessage())->send();

            return false;
        }

        // The same entry the Teachers table's merge writes.
        activity()
            ->performedOn($keep)
            ->withProperties(['merged' => [$remove->id], 'moved' => $moved])
            ->event('merge')
            ->log('merged teacher profiles');

        $detail = collect($moved)->map(fn (int $n, string $what): string => "{$n} {$what}")->implode(', ');

        Notification::make()->success()
            ->title('Profiles merged')
            ->body('#' . $remove->id . ' was folded into #' . $keep->id . ($detail === '' ? '.' : ': ' . $detail . '.')
                . ' Login: ' . ($keep->user?->fresh()?->email ?? 'none') . '.')
            ->actions([
                \Filament\Actions\Action::make('open')
                    ->label('Open the merged profile')
                    ->url(TeacherResource::getUrl('view', ['record' => $keep->id]), shouldOpenInNewTab: true),
            ])
            ->persistent()
            ->send();

        return true;
    }
}
