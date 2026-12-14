{{-- Gradebook for lecturers and admins (FR-22): students × assignments and quizzes, with the total. Export is FR-23. --}}
@use('App\Services\GradebookService')
@use('App\Support\Score')
<x-layouts.app :title="__('Gradebook').' · '.$course->code">
    <x-page-header :title="__('Gradebook')" :subtitle="$course->code.' · '.$course->name" :back="route('courses.show', $course)">
        @if ($items->isNotEmpty() && $students->total() > 0)
            <x-slot:actions>
                <a href="{{ route('courses.grades.export', $course) }}" class="btn btn-secondary">
                    <x-icon name="download" class="h-4 w-4" /> {{ __('Export CSV') }}
                </a>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($items->isEmpty())
        <div class="card"><x-empty icon="list" :title="__('No assignments or quizzes yet')" :text="__('Grades appear here once the course has assignments or quizzes.')" /></div>
    @elseif ($students->total() === 0)
        <div class="card"><x-empty icon="users" :title="__('No students in this course yet')" /></div>
    @else
        <div class="card overflow-x-auto">
            <table class="table whitespace-nowrap">
                <thead>
                    <tr>
                        <th class="sticky left-0 z-10 bg-white">{{ __('Student') }}</th>
                        @foreach ($items as $item)
                            <th class="text-right normal-case tracking-normal">
                                <a href="{{ $item->type === 'assignment' ? route('courses.assignments.show', [$course, $item->model]) : route('courses.quizzes.show', [$course, $item->model]) }}"
                                   class="inline-flex max-w-40 items-center gap-1 text-ios-label hover:text-ios-blue" title="{{ $item->title }}">
                                    <x-icon :name="$item->type === 'assignment' ? 'file' : 'list'" @class(['h-3.5 w-3.5 shrink-0', 'text-ios-blue' => $item->type === 'assignment', 'text-ios-orange' => $item->type === 'quiz'])/>
                                    <span class="truncate">{{ $item->title }}</span>
                                </a>
                                <span class="block text-[11px] font-normal text-ios-tertiary">/ {{ Score::format($item->max) }}</span>
                            </th>
                        @endforeach
                        <th class="text-right">{{ __('Total') }}<span class="block text-[11px] font-normal normal-case text-ios-tertiary">/ {{ Score::format($maxTotal) }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($students as $student)
                        @php $row = $grades[$student->id]; @endphp
                        <tr>
                            <td class="sticky left-0 z-10 bg-white">
                                <div class="flex items-center gap-2.5">
                                    <x-avatar :user="$student" size="h-7 w-7" text="text-[11px]" />
                                    <div>
                                        <p class="font-medium">{{ $student->name }}</p>
                                        <p class="text-[12px] text-ios-secondary tabular-nums">{{ $student->nrp_nip }}</p>
                                    </div>
                                </div>
                            </td>
                            @foreach ($items as $item)
                                @php $cell = $row['cells'][$item->key]; @endphp
                                <td class="text-right tabular-nums">
                                    @switch($cell->status)
                                        @case(GradebookService::STATUS_MISSING)
                                            <span class="text-ios-tertiary">–</span>
                                            @break
                                        @case(GradebookService::STATUS_SUBMITTED)
                                            <span class="badge badge-blue">{{ __('To grade') }}</span>
                                            @break
                                        @case(GradebookService::STATUS_PENDING)
                                            <span class="text-ios-orange" title="{{ __('Waiting for grading') }}">{{ Score::format($cell->score) }}*</span>
                                            @break
                                        @default
                                            {{ Score::format($cell->score) }}
                                    @endswitch
                                    @if ($cell->late)
                                        <span class="ml-0.5 inline-block h-1.5 w-1.5 rounded-full bg-ios-orange align-middle" title="{{ __('Late') }}"></span>
                                    @endif
                                </td>
                            @endforeach
                            <td class="text-right font-semibold tabular-nums">
                                {{ Score::format($row['total']) }}
                                @php $percent = GradebookService::percent($row['total'], $maxTotal); @endphp
                                @if ($percent !== null)
                                    <span class="block text-[11px] font-normal text-ios-secondary">{{ Score::format($percent) }}%</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 px-1 text-[12px] text-ios-secondary">
            <span>– {{ __('nothing handed in') }}</span>
            <span><span class="text-ios-orange">*</span> {{ __('written answers still to grade') }}</span>
            <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-ios-orange"></span> {{ __('late') }}</span>
            <span>{{ __('Quizzes count the best attempt. Items without a grade count as 0 in the total.') }}</span>
        </p>

        {{ $students->links() }}
    @endif
</x-layouts.app>
