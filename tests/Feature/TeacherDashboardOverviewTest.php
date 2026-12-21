<?php

namespace Tests\Feature;

use App\Filament\Widgets\TeacherDashboardOverview;
use App\Models\Teacher;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The teacher dashboard: no certifications card (nothing feeds it, so it read 0
 * for everyone), and the profile's completion, status, roles, departments and
 * links in its place. Incentives stay off the page.
 */
class TeacherDashboardOverviewTest extends TestCase
{
    protected function teacher(): Teacher
    {
        $teacher = Teacher::query()
            ->whereHas('user')
            ->where('is_active', true)
            ->whereHas('publications')
            ->first();

        if (! $teacher) {
            $this->markTestSkipped('No active teacher with publications in this database.');
        }

        return $teacher;
    }

    /**
     * The deploy caches routes from the console. A route registered only
     * outside the console was missing from that cache, and every dashboard
     * link 404'd on the live site.
     */
    public function test_the_dashboard_route_exists_in_the_console_too(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Route::has('filament.admin.pages.teacher-dashboard.view')
        );
    }

    public function test_an_administrator_can_open_a_teachers_dashboard_by_url(): void
    {
        $teacher = $this->teacher();

        // The page and its title; the widget's own content is lazy-loaded
        // after the page arrives, so it is checked by the tests below.
        $this->actingAs(User::role('super_admin')->firstOrFail())
            ->get('/admin/teacher-dashboard/' . $teacher->id)
            ->assertOk()
            ->assertSee('Dashboard - ' . $teacher->full_name, false);
    }

    public function test_an_administrator_sees_the_new_sections(): void
    {
        $teacher = $this->teacher();

        // The widget itself: the /admin/teacher-dashboard/{id} route is only
        // registered outside the console (AppServiceProvider).
        $this->actingAs(User::role('super_admin')->firstOrFail());

        Livewire::test(TeacherDashboardOverview::class, ['record' => $teacher])
            ->assertSee('Profile Completion')
            ->assertSee('Profile Status')
            ->assertSee('Research Interests')
            ->assertSee('Areas of Expertise')
            ->assertSee('Job Experience')
            ->assertSee('DEPARTMENTS')
            ->assertSee('Edit profile')
            ->assertDontSee('Certifications')
            ->assertDontSee('Incentive');
    }

    public function test_a_teacher_sees_their_own_dashboard_with_a_link_to_my_profile(): void
    {
        $teacher = $this->teacher();
        $teacher->user->givePermissionTo('View:MyProfile');

        $this->actingAs($teacher->user);

        Livewire::test(TeacherDashboardOverview::class, ['record' => $teacher])
            ->assertSee('Profile Completion')
            ->assertSee(\App\Filament\Pages\MyProfile::getUrl(), false)
            ->assertDontSee('Certifications');
    }
}
