@extends('layouts.app')

@section('title', 'Decks')

@section('content')
    <section class="card">
        <h1>Upload a deck</h1>
        <p class="muted">
            A .pptx from BINUSMaya. The text of each slide is turned into game items you can
            review before publishing. Slides that are only pictures are skipped.
        </p>
        <form method="post" action="{{ route('decks.store') }}" enctype="multipart/form-data" class="upload">
            @csrf
            <label>
                <span>Slides (.pptx)</span>
                <input type="file" name="deck" accept=".pptx" required>
            </label>
            <label>
                <span>Title <em>(optional, defaults to the file name)</em></span>
                <input type="text" name="title" value="{{ old('title') }}" placeholder="Data Structures, Session 5: Stack and Queue">
            </label>
            <button type="submit" class="button button-primary">Upload and generate</button>
        </form>
    </section>

    <section class="card">
        <h2>Decks</h2>
        @if ($decks->isEmpty())
            <p class="muted">Nothing uploaded yet.</p>
        @else
            <table class="list">
                <thead>
                    <tr><th>Title</th><th>Status</th><th>Items</th><th>Uploaded</th></tr>
                </thead>
                <tbody>
                    @foreach ($decks as $deck)
                        <tr>
                            <td><a href="{{ route('decks.show', $deck) }}">{{ $deck->title }}</a></td>
                            <td><span class="badge badge-{{ $deck->status }}">{{ $deck->status }}</span></td>
                            <td>{{ count($deck->items()) }}</td>
                            <td class="muted">{{ $deck->created_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <p class="muted small">The game reads published decks from <code>{{ url('/api/packs') }}</code>.</p>
    </section>
@endsection
