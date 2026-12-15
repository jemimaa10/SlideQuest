@props(['count' => 0, 'size' => 'md'])
<span {{ $attributes->merge(['class' => 'stars stars-'.$size]) }} title="{{ __('app.history.stars', ['count' => $count]) }}">
    @for ($i = 0; $i < 3; $i++)
        <span @class(['star', 'on' => $i < $count])>★</span>
    @endfor
</span>
