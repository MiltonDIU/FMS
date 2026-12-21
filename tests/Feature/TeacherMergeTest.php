<?php

namespace Tests\Feature;

use App\Filament\Pages\DuplicateProfilesPage;
use App\Filament\Pages\ErpEmailComparisonPage;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ErpEmailComparison;
use App\Services\TeacherMerger;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Two profiles of one person become one. Two existing teachers are made to
 * look alike inside the test's transaction, so nothing real is touched.
 */
class TeacherMergeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array']);
        Cache::forget(ErpEmailComparison::CACHE_KEY);
    }

    /**
     * Two teachers with accounts and employee IDs, and no publication on both.
     *
     * @return array{0: Teacher, 1: Teacher}
     */
    protected function twoTeachers(): array
    {
        $teachers = Teacher::query()
            ->whereNotNull('employee_id')->where('employee_id', '!=', '')
            ->whereHas('user')
            ->limit(2)->get();

        if ($teachers->count() < 2) {
            $this->markTestSkipped('Needs two teachers with accounts.');
        }

        return [$teachers[0], $teachers[1]];
    }

    protected function addInterest(Teacher $teacher, string $interest): int
    {
        return DB::table('research_interests')->insertGetId([
            'teacher_id' => $teacher->id, 'interest' => $interest, 'sort_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_records_move_copies_stay_behind_and_the_old_profile_is_retired(): void
    {
        [$keep, $remove] = $this->twoTeachers();
        $tag = 'mergetest' . $keep->id;

        $same = $this->addInterest($remove, "Shared {$tag}");
        $this->addInterest($keep, "  shared   {$tag} "); // the same entry, written differently
        $own = $this->addInterest($remove, "Only on the old one {$tag}");

        $keep->forceFill(['bio' => null])->saveQuietly();
        $remove->forceFill(['bio' => "Bio {$tag}"])->saveQuietly();

        // Existing interests on both, so the count below is only ours.
        $before = DB::table('research_interests')->where('teacher_id', $remove->id)->whereNull('deleted_at')->count();

        $preview = app(TeacherMerger::class)->preview($remove->fresh(), $keep->fresh());
        $this->assertGreaterThanOrEqual(1, $preview['identical records left behind']);
        $this->assertGreaterThanOrEqual(1, $preview['research_interests']);
        $this->assertLessThan($before, $preview['research_interests'], 'the identical one is not counted as moving');

        $oldUser = $remove->user;
        $moved = app(TeacherMerger::class)->merge($remove->fresh(), $keep->fresh());

        $this->assertGreaterThanOrEqual(1, $moved['identical records left behind']);
        $this->assertSame($keep->id, DB::table('research_interests')->where('id', $own)->value('teacher_id'), 'moved');
        $this->assertSame($remove->id, DB::table('research_interests')->where('id', $same)->value('teacher_id'), 'the copy stays behind');
        $this->assertSame("Bio {$tag}", $keep->fresh()->bio, 'a blank field is filled');

        $gone = Teacher::withTrashed()->find($remove->id);
        $this->assertTrue($gone->trashed());
        $this->assertTrue((bool) $gone->is_archived);
        $this->assertSame($keep->id, (int) $gone->merged_into_teacher_id);
        $this->assertNotNull($gone->merged_at);
        $this->assertFalse((bool) $oldUser->fresh()->is_active, 'the old login is switched off');
        $this->assertNotNull(Teacher::find($keep->id), 'the kept profile is untouched');
    }

    public function test_publication_credits_move_and_a_shared_paper_becomes_one_row(): void
    {
        [$keep, $remove] = $this->twoTeachers();
        $paper = DB::table('publication_authors')->value('publication_id');

        if ($paper === null) {
            $this->markTestSkipped('Needs a publication.');
        }

        DB::table('publication_authors')->where('publication_id', $paper)
            ->where('authorable_type', Teacher::class)->whereIn('authorable_id', [$keep->id, $remove->id])->delete();

        foreach ([[$keep, 'co_author', 100], [$remove, 'first', 50]] as [$teacher, $role, $amount]) {
            DB::table('publication_authors')->insert([
                'publication_id' => $paper, 'authorable_type' => Teacher::class, 'authorable_id' => $teacher->id,
                'author_role' => $role, 'incentive_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        app(TeacherMerger::class)->merge($remove->fresh(), $keep->fresh());

        $rows = DB::table('publication_authors')->where('publication_id', $paper)
            ->where('authorable_type', Teacher::class)->whereIn('authorable_id', [$keep->id, $remove->id])->get();

        $this->assertCount(1, $rows);
        $this->assertSame($keep->id, (int) $rows[0]->authorable_id);
        $this->assertEquals(150, (float) $rows[0]->incentive_amount, 'amounts are added, not lost');
        $this->assertSame('first', $rows[0]->author_role, 'the stronger role is kept');
    }

    public function test_the_kept_account_can_take_the_other_login_email(): void
    {
        [$keep, $remove] = $this->twoTeachers();
        $theirs = $remove->user->email;

        app(TeacherMerger::class)->merge($remove->fresh(), $keep->fresh(), $theirs);

        $this->assertSame($theirs, $keep->user->fresh()->email);
        $this->assertSame(TeacherMerger::retiredEmail($theirs, (int) $remove->user_id),
            User::find($remove->user_id)->email, 'the old account lets the address go');
    }

    public function test_an_address_of_neither_profile_is_refused(): void
    {
        [$keep, $remove] = $this->twoTeachers();

        try {
            app(TeacherMerger::class)->merge($remove, $keep, 'someone-else@example.com');
            $this->fail('an address of neither profile should be refused');
        } catch (RuntimeException) {
        }

        $this->assertNotNull(Teacher::find($remove->id), 'nothing happened');
        $this->assertSame([], app(TeacherMerger::class)->merge($keep, $keep), 'a profile into itself does nothing');
    }

    public function test_erp_page_offers_merge_only_where_another_profile_has_the_email(): void
    {
        [$a, $b] = $this->twoTeachers();
        foreach ([$a, $b] as $t) {
            $t->user->forceFill(['email_verified_at' => null, 'password_set_at' => null])->saveQuietly();
        }

        $erpEmail = $b->user->email;
        Cache::forever(ErpEmailComparison::CACHE_KEY, [
            'fetched_at' => now()->toIso8601String(),
            'employees' => [
                $a->employee_id => ['email' => $erpEmail, 'name' => 'x', 'job_type' => 'Regular', 'employment_status' => 'Active'],
                $b->employee_id => ['email' => 'free-address-' . $b->id . '@example.com', 'name' => 'x', 'job_type' => 'Regular', 'employment_status' => 'Active'],
            ],
        ]);

        $this->actingAs(User::role('super_admin')->firstOrFail());

        Livewire::test(ErpEmailComparisonPage::class)
            ->assertTableActionVisible('merge', (string) $a->id)
            ->assertTableActionHidden('merge', (string) $b->id) // different, but nobody else has it
            ->callTableAction('merge', (string) $a->id, data: ['keep' => $a->id, 'remove' => $b->id, 'login_email' => $erpEmail])
            ->assertHasNoTableActionErrors();

        $this->assertTrue(Teacher::withTrashed()->find($b->id)->trashed());
        $this->assertSame($erpEmail, $a->user->fresh()->email, 'the kept profile signs in with the ERP email');
    }

    public function test_duplicate_page_merges_a_group(): void
    {
        [$a, $b] = $this->twoTeachers();
        $last = 'Mergepage' . $a->id;
        foreach ([$a, $b] as $t) {
            $t->forceFill(['first_name' => 'Twice', 'middle_name' => null, 'last_name' => $last])->saveQuietly();
        }

        $this->actingAs(User::role('super_admin')->firstOrFail());

        $key = collect(Livewire::test(DuplicateProfilesPage::class)->set('search', $last)->instance()->filteredGroups())->first()['key'];

        Livewire::test(DuplicateProfilesPage::class)
            ->set('search', $last)
            ->assertSee('Merge')
            ->callAction(TestAction::make('merge')->arguments(['group' => $key]), ['keep' => $a->id, 'remove' => $b->id])
            ->assertHasNoActionErrors()
            ->assertSee('0 groups');

        $this->assertTrue(Teacher::withTrashed()->find($b->id)->trashed());
    }
}
