<?php

namespace App\Policies;

use App\Models\Assignment;
use App\Models\Enrollment;
use App\Models\User;

/**
 * Who may hand in work (FR-15). Managing assignments uses CoursePolicy@manage.
 * In Blade: @can('submit', $assignment)
 */
class AssignmentPolicy
{
    /** Students enrolled in the assignment's course. Lecturers and admins grade, they do not submit. */
    public function submit(User $user, Assignment $assignment): bool
    {
        return Enrollment::query()
            ->where('course_id', $assignment->section->course_id)
            ->where('user_id', $user->id)
            ->where('role_in_course', Enrollment::ROLE_STUDENT)
            ->exists();
    }
}
