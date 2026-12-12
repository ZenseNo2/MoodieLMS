{{-- STARTER by Member A. Member B: add "Create course" and "Join with key" here (FR-07, FR-10). --}}
<x-layouts.app :title="__('Courses')">
    <x-page-header :title="__('Courses')" :subtitle="setting('current_semester')" />

    @if ($courses->isEmpty())
        <div class="card"><x-empty icon="book" :title="__('No courses yet')" /></div>
    @else
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($courses as $course)
                <a href="{{ route('courses.show', $course) }}" class="card card-body group block transition hover:shadow-md">
                    <div class="flex items-center gap-2">
                        <span class="badge badge-blue">{{ $course->code }}</span>
                        @unless ($course->is_visible)
                            <span class="badge badge-gray">{{ __('Hidden') }}</span>
                        @endunless
                    </div>
                    <p class="mt-2 text-[16px] font-semibold group-hover:text-ios-blue">{{ $course->name }}</p>
                    <p class="mt-1 truncate text-[13px] text-ios-secondary">{{ $course->lecturers->pluck('name')->join(', ') ?: __('No lecturer yet') }}</p>
                    <p class="mt-2 text-[12px] text-ios-tertiary">{{ $course->semester }} · {{ trans_choice(':count student|:count students', $course->students_count, ['count' => $course->students_count]) }}</p>
                </a>
            @endforeach
        </div>
        {{ $courses->links() }}
    @endif
</x-layouts.app>
