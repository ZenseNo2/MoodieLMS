<?php

namespace App\Events;

use App\Models\ChatMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * One event for every chat change (FR-36 to FR-38). The browser listens for ".chat.message"
 * on private channel "course.{id}.chat" and switches on `action`.
 */
class ChatMessageBroadcast implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public const CREATED = 'created';
    public const UPDATED = 'updated';
    public const DELETED = 'deleted';
    public const PINNED = 'pinned';

    public function __construct(public ChatMessage $message, public string $action) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('course.'.$this->message->course_id.'.chat')];
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }

    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'message' => $this->message->toChatArray(),
        ];
    }
}
