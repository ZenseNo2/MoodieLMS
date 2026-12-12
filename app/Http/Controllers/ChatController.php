<?php

namespace App\Http\Controllers;

use App\Events\ChatMessageBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatRead;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Class chat (FR-36 to FR-38): one room per course, live over Reverb.
 */
class ChatController extends Controller
{
    public function index(Request $request, Course $course): View
    {
        $this->authorize('view', $course);
        $user = $request->user();

        $messages = $this->page($course)->reverse()->values();
        $this->markRead($course, $user->id, (int) ($messages->last()['id'] ?? 0));

        $pinned = $course->chatMessages()->where('is_pinned', true)->with('user')->latest()->get()
            ->map->toChatArray();

        return view('chat.index', [
            'course' => $course,
            'messages' => $messages,
            'pinned' => $pinned,
            'canModerate' => $course->canBeManagedBy($user),
            'hasMore' => $messages->count() >= config('moodie.chat.page_size'),
        ]);
    }

    /** Older messages, for "Load earlier messages". GET ?before={id} */
    public function messages(Request $request, Course $course): JsonResponse
    {
        $this->authorize('view', $course);

        $before = (int) $request->query('before', 0);
        $messages = $this->page($course, $before ?: null)->reverse()->values();

        return response()->json([
            'messages' => $messages,
            'has_more' => $messages->count() >= config('moodie.chat.page_size'),
        ]);
    }

    public function store(Request $request, Course $course): JsonResponse
    {
        $this->authorize('view', $course);

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000', 'required_without:file'],
            'file' => ['nullable', 'file', 'mimes:'.config('moodie.chat.allowed_mimes'), 'max:'.config('moodie.chat.max_file_kb')],
        ]);

        $message = new ChatMessage([
            'course_id' => $course->id,
            'user_id' => $request->user()->id,
            'body' => isset($data['body']) ? trim($data['body']) : null,
        ]);

        if ($file = $request->file('file')) {
            $message->fill([
                'file_path' => $file->store('chat/'.$course->id, 'local'),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime' => $file->getMimeType(),
                'file_size' => $file->getSize(),
            ]);
        }

        $message->save();
        $this->markRead($course, $request->user()->id, $message->id);

        realtime(new ChatMessageBroadcast($message, ChatMessageBroadcast::CREATED), toOthers: true);

        return response()->json(['message' => $message->toChatArray()], 201);
    }

    public function update(Request $request, Course $course, ChatMessage $chatMessage): JsonResponse
    {
        $this->authorize('update', $chatMessage);

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $chatMessage->update(['body' => trim($data['body']), 'edited_at' => now()]);
        realtime(new ChatMessageBroadcast($chatMessage, ChatMessageBroadcast::UPDATED), toOthers: true);

        return response()->json(['message' => $chatMessage->toChatArray()]);
    }

    public function destroy(Request $request, Course $course, ChatMessage $chatMessage): JsonResponse
    {
        $this->authorize('delete', $chatMessage);

        if ($chatMessage->user_id !== $request->user()->id) {
            activity('chat.message_removed', $chatMessage, 'Removed a chat message by '.$chatMessage->user->name.' in '.$course->code);
        }

        $chatMessage->update(['is_pinned' => false]);
        $chatMessage->delete();
        realtime(new ChatMessageBroadcast($chatMessage, ChatMessageBroadcast::DELETED), toOthers: true);

        return response()->json(['message' => $chatMessage->toChatArray()]);
    }

    public function pin(Request $request, Course $course, ChatMessage $chatMessage): JsonResponse
    {
        $this->authorize('pin', $chatMessage);

        $chatMessage->update(['is_pinned' => ! $chatMessage->is_pinned]);
        realtime(new ChatMessageBroadcast($chatMessage, ChatMessageBroadcast::PINNED), toOthers: true);

        return response()->json(['message' => $chatMessage->toChatArray()]);
    }

    /** Called by the browser when new messages arrive while the chat is open. */
    public function read(Request $request, Course $course): JsonResponse
    {
        $this->authorize('view', $course);

        $id = (int) $request->input('last_id', 0);
        $max = (int) $course->chatMessages()->withTrashed()->max('id');
        $this->markRead($course, $request->user()->id, min($id ?: $max, $max));

        return response()->json(['ok' => true]);
    }

    /** Files are private (NFR-03) and served only to course members. */
    public function file(Request $request, Course $course, ChatMessage $chatMessage): StreamedResponse
    {
        $this->authorize('view', $course);
        abort_unless($chatMessage->hasFile() && Storage::disk('local')->exists($chatMessage->file_path), 404);

        $disposition = $chatMessage->isImage() ? 'inline' : 'attachment';

        return Storage::disk('local')->response($chatMessage->file_path, $chatMessage->original_name, [
            'Content-Type' => $chatMessage->mime ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ], $disposition);
    }

    // ------------------------------------------------------------------------

    /** Newest page of messages (deleted ones included as placeholders), newest first. */
    protected function page(Course $course, ?int $beforeId = null)
    {
        return $course->chatMessages()
            ->withTrashed()
            ->with('user')
            ->when($beforeId, fn ($q) => $q->where('id', '<', $beforeId))
            ->orderByDesc('id')
            ->limit(config('moodie.chat.page_size'))
            ->get()
            ->map->toChatArray();
    }

    protected function markRead(Course $course, int $userId, int $messageId): void
    {
        $read = ChatRead::firstOrNew(['course_id' => $course->id, 'user_id' => $userId]);

        if ($messageId > (int) $read->last_read_message_id) {
            $read->last_read_message_id = $messageId;
            $read->save();
        } elseif (! $read->exists) {
            $read->last_read_message_id = $messageId;
            $read->save();
        }
    }
}
