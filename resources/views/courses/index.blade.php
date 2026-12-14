{{-- Course list with "Create course" (FR-07) and "Join with key" (FR-10). --}}
<x-layouts.app :title="__('Courses')">
    <x-page-header :title="__('Courses')" :subtitle="setting('current_semester')">
        @if ($canCreate)
            <x-slot:actions>
                <a href="{{ route('courses.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> {{ __('Create course') }}</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    @unless (auth()->user()->isAdmin())
        <form method="POST" action="{{ route('courses.join') }}" class="card card-body mb-6">
            @csrf
            <h2 class="text-[16px] font-semibold">{{ __('Join a course') }}</h2>
            <p class="hint mt-0.5 mb-3">{{ __('Ask your lecturer for the course code and enrollment key.') }}</p>
            <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-start">
                <x-field name="code" :label="__('Course code')" placeholder="IF4102" required maxlength="20" autocomplete="off" />
                <x-field name="key" :label="__('Enrollment key')" required maxlength="50" autocomplete="off" />
                <button type="submit" class="btn btn-primary sm:mt-6">{{ __('Join') }}</button>
            </div>
        </form>
    @endunless

    @if ($courses->isEmpty())
        <div class="card"><x-empty icon="book" :title="__('No courses yet')" /></div>
    @else
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($courses as $course)
                <a href="{{ route('courses.show', $course) }}" @class(['card group block overflow-hidden transition hover:shadow-md', 'opacity-70' => $course->archived_at])>
                    @if ($course->coverUrl())
                        <img src="{{ $course->coverUrl() }}" alt="" class="aspect-[16/6] w-full object-cover" loading="lazy">
                    @endif
                    <div class="card-body">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge badge-blue">{{ $course->code }}</span>
                            @unless ($course->is_visible)
                                <span class="badge badge-gray">{{ __('Hidden') }}</span>
                            @endunless
                            @if ($course->archived_at)
                                <span class="badge badge-orange">{{ __('Archived') }}</span>
                            @endif
                        </div>
                        <p class="mt-2 text-[16px] font-semibold group-hover:text-ios-blue">{{ $course->name }}</p>
                        <p class="mt-1 truncate text-[13px] text-ios-secondary">{{ $course->lecturers->pluck('name')->join(', ') ?: __('No lecturer yet') }}</p>
                        <p class="mt-2 text-[12px] text-ios-tertiary">{{ $course->semester }} · {{ trans_choice(':count student|:count students', $course->students_count, ['count' => $course->students_count]) }}</p>
                    </div>
                </a>
            @endforeach
        </div>
        {{ $courses->links() }}
    @endif
</x-layouts.app>
