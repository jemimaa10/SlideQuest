<div class="locale-switch" aria-label="{{ __('app.nav.language') }}">
    @foreach (['id' => 'ID', 'en' => 'EN'] as $code => $label)
        <a href="{{ route('locale.switch', $code) }}" @class(['active' => app()->getLocale() === $code])>{{ $label }}</a>
    @endforeach
</div>
