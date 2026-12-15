<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Course;
use App\Notifications\CourseActivityNotification;
use App\Support\CourseNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Course announcements (FR-25). Lecturers of the course and admins post them; students get a
 * notification and see them on the course home and the dashboard.
 */
class AnnouncementController extends Controller
{
    public function index(Request $request, Course $course): View
    {
        $this->authorize('view', $course);

        return view('announcements.index', [
            'course' => $course,
            'announcements' => $course->announcements()->with('author:id,name')->paginate(25),
            'canManage' => $request->user()->can('manage', $course),
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('manage', $course);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
        ]);

        $announcement = $course->announcements()->create([
            'user_id' => $request->user()->id,
            'title' => trim($data['title']),
            'body' => trim($data['body']),
        ]);

        activity('announcement.created', $announcement, 'Posted announcement '.$announcement->title.' in '.$course->code);

        CourseNotifier::toStudents($course, CourseActivityNotification::newAnnouncement(
            $announcement, route('courses.announcements.index', $course)
        ));

        return redirect()->route('courses.announcements.index', $course)->with('status', __('Announcement posted.'));
    }

    public function destroy(Course $course, Announcement $announcement): RedirectResponse
    {
        $this->authorize('manage', $course);

        $announcement->delete();
        activity('announcement.deleted', null, 'Deleted announcement '.$announcement->title.' in '.$course->code);

        return back()->with('status', __('Announcement deleted.'));
    }
}
