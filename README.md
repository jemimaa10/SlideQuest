# SlideQuest

A Godot game that turns lecture slides into a short lab adventure. You walk a
scientist through three lab rooms; every computer runs a mini game built from
the slides, clearing a room opens the next door, and the last room holds the
boss.

The slide pipeline (upload a deck, generate questions with an LLM, review them)
is not built yet. For now the game reads a hand-written game pack,
`data/sample_pack.json`, in the same format the pipeline will produce.

## Run it

1. Install Godot 4.8 (standard build, not .NET).
2. Open this folder in the Godot Project Manager (**Import**, pick `project.godot`).
3. Press **F5**.

Controls: WASD, arrow keys or click/tap to walk. **E**, Space or a click on a
computer to use it.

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

Which computer runs which mode is set in `ROOM_MODES` in `scripts/main.gd`.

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

## Project layout

| Path | What it is |
|---|---|
| `scenes/main.tscn` | The only scene; everything else is built from code. |
| `scripts/main.gd` | Map (written as text in `LAYOUT`), movement, computers, doors, title and end screens. |
| `scripts/station_window.gd` | The window a computer opens: hosts a mode, then shows the result screen. |
| `scripts/modes/` | One script per game mode, all extending `mode_base.gd`. |
| `scripts/pack_builder.gd` | Game pack loading and per-mode data. |
| `scripts/sfx.gd` | Sound effects. |
| `assets/` | Placeholder pixel art and sounds. |
| `tools/` | Generators for the placeholder art and sounds, and the self-test. |

## Placeholder art and sound

`assets/tiles.png`, `assets/player.png`, `assets/ui/` and `assets/sfx/` are
generated, not drawn. Rebuild them with:

```
python tools/make_placeholder_art.py
python tools/make_placeholder_sfx.py
```

To use real art, replace the files and keep the tile order of the `T` enum in
`scripts/main.gd` (one row of 16x16 tiles) and the 3 walk frames of the player.

## Checks

Play the whole lab without a window (every computer, then the boss):

```
<godot_console.exe> --headless --path . -s res://tools/selftest.gd
```

It prints each computer's score and `SELFTEST PASS` or `SELFTEST FAIL`.

Save a screenshot of a given screen and quit:

```
<godot_console.exe> --path . -- --shot=shot.png --shot-mode=term_match
```

Other options: `--shot-title`, `--shot-mode=order_up|sort|boss`,
`--shot-result`, `--shot-room2`, `--shot-end`.

## Not built yet

- The slide pipeline and the review screen (backend in FastAPI or Laravel, still to decide).
- Term Runner mode.
- Map themes and variants per major.
- Real art, music, and a web export.
