<?php

namespace App\Observers;

use App\Models\Setting;
use App\Models\Teacher;
use App\Models\User;
use App\Services\TeacherVersionService;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Mail\TeacherWelcomeMail;

class TeacherObserver
{
    /*
     * There was a saving() hook here that kept a full_name column in step with
     * the name parts. Both are gone.
     *
     * The column could never be read: Teacher defines getFullNameAttribute(),
     * and an accessor shadows a column of the same name, so every caller got
     * the parts rejoined and the written value was never seen by anything. It
     * was two sources for one fact with one of them invisible, which is the
     * bug the name work set out to fix — keeping it would have been keeping the
     * disease and treating the symptoms.
     *
     * $teacher->full_name still works everywhere it is used. It is the accessor
     * now, and only the accessor.
     */

    /**
     * Handle the Teacher "creating" event.
     * Auto-create User account from Teacher data.
     */
    public function creating(Teacher $teacher): void
    {
        // Auto-disable login_allowed if status forbids login
        if ($teacher->employment_status_id) {
            $status = $teacher->employmentStatus ?? \App\Models\EmploymentStatus::find($teacher->employment_status_id);
            if ($status && !$status->allow_login) {
                $teacher->login_allowed = false;
            }
        }

        // Only create user if user_id is not set
        if (empty($teacher->user_id)) {
            // Get email from session (set by CreateTeacher page)
            $email = session('teacher_creation_email');

            // Build name from teacher fields, with safe fallback for incomplete imports.
            $fullName = $this->resolveTeacherDisplayName($teacher, $email);
            
            // For seeder, fallback to secondary_email or generate
            if (empty($email) && app()->runningInConsole()) {
                $email = $teacher->secondary_email 
                    ?? strtolower(Str::slug($fullName, '.')) . '@diu.edu.bd';
            }

            $fullName = $this->resolveTeacherDisplayName($teacher, $email);
            
            if (empty($email)) {
                throw new \Exception('Email address is required for creating teacher account.');
            }
            
            // Check if user with this email exists
            $existingUser = User::where('email', $email)->first();
            
            if ($existingUser) {
                // Link to existing user
                $teacher->user_id = $existingUser->id;
            } else {
                // Get default password from settings
                $defaultPassword = Setting::get('teacher_default_password', 'pass@123456');
                
                // Create new user
                $user = User::create([
                    'name' => $fullName,
                    'email' => $email,
                    'password' => Hash::make($defaultPassword),
                    'is_active' => true,
                ]);
                
                // Assign teacher role
                $user->assignRole('teacher');
                
                $teacher->user_id = $user->id;
                
                // Send welcome email if enabled (skip during seeding/console)
                $shouldSendEmail = Setting::get('teacher_send_welcome_email', false);
                $isManualEntry = !app()->runningInConsole();
                
                if ($shouldSendEmail && $isManualEntry) {
                    try {
                        Mail::to($email)->queue(new TeacherWelcomeMail($user, $defaultPassword));
                    } catch (\Exception $e) {
                        // Log error but don't fail teacher creation
                        \Log::error('Failed to send teacher welcome email: ' . $e->getMessage());
                    }
                }
            }
        }
    }

    /**
     * Handle the Teacher "created" event.
     * Auto-populate department_teacher pivot table.
     */
    public function created(Teacher $teacher): void
    {
        // The first period of service.
        \App\Support\TeacherServicePeriods::sync($teacher);

        // Auto-create department_teacher record if department_id is set
        if ($teacher->department_id) {
            $teacher->departments()->attach($teacher->department_id, [
                'job_type_id' => $teacher->job_type_id ?? null,
                'sort_order' => 0,
                'assigned_by' => auth()->id(),
            ]);
        }
    }

    /**
     * Handle the Teacher "updating" event.
     * Process approval settings and create versions if needed.
     */
    public function updating(Teacher $teacher): void
    {
        // Auto-disable login_allowed if status forbids login
        if ($teacher->employment_status_id) {
            $status = $teacher->employmentStatus ?? \App\Models\EmploymentStatus::find($teacher->employment_status_id);
            if ($status && !$status->allow_login) {
                $teacher->login_allowed = false;
            }
        }

        // Before the early returns below, because the profile pages save
        // through TeacherVersionService, which sets $ignoreObserver on every
        // write. With this after them, changing someone's employment status on
        // their profile never reached is_active or is_archived: a teacher set
        // to Retired stayed active and public.
        $this->cascadeStatus($teacher);

        // Check if update is being handled by Service to prevent recursion
        if (TeacherVersionService::$ignoreObserver) {
            return;
        }

        // Check if versioning is enabled
        if (!config('app.teacher_versioning_enabled', true)) {
            // If versioning disabled, but third-party updated, notify teacher
            $this->notifyTeacherIfThirdPartyUpdate($teacher);
            return;
        }

        // Skip versioning for console/seeder operations
        if (app()->runningInConsole()) {
            return;
        }

        // Get dirty fields (excluding relationship updates)
        $dirtyFields = array_keys($teacher->getDirty());

        if (empty($dirtyFields)) {
            return;
        }

        // Use service to process the update
        // We pass the updater ID to handle third-party logic inside service if needed
        app(TeacherVersionService::class)->processUpdate($teacher, $dirtyFields);

        // Also check third party update here for auto-update parts
        $this->notifyTeacherIfThirdPartyUpdate($teacher);
    }

    /**
     * Employment status, is_active and is_archived kept consistent with each
     * other, whichever of them changed.
     */
    private function cascadeStatus(Teacher $teacher): void
    {
        // ** CASCADING STATUS LOGIC **
        // 1. Employment Status affects is_active (based on check_active field)
        if ($teacher->isDirty('employment_status_id') && $teacher->employment_status_id) {
            $status = $teacher->employmentStatus;
            
            if ($status) {
                // Check specifically for 'retired' slug
                if ($status->slug === 'retired') {
                    $teacher->is_archived = true;
                    $teacher->is_active = false;
                    $teacher->is_public = false;
                } else {
                    // Strictly enforce is_active based on check_active
                    $teacher->is_active = $status->check_active;
                    
                    // If status makes teacher active, ensure they are not archived
                    if ($status->check_active) {
                        $teacher->is_archived = false;
                    }
                }
            }
        }

        // 2. If is_active becomes true, ensure is_archived is false
        if ($teacher->isDirty('is_active') && $teacher->is_active === true) {
            $teacher->is_archived = false;
        }

        // 3. If is_archived becomes true, ensure is_active is false AND employment status is Retired
        if ($teacher->isDirty('is_archived') && $teacher->is_archived === true) {
            $teacher->is_active = false;
            $teacher->is_public = false;
            
            // Auto-set to Retired status if available
            $retiredStatus = \App\Models\EmploymentStatus::where('slug', 'retired')->first();
            if ($retiredStatus) {
                $teacher->employment_status_id = $retiredStatus->id;
            }
        }

        // 4. If is_active becomes false, ensure is_public is false
        if ($teacher->isDirty('is_active') && $teacher->is_active === false) {
            $teacher->is_public = false;
        }
    }
    
    private function notifyTeacherIfThirdPartyUpdate(Teacher $teacher): void
    {
        if (auth()->check() && $teacher->user && auth()->id() !== $teacher->user_id) {
            // Prevent duplicate notifications if multiple fields update
            // Ideally should be queued or debounced, but for now direct
            try {
                $teacher->user->notify(new \App\Notifications\TeacherProfileUpdatedByAdmin($teacher, auth()->user()));
            } catch (\Exception $e) {
                // Ignore if notification fails
            }
        }
    }

    /**
     * Handle the Teacher "updated" event.
     * Sync user name when teacher name changes.
     */
    public function updated(Teacher $teacher): void
    {
        // Leaving closes the current period of service; coming back opens a
        // new one. Profile saves and rollbacks both arrive here.
        if ($teacher->isDirty(['joining_date', 'leaving_date', 'employment_status_id'])) {
            \App\Support\TeacherServicePeriods::sync($teacher);
        }

        $this->syncUserActive($teacher);

        if ($teacher->isDirty(['first_name', 'middle_name', 'last_name']) && $teacher->user) {
            $teacher->user->update([
                'name' => $this->resolveTeacherDisplayName($teacher, $teacher->user->email),
            ]);
        }
    }

    /**
     * The account follows the profile: active when the teacher is made active,
     * inactive when they are archived or made inactive.
     *
     * Teachers archived in the old system came over with their account switched
     * off as well. Bringing one back made the profile active but left the
     * account off, so they were missing from every user picker that lists
     * active users only (assigning an administrative role, for one) and
     * canAccessPanel() turned them away before the login mode was consulted.
     *
     * Whether an active teacher may actually sign in is still decided by the
     * Teacher Login Mode setting and their Login Allowed switch.
     */
    private function syncUserActive(Teacher $teacher): void
    {
        if (! $teacher->wasChanged('is_active') || ! $teacher->user) {
            return;
        }

        $active = (bool) $teacher->is_active;

        if ((bool) $teacher->user->is_active !== $active) {
            $teacher->user->forceFill(['is_active' => $active])->save();
        }
    }

    private function resolveTeacherDisplayName(Teacher $teacher, ?string $email = null): string
    {
        $name = collect([$teacher->first_name, $teacher->middle_name, $teacher->last_name])
            ->filter(fn ($part) => filled($part))
            ->implode(' ');

        return $name
            ?: $teacher->user?->name
            ?: $email
            ?: $teacher->secondary_email
            ?: $teacher->employee_id
            ?: 'Teacher';
    }
}
