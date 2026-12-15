{{-- Course announcements (FR-25). Lecturers post here; students are notified. --}}
<x-layouts.app :title="__('Announcements').' · '.$course->code">
    <x-page-header :title="__('Announcements')" :subtitle="$course->code.' · '.$course->name" :back="route('courses.show', $course)" />

    <div class="max-w-3xl">
        @if ($canManage)
            <form method="POST" action="{{ route('courses.announcements.store', $course) }}" class="card card-body mb-6">
                @csrf
                <h2 class="mb-3 text-[16px] font-semibold">{{ __('New announcement') }}</h2>
                <div class="grid gap-3">
                    <x-field name="title" :label="__('Title')" required maxlength="255" />
                    <div>
                        <label for="body" class="label">{{ __('Message') }}</label>
                        <textarea id="body" name="body" rows="5" maxlength="10000" required
                                  @class(['input', 'input-error' => $errors->has('body')])>{{ old('body') }}</textarea>
                        @error('body') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="mt-4 flex items-center justify-end gap-3">
                    <p class="hint mr-auto">{{ __('Every student in the course gets a notification.') }}</p>
                    <button type="submit" class="btn btn-primary"><x-icon name="megaphone" class="h-4 w-4" /> {{ __('Post') }}</button>
                </div>
            </form>
        @endif

        <div class="card overflow-hidden">
            @forelse ($announcements as $announcement)
                <article class="list-row items-start">
                    <div class="min-w-0 flex-1">
                        <h2 class="text-[16px] font-semibold">{{ $announcement->title }}</h2>
                        <p class="mt-1 text-[15px] whitespace-pre-line break-words">{{ $announcement->body }}</p>
                        <p class="mt-2 text-[12px] text-ios-tertiary">{{ $announcement->author->name }} · {{ local_time($announcement->created_at) }}</p>
                    </div>
                    @if ($canManage)
                        <form method="POST" action="{{ route('courses.announcements.destroy', [$course, $announcement]) }}" data-confirm="{{ __('Delete this announcement?') }}">
                            @csrf @method('DELETE')
                            <button class="btn btn-plain btn-sm text-ios-red" aria-label="{{ __('Delete') }}"><x-icon name="trash" class="h-4 w-4" /></button>
                        </form>
                    @endif
                </article>
            @empty
                <x-empty icon="megaphone" :title="__('No announcements')" />
            @endforelse
        </div>
        {{ $announcements->links() }}
    </div>
</x-layouts.app>
