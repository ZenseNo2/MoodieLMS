<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

class RealTime
{
    /**
     * Fire a broadcast event (use ShouldBroadcastNow events) and swallow connection errors.
     * Returns false when the broadcast failed, e.g. because `php artisan reverb:start` is not running.
     */
    public static function send(object $event, bool $toOthers = false): bool
    {
        try {
            if ($toOthers && method_exists($event, 'dontBroadcastToCurrentUser')) {
                $event->dontBroadcastToCurrentUser();
            }

            event($event);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Real-time broadcast failed: '.$e->getMessage(), ['event' => $event::class]);

            return false;
        }
    }
}
