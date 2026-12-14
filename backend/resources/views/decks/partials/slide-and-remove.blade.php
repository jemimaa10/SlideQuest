<label class="w-slide">
    <span class="small muted">Slide</span>
    <input type="number" min="1" name="{{ $group }}[{{ $i }}][slide]" value="{{ $item['slide'] ?? '' }}">
</label>
@if (! empty($item))
    <label class="remove small">
        <input type="checkbox" name="{{ $group }}[{{ $i }}][remove]" value="1"> remove
    </label>
@else
    <span class="remove small muted">new</span>
@endif
