{{--
    STARTER course home by Member A.
    Member B: put the whiteboard (FR-33) where the placeholder is, then sections and materials below it.
    Member C: link assignments and quizzes from each section.
--}}
<x-layouts.app :title="$course->name">
    <x-page-header :title="$course->name" :back="route('courses.index')"
                   :subtitle="$course->code.' · '.$course->semester.' · '.($course->lecturers->pluck('name')->join(', ') ?: __('No lecturer yet'))">
        <x-slot:actions>
            @include('courses._assessment-links')
            <a href="{{ route('courses.chat.index', $course) }}" class="btn btn-secondary">
                <x-icon name="chat" class="h-4 w-4" /> {{ __('Class chat') }}
                @if ($unreadChat > 0)<span class="count-pill">{{ $unreadChat }}</span>@endif
            </a>
        </x-slot:actions>
    </x-page-header>

    {{-- Title board placeholder (FR-33, Member B) --}}
    <section class="mb-6">
        <div class="card flex aspect-[16/6] min-h-48 items-center justify-center border border-dashed border-ios-separator bg-white/60">
            <div class="text-center text-ios-tertiary">
                <x-icon name="board" class="mx-auto h-8 w-8" />
                <p class="mt-2 text-[14px]">{{ __('Class whiteboard goes here') }}</p>
            </div>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2">
            <h2 class="section-title">{{ __('Sections') }}</h2>
            <div class="card overflow-hidden">
                @forelse ($course->sections as $section)
                    <div class="list-row">
                        <span class="badge badge-gray">{{ $loop->iteration }}</span>
                        <p class="flex-1 text-[15px] font-medium">{{ $section->title }}</p>
                    </div>
                    @include('courses._activities', ['section' => $section])
                @empty
                    <x-empty icon="list" :title="__('No sections yet')" />
                @endforelse
            </div>
        </section>

        <section>
            <h2 class="section-title">{{ __('Announcements') }}</h2>
            <div class="card overflow-hidden">
                @forelse ($course->announcements as $announcement)
                    <div class="list-row items-start">
                        <div>
                            <p class="text-[15px] font-medium">{{ $announcement->title }}</p>
                            <p class="text-[14px] whitespace-pre-line text-ios-secondary">{{ $announcement->body }}</p>
                            <p class="mt-1 text-[12px] text-ios-tertiary">{{ $announcement->author->name }} · {{ $announcement->created_at->diffForHumans() }}</p>
                        </div>
                    </div>
                @empty
                    <x-empty icon="megaphone" :title="__('No announcements')" />
                @endforelse
            </div>
        </section>
    </div>
</x-layouts.app>
