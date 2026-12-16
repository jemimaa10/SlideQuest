{{-- Badges in a grid. Needs $badges: list of ['key', 'icon', 'earned'?]. --}}
<div class="badge-grid">
    @foreach ($badges as $badge)
        <div class="achievement {{ ($badge['earned'] ?? true) ? '' : 'locked' }}" title="{{ __('app.badges.'.$badge['key'].'.1') }}">
            <span class="achievement-icon" aria-hidden="true">{{ $badge['icon'] }}</span>
            <strong>{{ __('app.badges.'.$badge['key'].'.0') }}</strong>
            <span class="small muted">{{ __('app.badges.'.$badge['key'].'.1') }}</span>
        </div>
    @endforeach
</div>
