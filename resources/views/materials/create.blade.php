<x-layouts.app :title="__('New material')">
    <x-page-header :title="__('New material')" :subtitle="$course->code.' · '.$course->name" :back="route('courses.show', $course)" />

    @if ($sections->isEmpty())
        <div class="card max-w-2xl">
            <x-empty icon="list" :title="__('No sections yet')" :text="__('Add a section to the course first, then put the material in it.')" />
        </div>
    @else
        <nav class="segmented mb-4" aria-label="{{ __('Material type') }}">
            @foreach (['file' => __('File'), 'link' => __('Link or YouTube'), 'page' => __('Text page')] as $type => $label)
                <a href="{{ route('courses.materials.create', [$course, 'type' => $type, 'section' => $material->section_id]) }}"
                   @class(['is-active' => $material->type === $type])>{{ $label }}</a>
            @endforeach
        </nav>

        <form method="POST" action="{{ route('courses.materials.store', $course) }}" enctype="multipart/form-data" class="card card-body max-w-2xl">
            @include('materials._form')
        </form>
    @endif
</x-layouts.app>
