@extends('layouts.app')

@section('title', $classroom->name)

@section('content')
    <p><a href="{{ route('classes.index') }}">&larr; {{ __('app.classes.title') }}</a></p>

    <section class="card play-banner">
        <div>
            <span class="badge badge-ready">{{ __('app.classes.lecturer_badge') }}</span>
            <h1>{{ $classroom->name }}</h1>
            <p class="muted small">{{ trans_choice('app.classes.count_students', $students->count(), ['count' => $students->count()]) }} · {{ trans_choice('app.classes.count_decks', $classroom->decks->count(), ['count' => $classroom->decks->count()]) }}</p>
        </div>
        <div class="class-code">
            <span class="small muted">{{ __('app.classes.code') }}</span>
            <strong class="code big-code">{{ $classroom->code }}</strong>
        </div>
    </section>

    <section class="card">
        <h2>🔗 {{ __('app.classes.invite') }}</h2>
        <p class="muted small">{{ __('app.classes.invite_hint') }}</p>
        <div class="share-row">
            <input type="text" readonly value="{{ route('classes.join.link', $classroom->code) }}" onclick="this.select()" id="class-link">
            <button type="button" class="button" onclick="navigator.clipboard.writeText(document.getElementById('class-link').value); this.textContent = @js(__('app.share.copied'))">{{ __('app.share.copy') }}</button>
        </div>
    </section>

    <section class="card">
        <h2>📚 {{ __('app.classes.decks') }}</h2>
        @forelse ($classroom->decks as $deck)
            <div class="mini-row">
                <a href="{{ route('decks.show', $deck) }}"><strong>{{ $deck->title }}</strong></a>
                <form method="post" action="{{ route('classes.decks.destroy', [$classroom, $deck]) }}" onsubmit="return confirm(@js(__('app.classes.confirm_remove_deck')))">
                    @csrf @method('DELETE')
                    <button class="button button-small button-danger">{{ __('app.share.remove') }}</button>
                </form>
            </div>
        @empty
            <p class="muted small">{{ __('app.classes.no_decks') }}</p>
        @endforelse
        @if ($available->isNotEmpty())
            <form method="post" action="{{ route('classes.decks.store', $classroom) }}" class="row add-deck">
                @csrf
                <select name="deck_id" required>
                    @foreach ($available as $deck)
                        <option value="{{ $deck->id }}">{{ $deck->title }}</option>
                    @endforeach
                </select>
                <button class="button button-primary">+ {{ __('app.classes.add_deck') }}</button>
            </form>
            @error('deck_id')<p class="field-error">{{ $message }}</p>@enderror
        @elseif ($classroom->decks->isEmpty())
            <p class="small"><a href="{{ route('decks.create') }}">{{ __('app.classes.upload_first') }} &rarr;</a></p>
        @endif
    </section>

    <section class="card">
        <div class="row between">
            <h2>📊 {{ __('app.classes.scores') }}</h2>
            @if ($students->isNotEmpty() && $classroom->decks->isNotEmpty())
                <a class="button button-small" href="{{ route('classes.export', $classroom) }}">⬇ {{ __('app.classes.export') }}</a>
            @endif
        </div>
        @if ($students->isEmpty())
            <p class="muted small">{{ __('app.classes.no_students') }}</p>
        @else
            <p class="muted small">{{ __('app.classes.scores_hint') }}</p>
            <div class="table-scroll">
                <table class="list score-table">
                    <thead>
                        <tr>
                            <th>{{ __('app.classes.student') }}</th>
                            @foreach ($classroom->decks as $deck)
                                <th title="{{ $deck->title }}">{{ \Illuminate\Support\Str::limit($deck->title, 24) }}</th>
                            @endforeach
                            <th>{{ __('app.classes.average') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($students as $student)
                            @php
                                $scores = $classroom->decks->map(fn ($d) => $best[$student->id][$d->id] ?? null);
                                $played = $scores->filter();
                            @endphp
                            <tr>
                                <td><strong>{{ $student->name }}</strong> <span class="small muted">{{ '@'.$student->username }}</span></td>
                                @foreach ($scores as $play)
                                    <td class="center">
                                        @if ($play)
                                            <span @class(['pct', 'pct-good' => $play->percent() >= 80, 'pct-low' => $play->percent() < 50])>{{ $play->percent() }}%</span>
                                            <x-stars :count="$play->stars" size="sm" />
                                        @else
                                            <span class="muted">–</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="center"><strong>{{ $played->isEmpty() ? '–' : round($played->avg(fn ($p) => $p->percent())).'%' }}</strong></td>
                                <td>
                                    <form method="post" action="{{ route('classes.students.destroy', [$classroom, $student]) }}" onsubmit="return confirm(@js(__('app.share.confirm_remove')))">
                                        @csrf @method('DELETE')
                                        <button class="button button-small button-danger" title="{{ __('app.share.remove') }}">×</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <div class="row danger-zone">
        <form method="post" action="{{ route('classes.destroy', $classroom) }}" onsubmit="return confirm(@js(__('app.classes.confirm_delete')))">
            @csrf @method('DELETE')
            <button class="button button-danger">{{ __('app.classes.delete') }}</button>
        </form>
    </div>
@endsection
