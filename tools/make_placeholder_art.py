"""Generate the placeholder pixel art.

Writes:
  assets/tiles.png + assets/tiles.json  one row of 16x16 tiles and their names
                                         (floors, walls, props; main.gd looks tiles up by name)
  assets/player.png                      3 walk frames of the player
  assets/npcs.png                        one frame per NPC
  assets/ui/*.png                        12x12 star and heart icons

Everything is drawn from code so it can be regenerated or tweaked. To use real
art, replace the PNGs and keep the tile names in tiles.json.

Run from the project folder:  python tools/make_placeholder_art.py
"""
import json
from pathlib import Path

from PIL import Image

T = 16
OUT = Path(__file__).resolve().parent.parent / "assets"
INK = "#2a2d34"  # outline colour for props and characters


def rgb(hex_color):
    hex_color = hex_color.lstrip("#")
    return tuple(int(hex_color[i:i + 2], 16) for i in (0, 2, 4)) + (255,)


class Tile:
    """A 16x16 drawing surface."""

    def __init__(self):
        self.img = Image.new("RGBA", (T, T), (0, 0, 0, 0))

    def px(self, x, y, color):
        if 0 <= x < T and 0 <= y < T:
            self.img.putpixel((x, y), rgb(color))

    def rect(self, x0, y0, x1, y1, color):
        for y in range(y0, y1 + 1):
            for x in range(x0, x1 + 1):
                self.px(x, y, color)

    def outline(self, color=INK):
        solid = {(x, y) for y in range(T) for x in range(T) if self.img.getpixel((x, y))[3]}
        for y in range(T):
            for x in range(T):
                if (x, y) in solid:
                    continue
                if any((x + dx, y + dy) in solid for dx, dy in ((1, 0), (-1, 0), (0, 1), (0, -1))):
                    self.px(x, y, color)
        return self


# ---------------------------------------------------------------- floors

FLOORS = {
    # name: (base, alt, line, style)
    "lobby": ("#e6e9ec", "#dfe3e7", "#c9ced4", "tile"),
    "atrium": ("#cfd8dc", "#c8d2d7", "#b4bfc5", "tile"),
    "library": ("#b98a5e", "#b3845a", "#9a6f48", "plank"),
    "lab": ("#bcc8d4", "#b5c2cf", "#9fadbb", "tile"),
    "server": ("#5b6573", "#57616e", "#47505b", "grate"),
    "classroom": ("#d1b48c", "#cbad84", "#b4966e", "plank"),
    "lounge": ("#c9b8a0", "#c5b39b", "#b3a189", "carpet"),
    "study": ("#c4d3c4", "#bdcdbd", "#a8b8a8", "tile"),
    "exam": ("#d9d4cc", "#d3cdc4", "#bfb8ad", "tile"),
}


def floor_tile(base, line, style, seed):
    t = Tile()
    t.rect(0, 0, 15, 15, base)
    if style == "tile":
        t.rect(0, 15, 15, 15, line)
        t.rect(15, 0, 15, 15, line)
        t.px(4 + seed, 5, line)
    elif style == "plank":
        for y in (3, 7, 11, 15):
            t.rect(0, y, 15, y, line)
        for x, y0 in ((5 + seed, 0), (11, 4), (2 + seed, 8), (9, 12)):
            t.rect(x, y0, x, y0 + 2, line)
    elif style == "grate":
        t.rect(0, 15, 15, 15, line)
        t.rect(15, 0, 15, 15, line)
        for y in range(2, 14, 3):
            t.rect(3, y, 12, y, line)
    elif style == "carpet":
        for x, y in ((2, 3), (9, 1), (13, 8), (5, 11), (11, 13), (7, 6)):
            t.px((x + seed * 3) % 16, y, line)
    return t


def door_floor():
    t = floor_tile("#d4d8dc", "#b4bac1", "tile", 0)
    t.rect(0, 6, 15, 9, "#9aa3ad")
    t.rect(0, 7, 15, 8, "#aab2bb")
    return t


# ---------------------------------------------------------------- walls

WALL_TOP = "#3d4552"
WALL_FACE = "#ece7df"
WALL_SHADE = "#d8d2c8"
BASEBOARD = "#a99f91"


def wall_face():
    t = Tile()
    t.rect(0, 0, 15, 15, WALL_FACE)
    t.rect(0, 0, 15, 2, WALL_TOP)
    t.rect(0, 3, 15, 3, "#2c323c")
    t.rect(0, 12, 15, 13, WALL_SHADE)
    t.rect(0, 14, 15, 15, BASEBOARD)
    return t


def wall_top():
    t = Tile()
    t.rect(0, 0, 15, 15, WALL_TOP)
    t.px(4, 5, "#454e5c")
    t.px(11, 11, "#454e5c")
    return t


def decorated(draw):
    t = wall_face()
    draw(t)
    return t


def window(t):
    t.rect(2, 5, 13, 12, "#5b6b7d")
    t.rect(3, 6, 12, 11, "#a8d3ef")
    t.rect(3, 6, 6, 7, "#d8eefb")
    t.rect(7, 6, 8, 11, "#5b6b7d")


def board(t):
    t.rect(0, 5, 15, 12, "#7d8792")
    t.rect(0, 6, 15, 11, "#f7f8f9")
    t.rect(2, 7, 7, 7, "#4f8fc9")
    t.rect(2, 9, 10, 9, "#9aa5b1")
    t.rect(9, 7, 12, 7, "#d9534f")


def tv(t):
    t.rect(1, 4, 14, 11, "#22262c")
    t.rect(2, 5, 13, 10, "#2f6fa5")
    t.rect(3, 6, 6, 7, "#7fc1ec")
    t.rect(7, 12, 8, 12, "#22262c")


def clock(t):
    for x, y in ((6, 5), (7, 5), (8, 5), (9, 5), (5, 6), (10, 6), (4, 7), (11, 7), (4, 8), (11, 8),
                 (4, 9), (11, 9), (4, 10), (11, 10), (5, 11), (10, 11), (6, 12), (7, 12), (8, 12), (9, 12)):
        t.px(x, y, "#3b4350")
    t.rect(5, 7, 10, 10, "#fdfcf8")
    t.rect(6, 6, 9, 6, "#fdfcf8")
    t.rect(6, 11, 9, 11, "#fdfcf8")
    t.rect(7, 7, 7, 9, "#3b4350")
    t.rect(8, 9, 9, 9, "#d9534f")


def poster(t):
    t.rect(4, 4, 11, 12, "#3b4350")
    t.rect(5, 5, 10, 11, "#f2c14e")
    t.rect(6, 6, 9, 8, "#4f8fc9")
    t.rect(6, 10, 9, 10, "#3b4350")


def entrance():
    t = wall_face()
    t.rect(0, 3, 15, 15, "#7d8792")
    t.rect(1, 4, 14, 15, "#bfe0f3")
    t.rect(2, 5, 5, 8, "#e4f3fb")
    t.rect(7, 4, 8, 15, "#7d8792")
    return t


def boss_door(open_):
    t = wall_face()
    t.rect(0, 3, 15, 15, "#5a2f2b")
    if open_:
        t.rect(1, 4, 14, 15, "#d3cdc4")
        t.rect(1, 13, 14, 15, "#bfb8ad")
        t.rect(6, 3, 9, 3, "#6cc070")
    else:
        t.rect(1, 4, 14, 15, "#8a3b33")
        t.rect(7, 4, 8, 15, "#5a2f2b")
        t.rect(3, 9, 4, 10, "#f2c14e")
        t.rect(11, 9, 12, 10, "#f2c14e")
        t.rect(6, 1, 9, 2, "#d9534f")
    return t


# ---------------------------------------------------------------- props (transparent, outlined)

def desk(t, top="#c49a6c", front="#9c7650"):
    t.rect(1, 6, 14, 10, top)
    t.rect(1, 6, 14, 6, "#d6b083")
    t.rect(1, 11, 14, 12, front)
    t.rect(2, 13, 3, 15, front)
    t.rect(12, 13, 13, 15, front)


def monitor(t, screen, glow, x0=4):
    t.rect(x0, 1, x0 + 7, 7, "#2b3038")
    t.rect(x0 + 1, 2, x0 + 6, 6, screen)
    t.rect(x0 + 1, 2, x0 + 3, 3, glow)
    t.rect(x0 + 3, 8, x0 + 4, 8, "#2b3038")


def prop_desk():
    t = Tile()
    desk(t)
    t.rect(9, 7, 12, 8, "#f3f1ea")  # papers
    return t.outline()


def prop_desk_pc():
    t = Tile()
    desk(t)
    monitor(t, "#3a4f63", "#5f7a94")
    t.rect(5, 9, 10, 9, "#4a515c")
    return t.outline()


def prop_pc(done):
    t = Tile()
    desk(t)
    if done:
        monitor(t, "#3f8f4d", "#8fd89b")
        for x, y in ((6, 5), (7, 6), (8, 5), (9, 4), (10, 3)):
            t.px(x - 1, y, "#e8ffe8")
    else:
        monitor(t, "#2f73b5", "#8cc4ec")
        t.rect(13, 1, 14, 4, "#f2c14e")  # "use me" light
    t.rect(5, 9, 10, 9, "#4a515c")
    return t.outline()


def prop_boss():
    t = Tile()
    desk(t, "#6b5a7a", "#4f4259")
    t.rect(1, 0, 14, 9, "#22262c")
    t.rect(2, 1, 13, 8, "#a8423c")
    t.rect(4, 3, 5, 4, "#ffd2c8")
    t.rect(10, 3, 11, 4, "#ffd2c8")
    t.rect(5, 6, 10, 6, "#ffd2c8")
    return t.outline()


def prop_table():
    t = Tile()
    t.rect(1, 5, 14, 10, "#f1f1ee")
    t.rect(1, 5, 14, 5, "#ffffff")
    t.rect(1, 11, 14, 12, "#c9c9c4")
    t.rect(7, 13, 8, 15, "#9a9a94")
    t.rect(5, 15, 10, 15, "#9a9a94")
    return t.outline()


def prop_coffee():
    t = Tile()
    t.rect(2, 8, 13, 11, "#a87f58")
    t.rect(2, 8, 13, 8, "#c49a6c")
    t.rect(2, 12, 13, 13, "#7d5d3f")
    t.rect(5, 9, 6, 10, "#f3f1ea")
    t.rect(9, 9, 10, 10, "#d9534f")
    return t.outline()


def prop_chair(color, shade):
    t = Tile()
    t.rect(4, 2, 11, 8, color)
    t.rect(4, 2, 11, 2, "#ffffff")
    t.rect(4, 3, 11, 3, color)
    t.rect(3, 9, 12, 11, shade)
    t.rect(3, 9, 12, 9, color)
    t.rect(4, 12, 4, 15, "#4a515c")
    t.rect(11, 12, 11, 15, "#4a515c")
    return t.outline()


def prop_shelf():
    t = Tile()
    t.rect(1, 0, 14, 15, "#8a6443")
    t.rect(2, 1, 13, 6, "#5a3f29")
    t.rect(2, 8, 13, 13, "#5a3f29")
    books = ["#4f8fc9", "#f2c14e", "#6cc070", "#d9534f", "#9b6fc9", "#e98a4f"]
    for i, x in enumerate(range(2, 13, 2)):
        t.rect(x, 2 + i % 2, x + 1, 6, books[i % 6])
        t.rect(x, 9 + (i + 1) % 2, x + 1, 13, books[(i + 3) % 6])
    t.rect(1, 14, 14, 15, "#6e4f35")
    return t.outline()


def prop_plant():
    t = Tile()
    t.rect(5, 11, 10, 15, "#c97c4e")
    t.rect(5, 11, 10, 11, "#e09a6c")
    leaves = [(7, 1), (4, 3), (10, 3), (2, 6), (12, 6), (5, 6), (9, 5), (7, 4), (3, 9), (11, 9), (6, 8), (9, 8)]
    for x, y in leaves:
        t.rect(x, y, x + 2, y + 2, "#3f8a4a")
    for x, y in ((7, 2), (5, 5), (10, 4), (8, 7), (4, 8), (11, 7)):
        t.rect(x, y, x + 1, y + 1, "#6cb466")
    return t.outline()


def prop_vending():
    t = Tile()
    t.rect(2, 0, 13, 15, "#c9423b")
    t.rect(3, 1, 9, 12, "#2b3038")
    for y in (2, 5, 8):
        for x, c in ((4, "#f2c14e"), (6, "#6cc070"), (8, "#4f8fc9")):
            t.rect(x, y, x, y + 1, c)
    t.rect(10, 2, 12, 4, "#e8e8e8")
    t.rect(3, 13, 9, 14, "#1d2026")
    return t.outline()


def prop_water():
    t = Tile()
    t.rect(5, 0, 10, 5, "#7fc1ec")
    t.rect(6, 1, 7, 3, "#c9e8f8")
    t.rect(4, 6, 11, 15, "#eef0f2")
    t.rect(4, 6, 11, 6, "#ffffff")
    t.rect(6, 9, 6, 9, "#4f8fc9")
    t.rect(9, 9, 9, 9, "#d9534f")
    t.rect(5, 11, 10, 11, "#b9bec4")
    return t.outline()


def prop_counter():
    t = Tile()
    t.rect(0, 4, 15, 7, "#f4f4f1")
    t.rect(0, 4, 15, 4, "#ffffff")
    t.rect(0, 8, 15, 15, "#3f8f8a")
    t.rect(0, 8, 15, 8, "#2f6f6b")
    for x in (3, 8, 13):
        t.rect(x, 10, x, 14, "#357b77")
    return t.outline()


def prop_sofa():
    t = Tile()
    t.rect(1, 3, 14, 8, "#4f7fb5")
    t.rect(1, 3, 14, 3, "#7aa6d6")
    t.rect(0, 6, 1, 13, "#3f6a99")
    t.rect(14, 6, 15, 13, "#3f6a99")
    t.rect(2, 9, 13, 12, "#5f8fc5")
    t.rect(2, 13, 13, 13, "#3f6a99")
    return t.outline()


def prop_rack():
    t = Tile()
    t.rect(2, 0, 13, 15, "#2b3038")
    for y in range(1, 15, 3):
        t.rect(3, y, 12, y + 1, "#3e4550")
        t.px(4, y, "#6cc070")
        t.px(6, y, "#f2c14e" if y % 2 else "#6cc070")
        t.px(11, y + 1, "#4f8fc9")
    return t.outline()


def prop_locker():
    t = Tile()
    t.rect(1, 0, 14, 15, "#7d93a8")
    t.rect(7, 0, 8, 15, "#5d7387")
    for x in (3, 10):
        for y in (2, 4, 6):
            t.rect(x, y, x + 2, y, "#5d7387")
        t.rect(x + 2, 9, x + 2, 10, "#e3e7ea")
    return t.outline()


def prop_printer():
    t = Tile()
    t.rect(1, 6, 14, 14, "#b9bec4")
    t.rect(1, 6, 14, 6, "#dfe2e5")
    t.rect(4, 2, 11, 6, "#ffffff")
    t.rect(3, 9, 12, 10, "#4a515c")
    t.px(12, 12, "#6cc070")
    return t.outline()


def prop_bin():
    t = Tile()
    t.rect(5, 7, 10, 15, "#7d8792")
    t.rect(4, 6, 11, 7, "#5d6670")
    t.rect(6, 9, 6, 13, "#6a737d")
    t.rect(9, 9, 9, 13, "#6a737d")
    return t.outline()


# ---------------------------------------------------------------- characters

BODY = [
    "................",
    "......hhhh......",
    ".....hhhhhh.....",
    ".....hssssh.....",
    ".....gggsgg.....",
    ".....ssssss.....",
    "......ssss......",
    "....wwwbbwww....",
    "...wwwwbbwwww...",
    "...wswwbbwwsw...",
    "...wsvwwwwvsw...",
    "....wwwwwwww....",
    "....wwwwwwww....",
    ".....pp..pp.....",
    ".....pp..pp.....",
    ".....kk..kk.....",
]
STRIDE = BODY[:13] + [".....pp..pp.....", "....pp....pp....", "...kk......kk..."]
BOB = BODY[1:] + ["................"]
NO_GLASSES = [row.replace("g", "s") for row in BODY]

PLAYER_COLORS = {"h": "#3a2a22", "s": "#f1c7a5", "g": "#2b2b2b", "w": "#f2f2f2",
                 "v": "#cfd6dc", "b": "#5fa8d3", "p": "#3c4652", "k": "#222222"}
NPCS = [
    # receptionist, librarian, student, IT staff
    (NO_GLASSES, {"h": "#c8602b", "s": "#f3cfb0", "w": "#3f8f8a", "v": "#2f6f6b", "b": "#f4f4f1", "p": "#2f3540", "k": "#222222"}),
    (BODY, {"h": "#b9bcc2", "s": "#eec5a3", "g": "#4a3b2b", "w": "#8d6bb5", "v": "#6e5296", "b": "#f4f4f1", "p": "#4a3b2b", "k": "#222222"}),
    (NO_GLASSES, {"h": "#1f1c1a", "s": "#d9a57e", "w": "#4f7fb5", "v": "#3f6a99", "b": "#f2c14e", "p": "#3c4652", "k": "#f4f4f1"}),
    (BODY, {"h": "#2b2b2b", "s": "#c98f68", "g": "#2b2b2b", "w": "#3e4550", "v": "#2b3038", "b": "#6cc070", "p": "#2b3038", "k": "#222222"}),
]


def character(rows, colors):
    t = Tile()
    for y, row in enumerate(rows):
        assert len(row) == T, f"row {y} is {len(row)} wide"
        for x, ch in enumerate(row):
            if ch in colors:
                t.px(x, y, colors[ch])
    return t.outline("#1d2228").img


def strip(images, size=T):
    sheet = Image.new("RGBA", (size * len(images), size), (0, 0, 0, 0))
    for i, img in enumerate(images):
        sheet.paste(img, (i * size, 0))
    return sheet


# ---------------------------------------------------------------- UI icons

STAR = [".....##.....", ".....##.....", "....####....", "############", ".##########.", "..########..",
        "...######...", "...######...", "..###..###..", "..##....##..", ".##......##.", "............"]
HEART = ["............", ".###....###.", "#####..#####", "############", "############", "############",
         ".##########.", "..########..", "...######...", "....####....", ".....##.....", "............"]


def icon(rows, color):
    img = Image.new("RGBA", (12, 12), (0, 0, 0, 0))
    for y, row in enumerate(rows):
        for x, ch in enumerate(row):
            if ch == "#":
                img.putpixel((x, y), rgb(color))
    solid = {(x, y) for y in range(12) for x in range(12) if img.getpixel((x, y))[3]}
    for y in range(12):
        for x in range(12):
            if (x, y) not in solid and any((x + dx, y + dy) in solid for dx, dy in ((1, 0), (-1, 0), (0, 1), (0, -1))):
                img.putpixel((x, y), rgb("#1d2228"))
    return img


def build_tiles():
    tiles = {}
    for i, (name, (base, alt, line, style)) in enumerate(FLOORS.items()):
        tiles[f"floor_{name}"] = floor_tile(base, line, style, 0)
        tiles[f"floor_{name}_alt"] = floor_tile(alt, line, style, 1)
    tiles["floor_door"] = door_floor()
    tiles["wall_face"] = wall_face()
    tiles["wall_top"] = wall_top()
    tiles["wall_window"] = decorated(window)
    tiles["wall_board"] = decorated(board)
    tiles["wall_tv"] = decorated(tv)
    tiles["wall_clock"] = decorated(clock)
    tiles["wall_poster"] = decorated(poster)
    tiles["entrance"] = entrance()
    tiles["boss_door"] = boss_door(False)
    tiles["boss_door_open"] = boss_door(True)
    tiles["desk"] = prop_desk()
    tiles["desk_pc"] = prop_desk_pc()
    tiles["pc"] = prop_pc(False)
    tiles["pc_done"] = prop_pc(True)
    tiles["boss"] = prop_boss()
    tiles["table"] = prop_table()
    tiles["coffee"] = prop_coffee()
    tiles["chair_blue"] = prop_chair("#4f7fb5", "#3f6a99")
    tiles["chair_green"] = prop_chair("#5fa060", "#4a8450")
    tiles["chair_red"] = prop_chair("#c9544b", "#a6433c")
    tiles["shelf"] = prop_shelf()
    tiles["plant"] = prop_plant()
    tiles["vending"] = prop_vending()
    tiles["water"] = prop_water()
    tiles["counter"] = prop_counter()
    tiles["sofa"] = prop_sofa()
    tiles["rack"] = prop_rack()
    tiles["locker"] = prop_locker()
    tiles["printer"] = prop_printer()
    tiles["bin"] = prop_bin()

    names = list(tiles)
    strip([tiles[n].img for n in names]).save(OUT / "tiles.png")
    (OUT / "tiles.json").write_text(json.dumps({"tile_size": T, "names": names}, indent=1))
    return names


def build_characters():
    strip([character(rows, PLAYER_COLORS) for rows in (BODY, STRIDE, BOB)]).save(OUT / "player.png")
    strip([character(rows, colors) for rows, colors in NPCS]).save(OUT / "npcs.png")


def build_icons():
    ui = OUT / "ui"
    ui.mkdir(exist_ok=True)
    icon(STAR, "#e3b341").save(ui / "star.png")
    icon(STAR, "#4a5563").save(ui / "star_empty.png")
    icon(HEART, "#d9534f").save(ui / "heart.png")
    icon(HEART, "#4a5563").save(ui / "heart_empty.png")


if __name__ == "__main__":
    OUT.mkdir(exist_ok=True)
    names = build_tiles()
    build_characters()
    build_icons()
    print(f"wrote {len(names)} tiles, player, npcs and ui icons to {OUT}")
