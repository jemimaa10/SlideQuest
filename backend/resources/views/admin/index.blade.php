@extends('layouts.app')

@section('title', 'Admin')

@section('content')
    <section class="welcome">
        <div>
            <h1>{{ __('app.admin.title') }}</h1>
            <p class="muted">{{ __('app.admin.intro') }}</p>
        </div>
    </section>

    <section class="stats">
        <x-stat :label="__('app.admin.users')" :value="$stats['users'].' (+'.$stats['users_today'].')'" />
        <x-stat :label="__('app.admin.decks')" :value="$stats['decks'].' (+'.$stats['decks_today'].')'" />
        <x-stat :label="__('app.admin.ai_today')" :value="$stats['ai_decks_today']" />
        <x-stat :label="__('app.admin.plays')" :value="$stats['plays']" />
    </section>
    <p class="muted small">{{ __('app.admin.more', ['failed' => $stats['failed'], 'shared' => $stats['shared']]) }}</p>

    <div class="grid-2 align-start">
        <section class="card">
            <h2>{{ __('app.admin.users') }}</h2>
            <table class="list">
                <thead><tr><th>{{ __('app.auth.name') }}</th><th>{{ __('app.admin.decks') }}</th><th>{{ __('app.admin.plays') }}</th></tr></thead>
                <tbody>
                    @foreach ($users as $u)
                        <tr>
                            <td>
                                <strong>{{ $u->name }}</strong> @if ($u->is_admin) <span class="badge badge-review">admin</span> @endif
                                <div class="small muted">{{ '@'.$u->username }} · {{ $u->email }} · {{ $u->created_at->diffForHumans() }}{{ $u->google_id ? ' · Google' : '' }}</div>
                            </td>
                            <td>{{ $u->decks_count }}</td>
                            <td>{{ $u->plays_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $users->links('partials.pagination') }}
        </section>
        <section class="card">
            <h2>{{ __('app.admin.latest_decks') }}</h2>
            @foreach ($decks as $deck)
                <div class="mini-row">
                    <div>
                        <strong>{{ $deck->title }}</strong>
                        <div class="small muted">{{ $deck->user?->name ?? '–' }} · {{ $deck->extractor ?? '–' }} · {{ $deck->created_at->diffForHumans() }}</div>
                    </div>
                    <x-status-badge :status="$deck->status" />
                </div>
            @endforeach
        </section>
    </div>

    <section class="card">
        <div class="row between">
            <div>
                <h2>{{ __('app.admin.backups') }}</h2>
                <p class="muted small">{{ __('app.admin.backups_hint', ['keep' => \App\Support\Backups::KEEP]) }}</p>
            </div>
            <form method="post" action="{{ route('admin.backups.store') }}">
                @csrf
                <button class="button button-primary">{{ __('app.admin.backup_now') }}</button>
            </form>
        </div>
        @error('backup')<p class="notice notice-bad">{{ $message }}</p>@enderror
        @forelse ($backups as $backup)
            <div class="mini-row">
                <span>{{ $backup['name'] }} <span class="muted small">· {{ max(1, (int) round($backup['size'] / 1024)) }} KB · {{ \Illuminate\Support\Carbon::createFromTimestamp($backup['time'])->diffForHumans() }}</span></span>
                <a class="button button-small" href="{{ route('admin.backups.show', $backup['name']) }}">{{ __('app.admin.download') }}</a>
            </div>
        @empty
            <p class="muted">{{ __('app.admin.no_backups') }}</p>
        @endforelse
    </section>
@endsection
