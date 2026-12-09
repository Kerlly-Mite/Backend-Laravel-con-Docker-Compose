@props(['name', 'label', 'type' => 'text', 'value' => null, 'inputmode' => null, 'autocomplete' => null, 'required' => false, 'autofocus' => false])
<div class="campo">
    <label for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
           value="{{ $type === 'password' ? '' : old($name, $value) }}"
           @if ($inputmode) inputmode="{{ $inputmode }}" @endif
           @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
           @if ($required) required @endif
           @if ($autofocus) autofocus @endif>
    @error($name)
        <p class="error">{{ $message }}</p>
    @enderror
</div>
