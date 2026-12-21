<?php

namespace Tests\Feature;

use App\Filament\Pages\DuplicateProfilesPage;
use App\Filament\Pages\ErpEmailComparisonPage;
use App\Models\EmploymentStatus;
use App\Models\Teacher;
use App\Models\User;
use App\Services\DuplicateTeacherFinder;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Profiles that look like one person twice, found on a super-admin-only page.
 * Two existing teachers are edited inside the test's transaction to look alike.
 */
class DuplicateProfilesTest extends TestCase
{
    /**
     * @return array{0: Teacher, 1: Teacher}
     */
    protected function twoTeachers(): array
    {
        $teachers = Teacher::query()->whereHas('user')->limit(2)->get();

        if ($teachers->count() < 2) {
            $this->markTestSkipped('Needs two teachers with accounts.');
        }

        return [$teachers[0], $teachers[1]];
    }

    /**
     * @return array<string, array<string, mixed>> this teacher's groups, by reason
     */
    protected function groupsFor(Teacher $teacher): array
    {
        return collect(app(DuplicateTeacherFinder::class)->rows())
            ->where('id', $teacher->id)
            ->keyBy('reason')
            ->all();
    }

    public function test_values_are_compared_the_way_people_write_them(): void
    {
        $this->assertSame('1712345678', DuplicateTeacherFinder::phone('+880 1712-345678'));
        $this->assertSame('1712345678', DuplicateTeacherFinder::phone('01712345678'));
        $this->assertNull(DuplicateTeacherFinder::phone('0000000000'), 'a placeholder is not a number');
        $this->assertNull(DuplicateTeacherFinder::phone('12345'), 'too short to be a mobile');
        $this->assertSame('a.b', DuplicateTeacherFinder::username('A.B@diu.edu.bd'));
    }

    public function test_profiles_sharing_a_one_person_value_are_grouped(): void
    {
        [$a, $b] = $this->twoTeachers();
        $suffix = $a->id . 'x' . $b->id;

        foreach ([$a, $b] as $i => $teacher) {
            $teacher->forceFill([
                'first_name' => 'Dupetest',
                'middle_name' => null,
                'last_name' => 'Person' . $suffix,
                'date_of_birth' => '1980-01-02',
                // Same number, written two ways.
                'personal_phone' => $i === 0 ? '+880 1999-' . substr('000000' . $a->id, -6) : '01999' . substr('000000' . $a->id, -6),
                'secondary_email' => 'Dupe' . $suffix . '@Example.com',
            ])->saveQuietly();
        }
        // Same username on two addresses: one person, two accounts.
        $a->user->forceFill(['email' => 'dupetest' . $suffix . '@diu.edu.bd'])->saveQuietly();
        $b->user->forceFill(['email' => 'dupetest' . $suffix . '@daffodilvarsity.edu.bd'])->saveQuietly();

        $groups = $this->groupsFor($a);

        foreach (['name_dob', 'name', 'personal_phone', 'secondary_email', 'email_username'] as $reason) {
            $this->assertArrayHasKey($reason, $groups, "{$reason} should group them");
            $this->assertSame(2, $groups[$reason]['size']);
        }
        $this->assertSame(DuplicateTeacherFinder::STRONG, $groups['name_dob']['strength']);
        $this->assertArrayHasKey('name_dob', $this->groupsFor($b));

        // Five reasons, one pair: a single group, as strong as its strongest reason.
        $pair = collect(app(DuplicateTeacherFinder::class)->groups())
            ->filter(fn (array $g): bool => collect($g['members'])->pluck('id')->sort()->values()->all() === collect([$a->id, $b->id])->sort()->values()->all());
        $this->assertCount(1, $pair);
        $this->assertCount(5, $pair->first()['matches']);
        $this->assertSame(DuplicateTeacherFinder::STRONG, $pair->first()['strength']);
        $this->assertSame(DuplicateTeacherFinder::STRONG, $pair->first()['matches'][0]['strength'], 'strongest reason first');
    }

    public function test_a_title_in_the_name_does_not_hide_a_duplicate(): void
    {
        [$a, $b] = $this->twoTeachers();
        $last = 'Titletest' . $a->id;

        $a->forceFill(['first_name' => 'Dr. Rafiq', 'middle_name' => null, 'last_name' => $last])->saveQuietly();
        $b->forceFill(['first_name' => 'Rafiq', 'middle_name' => null, 'last_name' => $last])->saveQuietly();

        $this->assertArrayHasKey('name', $this->groupsFor($a));
    }

    public function test_only_super_admin_opens_either_page(): void
    {
        $this->actingAs(User::role('super_admin')->firstOrFail());
        $this->assertTrue(DuplicateProfilesPage::canAccess());
        $this->assertTrue(ErpEmailComparisonPage::canAccess());

        $admin = User::role('admin')->get()->first(fn (User $u): bool => ! $u->hasRole('super_admin'));
        $teacher = User::role('teacher')->get()->first(fn (User $u): bool => $u->holdsOnlyTeacherRole());

        foreach (array_filter([$admin, $teacher]) as $user) {
            $this->actingAs($user);
            $this->assertFalse(DuplicateProfilesPage::canAccess(), 'only super admin sees duplicates');
            $this->assertFalse(ErpEmailComparisonPage::canAccess(), 'only super admin sees the ERP check');
        }

        // Refused, or sent elsewhere first (password setup): never shown.
        foreach (['/admin/duplicate-profiles', '/admin/erp-email-check'] as $url) {
            $this->assertNotSame(200, $this->actingAs($teacher)->get($url)->status(), $url);
        }
    }

    public function test_the_page_shows_a_group_and_filters_it(): void
    {
        [$a, $b] = $this->twoTeachers();
        $last = 'Pagetest' . $a->id;
        foreach ([$a, $b] as $teacher) {
            $teacher->forceFill(['first_name' => 'Listed', 'middle_name' => null, 'last_name' => $last])->saveQuietly();
        }

        $this->actingAs(User::role('super_admin')->firstOrFail());

        Livewire::test(DuplicateProfilesPage::class)
            ->set('search', $last)
            ->assertSee('Listed ' . $last)
            ->assertSee('Same name')
            ->assertSee('1 group')
            // A name-only pair is Possible, so it leaves under Strong.
            ->set('strength', DuplicateTeacherFinder::STRONG)
            ->assertDontSee('Listed ' . $last)
            ->set('strength', '')
            ->set('reason', 'personal_phone')
            ->assertDontSee('Listed ' . $last);
    }

    public function test_profile_and_employment_status_are_shown_and_filter_the_groups(): void
    {
        [$a, $b] = $this->twoTeachers();
        $last = 'Statustest' . $a->id;
        $onLeave = EmploymentStatus::where('slug', 'on-leave')->first();
        $archived = EmploymentStatus::where('slug', 'archived')->first();
        $active = EmploymentStatus::where('slug', 'active')->first();

        if (! $onLeave || ! $archived || ! $active) {
            $this->markTestSkipped('Needs the standard employment statuses.');
        }

        // One person twice: an archived old profile and a current one.
        $a->forceFill(['first_name' => 'Status', 'middle_name' => null, 'last_name' => $last,
            'is_active' => false, 'is_archived' => true, 'employment_status_id' => $archived->id])->saveQuietly();
        $b->forceFill(['first_name' => 'Status', 'middle_name' => null, 'last_name' => $last,
            'is_active' => true, 'is_archived' => false, 'employment_status_id' => $active->id])->saveQuietly();

        $member = collect($this->groupsFor($a))->first();
        $this->assertSame(DuplicateTeacherFinder::STATUS_ARCHIVED, $member['status']);
        $this->assertSame('Archived', $member['employment_status']);

        $this->actingAs(User::role('super_admin')->firstOrFail());

        Livewire::test(DuplicateProfilesPage::class)
            ->set('search', $last)
            ->assertSee('Profile status')
            ->assertSee('1 group')
            ->set('profileStatus', 'mixed')->assertSee('1 group')
            ->set('profileStatus', DuplicateTeacherFinder::STATUS_ARCHIVED)->assertSee('1 group')
            ->set('profileStatus', DuplicateTeacherFinder::STATUS_INACTIVE)->assertSee('0 groups')
            ->set('profileStatus', '')
            ->set('employmentStatus', (string) $archived->id)->assertSee('1 group')
            ->set('employmentStatus', (string) $onLeave->id)->assertSee('0 groups');
    }

    public function test_show_more_reveals_the_next_groups(): void
    {
        $this->actingAs(User::role('super_admin')->firstOrFail());

        $page = Livewire::test(DuplicateProfilesPage::class);
        $total = count($page->instance()->filteredGroups());

        if ($total <= 25) {
            $this->markTestSkipped('Needs more than one page of groups.');
        }

        $page->assertSee('Show more')->call('showMore')->assertSet('limit', 50);
    }
}
