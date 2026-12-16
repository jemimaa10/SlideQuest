{{-- Owner: share the deck with a link, see who joined. --}}
<section class="card">
    <h2>🔗 {{ __('app.share.title') }}</h2>
    @if ($deck->share_code)
        <p class="muted small">{{ __('app.share.how') }}</p>
        <div class="share-row">
            <input type="text" readonly value="{{ route('decks.join', $deck->share_code) }}" onclick="this.select()" id="share-link">
            <button type="button" class="button" onclick="navigator.clipboard.writeText(document.getElementById('share-link').value); this.textContent = @js(__('app.share.copied'))">{{ __('app.share.copy') }}</button>
        </div>
        <p class="small">{{ __('app.share.code') }}: <strong class="code">{{ $deck->share_code }}</strong></p>
        @if ($deck->members->isNotEmpty())
            <h3 class="small muted">{{ trans_choice('app.share.members', $deck->members->count(), ['count' => $deck->members->count()]) }}</h3>
            @foreach ($deck->members as $member)
                <div class="mini-row">
                    <span>{{ $member->name }} <span class="small muted">{{ '@'.$member->username }}</span></span>
                    <form method="post" action="{{ route('decks.members.destroy', [$deck, $member]) }}" onsubmit="return confirm(@js(__('app.share.confirm_remove')))">
                        @csrf @method('DELETE')
                        <button class="button button-small button-danger">{{ __('app.share.remove') }}</button>
                    </form>
                </div>
            @endforeach
        @endif
        <form method="post" action="{{ route('decks.unshare', $deck) }}" class="share-off">
            @csrf @method('DELETE')
            <button class="button button-small">{{ __('app.share.stop') }}</button>
        </form>
    @else
        <p class="muted small">{{ __('app.share.intro') }}</p>
        <form method="post" action="{{ route('decks.share', $deck) }}">
            @csrf
            <button class="button button-primary" @disabled(! $deck->isPlayable())>{{ __('app.share.start') }}</button>
        </form>
    @endif
</section>
