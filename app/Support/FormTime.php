<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Convert between <input type="datetime-local"> values and stored UTC times (NFR-11).
 * Lecturers type times in Asia/Jakarta; the database keeps UTC.
 *
 *   'due_at' => FormTime::toUtc($request->input('due_at')),
 *   value="{{ FormTime::forInput($assignment->due_at) }}"
 */
class FormTime
{
    public const INPUT_FORMAT = 'Y-m-d\TH:i';

    public static function toUtc(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, config('moodie.display_timezone'))->utc();
    }

    public static function forInput(?CarbonInterface $time): ?string
    {
        return $time?->copy()->timezone(config('moodie.display_timezone'))->format(self::INPUT_FORMAT);
    }
}
