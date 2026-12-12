<?php

namespace App\Http\Controllers;

use App\Services\DeadlineService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Deadline calendar on the dashboard (FR-29): one month of assignment due dates and quiz closing times.
 * GET /calendar/events?month=2026-12
 */
class CalendarController extends Controller
{
    public function events(Request $request, DeadlineService $deadlines): JsonResponse
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return response()->json(static::month($request, $deadlines, $request->query('month')));
    }

    /**
     * Events for a month, padded by a week on both sides so the grid's leading and trailing days get dots too.
     */
    public static function month(Request $request, DeadlineService $deadlines, ?string $month = null): array
    {
        $tz = config('moodie.display_timezone');
        $start = $month
            ? CarbonImmutable::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', $tz)
            : CarbonImmutable::now($tz)->startOfMonth();

        $from = $start->subDays(7)->utc();
        $to = $start->endOfMonth()->addDays(14)->utc();

        return [
            'month' => $start->format('Y-m'),
            'today' => CarbonImmutable::now($tz)->format('Y-m-d'),
            'events' => $deadlines->forUser($request->user(), $from, $to)
                ->map(fn ($item) => $deadlines->toCalendarEvent($item))
                ->values()
                ->all(),
        ];
    }
}
