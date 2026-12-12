<?php

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\RealTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

if (! function_exists('activity')) {
    /**
     * Write an activity log entry (FR-30).
     *
     *   activity('submission.created', $submission, 'Submitted Tugas 1');
     */
    function activity(string $action, ?Model $subject = null, ?string $description = null, ?int $userId = null): ?ActivityLog
    {
        try {
            $request = request();

            return ActivityLog::create([
                'user_id' => $userId ?? auth()->id(),
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'description' => $description !== null ? mb_substr($description, 0, 255) : null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request?->userAgent() !== null ? mb_substr($request->userAgent(), 0, 255) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}

if (! function_exists('setting')) {
    /**
     * Read a site setting (FR-31): setting('site_name').
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return Setting::get($key, $default);
    }
}

if (! function_exists('realtime')) {
    /**
     * Broadcast an event over Reverb without breaking the request if Reverb is down.
     * The data is already saved, so users still see it after a refresh.
     */
    function realtime(object $event, bool $toOthers = false): bool
    {
        return RealTime::send($event, $toOthers);
    }
}

if (! function_exists('local_time')) {
    /**
     * Format a UTC timestamp in the display timezone (NFR-11).
     */
    function local_time(?CarbonInterface $time, string $format = 'j M Y, H:i'): string
    {
        return $time ? $time->copy()->timezone(config('moodie.display_timezone'))->translatedFormat($format) : '–';
    }
}
