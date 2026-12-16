@extends('layouts.app')

@section('title', $deck->title)

@if ($deck->isWorking() && ! $deck->isStuck())
    @push('head')
        <meta http-equiv="refresh" content="3">
    @endpush
@endif

@section('content')
    <p><a href="{{ route('decks.index') }}">&larr; {{ __('app.decks.my_decks') }}</a></p>

    @if ($deck->isStuck())
        {{-- the job died without saying so: let the owner try again or delete --}}
        <section class="card">
            <h1>{{ $deck->title }}</h1>
            <p class="notice notice-bad">{{ __('app.decks.stuck') }}</p>
            @if ($deck->isOwnedBy(auth()->user()))
                <div class="row">
                    <form method="post" action="{{ route('decks.retry', $deck) }}">
                        @csrf
                        <button class="button button-primary">{{ __('app.decks.try_again') }}</button>
                    </form>
                    <form method="post" action="{{ route('decks.destroy', $deck) }}" onsubmit="return confirm(@js(__('app.decks.confirm_delete')))">
                        @csrf @method('DELETE')
                        <button class="button">{{ __('app.decks.delete') }}</button>
                    </form>
                </div>
            @endif
        </section>
    @elseif ($deck->isWorking())
        <section class="card center">
            <h1>{{ $deck->title }}</h1>
            <div class="loader"></div>
            @if ($deck->status === \App\Models\Deck::QUEUED && $deck->retry_at)
                {{-- the AI was busy: the queue tries again by itself --}}
                <p class="working">{{ __('app.decks.ai_busy') }}</p>
                <p class="muted small">{{ __('app.decks.ai_busy_hint', ['minutes' => max(1, (int) ceil(now()->diffInSeconds($deck->retry_at, false) / 60))]) }}</p>
            @else
                <p class="working">{{ __('app.decks.working') }}</p>
                {{-- the queue:work tip is for whoever runs the site on their own computer --}}
                <p class="muted small">{{ app()->isLocal() ? __('app.decks.working_hint') : __('app.decks.working_wait') }}</p>
            @endif
        </section>
    @elseif ($deck->status === \App\Models\Deck::FAILED)
        <section class="card">
            <h1>{{ $deck->title }}</h1>
            <p class="notice notice-bad">{{ $deck->error }}</p>
            <div class="row">
                <form method="post" action="{{ route('decks.retry', $deck) }}">
                    @csrf
                    <button class="button button-primary">{{ __('app.decks.try_again') }}</button>
                </form>
                <form method="post" action="{{ route('decks.destroy', $deck) }}" onsubmit="return confirm(@js(__('app.decks.confirm_delete')))">
                    @csrf @method('DELETE')
                    <button class="button">{{ __('app.decks.delete') }}</button>
                </form>
            </div>
        </section>
    @else
        @php
            $definitions = $deck->itemsOfType('definition');
            $sequences = $deck->itemsOfType('sequence');
            $categories = $deck->itemsOfType('category');
            $questions = $deck->itemsOfType('mcq');
        @endphp

        <section class="card play-banner">
            <div>
                <x-status-badge :status="$deck->status" />
                <h1>{{ $deck->title }}</h1>
                <p class="muted small">{{ __('app.decks.meta', ['file' => $deck->original_name, 'slides' => count($deck->slides ?? []), 'extractor' => $deck->extractor]) }}</p>
                <p class="counts">
                    {{ __('app.review.counts', ['d' => count($definitions), 's' => count($sequences), 'c' => count($categories), 'q' => count($questions)]) }}
                </p>
            </div>
            @if ($deck->isPlayable())
                <a class="button button-play button-big" href="{{ route('plays.create', $deck) }}">▶ {{ __('app.play.play_now') }}</a>
            @endif
        </section>

        @include('partials.resume')

        @if ($deck->plays->isNotEmpty())
            <section class="card">
                <h2>{{ __('app.decks.recent_plays') }}</h2>
                @foreach ($deck->plays as $play)
                    <a class="mini-row link-row" href="{{ route('history.show', $play) }}">
                        <span>{{ $play->finished_at->translatedFormat('d M Y, H:i') }}</span>
                        <span>{{ $play->correct }}/{{ $play->total }} <x-stars :count="$play->stars" size="sm" /></span>
                    </a>
                @endforeach
            </section>
        @endif

        <div class="grid-2 align-start">
            @include('partials.share-card')
            @include('partials.leaderboard')
        </div>

        <form method="post" action="{{ route('decks.update', $deck) }}" class="review">
            @csrf @method('PUT')

            <section class="card">
                <h2>{{ __('app.review.heading') }}</h2>
                <x-field name="title" :label="__('app.review.title_in_game')" :value="$deck->title" required />
                <p class="muted small">{{ __('app.review.intro') }}</p>
                @if (! empty($deck->warnings))
                    <ul class="warnings">
                        @foreach ($deck->warnings as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card">
                <h2>{{ __('app.review.definitions') }} <span class="muted small">{{ __('app.review.definitions_hint') }}</span></h2>
                @foreach (array_merge($definitions, [[]]) as $i => $item)
                    <div class="item {{ empty($item) ? 'item-new' : '' }}">
                        <input class="w-term" name="definitions[{{ $i }}][term]" value="{{ $item['term'] ?? '' }}" placeholder="{{ __('app.review.term') }}">
                        <input class="w-grow" name="definitions[{{ $i }}][definition]" value="{{ $item['definition'] ?? '' }}" placeholder="{{ __('app.review.definition') }}">
                        @include('decks.partials.slide-and-remove', ['group' => 'definitions', 'i' => $i, 'item' => $item])
                    </div>
                @endforeach
            </section>

            <section class="card">
                <h2>{{ __('app.review.sequences') }} <span class="muted small">{{ __('app.review.sequences_hint') }}</span></h2>
                @foreach (array_merge($sequences, [[]]) as $i => $item)
                    <div class="item {{ empty($item) ? 'item-new' : '' }}">
                        <div class="w-grow stack">
                            <input name="sequences[{{ $i }}][title]" value="{{ $item['title'] ?? '' }}" placeholder="{{ __('app.review.process') }}">
                            <textarea name="sequences[{{ $i }}][steps]" rows="4" placeholder="{{ __('app.review.steps_placeholder') }}">{{ implode("\n", $item['steps'] ?? []) }}</textarea>
                        </div>
                        @include('decks.partials.slide-and-remove', ['group' => 'sequences', 'i' => $i, 'item' => $item])
                    </div>
                @endforeach
            </section>

            <section class="card">
                <h2>{{ __('app.review.categories') }} <span class="muted small">{{ __('app.review.categories_hint') }}</span></h2>
                @foreach (array_merge($categories, [[]]) as $i => $item)
                    @php
                        $groupLines = [];
                        foreach ($item['groups'] ?? [] as $name => $members) {
                            $groupLines[] = $name.': '.implode(', ', $members);
                        }
                    @endphp
                    <div class="item {{ empty($item) ? 'item-new' : '' }}">
                        <textarea class="w-grow" name="categories[{{ $i }}][groups]" rows="3" placeholder="Stack: push, pop&#10;Queue: enqueue, dequeue">{{ implode("\n", $groupLines) }}</textarea>
                        @include('decks.partials.slide-and-remove', ['group' => 'categories', 'i' => $i, 'item' => $item])
                    </div>
                @endforeach
            </section>

            <section class="card">
                <h2>{{ __('app.review.questions') }} <span class="muted small">{{ __('app.review.questions_hint') }}</span></h2>
                @foreach (array_merge($questions, [[]]) as $i => $item)
                    <div class="item {{ empty($item) ? 'item-new' : '' }}">
                        <div class="w-grow stack">
                            <input name="questions[{{ $i }}][question]" value="{{ $item['question'] ?? '' }}" placeholder="{{ __('app.review.question') }}">
                            <div class="row">
                                <input class="w-grow" name="questions[{{ $i }}][answer]" value="{{ $item['answer'] ?? '' }}" placeholder="{{ __('app.review.answer') }}">
                                <textarea class="w-grow" name="questions[{{ $i }}][distractors]" rows="3" placeholder="{{ __('app.review.distractors_placeholder') }}">{{ implode("\n", $item['distractors'] ?? []) }}</textarea>
                            </div>
                        </div>
                        @include('decks.partials.slide-and-remove', ['group' => 'questions', 'i' => $i, 'item' => $item])
                    </div>
                @endforeach
            </section>

            <div class="actions">
                <button type="submit" name="action" value="save" class="button">{{ __('app.review.save') }}</button>
                <button type="submit" name="action" value="play" class="button button-play">▶ {{ __('app.review.save_and_play') }}</button>
            </div>
        </form>

        <section class="card">
            <h2>{{ __('app.review.slides') }} <span class="muted small">{{ __('app.review.slides_hint') }}</span></h2>
            @foreach ($deck->slides ?? [] as $slide)
                <details class="slide">
                    <summary><strong>{{ __('app.review.slide') }} {{ $slide['number'] }}</strong> {{ $slide['title'] ?: __('app.review.no_title') }}</summary>
                    @if (empty($slide['lines']))
                        <p class="muted small">{{ __('app.review.no_text') }}</p>
                    @else
                        <ul>
                            @foreach ($slide['lines'] as $line)
                                <li>{{ $line }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if (! empty($slide['notes']))
                        <p class="muted small">{{ __('app.review.notes') }}: {{ $slide['notes'] }}</p>
                    @endif
                </details>
            @endforeach
        </section>

        <div class="row danger-zone">
            <form method="post" action="{{ route('decks.retry', $deck) }}" onsubmit="return confirm(@js(__('app.decks.confirm_regenerate')))">
                @csrf
                <button class="button">{{ __('app.decks.regenerate') }}</button>
            </form>
            <form method="post" action="{{ route('decks.destroy', $deck) }}" onsubmit="return confirm(@js(__('app.decks.confirm_delete')))">
                @csrf @method('DELETE')
                <button class="button button-danger">{{ __('app.decks.delete') }}</button>
            </form>
        </div>
    @endif
@endsection
