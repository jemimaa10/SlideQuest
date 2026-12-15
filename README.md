# SlideQuest

A Godot game that turns lecture slides into a short adventure in a campus
building. You start in the lobby and explore the rooms (library, computer lab,
classroom, server room, lounge and more). Every computer runs a mini game built
from the slides; once all of them are done, the Exam Hall opens for the boss.
A round radar in the corner points to the computers, and M opens the full map.

The game is played on the SlideQuest website in `backend/` (Laravel): log in,
upload a .pptx, Gemini turns the slides into game items, you check them and press
Play. The game runs in the page, and when you beat the boss the result goes to
your history on the website. Played on its own (F5 in Godot), the game uses the
hand-written sample pack, `data/sample_pack.json`, which has the same format.

## Run it

1. Install Godot 4.8 (standard build, not .NET).
2. Open this folder in the Godot Project Manager (**Import**, pick `project.godot`).
3. Press **F5**.

To play in the browser, build the web version once and run the website:

```
tools\export_web.cmd        # writes backend\public\game (needs Godot's export templates)
```

then follow `backend/README.md`. The website starts each game with a one-time play
token (`game/index.html?play=TOKEN`); the game loads that deck from
`/api/plays/TOKEN` and sends the score to `/api/plays/TOKEN/finish`. On desktop the
same works with `-- --play=TOKEN --api=http://127.0.0.1:8000`.

Controls: WASD, arrow keys or click/tap to walk. **E**, Space or a click on a
computer to use it, or on a person to talk. **M** or Tab opens the full map.

## Game modes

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

## Game pack format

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

## Map format

A building is one JSON file in `data/maps/` (see `cs_building.json`):

- `rows`: the map as text, one character per 32x32 tile.
  `#` wall, `.` floor, `@` player start, `C` computer, `B` boss terminal,
  `L` locked Exam Hall door, `n` a person (filled from `npcs`).
  Decorated walls: `W` window, `M` whiteboard, `T` TV, `K` clock, `O` poster, `E` glass entrance.
  Props: `u` desk with PC, `k` desk, `t` table, `c` coffee table, `h` office chair, `g` bench, `q` armchair,
  `S` bookshelf, `p` plant, `v` vending machine, `w` water dispenser, `r` reception counter,
  `f` sofa, `x` server rack, `l` locker, `P` printer, `b` bin.
  Desks (`u`, `k`, `C`, `B`), tables, benches, shelves, counters, sofas, racks, whiteboards,
  glass entrances and the Exam Hall door join with the same kind next to them on a row
  into one long piece.
- `rooms`: name, rectangle `[x, y, w, h]`, floor type, and the game `mode` its computer runs.
  A floor cell outside every room is drawn as a doorway.
- `npcs`: who stands on the `n` cells of each room, and what they say.

A map for another major is another file with its own rooms and props.

## Project layout

| Path | What it is |
|---|---|
| `scenes/main.tscn` | The only scene; everything else is built from code. |
| `scripts/main.gd` | Loads the map, movement, computers, NPCs, Exam Hall door, HUD, title and end screens. |
| `scripts/ui/` | The round radar, the full map view, and the circle mask shader. |
| `data/maps/` | Building maps. |
| `data/config.json` | Where the website runs, for the desktop build. |
| `export_presets.cfg`, `tools/export_web.cmd` | The web export the website embeds. |
| `backend/` | The Laravel website: accounts, slides to game packs, review, play, history. Hidden from Godot by `.gdignore`. |
| `scripts/station_window.gd` | The window a computer opens: hosts a mode, then shows the result screen. |
| `scripts/modes/` | One script per game mode, all extending `mode_base.gd`. |
| `scripts/pack_builder.gd` | Game pack loading and per-mode data. |
| `scripts/sfx.gd` | Sound effects. |
| `assets/` | Placeholder pixel art and sounds. |
| `tools/` | Generators for the placeholder art and sounds, and the self-test. |

## Placeholder art and sound

`assets/tiles.png` (floors, 32x32), `assets/objects.png` (walls and props, 32x48: they rise
16 px over the cell above), `tiles.json` with the names of both, `assets/player.png`,
`assets/npcs.png`, `assets/ui/` and `assets/sfx/` are generated, not drawn. Rebuild them with:

```
python tools/make_placeholder_art.py
python tools/make_placeholder_sfx.py
```

To use real art, replace the files and keep the tile names in `tiles.json`
(the game looks tiles up by name) and the 3 walk frames of the player.

## Checks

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

Other options: `--shot-title`, `--shot-cell=X,Y` (stand somewhere first),
`--shot-mode=order_up|sort|mcq|boss`, `--shot-result`, `--shot-map`,
`--shot-toast`, `--shot-end`.

## Not built yet

- Term Runner mode.
- More maps (one per major, with a few variants each).
- Real art, music, and a web export (the export needs `*.json` added to the
  non-resource files it includes, and the backend's address in `data/config.json`).
- PDF decks and picture-only slides in the backend.
