<?php

use App\Models\Course;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Private channels (NFR-16). Only course members (and admins) can join a course's channels.
*/

// Personal channel, e.g. for live notification badges.
Broadcast::channel('App.Models.User.{id}', function (User $user, $id) {
    return (string) $user->id === (string) $id;
});

// Class chat (FR-36 to FR-38). Event: ".chat.message"
Broadcast::channel('course.{course}.chat', function (User $user, Course $course) {
    return $course->canBeAccessedBy($user);
});

// Class whiteboard (FR-33 to FR-35, Member B). Presence channel, so the board can show who is online
// and members can send live strokes with Echo whisper().
Broadcast::channel('course.{course}.board', function (User $user, Course $course) {
    if (! $course->canBeAccessedBy($user)) {
        return false;
    }

    return [
        'id' => $user->id,
        'name' => $user->name,
        'initials' => $user->initials(),
        'can_manage' => $course->canBeManagedBy($user),
    ];
});
