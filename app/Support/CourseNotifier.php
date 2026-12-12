<?php

namespace App\Support;

use App\Models\Course;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;

/**
 * Send a notification to people in a course (FR-27).
 *
 *   CourseNotifier::toStudents($course, CourseActivityNotification::newMaterial($material));
 */
class CourseNotifier
{
    public static function toStudents(Course $course, Notification $notification, ?User $except = null): int
    {
        $users = $course->students()->where('users.is_active', true)
            ->when($except, fn ($q) => $q->where('users.id', '!=', $except->id))
            ->get();

        return static::send($users, $notification);
    }

    public static function toMembers(Course $course, Notification $notification, ?User $except = null): int
    {
        $users = $course->members()->where('users.is_active', true)
            ->when($except, fn ($q) => $q->where('users.id', '!=', $except->id))
            ->get();

        return static::send($users, $notification);
    }

    public static function toUser(User $user, Notification $notification): int
    {
        return static::send(collect([$user]), $notification);
    }

    protected static function send($users, Notification $notification): int
    {
        if ($users->isEmpty()) {
            return 0;
        }

        try {
            NotificationFacade::send($users, $notification);
        } catch (\Throwable $e) {
            // A mail server problem must not break the lecturer's request.
            report($e);
        }

        return $users->count();
    }
}
