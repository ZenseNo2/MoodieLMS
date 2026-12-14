<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Enrollment (FR-10, FR-11): students join with the course key; lecturers add or remove
 * members and see the participant list.
 */
class EnrollmentController extends Controller
{
    /** POST /courses/join with the course code and its enrollment key. */
    public function join(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'key' => ['required', 'string', 'max:50'],
        ]);

        $user = $request->user();
        $course = Course::where('code', strtoupper(trim($data['code'])))->first();

        // One message for a wrong code or key, so the form does not reveal which courses exist.
        $wrong = ValidationException::withMessages(['key' => __('The course code or enrollment key is wrong.')]);

        if (! $course || ! $course->enrollment_key || ! hash_equals($course->enrollment_key, trim($data['key']))) {
            throw $wrong;
        }

        if ($course->hasMember($user)) {
            return redirect()->route('courses.show', $course)->with('status', __('You are already in this course.'));
        }

        if (! $course->is_visible || $course->archived_at) {
            throw ValidationException::withMessages(['key' => __('This course is not open for enrollment.')]);
        }

        $course->members()->attach($user->id, ['role_in_course' => Enrollment::ROLE_STUDENT, 'enrolled_at' => now()]);
        activity('enrollment.joined', $course, 'Joined '.$course->code.' with the enrollment key');

        return redirect()->route('courses.show', $course)->with('status', __('Welcome to :course!', ['course' => $course->name]));
    }

    public function index(Request $request, Course $course): View
    {
        $this->authorize('view', $course);

        $members = $course->members()
            ->orderByRaw("case when enrollments.role_in_course = 'lecturer' then 0 else 1 end")
            ->orderBy('users.name')
            ->paginate(25);

        return view('courses.participants', [
            'course' => $course,
            'members' => $members,
            'canManage' => $request->user()->can('manage', $course),
        ]);
    }

    /** Add a user by NRP/NIP. */
    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('manage', $course);

        $data = $request->validate([
            'nrp_nip' => ['required', 'string', 'max:30'],
            'role_in_course' => ['required', Rule::in([Enrollment::ROLE_STUDENT, Enrollment::ROLE_LECTURER])],
        ]);

        $user = User::where('nrp_nip', trim($data['nrp_nip']))->first();

        if (! $user || ! $user->is_active) {
            throw ValidationException::withMessages(['nrp_nip' => __('No active user has this NRP/NIP.')]);
        }

        if ($course->hasMember($user)) {
            throw ValidationException::withMessages(['nrp_nip' => __(':name is already in this course.', ['name' => $user->name])]);
        }

        $course->members()->attach($user->id, ['role_in_course' => $data['role_in_course'], 'enrolled_at' => now()]);
        activity('enrollment.added', $course, 'Added '.$user->nrp_nip.' to '.$course->code);

        return back()->with('status', __(':name added.', ['name' => $user->name]));
    }

    public function destroy(Request $request, Course $course, User $user): RedirectResponse
    {
        $this->authorize('manage', $course);

        $enrollment = $course->enrollments()->where('user_id', $user->id)->firstOrFail();

        // Lecturers remove students; only admins remove lecturers, so a course never loses its staff by accident.
        abort_if($enrollment->role_in_course === Enrollment::ROLE_LECTURER && ! $request->user()->isAdmin(), 403);

        $enrollment->delete();
        activity('enrollment.removed', $course, 'Removed '.$user->nrp_nip.' from '.$course->code);

        return back()->with('status', __(':name removed from the course.', ['name' => $user->name]));
    }
}
