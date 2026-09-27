@props(['label' => '', 'name' => '', 'required' => false, 'error' => null, 'hint' => null])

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