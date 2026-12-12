<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;

/**
 * Course access rules (FR-03). Use in controllers: $this->authorize('view', $course)
 * or in Blade: @can('manage', $course).
 */
class CoursePolicy
{
    /** Enrolled lecturers and students, and admins. */
    public function view(User $user, Course $course): bool
    {
        return $course->canBeAccessedBy($user);
    }

    /** Lecturers of this course and admins: edit content, grade, moderate chat and whiteboard. */
    public function manage(User $user, Course $course): bool
    {
        return $course->canBeManagedBy($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_LECTURER);
    }

    public function update(User $user, Course $course): bool
    {
        return $this->manage($user, $course);
    }

    public function delete(User $user, Course $course): bool
    {
        return $this->manage($user, $course);
    }
}
