<?php

namespace App\Policies;

use App\Models\ChatMessage;
use App\Models\User;

/**
 * FR-38: members edit or delete their own messages; lecturers and admins pin and delete any message.
 */
class ChatMessagePolicy
{
    public function update(User $user, ChatMessage $message): bool
    {
        return $message->user_id === $user->id && ! $message->trashed() && $message->course->canBeAccessedBy($user);
    }

    public function delete(User $user, ChatMessage $message): bool
    {
        return $message->user_id === $user->id || $message->course->canBeManagedBy($user);
    }

    public function pin(User $user, ChatMessage $message): bool
    {
        return $message->course->canBeManagedBy($user);
    }
}
