{{-- One forum thread with its replies (FR-26). The author, lecturers and admins may delete posts. --}}
<x-layouts.app :title="$thread->title">
    <x-page-header :title="$thread->title" :subtitle="$course->code.' · '.__('Forum')" :back="route('courses.forum.index', $course)" />

    @php $canDelete = fn ($post) => $canManage || $post->user_id === auth()->id(); @endphp

    <div class="max-w-3xl space-y-3">
        @foreach ([$thread, ...$replies->items()] as $post)
            <article @class(['card card-body', 'ml-4 sm:ml-10' => $post->parent_id]) @if ($loop->index === 1) id="replies" @endif>
                <div class="flex items-center gap-2">
                    <x-avatar :user="$post->author" size="h-7 w-7" text="text-[11px]" />
                    <p class="text-[14px] font-medium">{{ $post->author->name }}</p>
                    <p class="text-[12px] text-ios-tertiary">{{ local_time($post->created_at) }}</p>
                    @if ($canDelete($post))
                        <form method="POST" action="{{ route('courses.forum.destroy', [$course, $post]) }}" class="ml-auto"
                              data-confirm="{{ $post->parent_id ? __('Delete this reply?') : __('Delete this thread and all its replies?') }}">
                            @csrf @method('DELETE')
                            <button class="btn btn-plain btn-sm text-ios-red" aria-label="{{ __('Delete') }}"><x-icon name="trash" class="h-4 w-4" /></button>
                        </form>
                    @endif
                </div>
                <p class="mt-2 text-[15px] whitespace-pre-line break-words">{{ $post->body }}</p>
            </article>
        @endforeach

        {{ $replies->links() }}

        <form method="POST" action="{{ route('courses.forum.reply', [$course, $thread]) }}" class="card card-body">
            @csrf
            <label for="body" class="label">{{ __('Your reply') }}</label>
            <textarea id="body" name="body" rows="4" maxlength="10000" required
                      @class(['input', 'input-error' => $errors->has('body')])>{{ old('body') }}</textarea>
            @error('body') <p class="error-text">{{ $message }}</p> @enderror
            <div class="mt-3 flex justify-end"><button type="submit" class="btn btn-primary"><x-icon name="send" class="h-4 w-4" /> {{ __('Reply') }}</button></div>
        </form>
    </div>
</x-layouts.app>
