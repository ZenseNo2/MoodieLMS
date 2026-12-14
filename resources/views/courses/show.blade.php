{{--
    Course home: sections with materials (FR-08, FR-12, FR-13), assignments and quizzes from Member C
    (courses._activities) and the latest announcements (FR-25).
    The whiteboard placeholder is replaced in a later step (FR-33).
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
            <a href="{{ route('courses.forum.index', $course) }}" class="btn btn-secondary"><x-icon name="list" class="h-4 w-4" /> {{ __('Forum') }}</a>
            <a href="{{ route('courses.participants.index', $course) }}" class="btn btn-secondary"><x-icon name="users" class="h-4 w-4" /> {{ __('Participants') }}</a>
            @if ($canManage)
                <a href="{{ route('courses.edit', $course) }}" class="btn btn-secondary"><x-icon name="cog" class="h-4 w-4" /> {{ __('Edit course') }}</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (! $course->is_visible || $course->archived_at)
        <div class="mb-4 flex flex-wrap gap-2">
            @unless ($course->is_visible)<span class="badge badge-gray">{{ __('Hidden from students') }}</span>@endunless
            @if ($course->archived_at)<span class="badge badge-orange">{{ __('Archived') }}</span>@endif
        </div>
    @endif

    @if ($course->description)
        <p class="mb-4 max-w-3xl text-[15px] whitespace-pre-line text-ios-secondary">{{ $course->description }}</p>
    @endif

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
            <div class="space-y-4">
                @forelse ($course->sections as $section)
                    <div id="section-{{ $section->id }}" class="card scroll-mt-20 overflow-hidden">
                        <div class="list-row">
                            <span class="badge badge-gray">{{ $loop->iteration }}</span>
                            <p class="flex-1 text-[15px] font-semibold">{{ $section->title }}</p>
                            @if ($canManage)
                                <div class="flex items-center gap-1">
                                    @unless ($loop->first)
                                        <form method="POST" action="{{ route('courses.sections.move', [$course, $section]) }}">
                                            @csrf <input type="hidden" name="direction" value="up">
                                            <button class="btn btn-plain btn-sm" title="{{ __('Move up') }}" aria-label="{{ __('Move up') }}">↑</button>
                                        </form>
                                    @endunless
                                    @unless ($loop->last)
                                        <form method="POST" action="{{ route('courses.sections.move', [$course, $section]) }}">
                                            @csrf <input type="hidden" name="direction" value="down">
                                            <button class="btn btn-plain btn-sm" title="{{ __('Move down') }}" aria-label="{{ __('Move down') }}">↓</button>
                                        </form>
                                    @endunless
                                    <button type="button" class="btn btn-plain btn-sm" data-dropdown="rename-{{ $section->id }}" aria-expanded="false"
                                            title="{{ __('Rename') }}" aria-label="{{ __('Rename') }}"><x-icon name="pencil" class="h-4 w-4" /></button>
                                </div>
                            @endif
                        </div>

                        @if ($canManage)
                            <form id="rename-{{ $section->id }}" data-dropdown-panel hidden method="POST" action="{{ route('courses.sections.update', [$course, $section]) }}"
                                  class="list-row gap-2 bg-ios-fill-soft">
                                @csrf @method('PUT')
                                <label for="title-{{ $section->id }}" class="sr-only">{{ __('Section title') }}</label>
                                <input id="title-{{ $section->id }}" name="title" value="{{ $section->title }}" class="input flex-1" required maxlength="255">
                                <button class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                            </form>
                        @endif

                        {{-- Materials (FR-12, FR-13) --}}
                        @foreach ($section->materials as $material)
                            <a href="{{ route('courses.materials.show', [$course, $material]) }}" class="list-row list-row-link pl-6 sm:pl-12">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-ios-sm bg-ios-green/15 text-[#248a3d]">
                                    <x-icon :name="match ($material->type) { 'file' => 'download', 'page' => 'book', default => 'globe' }" class="h-4 w-4" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[15px]">{{ $material->title }}</p>
                                    <p class="text-[13px] text-ios-secondary">
                                        @if ($material->type === 'file') {{ __('File') }} · {{ $material->original_name }}
                                        @elseif ($material->type === 'page') {{ __('Text page') }}
                                        @elseif ($material->youtubeId()) {{ __('YouTube video') }}
                                        @else {{ __('Link') }}
                                        @endif
                                    </p>
                                </div>
                                <x-icon name="chevron-right" class="h-4 w-4 shrink-0 text-ios-tertiary" />
                            </a>
                        @endforeach

                        @include('courses._activities', ['section' => $section])

                        @if ($canManage)
                            <div class="list-row flex-wrap gap-1 py-1.5 pl-6 sm:pl-12">
                                <a href="{{ route('courses.materials.create', [$course, 'section' => $section->id, 'type' => 'file']) }}" class="btn btn-plain btn-sm"><x-icon name="upload" class="h-4 w-4" /> {{ __('File') }}</a>
                                <a href="{{ route('courses.materials.create', [$course, 'section' => $section->id, 'type' => 'link']) }}" class="btn btn-plain btn-sm"><x-icon name="globe" class="h-4 w-4" /> {{ __('Link or YouTube') }}</a>
                                <a href="{{ route('courses.materials.create', [$course, 'section' => $section->id, 'type' => 'page']) }}" class="btn btn-plain btn-sm"><x-icon name="book" class="h-4 w-4" /> {{ __('Text page') }}</a>
                            </div>
                        @endif

                    </div>
                @empty
                    <div class="card"><x-empty icon="list" :title="__('No sections yet')" /></div>
                @endforelse

                @if ($canManage)
                    <form method="POST" action="{{ route('courses.sections.store', $course) }}" class="card card-body flex flex-wrap items-start gap-2">
                        @csrf
                        <div class="min-w-48 flex-1">
                            <label for="new-section" class="sr-only">{{ __('Section title') }}</label>
                            <input id="new-section" name="title" @class(['input', 'input-error' => $errors->has('title')]) required maxlength="255"
                                   placeholder="{{ __('New section, e.g. Week 5: Testing') }}">
                            @error('title') <p class="error-text">{{ $message }}</p> @enderror
                        </div>
                        <button class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> {{ __('Add section') }}</button>
                    </form>
                @endif
            </div>
        </section>

        <section>
            <div class="flex items-baseline justify-between">
                <h2 class="section-title">{{ __('Announcements') }}</h2>
                <a href="{{ route('courses.announcements.index', $course) }}" class="text-[14px] text-ios-blue hover:underline">
                    {{ $canManage ? __('Post or see all') : __('See all') }}
                </a>
            </div>
            <div class="card overflow-hidden">
                @forelse ($course->announcements as $announcement)
                    <div class="list-row items-start">
                        <div class="min-w-0">
                            <p class="text-[15px] font-medium">{{ $announcement->title }}</p>
                            <p class="line-clamp-4 text-[14px] whitespace-pre-line text-ios-secondary">{{ $announcement->body }}</p>
                            <p class="mt-1 text-[12px] text-ios-tertiary">{{ $announcement->author->name }} · {{ local_time($announcement->created_at) }}</p>
                        </div>
                    </div>
                @empty
                    <x-empty icon="megaphone" :title="__('No announcements')" />
                @endforelse
            </div>
        </section>
    </div>
</x-layouts.app>
