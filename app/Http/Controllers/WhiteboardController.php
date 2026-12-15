<?php

namespace App\Http\Controllers;

use App\Events\WhiteboardChanged;
use App\Models\Course;
use App\Models\Whiteboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Class whiteboard (FR-33 to FR-35). The browser (resources/js/whiteboard.js) draws with Fabric.js,
 * sends live strokes to other members with Echo whisper(), and saves the whole canvas here
 * two seconds after the last change. GET is also the polling fallback when Reverb is down.
 */
class WhiteboardController extends Controller
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** Fabric object types the board creates. Anything else (images, groups) is refused. */
    public const ALLOWED_TYPES = ['path', 'rect', 'ellipse', 'circle', 'triangle', 'line', 'textbox', 'i-text', 'itext', 'text'];

    public function show(Course $course): JsonResponse
    {
        $this->authorize('view', $course);

        return response()->json($this->payload($this->board($course)));
    }

    public function update(Request $request, Course $course): JsonResponse
    {
        $this->authorize('view', $course);
        $board = $this->board($course);

        if ($board->is_locked && ! $request->user()->can('manage', $course)) {
            return response()->json(['message' => __('The lecturer has locked the whiteboard.')], 423);
        }

        $request->validate([
            'canvas' => ['required', 'array'],
            'canvas.objects' => ['present', 'array', 'max:5000'],
            'canvas.objects.*' => ['array'],
            'canvas.objects.*.type' => ['required', 'string'],
        ]);

        // Read the raw objects: validated() would drop every Fabric property that has no rule of its own.
        $objects = $request->input('canvas.objects');

        foreach ($objects as $object) {
            if (! in_array(strtolower($object['type']), self::ALLOWED_TYPES, true)) {
                throw ValidationException::withMessages(['canvas' => __('The whiteboard contains an unsupported item.')]);
            }
        }

        // Keep only the objects, so a client cannot store background images or other canvas options.
        $json = json_encode([
            'version' => (string) ($request->input('canvas.version') ?? ''),
            'objects' => $objects,
        ], JSON_UNESCAPED_UNICODE);

        if ($json === false || strlen($json) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['canvas' => __('The whiteboard is too large to save. Clear some items first.')]);
        }

        $board->update(['canvas_json' => $json, 'updated_by' => $request->user()->id]);

        return response()->json($this->payload($board, withCanvas: false));
    }

    public function lock(Request $request, Course $course): JsonResponse
    {
        $this->authorize('manage', $course);
        $board = $this->board($course);

        $board->update(['is_locked' => ! $board->is_locked]);
        activity($board->is_locked ? 'whiteboard.locked' : 'whiteboard.unlocked', $board, ($board->is_locked ? 'Locked' : 'Unlocked').' the whiteboard of '.$course->code);
        realtime(new WhiteboardChanged($board, WhiteboardChanged::LOCKED, $request->user()->name), toOthers: true);

        return response()->json($this->payload($board, withCanvas: false));
    }

    public function clear(Request $request, Course $course): JsonResponse
    {
        $this->authorize('manage', $course);
        $board = $this->board($course);

        $board->update(['canvas_json' => null, 'updated_by' => $request->user()->id]);
        activity('whiteboard.cleared', $board, 'Cleared the whiteboard of '.$course->code);
        realtime(new WhiteboardChanged($board, WhiteboardChanged::CLEARED, $request->user()->name), toOthers: true);

        return response()->json($this->payload($board, withCanvas: false));
    }

    // ------------------------------------------------------------------------

    protected function board(Course $course): Whiteboard
    {
        return $course->whiteboard()->firstOrCreate([]);
    }

    protected function payload(Whiteboard $board, bool $withCanvas = true): array
    {
        $payload = [
            'is_locked' => $board->is_locked,
            'version' => $board->updated_at?->getTimestampMs(),
        ];

        if ($withCanvas) {
            $payload['canvas'] = $board->canvas_json ? json_decode($board->canvas_json, true) : null;
        }

        return $payload;
    }
}
