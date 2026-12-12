<x-layouts.app :title="__('Dashboard')">
    <x-slot:head>
        @vite('resources/js/calendar.js')
    </x-slot:head>

    <x-page-header :title="__('Hi, :name', ['name' => \Illuminate\Support\Str::of($user->name)->before(' ')])"
                   :subtitle="setting('current_semester').' · '.$user->roleLabel()" />

    @if ($stats)
        {{-- Admin overview --}}
        <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach ([
                ['label' => __('Students'), 'value' => $stats['students'], 'color' => 'text-ios-blue'],
                ['label' => __('Lecturers'), 'value' => $stats['lecturers'], 'color' => 'text-ios-indigo'],
                ['label' => __('Courses'), 'value' => $stats['courses'], 'color' => 'text-ios-green'],
                ['label' => __('Inactive accounts'), 'value' => $stats['inactive'], 'color' => 'text-ios-orange'],
            ] as $stat)
                <div class="card card-body">
                    <p class="text-[13px] text-ios-secondary">{{ $stat['label'] }}</p>
                    <p class="mt-1 text-[28px] font-bold tabular-nums {{ $stat['color'] }}">{{ number_format($stat['value']) }}</p>
                </div>
            @endforeach
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Courses --}}
            <section>
                <div class="flex items-center justify-between">
                    <h2 class="section-title">{{ $user->isAdmin() ? __('Courses you are in') : __('My courses') }}</h2>
                    <a href="{{ route('courses.index') }}" class="mb-2 text-[14px] text-ios-blue hover:underline">{{ __('See all') }}</a>
                </div>
                @if ($courses->isEmpty())
                    <div class="card">
                        <x-empty icon="book" :title="__('No courses yet')" :text="$user->isStudent() ? __('Ask your lecturer for the enrollment key to join a course.') : __('Courses you teach will show up here.')" />
                    </div>
                @else
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($courses as $course)
                            <a href="{{ route('courses.show', $course) }}" class="card card-body group block transition hover:shadow-md">
                                <div class="flex items-start justify-between gap-2">
                                    <span class="badge badge-blue">{{ $course->code }}</span>
                                    @if (($unreadChat[$course->id] ?? 0) > 0)
                                        <span class="badge badge-red" title="{{ __('Unread chat messages') }}">
                                            <x-icon name="chat" class="h-3 w-3" /> {{ $unreadChat[$course->id] }}
                                        </span>
                                    @endif
                                </div>
                                <p class="mt-2 text-[16px] leading-snug font-semibold group-hover:text-ios-blue">{{ $course->name }}</p>
                                <p class="mt-1 truncate text-[13px] text-ios-secondary">
                                    {{ $course->lecturers->pluck('name')->join(', ') ?: __('No lecturer yet') }}
                                </p>
                                <p class="mt-2 text-[12px] text-ios-tertiary">
                                    {{ trans_choice(':count student|:count students', $course->students_count, ['count' => $course->students_count]) }}
                                    · {{ $course->pivot->role_in_course === 'lecturer' ? __('You teach') : __('Enrolled') }}
                                </p>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Announcements --}}
            <section>
                <h2 class="section-title">{{ __('Recent announcements') }}</h2>
                <div class="card overflow-hidden">
                    @forelse ($announcements as $announcement)
                        <a href="{{ route('courses.show', $announcement->course_id) }}" class="list-row list-row-link items-start">
                            <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-ios-orange/15 text-ios-orange">
                                <x-icon name="megaphone" class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-[15px] font-medium">{{ $announcement->title }}</p>
                                <p class="line-clamp-2 text-[14px] text-ios-secondary">{{ $announcement->body }}</p>
                                <p class="mt-1 text-[12px] text-ios-tertiary">{{ $announcement->course->code }} · {{ $announcement->author->name }} · {{ $announcement->created_at->diffForHumans() }}</p>
                            </div>
                        </a>
                    @empty
                        <x-empty icon="megaphone" :title="__('No announcements')" />
                    @endforelse
                </div>
            </section>
        </div>

        <div class="space-y-6">
            {{-- Deadlines: calendar with dots (FR-29) and the next 7 days (FR-28) --}}
            <section>
                <h2 class="section-title">{{ __('Deadlines') }}</h2>

                <div id="deadline-calendar" class="card card-body mb-3 select-none"
                     data-events-url="{{ route('calendar.events') }}" data-locale="{{ app()->getLocale() }}">
                    <div class="mb-3 flex items-center gap-1">
                        <p id="cal-title" class="flex-1 text-[17px] font-semibold capitalize"></p>
                        <button type="button" data-cal="today" class="btn btn-plain btn-sm">{{ __('Today') }}</button>
                        <button type="button" data-cal="prev" class="btn btn-plain btn-sm p-1.5" aria-label="{{ __('Previous month') }}"><x-icon name="chevron-left" class="h-5 w-5" /></button>
                        <button type="button" data-cal="next" class="btn btn-plain btn-sm p-1.5" aria-label="{{ __('Next month') }}"><x-icon name="chevron-right" class="h-5 w-5" /></button>
                    </div>
                    <div id="cal-weekdays" class="mb-1 grid grid-cols-7 text-center text-[11px] font-medium text-ios-tertiary uppercase"></div>
                    <div id="cal-grid" class="grid grid-cols-7 gap-y-0.5" role="grid"></div>
                    <div class="mt-3 flex flex-wrap gap-x-3 gap-y-1 border-t border-ios-separator/60 pt-2.5 text-[11px] text-ios-secondary">
                        <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-ios-blue"></span>{{ __('Assignment') }}</span>
                        <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-ios-orange"></span>{{ __('Quiz') }}</span>
                        <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-ios-green"></span>{{ __('Submitted') }}</span>
                        <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-ios-red"></span>{{ __('Past due') }}</span>
                    </div>
                </div>

                {{-- Selected day (filled by calendar.js) --}}
                <div id="cal-day" hidden>
                    <div class="mb-2 flex items-center justify-between px-1">
                        <p id="cal-day-title" class="text-[13px] font-medium tracking-wide text-ios-secondary uppercase"></p>
                        <button type="button" data-cal="clear" class="text-[14px] text-ios-blue hover:underline">{{ __('Show next 7 days') }}</button>
                    </div>
                    <div id="cal-day-list" class="card overflow-hidden"></div>
                </div>

                <div id="cal-upcoming">
                    <p class="mb-2 px-1 text-[13px] font-medium tracking-wide text-ios-secondary uppercase">{{ __('Due in the next 7 days') }}</p>
                <div class="card overflow-hidden">
                    @forelse ($deadlines as $item)
                        @php $hours = now()->diffInHours($item->at); @endphp
                        <a href="{{ route('courses.show', $item->course) }}" class="list-row list-row-link items-start">
                            <span @class([
                                'mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-md',
                                'bg-ios-green/15 text-ios-green' => $item->done,
                                'bg-ios-red/10 text-ios-red' => ! $item->done && $hours < 24,
                                'bg-ios-blue/10 text-ios-blue' => ! $item->done && $hours >= 24,
                            ])>
                                <x-icon :name="$item->done ? 'check' : ($item->type === 'quiz' ? 'list' : 'clock')" class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[15px] font-medium">{{ $item->title }}</p>
                                <p class="text-[13px] text-ios-secondary">{{ $item->course->code }} · {{ $item->type === 'quiz' ? __('Quiz closes') : __('Due') }} {{ local_time($item->at, 'D, j M H:i') }}</p>
                                @if ($item->done)
                                    <p class="text-[12px] text-[#248a3d]">{{ __('Submitted') }}</p>
                                @elseif ($hours < 24)
                                    <p class="text-[12px] text-ios-red">{{ $item->at->diffForHumans() }}</p>
                                @endif
                            </div>
                        </a>
                    @empty
                        <x-empty icon="calendar" :title="__('Nothing due this week')" />
                    @endforelse
                </div>
                </div>
            </section>

            @if ($user->isAdmin())
                <section>
                    <div class="flex items-center justify-between">
                        <h2 class="section-title">{{ __('Latest activity') }}</h2>
                        <a href="{{ route('admin.activity.index') }}" class="mb-2 text-[14px] text-ios-blue hover:underline">{{ __('See all') }}</a>
                    </div>
                    <div class="card overflow-hidden">
                        @forelse ($recentActivity as $log)
                            <div class="list-row py-2.5">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[14px]">{{ $log->description ?? $log->action }}</p>
                                    <p class="text-[12px] text-ios-tertiary">{{ $log->created_at->diffForHumans() }}</p>
                                </div>
                            </div>
                        @empty
                            <x-empty icon="list" :title="__('No activity yet')" />
                        @endforelse
                    </div>
                </section>
            @endif
        </div>
    </div>

    @php
        $calendarI18n = [
            'assignment' => __('Assignment'), 'quiz' => __('Quiz'), 'submitted' => __('Submitted'), 'pastDue' => __('Past due'),
            'due' => __('Due'), 'quizCloses' => __('Quiz closes'), 'nothingThatDay' => __('Nothing due on this day'),
            'deadlines' => __('deadlines'),
        ];
    @endphp
    <script type="application/json" id="calendar-data">@json($calendar)</script>
    <script type="application/json" id="calendar-i18n">@json($calendarI18n)</script>
</x-layouts.app>
