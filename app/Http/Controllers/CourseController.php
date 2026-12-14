<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * STARTER by Member A so navigation, notifications and chat have somewhere to link to.
 * Member B owns courses (FR-07 to FR-13) and the whiteboard (FR-33 to FR-35):
 * add create/store/edit/update/enroll here and replace the course home view.
 */
class CourseController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $courses = $user->isAdmin()
            ? Course::with('lecturers:id,name')->withCount('students')->orderBy('name')->paginate(24)
            : $user->courses()->with('lecturers:id,name')->withCount('students')->orderBy('courses.name')->paginate(24);

        return view('courses.index', ['courses' => $courses]);
    }

    public function show(Request $request, Course $course): View
    {
        $this->authorize('view', $course);

        $course->load([
            'lecturers:id,name', 'sections',
            // Member C: assignments under each section, with "submitted" for the signed-in student
            'sections.assignments' => fn ($q) => $q->orderBy('id')
                ->withExists(['submissions as submitted' => fn ($s) => $s->where('user_id', $request->user()->id)]),
            'sections.quizzes' => fn ($q) => $q->orderBy('id')
                ->withExists(['attempts as submitted' => fn ($a) => $a->where('user_id', $request->user()->id)->whereNotNull('finished_at')]),
            'announcements' => fn ($q) => $q->limit(3)->with('author:id,name'),
        ]);

        return view('courses.show', [
            'course' => $course,
            'unreadChat' => $course->unreadChatCountFor($request->user()),
            'canManage' => $request->user()->can('manage', $course),
        ]);
    }
}
