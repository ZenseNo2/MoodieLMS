{{-- One material: file download, link / YouTube player, or text page (FR-12, FR-13). --}}
<x-layouts.app :title="$material->title">
    <x-page-header :title="$material->title" :subtitle="$course->code.' · '.$material->section->title" :back="route('courses.show', $course).'#section-'.$material->section_id">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('courses.materials.edit', [$course, $material]) }}" class="btn btn-secondary"><x-icon name="pencil" class="h-4 w-4" /> {{ __('Edit') }}</a>
                <form method="POST" action="{{ route('courses.materials.destroy', [$course, $material]) }}" data-confirm="{{ __('Delete this material?') }}">
                    @csrf @method('DELETE')
                    <button class="btn btn-danger"><x-icon name="trash" class="h-4 w-4" /> {{ __('Delete') }}</button>
                </form>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="max-w-3xl">
        @if ($material->type === 'file')
            <div class="card card-body flex flex-wrap items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-ios-sm bg-ios-green/15 text-[#248a3d]"><x-icon name="file" class="h-5 w-5" /></span>
                <p class="min-w-0 flex-1 truncate text-[15px] font-medium">{{ $material->original_name }}</p>
                <a href="{{ route('courses.materials.file', [$course, $material]) }}" class="btn btn-primary"><x-icon name="download" class="h-4 w-4" /> {{ __('Download') }}</a>
            </div>
        @elseif ($material->type === 'link')
            @if ($videoId = $material->youtubeId())
                <div class="card overflow-hidden">
                    <iframe class="aspect-video w-full" src="https://www.youtube-nocookie.com/embed/{{ $videoId }}" title="{{ $material->title }}"
                            allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                </div>
            @endif
            <div class="card card-body mt-3 flex flex-wrap items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-ios-sm bg-ios-blue/10 text-ios-blue"><x-icon name="globe" class="h-5 w-5" /></span>
                <p class="min-w-0 flex-1 truncate text-[14px] text-ios-secondary">{{ $material->url }}</p>
                <a href="{{ $material->url }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">{{ __('Open link') }}</a>
            </div>
        @else
            {{-- Markdown rendered with HTML stripped and unsafe links removed, so the page cannot run scripts. --}}
            <article class="card card-body prose-moodie">{!! $material->bodyHtml() !!}</article>
        @endif

        <p class="mt-3 text-[12px] text-ios-tertiary">{{ __('Updated') }} {{ local_time($material->updated_at) }}</p>
    </div>
</x-layouts.app>
