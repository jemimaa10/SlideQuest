<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessDeck;
use App\Models\Deck;
use App\Pipeline\DeckPipeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** Upload decks, review the generated items, publish them for the game. */
class DeckController extends Controller
{
    public function index(): View
    {
        return view('decks.index', ['decks' => Deck::latest()->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'deck' => ['required', 'file', 'extensions:pptx', 'max:'.config('slidequest.max_upload_kb')],
            'title' => ['nullable', 'string', 'max:150'],
        ], [
            'deck.extensions' => 'Upload a .pptx file. Old .ppt files and PDFs are not supported yet.',
        ]);

        $file = $data['deck'];
        $title = trim($data['title'] ?? '') ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $deck = Deck::create([
            'title' => $title,
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $file->store('decks', 'local'),
            'status' => Deck::QUEUED,
        ]);
        ProcessDeck::dispatch($deck->id);

        return redirect()->route('decks.show', $deck);
    }

    public function show(Deck $deck): View
    {
        return view('decks.show', ['deck' => $deck]);
    }

    /** Save the review form; with action=publish also publish the pack. */
    public function update(Request $request, Deck $deck, DeckPipeline $pipeline): RedirectResponse
    {
        abort_unless($deck->isEditable(), 409, 'This deck is not ready for review.');

        $request->validate(['title' => ['required', 'string', 'max:150']]);
        $result = $pipeline->validator($deck->slides ?? [])->validate($this->itemsFromForm($request));
        $publish = $request->input('action') === 'publish';

        if ($publish && $result['items'] === []) {
            return back()->withErrors(['items' => 'Add at least one item before publishing.']);
        }

        $deck->update([
            'title' => $request->input('title'),
            'pack' => $pipeline->pack($request->input('title'), $deck->slides ?? [], $result['items']),
            'warnings' => $result['warnings'],
            'status' => $publish || $deck->status === Deck::PUBLISHED ? Deck::PUBLISHED : Deck::REVIEW,
            'published_at' => $publish ? now() : $deck->published_at,
        ]);

        $message = $publish ? 'Published. The game can load this deck now.' : 'Saved.';

        return redirect()->route('decks.show', $deck)->with('status', $message);
    }

    public function unpublish(Deck $deck): RedirectResponse
    {
        if ($deck->status === Deck::PUBLISHED) {
            $deck->update(['status' => Deck::REVIEW, 'published_at' => null]);
        }

        return redirect()->route('decks.show', $deck)->with('status', 'Unpublished. The game no longer lists this deck.');
    }

    public function retry(Deck $deck): RedirectResponse
    {
        abort_if($deck->isWorking(), 409, 'This deck is already being processed.');
        $deck->update(['status' => Deck::QUEUED, 'error' => null]);
        ProcessDeck::dispatch($deck->id);

        return redirect()->route('decks.show', $deck);
    }

    public function destroy(Deck $deck): RedirectResponse
    {
        Storage::disk('local')->delete($deck->file_path);
        $deck->delete();

        return redirect()->route('decks.index')->with('status', 'Deck deleted.');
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
