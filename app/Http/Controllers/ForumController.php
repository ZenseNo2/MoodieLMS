<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\ForumPost;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Course discussion forum (FR-26): threads and replies. Members post; the author,
 * the course lecturers and admins may delete a post.
 */
class ForumController extends Controller
{
    public function index(Request $request, Course $course): View
    {
        $this->authorize('view', $course);

        return view('forum.index', [
            'course' => $course,
            'threads' => $course->forumPosts()->threads()
                ->with('author:id,name')->withCount('replies')
                ->latest()->paginate(25),
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('view', $course);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
        ]);

        $thread = $course->forumPosts()->create([
            'user_id' => $request->user()->id,
            'title' => trim($data['title']),
            'body' => trim($data['body']),
        ]);

        return redirect()->route('courses.forum.show', [$course, $thread])->with('status', __('Thread posted.'));
    }

    public function show(Request $request, Course $course, ForumPost $forumPost): View
    {
        $this->authorize('view', $course);
        abort_if($forumPost->parent_id, 404);

        return view('forum.show', [
            'course' => $course,
            'thread' => $forumPost->load('author:id,name'),
            'replies' => $forumPost->replies()->with('author:id,name')->paginate(25),
            'canManage' => $request->user()->can('manage', $course),
        ]);
    }

    public function reply(Request $request, Course $course, ForumPost $forumPost): RedirectResponse
    {
        $this->authorize('view', $course);
        abort_if($forumPost->parent_id, 404);

        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);

        $course->forumPosts()->create([
            'user_id' => $request->user()->id,
            'parent_id' => $forumPost->id,
            'body' => trim($data['body']),
        ]);

        $lastPage = (int) ceil($forumPost->replies()->count() / 25);

        return redirect()->to(route('courses.forum.show', [$course, $forumPost, 'page' => max(1, $lastPage)]).'#replies')
            ->with('status', __('Reply posted.'));
    }

    public function destroy(Request $request, Course $course, ForumPost $forumPost): RedirectResponse
    {
        $this->authorize('view', $course);
        abort_unless($forumPost->user_id === $request->user()->id || $request->user()->can('manage', $course), 403);

        $forumPost->delete();                                                  // replies go with the thread (cascade)

        if ($forumPost->user_id !== $request->user()->id) {
            activity('forum.post_removed', null, 'Removed a forum post in '.$course->code);
        }

        return $forumPost->parent_id
            ? redirect()->route('courses.forum.show', [$course, $forumPost->parent_id])->with('status', __('Reply deleted.'))
            : redirect()->route('courses.forum.index', $course)->with('status', __('Thread deleted.'));
    }
}
