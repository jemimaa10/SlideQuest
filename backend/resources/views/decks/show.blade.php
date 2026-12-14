@extends('layouts.app')

@section('title', $deck->title)

@if ($deck->isWorking())
    @push('head')
        <meta http-equiv="refresh" content="3">
    @endpush
@endif

@section('content')
    <p><a href="{{ route('decks.index') }}">&larr; All decks</a></p>

    @if ($deck->isWorking())
        <section class="card center">
            <h1>{{ $deck->title }}</h1>
            <p class="working">Reading the slides and writing questions…</p>
            <p class="muted small">
                This page refreshes by itself. If it stays here, make sure the queue worker is running
                (<code>php artisan queue:work</code>).
            </p>
        </section>
    @elseif ($deck->status === \App\Models\Deck::FAILED)
        <section class="card">
            <h1>{{ $deck->title }}</h1>
            <p class="notice notice-bad">{{ $deck->error }}</p>
            <div class="row">
                <form method="post" action="{{ route('decks.retry', $deck) }}">
                    @csrf
                    <button class="button button-primary">Try again</button>
                </form>
                <form method="post" action="{{ route('decks.destroy', $deck) }}" onsubmit="return confirm('Delete this deck?')">
                    @csrf @method('DELETE')
                    <button class="button">Delete</button>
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

        <form method="post" action="{{ route('decks.update', $deck) }}" class="review">
            @csrf @method('PUT')

            <section class="card">
                <div class="row between">
                    <div>
                        <span class="badge badge-{{ $deck->status }}">{{ $deck->status }}</span>
                        <span class="muted small">from {{ $deck->original_name }} · {{ count($deck->slides ?? []) }} slides · {{ $deck->extractor }}</span>
                    </div>
                    @if ($deck->status === \App\Models\Deck::PUBLISHED)
                        <a class="small" href="{{ url('/api/packs/'.$deck->id) }}" target="_blank">View game pack JSON</a>
                    @endif
                </div>
                <label class="title-field">
                    <span>Title shown in the game</span>
                    <input type="text" name="title" value="{{ old('title', $deck->title) }}" required>
                </label>
                <p class="counts">
                    {{ count($definitions) }} definitions · {{ count($sequences) }} sequences ·
                    {{ count($categories) }} categories · {{ count($questions) }} questions
                </p>
                <p class="muted small">
                    Check every item against the slides before publishing: AI can get facts wrong, and lecture
                    slides are often just keywords. Fix what is wrong, tick <em>remove</em> on what is useless,
                    and use the empty row at the end of each section to add your own.
                </p>
                @if (! empty($deck->warnings))
                    <ul class="warnings">
                        @foreach ($deck->warnings as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card">
                <h2>Definitions <span class="muted small">used by Term Match, Quick Quiz and the boss</span></h2>
                @foreach (array_merge($definitions, [[]]) as $i => $item)
                    <div class="item {{ empty($item) ? 'item-new' : '' }}">
                        <input class="w-term" name="definitions[{{ $i }}][term]" value="{{ $item['term'] ?? '' }}" placeholder="Term">
                        <input class="w-grow" name="definitions[{{ $i }}][definition]" value="{{ $item['definition'] ?? '' }}" placeholder="Definition">
                        @include('decks.partials.slide-and-remove', ['group' => 'definitions', 'i' => $i, 'item' => $item])
                    </div>
                @endforeach
            </section>

            <section class="card">
                <h2>Sequences <span class="muted small">Order Up: one step per line, in the right order</span></h2>
                @foreach (array_merge($sequences, [[]]) as $i => $item)
                    <div class="item {{ empty($item) ? 'item-new' : '' }}">
                        <div class="w-grow stack">
                            <input name="sequences[{{ $i }}][title]" value="{{ $item['title'] ?? '' }}" placeholder="Process name">
                            <textarea name="sequences[{{ $i }}][steps]" rows="4" placeholder="First step&#10;Second step&#10;Third step">{{ implode("\n", $item['steps'] ?? []) }}</textarea>
                        </div>
                        @include('decks.partials.slide-and-remove', ['group' => 'sequences', 'i' => $i, 'item' => $item])
                    </div>
                @endforeach
            </section>

            <section class="card">
                <h2>Categories <span class="muted small">Sort It Out: one group per line, "Group: item, item, item"</span></h2>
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
                <h2>Questions <span class="muted small">Quick Quiz and the boss: the answer, then 2 or 3 wrong options, one per line</span></h2>
                @foreach (array_merge($questions, [[]]) as $i => $item)
                    <div class="item {{ empty($item) ? 'item-new' : '' }}">
                        <div class="w-grow stack">
                            <input name="questions[{{ $i }}][question]" value="{{ $item['question'] ?? '' }}" placeholder="Question">
                            <div class="row">
                                <input class="w-grow" name="questions[{{ $i }}][answer]" value="{{ $item['answer'] ?? '' }}" placeholder="Right answer">
                                <textarea class="w-grow" name="questions[{{ $i }}][distractors]" rows="3" placeholder="Wrong option&#10;Wrong option&#10;Wrong option">{{ implode("\n", $item['distractors'] ?? []) }}</textarea>
                            </div>
                        </div>
                        @include('decks.partials.slide-and-remove', ['group' => 'questions', 'i' => $i, 'item' => $item])
                    </div>
                @endforeach
            </section>

            <div class="actions">
                <button type="submit" name="action" value="save" class="button">Save</button>
                <button type="submit" name="action" value="publish" class="button button-primary">
                    {{ $deck->status === \App\Models\Deck::PUBLISHED ? 'Save and keep published' : 'Save and publish' }}
                </button>
            </div>
        </form>

        <section class="card">
            <h2>Slides <span class="muted small">the text the items must come from</span></h2>
            @foreach ($deck->slides ?? [] as $slide)
                <details class="slide">
                    <summary><strong>Slide {{ $slide['number'] }}</strong> {{ $slide['title'] ?: '(no title)' }}</summary>
                    @if (empty($slide['lines']))
                        <p class="muted small">No text (pictures only, or a section title).</p>
                    @else
                        <ul>
                            @foreach ($slide['lines'] as $line)
                                <li>{{ $line }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if (! empty($slide['notes']))
                        <p class="muted small">Notes: {{ $slide['notes'] }}</p>
                    @endif
                </details>
            @endforeach
        </section>

        <div class="row danger-zone">
            @if ($deck->status === \App\Models\Deck::PUBLISHED)
                <form method="post" action="{{ route('decks.unpublish', $deck) }}">
                    @csrf
                    <button class="button">Unpublish</button>
                </form>
            @endif
            <form method="post" action="{{ route('decks.retry', $deck) }}" onsubmit="return confirm('Generate again? Your edits will be replaced.')">
                @csrf
                <button class="button">Generate again</button>
            </form>
            <form method="post" action="{{ route('decks.destroy', $deck) }}" onsubmit="return confirm('Delete this deck?')">
                @csrf @method('DELETE')
                <button class="button">Delete deck</button>
            </form>
        </div>
    @endif
@endsection
