# SlideQuest backend

Laravel app that turns a lecture deck (.pptx) into a game pack for SlideQuest:

1. **Upload** a .pptx on the decks page.
2. **Parse** each slide's title, text, tables and speaker notes (`app/Pipeline/PptxParser.php`).
3. **Clean**: drop agenda, thank-you, reference and picture-only slides, then split the rest into chunks (`SlideCleaner.php`).
4. **Extract** definitions, sequences, categories and multiple-choice questions, one Gemini request per chunk with a JSON schema (`Extractors/GeminiExtractor.php`). Without an API key, simple rules are used instead (`Extractors/HeuristicExtractor.php`).
5. **Validate** in code: required fields, valid slide numbers, no duplicates, and answers that appear in the slides (`PackValidator.php`).
6. **Review**: fix or remove items on the deck page, then publish.
7. The game reads published decks from the **API**.

The work runs in a queued job (`app/Jobs/ProcessDeck.php`), so uploads return at once.

## Setup

Needs PHP 8.2+ with the `zip`, `pdo_sqlite`, `dom` and `fileinfo` extensions, and Composer.
(In XAMPP, `zip` is off by default: remove the `;` before `extension=zip` in `C:\xampp\php\php.ini`.)

```
cd backend
composer install
copy .env.example .env
php artisan key:generate
type nul > database\database.sqlite
php artisan migrate
```

Put a Gemini API key in `.env` (free from https://aistudio.google.com/apikey):

```
GEMINI_API_KEY=your-key
GEMINI_MODEL=gemini-flash-latest
```

Without a key the app still works, using the simple rules, and says so on each deck.

## Run

Two terminals:

```
php artisan serve              # http://127.0.0.1:8000
php artisan queue:work         # processes uploaded decks
```

Open http://127.0.0.1:8000, upload a deck, review, publish. Then start the game:
its title screen lists the published decks.

No deck at hand? `php artisan slidequest:sample-deck` writes a small Stack and Queue
.pptx to `storage/app/` (made for testing; PowerPoint itself may not open it).

## API (read by the game)

| Route | Returns |
|---|---|
| `GET /api/packs` | Published decks: `[{id, deck, language, items, published_at}]` |
| `GET /api/packs/{id}` | The game pack: `{id, deck, language, items: [...]}`, same format as the game's `data/sample_pack.json`. 404 unless published. |

Item types: `definition {term, definition, slide}`, `sequence {title, steps[], slide}`,
`category {groups: {name: [items]}, slide}`, `mcq {question, answer, distractors[], slide}`.

## Tests

```
php artisan test
```

Covers the parser, cleaner, validator, both extractors (Gemini through a faked HTTP
client, so no key or network is needed) and the whole upload, review, publish and API flow.

## Not done yet

- PDF decks and picture-only slides (would need text from images).
- Old .ppt files (save them as .pptx first).
- Accounts and per-class sharing; anyone who can open the site can upload and publish.
