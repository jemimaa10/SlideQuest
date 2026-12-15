{{-- A labelled form input that keeps old input and shows its own error. --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'bag' => 'default'])
<label class="field">
    <span class="field-label">{{ $label }}</span>
    @if ($type === 'textarea')
        <textarea name="{{ $name }}" {{ $attributes->merge(['rows' => 3]) }}>{{ old($name, $value) }}</textarea>
    @else
        <input type="{{ $type }}" name="{{ $name }}" value="{{ $type === 'password' ? '' : old($name, $value) }}" {{ $attributes }}>
    @endif
    @if ($hint)
        <span class="field-hint">{{ $hint }}</span>
    @endif
    @error($name, $bag)
        <span class="field-error">{{ $message }}</span>
    @enderror
</label>
