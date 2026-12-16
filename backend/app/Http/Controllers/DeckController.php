<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDeckRequest;
use App\Http\Requests\UpdateDeckRequest;
use App\Jobs\ProcessDeck;
use App\Models\Deck;
use App\Pipeline\DeckPipeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * The user's decks (CRUD): upload a .pptx, let the AI write the items, review and
 * fix them, delete. Every route that names a deck runs behind the `owner:deck` middleware.
 */
class DeckController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', Deck::STATUSES)],
        ]);

        $decks = $request->user()->decks()
            ->withCount(['plays as finished_plays_count' => fn ($q) => $q->finished()])
            ->with('lastPlay')
            ->when($filters['q'] ?? null, fn ($q, $text) => $q->where('title', 'like', '%'.$text.'%'))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('decks.index', [
            'decks' => $decks,
            'filters' => $filters,
            'shared' => $request->user()->sharedDecks()->whereNotNull('share_code')->with('user:id,name')->latest('deck_user.created_at')->get(),
        ]);
    }

    public function create(): View
    {
        return view('decks.create');
    }

    public function store(StoreDeckRequest $request): RedirectResponse
    {
        $file = $request->file('deck');
        $title = trim((string) $request->input('title')) ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        $deck = $request->user()->decks()->create([
            'title' => $title,
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $file->store('decks', 'local'),
            'status' => Deck::QUEUED,
        ]);
        ProcessDeck::dispatch($deck->id);

        return redirect()->route('decks.show', $deck)->with('status', __('app.decks.uploaded'));
    }

    /** The owner reviews and edits; someone it was shared with sees it read-only. */
    public function show(Request $request, Deck $deck): View
    {
        $user = $request->user();
        $deck->load(['plays' => fn ($q) => $q->where('user_id', $user->id)->finished()->latest('finished_at')->take(5)]);
        $resume = $user->plays()->inProgress()->where('deck_id', $deck->id)->with('deck')->latest('updated_at')->first();
        if (! $deck->isOwnedBy($user)) {
            return view('decks.shared', ['deck' => $deck, 'leaderboard' => $deck->leaderboard(), 'resume' => $resume]);
        }
        $deck->load('members:id,name,username');

        return view('decks.show', ['deck' => $deck, 'leaderboard' => $deck->leaderboard(), 'resume' => $resume]);
    }

    /** Save the review form; with action=play, start a game on the saved deck too. */
    public function update(UpdateDeckRequest $request, Deck $deck, DeckPipeline $pipeline): RedirectResponse
    {
        abort_unless($deck->isEditable(), 409, __('app.decks.not_ready'));

        $result = $pipeline->validator($deck->slides ?? [])->validate($this->itemsFromForm($request));
        $play = $request->input('action') === 'play';

        if ($play && $result['items'] === []) {
            return back()->withInput()->withErrors(['items' => __('app.review.need_items')]);
        }

        $deck->update([
            'title' => $request->input('title'),
            'pack' => $pipeline->pack($request->input('title'), $deck->slides ?? [], $result['items']),
            'warnings' => $result['warnings'],
            'status' => Deck::READY,
        ]);

        if ($play) {
            return redirect()->route('plays.create', $deck)->with('status', __('app.review.saved'));
        }

        return redirect()->route('decks.show', $deck)->with('status', __('app.review.saved'));
    }

    public function retry(Request $request, Deck $deck): RedirectResponse
    {
        abort_if($deck->isWorking() && ! $deck->isStuck(), 409, __('app.decks.already_working'));
        // generating again uses the AI quota too
        $limit = (int) config('slidequest.hourly_regenerate_limit');
        $key = 'regenerate:'.$request->user()->id;
        if ($limit > 0 && RateLimiter::tooManyAttempts($key, $limit)) {
            return back()->withErrors(['deck' => __('app.decks.regenerate_limit', ['minutes' => ceil(RateLimiter::availableIn($key) / 60)])]);
        }
        // check and claim in one query, so two clicks at once queue one job, not two
        // (a stuck deck, whose job died long ago, may be claimed too; one waiting for its
        // next try at a busy AI is not stuck, see Deck::isStuck)
        $cutoff = now()->subMinutes(Deck::STUCK_MINUTES);
        $claimed = Deck::whereKey($deck->id)
            ->where(fn ($q) => $q->whereNotIn('status', [Deck::QUEUED, Deck::PROCESSING])
                ->orWhere(fn ($q) => $q->where('updated_at', '<', $cutoff)
                    ->where(fn ($q) => $q->whereNull('retry_at')->orWhere('retry_at', '<', $cutoff))))
            ->update(['status' => Deck::QUEUED, 'error' => null, 'retry_at' => null, 'updated_at' => now()]);
        abort_if($claimed === 0, 409, __('app.decks.already_working'));
        RateLimiter::hit($key, 3600);
        ProcessDeck::dispatch($deck->id);

        return redirect()->route('decks.show', $deck);
    }

    public function destroy(Deck $deck): RedirectResponse
    {
        Storage::disk('local')->delete($deck->file_path);
        $deck->delete();

        return redirect()->route('decks.index')->with('status', __('app.decks.deleted', ['title' => $deck->title]));
    }

    /**
     * Items from the review form, in game pack format. Rows with "remove"
     * ticked or left empty are skipped.
     *
     * @return array<int, array<string, mixed>>
     */
    private function itemsFromForm(Request $request): array
    {
        $items = [];
        $rows = fn (string $name) => array_filter(
            (array) $request->input($name, []),
            fn ($row) => is_array($row) && empty($row['remove']),
        );
        $lines = fn (?string $text) => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $text) ?: [])));

        foreach ($rows('definitions') as $row) {
            if (trim($row['term'] ?? '') !== '' || trim($row['definition'] ?? '') !== '') {
                $items[] = ['type' => 'definition', 'term' => $row['term'] ?? '', 'definition' => $row['definition'] ?? '', 'slide' => $row['slide'] ?? null];
            }
        }
        foreach ($rows('sequences') as $row) {
            if (trim($row['title'] ?? '') !== '' || trim($row['steps'] ?? '') !== '') {
                $items[] = ['type' => 'sequence', 'title' => $row['title'] ?? '', 'steps' => $lines($row['steps'] ?? ''), 'slide' => $row['slide'] ?? null];
            }
        }
        foreach ($rows('categories') as $row) {
            $groups = [];
            foreach ($lines($row['groups'] ?? '') as $line) {
                [$name, $members] = array_pad(explode(':', $line, 2), 2, '');
                $groups[trim($name)] = array_values(array_filter(array_map('trim', explode(',', $members))));
            }
            if ($groups !== []) {
                $items[] = ['type' => 'category', 'groups' => $groups, 'slide' => $row['slide'] ?? null];
            }
        }
        foreach ($rows('questions') as $row) {
            if (trim($row['question'] ?? '') !== '' || trim($row['answer'] ?? '') !== '') {
                $items[] = ['type' => 'mcq', 'question' => $row['question'] ?? '', 'answer' => $row['answer'] ?? '', 'distractors' => $lines($row['distractors'] ?? ''), 'slide' => $row['slide'] ?? null];
            }
        }

        return $items;
    }
}
