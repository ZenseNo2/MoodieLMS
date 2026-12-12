{{-- Label + input + error. <x-field name="email" type="email" :label="__('Email')" :value="$user->email" /> --}}
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'hint' => null, 'bag' => 'default'])
@php
    $errorBag = $errors->getBag($bag);
    $id = $attributes->get('id', $name);
@endphp
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }}</label>
    @endif
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
           @if ($type !== 'password' && $type !== 'file') value="{{ old($name, $value) }}" @endif
           {{ $attributes->except('class')->merge(['class' => 'input'.($errorBag->has($name) ? ' input-error' : '')]) }}>
    @if ($hint)
        <p class="hint">{{ $hint }}</p>
    @endif
    @error($name, $bag)
        <p class="error-text">{{ $message }}</p>
    @enderror
</div>
