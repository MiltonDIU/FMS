<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Faculty;
use App\Models\Setting;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Covers the public Blade + Livewire frontend routes.
 *
 * Replaces FrontendDriverMiddlewareTest, which also exercised the removed
 * Next.js redirect middleware and the /api/v1/settings endpoint that existed
 * only to configure that frontend.
 */
class FrontendRoutesTest extends TestCase
{
    protected $initialActiveTheme;

    protected function setUp(): void
    {
        parent::setUp();

        $this->initialActiveTheme = Setting::get('active_theme', 'theme_diu');
        Setting::set('active_theme', 'theme_diu');

        // Seed testing entities
        $faculty = Faculty::updateOrCreate(['short_name' => 'FSIT'], [
            'name' => 'Faculty of Science & Information Technology',
            'code' => 'FSIT',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $department = Department::updateOrCreate(['code' => 'CSE'], [
            'name' => 'Computer Science & Engineering',
            'faculty_id' => $faculty->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $designation = Designation::updateOrCreate(['name' => 'Test Designation'], [
            'sort_order' => -9999,
        ]);

        Teacher::updateOrCreate(['webpage' => 'faculty-teacher'], [
            'first_name' => 'Test',
            'last_name' => 'Teacher',
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'is_active' => true,
            'is_archived' => false,
            'login_allowed' => true,
            // Both are read by the published scope now: the "Publicly
            // Visible" switch, and verification when unverified are hidden.
            'is_public' => true,
            'verification_status' => 'verified',
            'sort_order' => -9999,
        ]);
    }

    protected function tearDown(): void
    {
        Setting::set('active_theme', $this->initialActiveTheme);

        parent::tearDown();
    }

    public function test_loads_home_page()
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Faculty of Science &amp; Information Technology', false);
    }

    public function test_loads_faculty_nested_route()
    {
        $response = $this->get('/fsit');

        $response->assertStatus(200);
        $response->assertSee('Computer Science &amp; Engineering', false);
    }

    public function test_loads_department_nested_route()
    {
        $response = $this->get('/fsit/cse');

        $response->assertStatus(200);
        $response->assertSee('Test Teacher');
    }

    public function test_loads_teacher_profile_nested_route()
    {
        $response = $this->get('/fsit/cse/faculty-teacher');

        $response->assertStatus(200);
        $response->assertSee('Test Teacher');
    }

    public function test_viewing_a_teacher_profile_increments_views_without_triggering_observer_or_notifications(): void
    {
        Notification::fake();

        $teacher = Teacher::where('webpage', 'faculty-teacher')->firstOrFail();
        $viewer = User::where('id', '!=', $teacher->user_id)->firstOrFail();

        $beforeViews = (int) $teacher->views_count;
        $beforeUpdatedAt = $teacher->updated_at?->toDateTimeString();
        $updatingFired = false;

        Event::listen('eloquent.updating: ' . Teacher::class, function () use (&$updatingFired): void {
            $updatingFired = true;
        });

        $this->actingAs($viewer)
            ->get('/fsit/cse/faculty-teacher')
            ->assertStatus(200);

        $teacher->refresh();

        $this->assertSame($beforeViews + 1, (int) $teacher->views_count);
        $this->assertNotNull($teacher->last_viewed_at);
        $this->assertSame($beforeUpdatedAt, $teacher->updated_at?->toDateTimeString());
        $this->assertFalse($updatingFired, 'Viewing a profile must not fire Teacher model updating events');
        Notification::assertNothingSent();
    }

    /**
     * /{faculty_short_name} is the catch-all for every single-segment URL, so an
     * unknown slug used to answer 200 with the whole directory — the same page at
     * unlimited addresses, and no signal to a visitor that the link was wrong.
     */
    public function test_an_unknown_faculty_slug_is_a_404_not_the_home_page()
    {
        $this->get('/no-such-faculty')->assertStatus(404);
    }

    public function test_the_nested_routes_still_404_below_a_real_faculty()
    {
        $this->get('/fsit/no-such-department')->assertStatus(404);
        $this->get('/fsit/cse/no-such-teacher')->assertStatus(404);
    }
}
