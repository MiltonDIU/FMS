<?php

namespace Tests\Feature;

use App\Filament\Pages\MyProfile;
use App\Filament\Resources\Teachers\Pages\EditTeacher;
use App\Models\ApprovalSetting;
use App\Models\Department;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A teacher sets their own primary department, from the departments they are
 * assigned to. The merge left some teachers in several departments and the
 * primary it picked was not always theirs. Administrators still choose from
 * every department.
 */
class MyProfileDepartmentTest extends TestCase
{
    /**
     * A teacher with an account and at least two live department assignments.
     *
     * @return array{0: Teacher, 1: int} the teacher and an assigned department
     *                                    that is not their primary
     */
    protected function teacherWithTwoDepartments(): array
    {
        $teacher = Teacher::query()
            ->whereHas('user')
            ->whereNotNull('department_id')
            ->whereIn('id', DB::table('department_teacher')
                ->whereNull('deleted_at')
                ->select('teacher_id')
                ->groupBy('teacher_id')
                ->havingRaw('count(distinct department_id) > 1'))
            ->first();

        if (! $teacher) {
            $this->markTestSkipped('No teacher with an account and two departments in this database.');
        }

        $other = (int) DB::table('department_teacher')
            ->where('teacher_id', $teacher->id)
            ->whereNull('deleted_at')
            ->where('department_id', '!=', $teacher->department_id)
            ->value('department_id');

        $teacher->user->givePermissionTo('View:MyProfile');
        ApprovalSetting::query()->update(['requires_approval' => false]);

        return [$teacher, $other];
    }

    protected function unassignedDepartment(Teacher $teacher): Department
    {
        return Department::query()
            ->whereNotIn('id', DB::table('department_teacher')
                ->where('teacher_id', $teacher->id)
                ->whereNull('deleted_at')
                ->select('department_id'))
            ->where('id', '!=', $teacher->department_id)
            ->firstOrFail();
    }

    public function test_a_teacher_can_make_another_assigned_department_primary(): void
    {
        [$teacher, $other] = $this->teacherWithTwoDepartments();
        $this->actingAs($teacher->user);

        Livewire::test(MyProfile::class)
            ->set('saveDeclarationAccepted', true)
            ->set('data.department_id', $other)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($other, (int) $teacher->fresh()->department_id);
    }

    public function test_a_teacher_cannot_pick_a_department_they_are_not_assigned_to(): void
    {
        [$teacher] = $this->teacherWithTwoDepartments();
        $original = (int) $teacher->department_id;
        $outside = $this->unassignedDepartment($teacher);
        $this->actingAs($teacher->user);

        Livewire::test(MyProfile::class)
            ->set('saveDeclarationAccepted', true)
            ->set('data.department_id', $outside->id)
            ->call('save');

        $this->assertSame($original, (int) $teacher->fresh()->department_id);
    }

    public function test_an_administrator_can_still_choose_any_department(): void
    {
        [$teacher] = $this->teacherWithTwoDepartments();
        $outside = $this->unassignedDepartment($teacher);
        $this->actingAs(User::role('super_admin')->firstOrFail());

        Livewire::test(EditTeacher::class, ['record' => $teacher->getRouteKey()])
            ->set('data.department_id', $outside->id)
            ->call('save')
            ->assertHasNoFormErrors(['department_id']);

        $this->assertSame((int) $outside->id, (int) $teacher->fresh()->department_id);
    }
}
