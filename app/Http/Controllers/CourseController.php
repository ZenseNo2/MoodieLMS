<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Whiteboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Courses (FR-07, FR-09): list, create, edit, hide and archive, and the course home with
 * whiteboard (FR-33), sections and materials (FR-08, FR-12), announcements (FR-25).
 */
class CourseController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $query = $user->isAdmin()
            ? Course::query()
            : $user->courses()->where(fn ($q) => $q->where('courses.is_visible', true)
                ->orWhere('enrollments.role_in_course', Enrollment::ROLE_LECTURER));

        $courses = $query->with('lecturers:id,name')->withCount('students')
            ->orderByRaw('courses.archived_at is not null')->orderBy('courses.name')
            ->paginate(24);

        return view('courses.index', [
            'courses' => $courses,
            'canCreate' => $user->can('create', Course::class),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Course::class);

        return view('courses.create', ['course' => new Course([
            'semester' => setting('current_semester'),
            'is_visible' => true,
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Course::class);

        $data = $this->validated($request);
        $user = $request->user();

        $course = DB::transaction(function () use ($data, $user) {
            $course = Course::create($data + ['created_by' => $user->id]);
            $course->members()->attach($user->id, ['role_in_course' => Enrollment::ROLE_LECTURER, 'enrolled_at' => now()]);
            Whiteboard::create(['course_id' => $course->id]);

            return $course;
        });

        $this->saveCover($request, $course);
        activity('course.created', $course, 'Created course '.$course->code);

        return redirect()->route('courses.show', $course)->with('status', __('Course created.'));
    }

    public function show(Request $request, Course $course): View
    {
        $this->authorize('view', $course);
        $canManage = $request->user()->can('manage', $course);

        // Hidden courses stay reachable for their lecturers and admins only (FR-09).
        abort_unless($course->is_visible || $canManage, 403);

        $course->load([
            'lecturers:id,name', 'sections', 'sections.materials',
            // Member C: assignments under each section, with "submitted" for the signed-in student
            'sections.assignments' => fn ($q) => $q->orderBy('id')
                ->withExists(['submissions as submitted' => fn ($s) => $s->where('user_id', $request->user()->id)]),
            'sections.quizzes' => fn ($q) => $q->orderBy('id')
                ->withExists(['attempts as submitted' => fn ($a) => $a->where('user_id', $request->user()->id)->whereNotNull('finished_at')]),
            'announcements' => fn ($q) => $q->limit(3)->with('author:id,name'),
        ]);

        return view('courses.show', [
            'course' => $course,
            'board' => $course->whiteboard()->firstOrCreate([]),
            'unreadChat' => $course->unreadChatCountFor($request->user()),
            'canManage' => $canManage,
        ]);
    }

    public function edit(Course $course): View
    {
        $this->authorize('update', $course);

        return view('courses.edit', ['course' => $course]);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('update', $course);

        $data = $this->validated($request, $course);
        $archive = $request->boolean('archived');
        $data['archived_at'] = $archive ? ($course->archived_at ?? now()) : null;

        $course->update($data);
        $this->saveCover($request, $course);

        if ($request->boolean('remove_cover') && $course->cover_path && ! $request->hasFile('cover')) {
            Storage::disk('public')->delete($course->cover_path);
            $course->update(['cover_path' => null]);
        }

        activity('course.updated', $course, 'Updated course '.$course->code);

        return redirect()->route('courses.show', $course)->with('status', __('Course saved.'));
    }

    // ------------------------------------------------------------------------

    protected function validated(Request $request, ?Course $course = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('courses', 'code')->ignore($course?->id)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'semester' => ['required', 'string', 'max:30'],
            'enrollment_key' => ['nullable', 'string', 'max:50'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_visible' => ['nullable', 'boolean'],
        ]);

        return [
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'description' => isset($data['description']) ? trim($data['description']) : null,
            'semester' => trim($data['semester']),
            'enrollment_key' => isset($data['enrollment_key']) ? trim($data['enrollment_key']) : null,
            'is_visible' => $request->boolean('is_visible'),
        ];
    }

    /** Cover images are public (shown on course cards), like profile photos. */
    protected function saveCover(Request $request, Course $course): void
    {
        if (! $request->hasFile('cover')) {
            return;
        }

        if ($course->cover_path) {
            Storage::disk('public')->delete($course->cover_path);
        }

        $course->update(['cover_path' => $request->file('cover')->store('covers', 'public')]);
    }
}
