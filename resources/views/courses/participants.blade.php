{{-- Participant list; lecturers add or remove members (FR-11). --}}
<x-layouts.app :title="__('Participants').' · '.$course->code">
    <x-page-header :title="__('Participants')" :subtitle="$course->code.' · '.$course->name" :back="route('courses.show', $course)" />

    @if ($canManage)
        <form method="POST" action="{{ route('courses.participants.store', $course) }}" class="card card-body mb-6">
            @csrf
            <h2 class="text-[16px] font-semibold">{{ __('Add a participant') }}</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-[1fr_12rem_auto] sm:items-start">
                <x-field name="nrp_nip" :label="__('NRP/NIP')" required maxlength="30" autocomplete="off" inputmode="numeric" />
                <div>
                    <label for="role_in_course" class="label">{{ __('Role in course') }}</label>
                    <select id="role_in_course" name="role_in_course" class="input">
                        <option value="student" @selected(old('role_in_course', 'student') === 'student')>{{ __('Student') }}</option>
                        <option value="lecturer" @selected(old('role_in_course') === 'lecturer')>{{ __('Lecturer') }}</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary sm:mt-6"><x-icon name="plus" class="h-4 w-4" /> {{ __('Add') }}</button>
            </div>
            @if ($course->enrollment_key)
                <p class="hint mt-3">{{ __('Students can also join by themselves with code :code and key :key.', ['code' => $course->code, 'key' => $course->enrollment_key]) }}</p>
            @endif
        </form>
    @endif

    <div class="card overflow-hidden">
        <div class="list-row bg-ios-fill-soft text-[13px] text-ios-secondary">
            {{ trans_choice(':count participant|:count participants', $members->total(), ['count' => $members->total()]) }}
        </div>
        @foreach ($members as $member)
            <div class="list-row">
                <x-avatar :user="$member" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-[15px] font-medium">{{ $member->name }}</p>
                    <p class="text-[13px] text-ios-secondary">{{ $member->nrp_nip }} · {{ __('Joined') }} {{ local_time(\Illuminate\Support\Carbon::parse($member->pivot->enrolled_at), 'j M Y') }}</p>
                </div>
                <span @class(['badge', 'badge-indigo' => $member->pivot->role_in_course === 'lecturer', 'badge-gray' => $member->pivot->role_in_course !== 'lecturer'])>
                    {{ $member->pivot->role_in_course === 'lecturer' ? __('Lecturer') : __('Student') }}
                </span>
                @if ($canManage && ($member->pivot->role_in_course === 'student' || auth()->user()->isAdmin()))
                    <form method="POST" action="{{ route('courses.participants.destroy', [$course, $member]) }}"
                          data-confirm="{{ __('Remove :name from this course?', ['name' => $member->name]) }}">
                        @csrf @method('DELETE')
                        <button class="btn btn-plain btn-sm text-ios-red" aria-label="{{ __('Remove') }}"><x-icon name="trash" class="h-4 w-4" /></button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
    {{ $members->links() }}
</x-layouts.app>
