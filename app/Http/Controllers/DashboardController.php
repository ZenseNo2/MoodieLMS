<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\ChatMessage;
use App\Models\ChatRead;
use App\Models\Course;
use App\Models\User;
use App\Services\DeadlineService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * FR-28: enrolled courses, deadlines in the next 7 days (list and calendar) and recent announcements.
 * Admins also get site numbers and the latest activity.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DeadlineService $deadlines): View
    {
        $user = $request->user();

        $courses = $user->courses()
            ->whereNull('courses.archived_at')
            ->withCount(['students'])
            ->with(['lecturers:id,name'])
            ->orderBy('courses.name')
            ->get();

        $courseIds = $courses->pluck('id');

        return view('dashboard', [
            'user' => $user,
            'courses' => $courses,
            'unreadChat' => $this->unreadChatCounts($user, $courseIds),
            'deadlines' => $deadlines->forUser($user, now(), now()->addDays(7)),
            'calendar' => CalendarController::month($request, $deadlines),
            'announcements' => Announcement::whereIn('course_id', $courseIds)
                ->with(['course:id,code,name', 'author:id,name'])
                ->latest()
                ->limit(5)
                ->get(),
            'stats' => $user->isAdmin() ? $this->adminStats() : null,
            'recentActivity' => $user->isAdmin()
                ? ActivityLog::with('user:id,name')->latest('created_at')->limit(8)->get()
                : collect(),
        ]);
    }

    /** @return array<int, int> course_id => unread count (FR-38) */
    protected function unreadChatCounts(User $user, Collection $courseIds): array
    {
        if ($courseIds->isEmpty()) {
            return [];
        }

        $lastRead = ChatRead::where('user_id', $user->id)->whereIn('course_id', $courseIds)
            ->pluck('last_read_message_id', 'course_id');

        $counts = [];
        foreach ($courseIds as $id) {
            $counts[$id] = ChatMessage::where('course_id', $id)
                ->where('id', '>', $lastRead[$id] ?? 0)
                ->where('user_id', '!=', $user->id)
                ->count();
        }

        return $counts;
    }

    protected function adminStats(): array
    {
        return [
            'students' => User::role(User::ROLE_STUDENT)->count(),
            'lecturers' => User::role(User::ROLE_LECTURER)->count(),
            'courses' => Course::count(),
            'inactive' => User::where('is_active', false)->count(),
        ];
    }
}
