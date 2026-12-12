<x-layouts.app :title="__('Class chat').' · '.$course->code">
    <x-slot:head>
        @vite('resources/js/chat.js')
    </x-slot:head>

    <x-page-header :title="__('Class chat')" :back="route('courses.show', $course)" :subtitle="$course->code.' · '.$course->name">
        <x-slot:actions>
            <span id="chat-status" class="badge badge-gray" data-online="{{ __('Live') }}" data-polling="{{ __('Auto-refresh every 5 s') }}" data-offline="{{ __('Offline: refresh to see new messages') }}">{{ __('Connecting…') }}</span>
        </x-slot:actions>
    </x-page-header>

    <div id="chat"
         class="card flex h-[calc(100dvh-18.5rem)] min-h-[380px] flex-col overflow-hidden sm:h-[calc(100vh-14rem)]"
         data-course-id="{{ $course->id }}"
         data-user-id="{{ auth()->id() }}"
         data-can-moderate="{{ $canModerate ? '1' : '0' }}"
         data-has-more="{{ $hasMore ? '1' : '0' }}"
         data-store-url="{{ route('courses.chat.store', $course) }}"
         data-messages-url="{{ route('courses.chat.messages', $course) }}"
         data-read-url="{{ route('courses.chat.read', $course) }}"
         data-base-url="{{ url('courses/'.$course->id.'/chat') }}"
         data-max-kb="{{ config('moodie.chat.max_file_kb') }}">

        {{-- Pinned messages (FR-38) --}}
        <div id="chat-pinned" class="border-b border-ios-separator/70 bg-ios-yellow/10 px-4 py-2" @if ($pinned->isEmpty()) hidden @endif>
            <p class="mb-1 flex items-center gap-1 text-[12px] font-semibold text-[#946c00]"><x-icon name="pin" class="h-3.5 w-3.5" /> {{ __('Pinned') }}</p>
            <ul id="chat-pinned-list" class="space-y-0.5 text-[13px]"></ul>
        </div>

        <div id="chat-scroll" class="flex-1 overflow-y-auto bg-ios-bg/60 px-3 py-4 sm:px-5">
            <div class="mb-3 text-center">
                <button id="chat-load-more" type="button" class="btn btn-secondary btn-sm" @unless ($hasMore) hidden @endunless>{{ __('Load earlier messages') }}</button>
            </div>
            <div id="chat-empty" class="py-16 text-center text-[14px] text-ios-tertiary" @if ($messages->isNotEmpty()) hidden @endif>
                {{ __('No messages yet. Say hello to your class!') }}
            </div>
            <ol id="chat-list" class="space-y-2"></ol>
        </div>

        <form id="chat-form" class="border-t border-ios-separator/70 bg-white p-3">
            <div id="chat-file-preview" class="mb-2 flex items-center gap-2 text-[13px] text-ios-secondary" hidden>
                <x-icon name="paperclip" class="h-4 w-4" />
                <span id="chat-file-name" class="truncate"></span>
                <button type="button" id="chat-file-clear" class="btn btn-plain btn-sm text-ios-red">{{ __('Remove') }}</button>
            </div>
            <p id="chat-error" class="error-text mb-2" hidden></p>
            <div class="flex items-end gap-2">
                <label class="btn btn-plain cursor-pointer p-2" title="{{ __('Attach a file') }}">
                    <x-icon name="paperclip" />
                    <input id="chat-file" type="file" class="sr-only" accept="{{ collect(explode(',', config('moodie.chat.allowed_mimes')))->map(fn ($e) => '.'.$e)->join(',') }}">
                </label>
                <textarea id="chat-input" rows="1" maxlength="2000" class="input max-h-40 min-h-[40px] resize-none"
                          placeholder="{{ __('Message') }}" aria-label="{{ __('Message') }}"></textarea>
                <button type="submit" id="chat-send" class="btn btn-primary h-10 w-10 shrink-0 p-0" title="{{ __('Send') }}">
                    <x-icon name="send" class="h-5 w-5" />
                </button>
            </div>
            <p class="mt-1 hidden text-[11px] text-ios-tertiary sm:block">{{ __('Enter to send · Shift+Enter for a new line') }}</p>
        </form>
    </div>

    {{-- Data and translated labels for chat.js --}}
    @php
        $chatData = ['messages' => $messages, 'pinned' => $pinned];
        $chatI18n = [
            'edit' => __('Edit'), 'delete' => __('Delete'), 'pin' => __('Pin'), 'unpin' => __('Unpin'),
            'edited' => __('edited'), 'deleted' => __('This message was deleted.'), 'save' => __('Save'), 'cancel' => __('Cancel'),
            'confirmDelete' => __('Delete this message?'), 'tooBig' => __('That file is too large.'), 'lecturer' => __('Lecturer'),
            'admin' => __('Admin'), 'sendFailed' => __('Message not sent. Try again.'), 'newMessages' => __('New messages'),
        ];
    @endphp
    <script type="application/json" id="chat-data">@json($chatData)</script>
    <script type="application/json" id="chat-i18n">@json($chatI18n)</script>
</x-layouts.app>
