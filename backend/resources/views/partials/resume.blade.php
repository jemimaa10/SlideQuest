{{-- A game left halfway: carry on where it stopped. Needs $resume (a Play in progress). --}}
@if (! empty($resume))
    <section class="card resume-card">
        <div>
            <strong>{{ __('app.resume.title') }}</strong>
            <p class="muted small">
                {{ __('app.resume.detail', ['deck' => $resume->deck->title, 'done' => $resume->doneCount(), 'when' => $resume->updated_at->diffForHumans()]) }}
            </p>
        </div>
        <a class="button button-play" href="{{ route('plays.show', $resume) }}">▶ {{ __('app.resume.button') }}</a>
    </section>
@endif
