<label class="w-slide">
    <span class="small muted">{{ __('app.review.slide') }}</span>
    <input type="number" min="1" name="{{ $group }}[{{ $i }}][slide]" value="{{ $item['slide'] ?? '' }}">
</label>
@if (! empty($item))
    <label class="remove small">
        <input type="checkbox" name="{{ $group }}[{{ $i }}][remove]" value="1"> {{ __('app.review.remove') }}
    </label>
@else
    <span class="remove small muted">{{ __('app.review.new') }}</span>
@endif
