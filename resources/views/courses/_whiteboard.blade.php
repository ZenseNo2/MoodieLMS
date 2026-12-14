{{--
    Class whiteboard, the course "title board" (FR-33 to FR-35). Drawn by resources/js/whiteboard.js with Fabric.js.
    Live: presence channel course.{id}.board (whisper "change"); fallback: GET the board every 5 s.
--}}
<section class="mb-6">
    <div id="whiteboard" class="card overflow-hidden"
         data-course-id="{{ $course->id }}"
         data-user-id="{{ auth()->id() }}"
         data-user-name="{{ auth()->user()->name }}"
         data-can-manage="{{ $canManage ? '1' : '0' }}"
         data-locked="{{ $board->is_locked ? '1' : '0' }}"
         data-version="{{ $board->updated_at?->getTimestampMs() }}"
         data-board-url="{{ route('courses.board.show', $course) }}"
         data-lock-url="{{ route('courses.board.lock', $course) }}"
         data-clear-url="{{ route('courses.board.clear', $course) }}"
         data-file-name="{{ \Illuminate\Support\Str::slug($course->code.' whiteboard') }}.png">

        <div class="flex flex-wrap items-center gap-2 border-b border-ios-separator/70 px-3 py-2">
            <h2 class="mr-auto flex items-center gap-1.5 text-[15px] font-semibold">
                <x-icon name="board" class="h-4 w-4 text-ios-blue" /> {{ __('Class whiteboard') }}
            </h2>
            <span id="wb-locked" class="badge badge-orange" @unless ($board->is_locked) hidden @endunless>
                <x-icon name="lock" class="h-3 w-3" /> {{ __('Locked') }}
            </span>
            <span id="wb-status" class="badge badge-gray" data-online="{{ __('Live') }}" data-polling="{{ __('Auto-refresh every 5 s') }}"
                  data-offline="{{ __('Offline: refresh to see changes') }}">{{ __('Connecting…') }}</span>
            <div id="wb-online" class="flex -space-x-1.5" aria-label="{{ __('Online now') }}"></div>
        </div>

        <div id="wb-toolbar" class="flex flex-wrap items-center gap-1 border-b border-ios-separator/70 bg-ios-fill-soft px-2 py-1.5" role="toolbar" aria-label="{{ __('Whiteboard tools') }}">
            <div class="segmented" id="wb-tools">
                <button type="button" data-tool="select" class="is-active">{{ __('Select') }}</button>
                <button type="button" data-tool="pen">{{ __('Pen') }}</button>
                <button type="button" data-tool="text">{{ __('Text') }}</button>
                <button type="button" data-tool="rect">{{ __('Rectangle') }}</button>
                <button type="button" data-tool="ellipse">{{ __('Ellipse') }}</button>
                <button type="button" data-tool="sticky">{{ __('Sticky note') }}</button>
                <button type="button" data-tool="eraser">{{ __('Eraser') }}</button>
            </div>
            <label class="ml-1 inline-flex items-center gap-1 text-[13px] text-ios-secondary">
                <span class="sr-only">{{ __('Colour') }}</span>
                <input id="wb-color" type="color" value="#1c1c1e" class="h-7 w-8 cursor-pointer rounded-ios-sm border border-ios-separator bg-white p-0.5">
            </label>
            <button type="button" id="wb-undo" class="btn btn-plain btn-sm">{{ __('Undo') }}</button>
            <div class="ml-auto flex flex-wrap items-center gap-1">
                <button type="button" id="wb-export" class="btn btn-plain btn-sm"><x-icon name="download" class="h-4 w-4" /> PNG</button>
                @if ($canManage)
                    <button type="button" id="wb-lock" class="btn btn-plain btn-sm"
                            data-lock="{{ __('Lock') }}" data-unlock="{{ __('Unlock') }}"><x-icon name="lock" class="h-4 w-4" /> <span>{{ $board->is_locked ? __('Unlock') : __('Lock') }}</span></button>
                    <button type="button" id="wb-clear" class="btn btn-plain btn-sm text-ios-red"><x-icon name="trash" class="h-4 w-4" /> {{ __('Clear') }}</button>
                @endif
            </div>
        </div>

        <div id="wb-stage" class="relative w-full bg-white">
            <canvas id="wb-canvas"></canvas>
        </div>

        <p id="wb-info" class="flex min-h-8 items-center gap-2 border-t border-ios-separator/70 px-3 py-1.5 text-[12px] text-ios-tertiary">
            {{ __('Draw, type, add shapes and sticky notes. Changes are saved automatically.') }}
        </p>
    </div>

    <script type="application/json" id="wb-data">@json(['canvas' => $board->canvas_json ? json_decode($board->canvas_json, true) : null])</script>
    @php
        $wbI18n = [
        'addedBy' => __('Added by :name'),
        'locked' => __('The lecturer has locked the whiteboard.'),
        'lockedBy' => __(':name locked the whiteboard.'),
        'unlockedBy' => __(':name unlocked the whiteboard.'),
        'clearedBy' => __(':name cleared the whiteboard.'),
        'confirmClear' => __('Clear the whole whiteboard for everyone? This cannot be undone.'),
        'saveFailed' => __('Could not save the whiteboard. Your changes will be retried.'),
        'saved' => __('Saved'),
        'saving' => __('Saving…'),
        'newText' => __('Text'),
        'newNote' => __('Note'),
        ];
    @endphp
    <script type="application/json" id="wb-i18n">@json($wbI18n)</script>
</section>
