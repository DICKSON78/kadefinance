@props(['label' => '', 'name' => '', 'required' => false, 'error' => null, 'hint' => null])
{{-- On the client form the institution chooses what is asked (see App\Support\ClientFields). --}}
@php $asked = ($clientFields ?? [])[$name] ?? null; $required = $required || $asked === 'required'; @endphp
@if($asked !== 'hidden')
<div>
    @if($label)
        <label @if($name) for="{{ $name }}" @endif class="form-label">
            {{ $label }} @if($required)<span class="req">*</span>@endif
        </label>
    @endif
    {{ $slot }}
    @if($error)
        <p class="form-error">{{ $error }}</p>
    @endif
    @if($hint)
        <p class="form-help">{{ $hint }}</p>
    @endif
</div>
@endif
