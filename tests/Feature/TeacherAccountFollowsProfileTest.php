<?php

namespace Tests\Feature;

use App\Models\Teacher;
use Tests\TestCase;

/**
 * A teacher's account is switched on and off with their profile.
 *
 * Teachers archived in the old system came over with the account off too.
 * Making one active again left the account off, so they could not be found
 * when assigning an administrative role and could not sign in whatever the
 * login mode said.
 */
class TeacherAccountFollowsProfileTest extends TestCase
{
    protected function activeTeacher(): Teacher
    {
        $teacher = Teacher::query()
            ->where('is_active', true)
            ->where('is_archived', false)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->first();

        if (! $teacher) {
            $this->markTestSkipped('No active teacher with an active account in this database.');
        }

        return $teacher;
    }

    public function test_archiving_a_teacher_switches_the_account_off(): void
    {
        $teacher = $this->activeTeacher();

        $teacher->update(['is_archived' => true]);

        $this->assertFalse((bool) $teacher->fresh()->is_active);
        $this->assertFalse((bool) $teacher->user->fresh()->is_active);
    }

    public function test_bringing_an_archived_teacher_back_switches_the_account_on(): void
    {
        $teacher = $this->activeTeacher();

        // As the old-system import left them: archived, account off.
        $teacher->update(['is_archived' => true]);
        $teacher->user->forceFill(['is_active' => false])->save();

        $teacher->refresh()->update(['is_active' => true]);

        $this->assertFalse((bool) $teacher->fresh()->is_archived);
        $this->assertTrue((bool) $teacher->user->fresh()->is_active);
    }

    public function test_a_save_that_does_not_touch_is_active_leaves_the_account_alone(): void
    {
        $teacher = $this->activeTeacher();

        // Switched off by hand on the Users screen, on purpose.
        $teacher->user->forceFill(['is_active' => false])->save();

        $teacher->update(['bio' => 'Updated bio for this test.']);

        $this->assertFalse((bool) $teacher->user->fresh()->is_active);
    }
}
