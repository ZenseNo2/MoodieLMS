<?php

namespace App\Policies;

use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\User;

/**
 * Who may take a quiz (FR-20). Managing quizzes uses CoursePolicy@manage.
 * In Blade: @can('attempt', $quiz)
 */
class QuizPolicy
{
    /** Students enrolled in the quiz's course. Lecturers and admins do not take quizzes. */
    public function attempt(User $user, Quiz $quiz): bool
    {
        return Enrollment::query()
            ->where('course_id', $quiz->section->course_id)
            ->where('user_id', $user->id)
            ->where('role_in_course', Enrollment::ROLE_STUDENT)
            ->exists();
    }
}
