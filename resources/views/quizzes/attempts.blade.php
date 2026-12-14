{{-- Every attempt of a quiz, for lecturers; written answers are graded from here (FR-19). --}}
@use('App\Support\Score')
<x-layouts.app :title="__('Attempts').' · '.$quiz->title">
    <x-page-header :title="__('Attempts')" :subtitle="$quiz->title.' · '.$course->code" :back="route('courses.quizzes.show', [$course, $quiz])" />

    <div class="segmented mb-4" role="tablist">
        @foreach (['all' => __('All'), 'ungraded' => __('To grade')] as $key => $label)
            <a href="{{ route('courses.quizzes.attempts.index', [$course, $quiz, 'filter' => $key]) }}"
               @class(['is-active' => $filter === $key]) role="tab" aria-selected="{{ $filter === $key ? 'true' : 'false' }}">
                {{ $label }} <span class="tabular-nums text-ios-tertiary">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('Student') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="hidden md:table-cell">{{ __('Handed in') }}</th>
                    <th class="text-right">{{ __('Score') }}</th>
                    <th class="text-right"><span class="sr-only">{{ __('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($attempts as $attempt)
                    <tr>
                        <td>
                            <div class="flex items-center gap-2.5">
                                <x-avatar :user="$attempt->student" size="h-8 w-8" text="text-[12px]" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ $attempt->student->name }}</p>
                                    <p class="text-[12px] text-ios-secondary tabular-nums">{{ $attempt->student->nrp_nip }}</p>
                                </div>
                            </div>
                        </td>
                        <td>
                            @if (! $attempt->isFinished())
                                <span class="badge badge-blue">{{ __('In progress') }}</span>
                            @elseif ($attempt->pending)
                                <span class="badge badge-orange">{{ __('To grade') }}</span>
                            @else
                                <span class="badge badge-green">{{ __('Graded') }}</span>
                            @endif
                        </td>
                        <td class="hidden text-ios-secondary md:table-cell">{{ $attempt->isFinished() ? local_time($attempt->finished_at) : '–' }}</td>
                        <td class="text-right tabular-nums">{{ $attempt->isFinished() ? Score::outOf($attempt->score, $totalPoints) : '–' }}</td>
                        <td class="text-right">
                            <a href="{{ route('courses.quizzes.attempts.show', [$course, $quiz, $attempt]) }}"
                               class="btn btn-sm {{ $attempt->isFinished() && $attempt->pending ? 'btn-primary' : 'btn-secondary' }}">
                                {{ $attempt->isFinished() && $attempt->pending ? __('Grade') : __('View') }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <x-empty icon="list" :title="$filter === 'all' ? __('No attempts yet') : __('Nothing to grade')" />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $attempts->links() }}
</x-layouts.app>
