<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\Quiz;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Assignment due dates and quiz closing times for a user's courses (FR-28, FR-29).
 * Used by the dashboard list and the deadline calendar.
 */
class DeadlineService
{
    /**
     * @return Collection<int, object{id:string, type:string, title:string, course:\App\Models\Course, at:CarbonInterface, done:bool}>
     */
    public function forUser(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $courseIds = $user->courses()->whereNull('courses.archived_at')->pluck('courses.id');

        if ($courseIds->isEmpty()) {
            return collect();
        }

        $assignments = Assignment::query()
            ->whereHas('section', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->whereBetween('due_at', [$from, $to])
            ->with('section.course:id,code,name')
            ->when($user->isStudent(), fn ($q) => $q->withExists(['submissions as submitted' => fn ($s) => $s->where('user_id', $user->id)]))
            ->get()
            ->map(fn (Assignment $a) => (object) [
                'id' => 'assignment-'.$a->id,
                'type' => 'assignment',
                'title' => $a->title,
                'course' => $a->section->course,
                'at' => $a->due_at,
                'done' => (bool) ($a->submitted ?? false),
            ]);

        $quizzes = Quiz::query()
            ->whereHas('section', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->whereBetween('close_at', [$from, $to])
            ->with('section.course:id,code,name')
            ->when($user->isStudent(), fn ($q) => $q->withExists(['attempts as submitted' => fn ($s) => $s->where('user_id', $user->id)->whereNotNull('finished_at')]))
            ->get()
            ->map(fn (Quiz $quiz) => (object) [
                'id' => 'quiz-'.$quiz->id,
                'type' => 'quiz',
                'title' => $quiz->title,
                'course' => $quiz->section->course,
                'at' => $quiz->close_at,
                'done' => (bool) ($quiz->submitted ?? false),
            ]);

        return $assignments->concat($quizzes)->sortBy('at')->values();
    }

    /** Shape sent to the calendar in the browser. Dates are in Asia/Jakarta (NFR-11). */
    public function toCalendarEvent(object $item): array
    {
        $local = $item->at->copy()->timezone(config('moodie.display_timezone'));

        return [
            'id' => $item->id,
            'type' => $item->type,
            'title' => $item->title,
            'course_code' => $item->course->code,
            'course_name' => $item->course->name,
            'url' => route('courses.show', $item->course),
            'date' => $local->format('Y-m-d'),
            'time' => $local->format('H:i'),
            'done' => $item->done,
            'overdue' => ! $item->done && $item->at->isPast(),
        ];
    }
}
