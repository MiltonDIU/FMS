<?php

namespace Tests\Feature;

use App\Filament\Pages\ErpEmailComparisonPage;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ErpEmailComparison;
use App\Services\HrApiService;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Login emails checked against the ERP by employee ID, and replaced with the
 * ERP's on request — users.email only. The ERP is never called: it is mocked,
 * or the directory is put straight into the cache.
 */
class ErpEmailComparisonTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Keep the snapshot in memory; the real store would outlive the test.
        config(['cache.default' => 'array']);
        Cache::forget(ErpEmailComparison::CACHE_KEY);
    }

    /**
     * Two teachers with accounts and employee IDs.
     *
     * @return array{0: Teacher, 1: Teacher}
     */
    protected function twoTeachers(): array
    {
        $teachers = Teacher::query()
            ->whereNotNull('employee_id')->where('employee_id', '!=', '')
            ->whereHas('user')
            ->limit(2)
            ->get();

        if ($teachers->count() < 2) {
            $this->markTestSkipped('Needs two teachers with accounts and employee IDs.');
        }

        return [$teachers[0], $teachers[1]];
    }

    /**
     * @param array<string, ?string|array<string, ?string>> $emails employee ID => ERP email,
     *                                                              or => [email, job_type, employment_status]
     */
    protected function seedDirectory(array $emails): void
    {
        Cache::forever(ErpEmailComparison::CACHE_KEY, [
            'fetched_at' => now()->toIso8601String(),
            'employees' => collect($emails)->map(fn (string|array|null $entry): array => [
                'name' => 'x',
                'job_type' => 'Regular',
                'employment_status' => 'Active',
                ...(is_array($entry) ? $entry : ['email' => $entry]),
            ])->all(),
        ]);
    }

    protected function setActivated(Teacher $teacher, bool $activated): void
    {
        $teacher->user->forceFill([
            'email_verified_at' => $activated ? now() : null,
            'password_set_at' => $activated ? now() : null,
        ])->saveQuietly();
    }

    public function test_refresh_reads_every_page_of_the_directory(): void
    {
        $hr = Mockery::mock(HrApiService::class);
        $hr->shouldReceive('directoryPage')->with(1, Mockery::any())->once()->andReturn([
            'data' => [['employee_id' => '1001', 'email' => 'A@Example.com', 'full_name' => 'A', 'employee_type' => 'Contractual', 'employment_status' => 'Active']],
            'pagination' => ['last_page' => 2, 'current_page' => 1],
        ]);
        $hr->shouldReceive('directoryPage')->with(2, Mockery::any())->once()->andReturn([
            'data' => [['employee_id' => '1002', 'email' => null, 'full_name' => 'B']],
            'pagination' => ['last_page' => 2, 'current_page' => 2],
        ]);

        $count = (new ErpEmailComparison($hr))->refresh();

        $this->assertSame(2, $count);
        $employees = Cache::get(ErpEmailComparison::CACHE_KEY)['employees'];
        $this->assertSame('a@example.com', $employees['1001']['email'], 'addresses are compared lower-cased');
        $this->assertNull($employees['1002']['email']);
        $this->assertSame('Contractual', $employees['1001']['job_type']);
        $this->assertSame('Active', $employees['1001']['employment_status']);
        $this->assertNull($employees['1002']['job_type']);
    }

    public function test_rows_say_which_emails_differ(): void
    {
        [$a, $b] = $this->twoTeachers();

        $this->seedDirectory([
            $a->employee_id => 'erp-new-address-' . $a->id . '@example.com',
            $b->employee_id => strtoupper($b->user->email), // same, different case
        ]);

        $rows = app(ErpEmailComparison::class)->rows();

        $this->assertSame(ErpEmailComparison::STATUS_DIFFERENT, $rows[$a->id]['status']);
        $this->assertSame(ErpEmailComparison::STATUS_SAME, $rows[$b->id]['status']);

        $others = collect($rows)->except([$a->id, $b->id]);
        $this->assertTrue($others->every(fn (array $r): bool => $r['status'] === ErpEmailComparison::STATUS_NOT_IN_ERP));
    }

    public function test_applying_changes_only_the_users_email(): void
    {
        [$a] = $this->twoTeachers();
        $new = 'erp-new-address-' . $a->id . '@example.com';
        $secondary = $a->secondary_email;

        $this->seedDirectory([$a->employee_id => $new]);

        app(ErpEmailComparison::class)->apply($a->id);

        $this->assertSame($new, $a->user->fresh()->email);
        $this->assertSame($secondary, $a->fresh()->secondary_email, 'the profile is left alone');
    }

    public function test_an_address_already_on_another_account_is_refused(): void
    {
        [$a, $b] = $this->twoTeachers();
        $before = $a->user->email;

        // The ERP gives A the address B already signs in with.
        $this->seedDirectory([$a->employee_id => $b->user->email]);

        $rows = app(ErpEmailComparison::class)->rows();
        $this->assertTrue($rows[$a->id]['conflict']);

        try {
            app(ErpEmailComparison::class)->apply($a->id);
            $this->fail('the change should have been refused');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($before, $a->user->fresh()->email);
    }

    public function test_a_conflict_names_and_links_the_account_and_compares_the_two(): void
    {
        [$a, $b] = $this->twoTeachers();
        $last = 'Conflicttest' . $a->id;
        foreach ([$a, $b] as $teacher) {
            $teacher->forceFill(['first_name' => 'Same', 'middle_name' => null, 'last_name' => $last])->saveQuietly();
        }
        $this->setActivated($a, false);

        $this->seedDirectory([$a->employee_id => $b->user->email]);

        $with = app(ErpEmailComparison::class)->rows()[$a->id]['conflict_with'];
        $this->assertSame($b->id, $with['teacher_id']);
        $this->assertSame('Same ' . $last, $with['name']);

        $this->actingAs(User::role('super_admin')->firstOrFail());

        $page = Livewire::test(ErpEmailComparisonPage::class)
            ->assertSee('ERP email used by')
            ->assertSee(\App\Filament\Resources\Teachers\TeacherResource::getUrl('view', ['record' => $b->id]), false)
            ->mountTableAction('compare', (string) $a->id)
            ->assertHasNoErrors();

        // The modal's content, rendered as the modal renders it.
        $comparison = $page->instance()->comparisonOf(app(ErpEmailComparison::class)->rows()[$a->id]);
        $this->assertSame(['Same ' . $last, 'Same ' . $last], array_column($comparison['profiles'], 'name'));
        $this->assertContains('name', array_column($comparison['matches'], 'reason'));

        $html = view('filament.pages.erp-email-compare', $comparison)->render();
        $this->assertStringContainsString('Likely the same person', $html);
        $this->assertStringContainsString('Same name', $html);
    }

    public function test_only_permitted_users_can_open_the_page(): void
    {
        $teacherOnly = User::role('teacher')->get()->first(fn (User $u): bool => $u->holdsOnlyTeacherRole());
        $this->assertNotNull($teacherOnly);

        $this->actingAs($teacherOnly);
        $this->assertFalse(ErpEmailComparisonPage::canAccess());

        $this->actingAs(User::role('super_admin')->firstOrFail());
        $this->assertTrue(ErpEmailComparisonPage::canAccess());
    }

    public function test_the_page_lists_the_differences_and_updates_one(): void
    {
        [$a] = $this->twoTeachers();
        $new = 'erp-new-address-' . $a->id . '@example.com';
        $this->seedDirectory([$a->employee_id => $new]);
        $this->setActivated($a, false); // the list starts at accounts not activated

        $this->actingAs(User::role('super_admin')->firstOrFail());

        Livewire::test(ErpEmailComparisonPage::class)
            ->assertSee($new)
            ->callTableAction('use_erp_email', (string) $a->id);

        $this->assertSame($new, $a->user->fresh()->email);
    }

    public function test_an_updated_row_stays_in_the_list_until_it_is_reloaded_and_the_erp_is_not_called(): void
    {
        [$a] = $this->twoTeachers();
        $new = 'erp-new-address-' . $a->id . '@example.com';
        $this->seedDirectory([$a->employee_id => $new]);
        $this->setActivated($a, false);

        // Any ERP call would fail the test.
        $hr = Mockery::mock(HrApiService::class);
        $hr->shouldNotReceive('directoryPage');
        $this->app->instance(HrApiService::class, $hr);

        $this->actingAs(User::role('super_admin')->firstOrFail());

        Livewire::test(ErpEmailComparisonPage::class)
            ->callTableAction('use_erp_email', (string) $a->id)
            ->assertSee($new)
            ->assertSee('Updated')
            ->assertTableActionHidden('use_erp_email', (string) $a->id);

        $this->assertSame($new, $a->user->fresh()->email);

        // A fresh visit still shows the held list…
        Livewire::test(ErpEmailComparisonPage::class)->assertSee('Updated')
            // …and Reload compares again: now Same, so out of the Different filter.
            ->callAction('reload')
            ->assertDontSee('Updated')
            ->assertDontSee($new);
    }

    public function test_the_employment_filter_starts_at_active(): void
    {
        [$a, $b] = $this->twoTeachers();
        $newA = 'erp-new-address-' . $a->id . '@example.com';
        $newB = 'erp-new-address-' . $b->id . '@example.com';
        $this->seedDirectory([
            $a->employee_id => ['email' => $newA, 'employment_status' => 'Active'],
            $b->employee_id => ['email' => $newB, 'employment_status' => 'Inactive'],
        ]);
        $this->setActivated($a, false);
        $this->setActivated($b, false);

        $this->actingAs(User::role('super_admin')->firstOrFail());

        Livewire::test(ErpEmailComparisonPage::class)
            ->assertSee($newA)
            ->assertDontSee($newB)
            ->removeTableFilter('employment_status')
            ->assertSee($newB);
    }

    public function test_filters_narrow_the_list_and_update_all_stays_inside_it(): void
    {
        [$a, $b] = $this->twoTeachers();
        $newA = 'erp-new-address-' . $a->id . '@example.com';
        $newB = 'erp-new-address-' . $b->id . '@example.com';
        $beforeB = $b->user->email;

        $this->seedDirectory([
            $a->employee_id => ['email' => $newA, 'job_type' => 'Contractual', 'employment_status' => 'Active'],
            $b->employee_id => ['email' => $newB, 'job_type' => 'Regular', 'employment_status' => 'Active'],
        ]);
        $this->setActivated($a, false);
        $this->setActivated($b, false);

        $this->actingAs(User::role('super_admin')->firstOrFail());

        Livewire::test(ErpEmailComparisonPage::class)
            ->assertSee($newA)
            ->assertSee($newB)
            ->filterTable('job_type', ['Contractual'])
            ->assertSee($newA)
            ->assertDontSee($newB)
            ->callAction('apply_all');

        $this->assertSame($newA, $a->user->fresh()->email);
        $this->assertSame($beforeB, $b->user->fresh()->email, 'B was filtered out, so it is left alone');

        // An activated account drops out of the default list; an Inactive one
        // out of the Active filter.
        // The list holds still until reloaded.
        $this->setActivated($b, true);
        Livewire::test(ErpEmailComparisonPage::class)->assertSee($newB)
            ->callAction('reload')->assertDontSee($newB)
            ->filterTable('account', 'activated')->assertSee($newB)
            ->filterTable('employment_status', 'Inactive')->assertDontSee($newB);
    }
}
