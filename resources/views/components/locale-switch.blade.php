{{-- FR-32: segmented control to switch Bahasa Indonesia / English --}}
<div {{ $attributes->merge(['class' => 'segmented']) }} role="group" aria-label="{{ __('Language') }}">
    @foreach (config('moodie.locales') as $code => $label)
        <form method="POST" action="{{ route('locale.switch', $code) }}" class="contents">
            @csrf
            <button type="submit" title="{{ $label }}" @class(['is-active' => app()->getLocale() === $code])>{{ strtoupper($code) }}</button>
        </form>
    @endforeach
</div>
