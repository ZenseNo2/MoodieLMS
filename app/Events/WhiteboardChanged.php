<?php

namespace App\Events;

use App\Models\Whiteboard;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Lecturer actions on the class whiteboard (FR-35): lock/unlock and clear.
 * Browsers listen for ".board.changed" on presence channel "course.{id}.board".
 * Live strokes do not use this event: members send them to each other with Echo whisper().
 */
class WhiteboardChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public const LOCKED = 'locked';
    public const CLEARED = 'cleared';

    public function __construct(public Whiteboard $board, public string $action, public string $byName) {}

    public function broadcastOn(): array
    {
        return [new PresenceChannel('course.'.$this->board->course_id.'.board')];
    }

    public function broadcastAs(): string
    {
        return 'board.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'is_locked' => $this->board->is_locked,
            'by' => $this->byName,
        ];
    }
}
