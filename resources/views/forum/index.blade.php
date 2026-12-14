{{-- Course forum: list of threads and "new thread" (FR-26). --}}
<x-layouts.app :title="__('Forum').' · '.$course->code">
    <x-page-header :title="__('Forum')" :subtitle="$course->code.' · '.$course->name" :back="route('courses.show', $course)" />

    <div class="max-w-3xl">
        <details class="card mb-6" @if ($errors->any()) open @endif>
            <summary class="card-body cursor-pointer text-[15px] font-semibold text-ios-blue">{{ __('Start a new thread') }}</summary>
            <form method="POST" action="{{ route('courses.forum.store', $course) }}" class="card-body grid gap-3 pt-0">
                @csrf
                <x-field name="title" :label="__('Title')" required maxlength="255" />
                <div>
                    <label for="body" class="label">{{ __('Message') }}</label>
                    <textarea id="body" name="body" rows="5" maxlength="10000" required
                              @class(['input', 'input-error' => $errors->has('body')])>{{ old('body') }}</textarea>
                    @error('body') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end"><button type="submit" class="btn btn-primary">{{ __('Post') }}</button></div>
            </form>
        </details>

        <div class="card overflow-hidden">
            @forelse ($threads as $thread)
                <a href="{{ route('courses.forum.show', [$course, $thread]) }}" class="list-row list-row-link">
                    <x-avatar :user="$thread->author" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[15px] font-medium">{{ $thread->title }}</p>
                        <p class="text-[13px] text-ios-secondary">{{ $thread->author->name }} · {{ local_time($thread->created_at) }}</p>
                    </div>
                    <span class="badge badge-gray">{{ trans_choice(':count reply|:count replies', $thread->replies_count, ['count' => $thread->replies_count]) }}</span>
                    <x-icon name="chevron-right" class="h-4 w-4 shrink-0 text-ios-tertiary" />
                </a>
            @empty
                <x-empty icon="chat" :title="__('No threads yet')" :text="__('Ask a question or start a discussion with your class.')" />
            @endforelse
        </div>
        {{ $threads->links() }}
    </div>
</x-layouts.app>
