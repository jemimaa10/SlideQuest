# SlideQuest website

Laravel app where students turn their lecture slides into the SlideQuest game:

1. **Log in** with a username or an email (or register).
2. **Upload** a .pptx. A queued job reads every slide and Gemini writes definitions,
   sequences, categories and multiple-choice questions (`app/Pipeline/`).
3. **Check** the questions on the deck page, fix or remove them, then press **Play**.
4. Pick a map (the campus building or the research station), then the Godot game
   runs in the page with those questions. When the boss is beaten
   the game sends the score, and the deck shows up in the **History**.

## Setup

Needs PHP 8.2+ with the `zip`, `pdo_sqlite`, `dom` and `fileinfo` extensions, and Composer.
(In XAMPP, `zip` is off by default: remove the `;` before `extension=zip` in `C:\xampp\php\php.ini`.)

```
cd backend
composer install
copy .env.example .env
php artisan key:generate
type nul > database\database.sqlite
php artisan migrate --seed
```

The seeder makes a demo account: username `demo` (or `demo@slidequest.test`), password `password`.

Put a Gemini API key in `.env` (free from https://aistudio.google.com/apikey):

```
GEMINI_API_KEY=your-key
GEMINI_MODEL=gemini-flash-lite-latest
GEMINI_FALLBACK_MODEL=gemini-flash-latest
```

Without a key the app still works, using simple rules, and says so on each deck.

How the AI step is kept quick: Flash-Lite answers in seconds (Flash can take minutes
when it is busy), thinking is switched off (`GEMINI_THINKING_BUDGET=0`), and every part
of a deck is sent at the same time (`GEMINI_CONCURRENCY`, 4 by default). When Gemini is
busy (503) or over quota (429) a part is asked again after 3, 8 and 15 seconds, from the
third try on with the fallback model. A part that still fails leaves a warning on the
deck instead of failing it, unless every part failed.

Build the browser version of the game once (from the project folder, needs Godot 4.8
with its export templates):

```
tools\export_web.cmd
```

## Run

Two terminals:

```
php artisan serve              # http://127.0.0.1:8000
php artisan queue:work         # processes uploaded decks
```

No deck at hand? `php artisan slidequest:sample-deck` writes a small Stack and Queue
.pptx to `storage/app/`.

## Where each Laravel topic is

| Topic | Where |
|---|---|
| Routes & views | `routes/web.php` (named routes, `guest` / `auth` groups, a resource route, `whereIn`), `routes/api.php` (`{play:token}` binding); views in `resources/views/` |
| Blade | Layouts `layouts/app` and `layouts/guest` (`@yield`, `@section`, `@stack`), partials (`@include`), components `components/field`, `stars`, `status-badge`, `stat`, plus `@auth`, `@forelse`, `@error`, `@class`, `@selected`, `@csrf`, `@method` |
| Controllers | `app/Http/Controllers/`: `Auth/LoginController`, `Auth/RegisterController`, `DashboardController` and `LocaleController` (invokable), `DeckController` (resource), `PlayController`, `HistoryController`, `ProfileController`, `Api/PlayApiController` |
| Migrations & Eloquent ORM | `database/migrations/` (create tables, add columns, foreign keys, a data change in `..._add_user_to_decks_table`); models `User`, `Profile`, `Deck`, `Play` with casts, a scope (`Play::finished()`), a `creating` hook and `withCount` / `paginate` queries |
| One-to-one | `User::profile()` hasOne `Profile`, `Profile::user()` belongsTo; `Deck::lastPlay()` hasOne of many |
| One-to-many | `User::decks()`, `User::plays()`, `Deck::plays()` hasMany, with the belongsTo on the other side |
| Form processing | Login, register, upload (file), review form with arrays of rows, choosing a map (radio cards), profile, password, deck search/filter (GET) |
| CRUD | Decks: create (upload), read (list, page), update (review), delete. History: read, delete. Profile: read, update |
| Validation | Form Requests in `app/Http/Requests/` (`LoginRequest`, `RegisterRequest`, `StoreDeckRequest`, `UpdateDeckRequest`, `UpdateProfileRequest`, `StorePlayRequest` (the map must be one in `config/slidequest.php`), `FinishPlayRequest`), `validateWithBag` for the password, custom messages and attribute names |
| Localization | `lang/en/app.php`, `lang/id/*.php` (app, auth, pagination, validation); `__()` and `trans_choice()` in views; the ID / EN switch |
| Session | Flash messages (`with('status')`), the chosen language (`session('locale')`), `regenerate()` on login, `invalidate()` on logout, "keep me logged in", `last_play_id` |
| Middleware | `app/Http/Middleware/SetLocale.php` (added to the `web` group), `EnsureOwner.php` (alias `owner`, used as `owner:deck` and `owner:play`), plus `auth`, `guest` and `throttle`; registered in `bootstrap/app.php` |
| Authentication | Manual login with `Auth::attempt` on username or email, `Auth::login` after registering, logout, remember me, rate limiting with `RateLimiter`, `current_password` check, hashed passwords |

## Database

| Table | What it holds |
|---|---|
| `users` | Account: username, name, email, password |
| `profiles` | One per user: campus, major, bio, language |
| `decks` | Uploaded slides, their text and the generated game pack; belongs to a user |
| `plays` | One per game: map, token, status (`playing` / `finished`), score, stars, per-computer results; belongs to a user and a deck |

## API (called by the game in the browser)

The play page loads `public/game/index.html?play=TOKEN&map=MAP`. The maps on offer
are listed in `config/slidequest.php` (`maps`), with a preview picture in `public/img/maps/`. The token, made when the
user presses Play, stands in for the login.

| Route | Does |
|---|---|
| `GET /api/plays/{token}` | The game pack: `{id, deck, language, items, player}`, same format as the game's `data/sample_pack.json`. 410 once the game is finished. |
| `POST /api/plays/{token}/finish` | Body `{correct, total, results: [{room, mode, correct, total}]}`. Marks the game finished, returns `{stars, history_url}`. |

Item types: `definition {term, definition, slide}`, `sequence {title, steps[], slide}`,
`category {groups: {name: [items]}, slide}`, `mcq {question, answer, distractors[], slide}`.

## Tests

```
php artisan test
```

Covers the parser, cleaner, validator and both extractors, plus login with username
or email, registration, the login limit, profiles, uploading and reviewing decks,
other users being turned away, the play API and the history, and the language switch.

## Not done yet

- PDF decks and picture-only slides (would need text from images).
- Old .ppt files (save them as .pptx first).
- Password reset by email.
