# SlideQuest: details

Everything that used to be in the READMEs besides setup.

## The game

A Godot game that turns lecture slides into a short adventure in a three-storey
campus building. You start in the lobby and ride the escalators between floors
to explore the rooms (library, cafe, computer lab, classroom, server room, roof
garden and more). Every computer runs a mini game built
from the slides; once all of them are done, the Exam Hall opens for the boss.
A round radar in the corner points to the computers, and M opens the full map.

The game is played on the SlideQuest website in `backend/` (Laravel): log in,
upload a .pptx, Gemini turns the slides into game items, you check them and press
Play. The game runs in the page, and when you beat the boss the result goes to
your history on the website. Played on its own (F5 in Godot), the game uses the
hand-written sample pack, `data/sample_pack.json`, which has the same format.

### Game modes

| Mode | Uses from the pack | How it plays |
|---|---|---|
| Term Match | `definition` items | Pair each term with its definition before the timer runs out; wrong pairs cost 5 seconds. |
| Order Up | `sequence` items | Tap two steps to swap them until the process is in order, then Check. |
| Sort It Out | `category` items | A card falls; send it to the right bin before it lands. Cards speed up. |
| Quick Quiz | `definition` and `mcq` items | Plain multiple choice; the fallback when a pack lacks content for a mode. |
| Boss Fight | `definition` and `mcq` items | Multiple choice with a boss health bar, 3 hearts, and a double-damage attack after 3 right answers in a row. |

After each computer the result screen shows stars, the score, and a
"see slide N" list for what was missed.

Each computer runs the mode of the room it stands in (`mode` in the map file).

### Game pack format

```json
{
  "deck": "Data Structures, Session 5: Stack and Queue",
  "language": "en",
  "items": [
    {"type": "definition", "term": "Stack", "definition": "...", "slide": 4},
    {"type": "sequence", "title": "...", "steps": ["...", "...", "..."], "slide": 9},
    {"type": "category", "groups": {"Stack": ["push", "pop"], "Queue": ["enqueue", "dequeue"]}, "slide": 11},
    {"type": "mcq", "question": "...", "answer": "Stack", "distractors": ["Queue", "Tree", "Graph"], "slide": 14}
  ]
}
```

`scripts/pack_builder.gd` turns a pack into the data each mode plays and
decides when a mode has too little content.

### Map format

A building is one JSON file in `data/maps/`. There are three:

| Map | What it is |
|---|---|
| `cs_building` | Computer Science Building: three floors, escalators, library, cafe, roof garden. |
| `science_lab` | Orbital Research Station: one floor packed with lab gear (benches, fume hoods, specimen tanks, sleep pods, a galley), the boss in the Reactor Core. |
| `library` | Central Library: two floors round an open reading hall (book stacks, media lab, cafe, study rooms, digital archive, roof terrace), the boss in the Rare Books Room. |

The website asks which map to play and opens the game with `?map=<id>`; on desktop
use `-- --map=<id>`. Both maps are made by
`python tools/make_map.py` (add `--preview` for a picture of each floor), which
draws rooms as shapes (rectangles, octagons, cut corners and unions of them),
puts walls round them and windows on the outside, and checks that everything
can be reached. Edit that script rather than the JSON.

- `levels`: one entry per floor (`name`, `short` such as `2F`, `rows`), ground floor first.
  `rows` is the floor as text, one character per 32x32 tile:
  `#` wall, `.` floor, `D` doorway, `:` opening to the floor below (glass railing round it),
  `^` / `V` escalator up / down, `@` player start, `C` computer, `B` boss terminal,
  `L` locked Exam Hall door, `n` a person (filled from `npcs`).
  Decorated walls: `W` window, `M` whiteboard, `T` TV, `K` clock, `O` poster, `E` glass entrance.
  Props: `u` desk with PC, `k` desk, `t` table, `c` coffee table, `h` office chair, `g` bench,
  `q` armchair, `S` bookshelf, `p` plant, `v` vending machine, `w` water dispenser,
  `r` counter, `m` espresso counter, `f` sofa, `x` server rack, `l` locker, `P` printer,
  `b` bin, `a` round table, `j` planter, `Y` parasol table, `i` info screen,
  `A` lab bench (flasks or a microscope), `H` fume hood, `F` sample fridge, `G` specimen tank,
  `N` sleep pod, `Q` galley counter (sink or stove), `R` holo table, `U` crates.
  Desks (`u`, `k`, `C`, `B`), tables, benches, shelves, counters, sofas, racks, planters,
  whiteboards, glass entrances and the Exam Hall door join with the same kind next to them
  on a row into one long piece.
- `rooms`: name, `level`, `at` (any cell inside it: the room is the floor reachable from
  there without crossing a wall or a doorway, so it can have any shape), floor type, the
  game `mode` its computer runs, and optionally `label` (where the map prints its name).
- `escalators`: `level` and `at` (top-left cell of a `^` or `V` footprint) and `to`
  (`[level, x, y]` where the ride ends). Up escalators are boarded at their south end,
  down ones at their north end.
- `npcs`: who stands on the `n` cells of each room, and what they say.
- `rugs`: `level`, `rect` `[x, y, w, h]` and `style` (`red`, `teal` or `gold`).
- `theme` (optional): `lab` draws walls, windows and the shared furniture in the
  station's white and teal (tiles named `lab/...` in the atlas) instead of the campus look.
- `lighting` (optional): `ambient` and `lamp` colours, `lamp_energy`, and `windows`:
  `sun` (sun shafts with dust) or `space` (a cold glow from the stars).
- `walkers`: students who walk round (`level`, `room` they start in, `name`), and
  `walker_lines`, one thing each of them says when you talk to them (E or a click).
  They wander their room and the rooms next door, wait for each other and for the
  player, and nobody walks through anybody (`scripts/walkers.gd`).

In the game the floors sit side by side in one grid; the camera keeps to the floor
the player is on, the radar shows how many computers wait upstairs and downstairs,
and the full map (M) shows one floor at a time.

Light and shadow come from `scripts/world_fx.gd` (ambient tone, ceiling lamps, sun
shafts with dust under windows, glowing screens and machines, a vignette) and from
the art: every prop casts a soft shadow (`assets/shadows.png`).

A map for another major is another file with its own rooms and props.

### Project layout

| Path | What it is |
|---|---|
| `scenes/main.tscn` | The only scene; everything else is built from code. |
| `scripts/main.gd` | Loads the map, movement, computers, NPCs, Exam Hall door, HUD, title and end screens. |
| `scripts/walkers.gd` | Students walking round the building, and what they say. |
| `scripts/world_fx.gd` | Lighting and atmosphere: ambient tone, lamps, sun shafts, glows, vignette. |
| `scripts/ui/` | The round radar, the full map view, and the circle mask shader. |
| `data/maps/` | Building maps (made by `tools/make_map.py`). |
| `data/config.json` | Where the website runs, for the desktop build. |
| `export_presets.cfg`, `tools/export_web.cmd` | The web export the website embeds. |
| `backend/` | The Laravel website: accounts, slides to game packs, review, play, history. Hidden from Godot by `.gdignore`. |
| `scripts/station_window.gd` | The window a computer opens: hosts a mode, then shows the result screen. |
| `scripts/modes/` | One script per game mode, all extending `mode_base.gd`. |
| `scripts/pack_builder.gd` | Game pack loading and per-mode data. |
| `scripts/sfx.gd` | Sound effects. |
| `assets/` | Placeholder pixel art; real sounds and music (see `assets/sfx/CREDITS.md`). |
| `tools/` | Generator for the placeholder art, and the self-test. |

### Placeholder art, and the sounds

`assets/tiles.png` (floors, 32x32), `assets/objects.png` (walls and props, 32x48: they rise
16 px over the cell above), `tiles.json` with the names of both, `assets/player.png`,
`assets/npcs.png` and `assets/ui/` are generated, not drawn. Rebuild them with:

```
python tools/make_placeholder_art.py
```

The sounds in `assets/sfx/` are real recordings, all CC0 or public domain; `assets/sfx/CREDITS.md`
says where each came from. To swap one, keep its file name.

To use real art, replace the files and keep the tile names in `tiles.json`
(the game looks tiles up by name) and the 3 walk frames of the player.

### Checks

Play the whole building without a window (checks every computer can be
reached, plays each one, then the boss):

```
<godot_console.exe> --headless --path . -s res://tools/selftest.gd
```

It prints each computer's score and `SELFTEST PASS` or `SELFTEST FAIL`.

Save a screenshot of a given screen and quit:

```
<godot_console.exe> --path . -- --shot=shot.png --shot-mode=term_match
```

Other options: `--shot-title`, `--shot-cell=X,Y[,LEVEL]` (stand somewhere first; level 0 is
the ground floor), `--shot-ride` (ride the first escalator),
`--shot-mode=order_up|sort|mcq|boss`, `--shot-result`, `--shot-map`,
`--shot-toast`, `--shot-end`.

### Not built yet

- Term Runner mode.
- More maps (one per major, with a few variants each).
- Real art, music, and a web export (the export needs `*.json` added to the
  non-resource files it includes, and the backend's address in `data/config.json`).
- PDF decks and picture-only slides in the backend.

## The website (backend/)

Laravel app where students turn their lecture slides into the SlideQuest game:

1. **Log in** with a username or an email (or register).
2. **Upload** a .pptx. A queued job reads every slide and Gemini writes definitions,
   sequences, categories and multiple-choice questions (`app/Pipeline/`).
3. **Check** the questions on the deck page, fix or remove them, then press **Play**.
4. Pick a map (the campus building or the research station), then the Godot game
   runs in the page with those questions. When the boss is beaten
   the game sends the score, and the deck shows up in the **History**.

### The AI step

How the AI step is kept quick: Flash-Lite answers in seconds (Flash can take minutes
when it is busy), thinking is switched off (`GEMINI_THINKING_BUDGET=0`), and every part
of a deck is sent at the same time (`GEMINI_CONCURRENCY`, 4 by default). When Gemini is
busy (503) or over quota (429) a part is asked again after 3, 8 and 15 seconds, from the
third try on with the fallback model. A part that still fails leaves a warning on the
deck instead of failing it, unless every part failed.

### Where each Laravel topic is

| Topic | Where |
|---|---|
| Routes & views | `routes/web.php` (named routes, `guest` / `auth` groups, a resource route, `whereIn`), `routes/api.php` (`{play:token}` binding); views in `resources/views/` |
| Blade | Layouts `layouts/app` and `layouts/guest` (`@yield`, `@section`, `@stack`), partials (`@include`), components `components/field`, `stars`, `status-badge`, `stat`, plus `@auth`, `@forelse`, `@error`, `@class`, `@selected`, `@csrf`, `@method` |
| Controllers | `app/Http/Controllers/`: `Auth/LoginController`, `Auth/RegisterController`, `DashboardController` and `LocaleController` (invokable), `DeckController` (resource), `PlayController`, `HistoryController`, `ProfileController`, `Api/PlayApiController` |
| Migrations & Eloquent ORM | `database/migrations/` (create tables, add columns, foreign keys, a data change in `..._add_user_to_decks_table`); models `User`, `Profile`, `Deck`, `Play` with casts, a scope (`Play::finished()`), a `creating` hook and `withCount` / `paginate` queries |
| One-to-one | `User::profile()` hasOne `Profile`, `Profile::user()` belongsTo; `Deck::lastPlay()` hasOne of many |
| One-to-many | `User::decks()`, `User::plays()`, `Deck::plays()` hasMany, with the belongsTo on the other side |
| Many-to-many | Sharing a deck: `Deck::members()` / `User::sharedDecks()` belongsToMany through the `deck_user` pivot (with timestamps), `attach` / `syncWithoutDetaching` / `detach` in `ShareController`. Classes: `Classroom::students()` (`classroom_user`) and `Classroom::decks()` (`classroom_deck`) |
| Form processing | Login, register, upload (file), review form with arrays of rows, choosing a map (radio cards), profile, password, deck search/filter (GET) |
| CRUD | Decks: create (upload), read (list, page), update (review), delete. History: read, delete. Profile: read, update |
| Validation | Form Requests in `app/Http/Requests/` (`LoginRequest`, `RegisterRequest`, `StoreDeckRequest`, `UpdateDeckRequest`, `UpdateProfileRequest`, `StorePlayRequest` (the map must be one in `config/slidequest.php`), `FinishPlayRequest`), `validateWithBag` for the password, custom messages and attribute names |
| Localization | `lang/en/app.php`, `lang/id/*.php` (app, auth, pagination, validation); `__()` and `trans_choice()` in views; the ID / EN switch |
| Session | Flash messages (`with('status')`), the chosen language (`session('locale')`), `regenerate()` on login, `invalidate()` on logout, "keep me logged in", `last_play_id` |
| Middleware | `app/Http/Middleware/SetLocale.php` (added to the `web` group), `EnsureOwner.php` (alias `owner`, used as `owner:deck` and `owner:play`), `EnsureCanPlay.php` (alias `player`: owner or someone the deck was shared with), `EnsureAdmin.php` (alias `admin`), plus `auth`, `guest`, `throttle` and `can:view,classroom` / `can:manage,classroom` (`app/Policies/ClassroomPolicy.php`); registered in `bootstrap/app.php` |
| Authentication | Log in with Google (Laravel Socialite, `Auth/GoogleController`: new accounts made, existing emails linked), manual login with `Auth::attempt` on username or email, `Auth::login` after registering, logout, remember me, rate limiting with `RateLimiter`, `current_password` check, hashed passwords |

### More features

- **Sharing**: the owner turns on a share link (`/join/CODE`); people who open it can play
  the deck (not edit it) and appear on its **leaderboard** (best real game per player).
- **Practice**: the result page lists what was missed ("see slide N"); "Practise the missed
  ones" starts a game with only those slides' items (`plays.practice`, `focus_slides`).
- **Limits**: uploads per user per day and "generate again" per hour (they use the Gemini
  quota); a reported score must add up, fit the deck, and take at least 45 seconds.
- **Forgot password**: a reset link by email (`PasswordResetController`, Laravel's password broker).
- **Admin page** (`/admin`): users, decks, AI use; `php artisan slidequest:admin <email>`.
- **PDF decks** besides .pptx (`PdfParser`, one page per slide).
- **The game** follows the website's language (`?lang=id`), has music per map and footsteps
  (with a Music switch), and a big "Use" button on touch screens.
- **Classes** (`/classes`): a lecturer makes a class, gives it decks and hands out its code or
  link; students who join can play those decks, and the lecturer sees every student's best
  score per deck (and downloads it as CSV).
- **Carry on later**: the game saves its state after every computer
  (`POST /api/plays/{token}/progress`, `plays.progress`); opening the game again (or
  "Continue" on the dashboard) picks up where it stopped.
- **Badges** (`app/Support/Achievements.php`): worked out from the games played; all on the
  profile, the newly earned ones on the result page.
- **Busy AI**: when Gemini is out of quota or overloaded the deck goes back in the queue and is
  tried again by itself (1, 3, 7, 15 minutes later) instead of failing.
- **Backups**: `php artisan slidequest:backup` copies the SQLite database to
  `storage/app/backups` (newest 7 kept); it runs every night and before each deploy's
  migrations, and admins can make and download one on the admin page.
- **Loading screen**: facts from the deck while the game loads; full screen and a "turn your
  phone" notice on phones, bigger buttons on touch screens.
- **GitHub Actions** (`.github/workflows/tests.yml`): website tests, map checks and the game
  selftest on every map, on every push.

### Database

| Table | What it holds |
|---|---|
| `users` | Account: username, name, email, password |
| `profiles` | One per user: campus, major, bio, language |
| `decks` | Uploaded slides, their text and the generated game pack; belongs to a user |
| `deck_user` | Who joined which shared deck (many-to-many pivot) |
| `plays` | One per game: map, practice and its slides, token, status (`playing` / `finished`), score, stars, per-computer results, saved progress; belongs to a user and a deck |
| `classrooms` | A class: name, join code; belongs to its lecturer (a user) |
| `classroom_user`, `classroom_deck` | The students in a class and the decks given to it (many-to-many pivots) |

### API (called by the game in the browser)

The play page loads `public/game/index.html?play=TOKEN&map=MAP`. The maps on offer
are listed in `config/slidequest.php` (`maps`), with a preview picture in `public/img/maps/`. The token, made when the
user presses Play, stands in for the login.

| Route | Does |
|---|---|
| `GET /api/plays/{token}` | The game pack: `{id, deck, language, items, player}`, same format as the game's `data/sample_pack.json`. 410 once the game is finished. |
| `POST /api/plays/{token}/progress` | Body `{done: ["x,y"], results, used, modes, cell: [x, y]}`: the game so far, saved after each computer and sent back with the pack as `progress`. |
| `POST /api/plays/{token}/finish` | Body `{correct, total, results: [{room, mode, correct, total}]}`. Marks the game finished, returns `{stars, history_url}`. |

Item types: `definition {term, definition, slide}`, `sequence {title, steps[], slide}`,
`category {groups: {name: [items]}, slide}`, `mcq {question, answer, distractors[], slide}`.

### Tests

```
php artisan test
```

Covers the parser, cleaner, validator and both extractors, plus login with username
or email, registration, the login limit, profiles, uploading and reviewing decks,
other users being turned away, the play API and the history, and the language switch.

### Not done yet

- PDF decks and picture-only slides (would need text from images).
- Old .ppt files (save them as .pptx first).
- Password reset by email.
