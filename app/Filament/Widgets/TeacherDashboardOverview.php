<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\MyProfile;
use App\Filament\Resources\Teachers\TeacherResource;
use App\Helpers\Seo;
use App\Models\Teacher;
use App\Services\ProfileGapEvaluator;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TeacherDashboardOverview extends Widget
{
    protected  string $view = 'filament.widgets.teacher-dashboard-overview';

    protected static ?int $sort = 1;

    protected int | string | array $columnSpan = 'full';

    public ?\Illuminate\Database\Eloquent\Model $record = null;

    public static function canView(): bool
    {
        $currentUrl = url()->current();
        // Allow teachers to view their own
        if (Auth::user()?->isTeacher()) {
            return true;
        }
        // Allow admins or users with dashboard permission to view standard dashboard
        //return Auth::user()?->can('View:TeacherDashboardOverview') ?? false;
        return str_starts_with($currentUrl, url('/admin/teacher-dashboard/')) ?? false;
    }

    protected function getViewData(): array
    {
        $teacher = $this->record;

        // If no record passed (e.g. direct widget usage on separate page), fallback to auth user's teacher
        if (! $teacher && Auth::user()?->isTeacher()) {
            $teacher = Auth::user()->teacher;
        }

        if (! $teacher) {
            return ['teacher' => null];
        }

        /*
         * Certifications are no longer counted. Nothing on the profile form
         * adds one; the table is fed only by the ERP comparison and holds no
         * rows, so the card read 0 for every teacher. Incentive amounts,
         * publication breakdowns and the education list are left off on
         * purpose: personal, or already on the profile itself.
         */
        $teacher->loadMissing([
            'department.faculty',
            'designation',
            'employmentStatus',
            'jobType',
            'gender',
            'bloodGroup',
            'religion',
            'country',
            'user',
            'socialLinks.platform',
            'educations.degreeType.level',
        ])
        ->loadCount([
            'publications',
            'awards',
            'trainingExperiences',
            'teachingAreas',
            'skills',
            'memberships',
            'researchInterests',
            'areasOfExpertise',
            'jobExperiences',
        ]);

        return [
            'teacher' => $teacher,
            'completion' => $this->completion($teacher),
            'status' => $this->status($teacher),
            'administrativeRoles' => $this->administrativeRoles($teacher),
            'departmentAssignments' => $this->departmentAssignments($teacher),
            'links' => $this->links($teacher),
        ];
    }

    /**
     * The completion score, and the sections still short, most pressing first.
     *
     * Each section carries what is actually missing, not just a count: the
     * evaluator's category names are broad ("Skills & Expertise" counts skills
     * only), so a bare "1 item" next to one read as if the teacher's areas of
     * expertise were missing too.
     *
     * @return array{percentage: int, sections: array<int, array{category: string, count: int, warnings: int, details: array<int, string>}>}
     */
    protected function completion(Teacher $teacher): array
    {
        try {
            $report = app(ProfileGapEvaluator::class)->evaluate($teacher);
        } catch (\Throwable $e) {
            report($e);

            return ['percentage' => (int) ($teacher->profile_score ?? 0), 'sections' => []];
        }

        $sections = collect($report['grouped_gaps'] ?? [])
            ->map(fn (array $group): array => [
                'category' => $group['category'],
                'count' => $group['count'],
                'warnings' => $group['warnings_count'],
                'details' => collect($group['items'] ?? [])->pluck('label')->filter()->unique()->values()->all(),
            ])
            ->sortByDesc(fn (array $s): array => [$s['warnings'], $s['count']])
            ->values()
            ->all();

        return [
            'percentage' => (int) ($report['completion_percentage'] ?? 0),
            'sections' => $sections,
        ];
    }

    /**
     * Whether the profile is out on the public site, and why not if it is not.
     *
     * @return array<string, mixed>
     */
    protected function status(Teacher $teacher): array
    {
        return [
            'published' => $teacher->isPublished(),
            'is_public' => (bool) $teacher->is_public,
            'is_researcher' => (bool) $teacher->is_researcher,
            'verified' => $teacher->verification_status !== null && $teacher->verification_status !== 'unverified',
            'pending_changes' => $teacher->versions()->pending()->count(),
        ];
    }

    /**
     * Posts held now: active and not yet ended.
     *
     * @return array<int, string>
     */
    protected function administrativeRoles(Teacher $teacher): array
    {
        if (! $teacher->user_id) {
            return [];
        }

        return $teacher->administrativeRoles()
            ->with(['administrativeRole', 'department', 'faculty'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()->toDateString()))
            ->get()
            ->map(fn ($row): string => trim(implode(', ', array_filter([
                ($row->is_acting ? 'Acting ' : '') . ($row->administrativeRole?->name ?? 'Role'),
                $row->department?->name ?? $row->faculty?->name,
            ]))))
            ->all();
    }

    /**
     * Every live department assignment, the primary first.
     *
     * @return array<int, array{name: string, job_type: ?string, primary: bool}>
     */
    protected function departmentAssignments(Teacher $teacher): array
    {
        return DB::table('department_teacher as dt')
            ->join('departments as d', 'd.id', '=', 'dt.department_id')
            ->leftJoin('job_types as jt', 'jt.id', '=', 'dt.job_type_id')
            ->where('dt.teacher_id', $teacher->id)
            ->whereNull('dt.deleted_at')
            ->orderBy('dt.sort_order')
            ->orderBy('d.name')
            ->get(['d.id', 'd.name', 'jt.name as job_type'])
            ->map(fn (object $row): array => [
                'name' => $row->name,
                'job_type' => $row->job_type,
                'primary' => (int) $row->id === (int) $teacher->department_id,
            ])
            ->sortByDesc('primary')
            ->values()
            ->all();
    }

    /**
     * Where to go from here. The edit link is the teacher's own My Profile for
     * them, the admin edit page for anyone allowed to edit this teacher.
     *
     * @return array{public: ?string, share_image: ?string, edit: ?string}
     */
    protected function links(Teacher $teacher): array
    {
        $user = Auth::user();
        $public = Seo::publicTeacherUrl($teacher);

        $edit = null;
        if ($user && $user->id === $teacher->user_id) {
            $edit = MyProfile::getUrl();
        } elseif ($user?->can('update', $teacher)) {
            $edit = TeacherResource::getUrl('edit', ['record' => $teacher]);
        }

        return [
            'public' => $public,
            'share_image' => $public ? rtrim($public, '/') . '/share-image.png' : null,
            'edit' => $edit,
        ];
    }
}
