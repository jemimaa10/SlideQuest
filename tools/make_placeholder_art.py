"""Generate placeholder pixel art for the lab map.

Writes assets/tiles.png (one row of 16x16 tiles, order must match the T enum in
scripts/main.gd), assets/player.png (3 walk frames of a 16x16 scientist) and the
12x12 star and heart icons in assets/ui/. Replace these with real art later;
keep the tile order and frame count, or update the code.

Run from the project folder:  python tools/make_placeholder_art.py
"""
from pathlib import Path

from PIL import Image

T = 16
OUT = Path(__file__).resolve().parent.parent / "assets"

FLOOR_A = "#b9c4c9"
FLOOR_B = "#b1bcc2"
GROUT = "#9ea9af"
WALL_FACE = "#4a5563"
WALL_LINE = "#3c4652"
WALL_TOP = "#2b323b"
WALL_EDGE = "#5d6a79"
DESK_TOP = "#9b7653"
DESK_EDGE = "#7a5a3e"
DESK_LEG = "#5e4430"
FRAME = "#2a2f36"
STEEL = "#6f7c8a"
STEEL_DARK = "#4f5a66"


def rgb(hex_color):
    hex_color = hex_color.lstrip("#")
    return tuple(int(hex_color[i:i + 2], 16) for i in (0, 2, 4)) + (255,)


class Tile:
    def __init__(self, img, index):
        self.img = img
        self.ox = index * T

    def px(self, x, y, color):
        if 0 <= x < T and 0 <= y < T:
            self.img.putpixel((self.ox + x, y), rgb(color))

    def rect(self, x0, y0, x1, y1, color):
        for y in range(y0, y1 + 1):
            for x in range(x0, x1 + 1):
                self.px(x, y, color)


def floor(t, base=FLOOR_A):
    t.rect(0, 0, 15, 15, base)
    t.rect(0, 15, 15, 15, GROUT)
    t.rect(15, 0, 15, 15, GROUT)
    t.px(4, 5, GROUT)
    t.px(10, 11, GROUT)


def desk(t):
    floor(t)
    t.rect(1, 4, 14, 11, DESK_TOP)
    t.rect(1, 12, 14, 13, DESK_EDGE)
    t.rect(2, 14, 3, 15, DESK_LEG)
    t.rect(12, 14, 13, 15, DESK_LEG)
    t.rect(1, 4, 14, 4, "#b08a64")


def monitor(t, screen, glow):
    t.rect(3, 1, 12, 9, FRAME)
    t.rect(4, 2, 11, 7, screen)
    t.rect(5, 3, 7, 3, glow)
    t.rect(7, 10, 8, 10, FRAME)
    t.rect(4, 11, 11, 11, "#3a4049")


def build_tiles():
    names = ["floor", "floor_alt", "wall", "wall_top", "desk", "pc", "pc_done",
             "door_closed", "door_open", "boss", "shelf", "plant"]
    img = Image.new("RGBA", (T * len(names), T), (0, 0, 0, 0))
    tiles = {name: Tile(img, i) for i, name in enumerate(names)}

    floor(tiles["floor"])
    floor(tiles["floor_alt"], FLOOR_B)

    w = tiles["wall"]  # wall face, seen from the front (floor below it)
    w.rect(0, 0, 15, 15, WALL_FACE)
    w.rect(0, 0, 15, 3, WALL_TOP)
    w.rect(0, 4, 15, 4, WALL_EDGE)
    for y in (8, 12):
        w.rect(0, y, 15, y, WALL_LINE)
    for x, y0 in ((5, 5), (12, 9), (3, 13)):
        w.rect(x, y0, x, y0 + 2, WALL_LINE)

    wt = tiles["wall_top"]  # top of a wall (more wall below it)
    wt.rect(0, 0, 15, 15, WALL_TOP)
    wt.px(3, 4, "#333b45")
    wt.px(11, 10, "#333b45")

    desk(tiles["desk"])

    pc = tiles["pc"]
    desk(pc)
    monitor(pc, "#3f7fb5", "#8cc4ec")
    pc.rect(13, 0, 14, 3, "#e3b341")  # yellow "!" light: not done yet
    pc.px(13, 5, "#e3b341")

    done = tiles["pc_done"]
    desk(done)
    monitor(done, "#3f8f4d", "#8fd89b")
    for x, y in ((5, 5), (6, 6), (7, 5), (8, 4), (9, 3)):
        done.px(x, y, "#e8ffe8")

    dc = tiles["door_closed"]
    dc.rect(0, 0, 15, 15, STEEL_DARK)
    dc.rect(1, 1, 14, 15, STEEL)
    dc.rect(7, 1, 8, 15, STEEL_DARK)
    dc.rect(3, 4, 5, 5, "#d9534f")  # red light: locked
    dc.rect(10, 4, 12, 5, "#d9534f")

    do = tiles["door_open"]
    floor(do)
    do.rect(0, 0, 1, 15, STEEL_DARK)
    do.rect(14, 0, 15, 15, STEEL_DARK)
    do.rect(0, 0, 15, 1, STEEL_DARK)
    do.rect(6, 0, 9, 0, "#6cc070")  # green light: open

    boss = tiles["boss"]
    desk(boss)
    boss.rect(1, 0, 14, 10, FRAME)
    boss.rect(2, 1, 13, 8, "#a8423c")
    boss.rect(4, 3, 5, 4, "#ffd2c8")  # angry eyes
    boss.rect(10, 3, 11, 4, "#ffd2c8")
    boss.rect(5, 6, 10, 6, "#ffd2c8")

    sh = tiles["shelf"]
    floor(sh)
    sh.rect(1, 1, 14, 14, DESK_EDGE)
    sh.rect(2, 2, 13, 6, "#4a3828")
    sh.rect(2, 8, 13, 12, "#4a3828")
    for x, col in ((3, "#5fa8d3"), (6, "#e3b341"), (9, "#6cc070"), (11, "#d9534f")):
        sh.rect(x, 3, x + 1, 6, col)
    for x, col in ((4, "#d9534f"), (8, "#5fa8d3"), (11, "#e3b341")):
        sh.rect(x, 9, x + 1, 12, col)

    pl = tiles["plant"]
    floor(pl)
    pl.rect(5, 10, 10, 14, "#a0583a")
    pl.rect(5, 10, 10, 10, "#b86b4b")
    for x, y in ((7, 3), (5, 5), (9, 4), (4, 7), (10, 7), (7, 6), (6, 8), (9, 8)):
        pl.rect(x, y, x + 1, y + 1, "#4e8f4a")
    pl.rect(7, 4, 8, 9, "#6cb466")

    img.save(OUT / "tiles.png")


PLAYER = [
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
# walk frame 1: legs spread
PLAYER_STRIDE = PLAYER[:13] + [
    ".....pp..pp.....",
    "....pp....pp....",
    "...kk......kk...",
]
# walk frame 2: legs together, body one pixel up (a small bob)
PLAYER_BOB = PLAYER[1:] + ["................"]
PLAYER_COLORS = {
    "h": "#3a2a22", "s": "#f1c7a5", "g": "#2b2b2b", "w": "#f2f2f2",
    "v": "#cfd6dc", "b": "#5fa8d3", "p": "#3c4652", "k": "#222222",
}

STAR = [
    ".....##.....",
    ".....##.....",
    "....####....",
    "############",
    ".##########.",
    "..########..",
    "...######...",
    "...######...",
    "..###..###..",
    "..##....##..",
    ".##......##.",
    "............",
]
HEART = [
    "............",
    ".###....###.",
    "#####..#####",
    "############",
    "############",
    "############",
    ".##########.",
    "..########..",
    "...######...",
    "....####....",
    ".....##.....",
    "............",
]


def outline(img, color="#1d2228"):
    """Draw a dark outline around the opaque pixels so sprites read on any floor."""
    w, h = img.size
    solid = {(x, y) for y in range(h) for x in range(w) if img.getpixel((x, y))[3]}
    for y in range(h):
        for x in range(w):
            if (x, y) in solid:
                continue
            if any((x + dx, y + dy) in solid for dx, dy in ((1, 0), (-1, 0), (0, 1), (0, -1))):
                img.putpixel((x, y), rgb(color))


def draw(rows, colors, size):
    img = Image.new("RGBA", (size, size), (0, 0, 0, 0))
    for y, row in enumerate(rows):
        assert len(row) == size, f"row {y} is {len(row)} wide"
        for x, ch in enumerate(row):
            if ch in colors:
                img.putpixel((x, y), rgb(colors[ch]))
    outline(img)
    return img


def build_player():
    """assets/player.png: 3 frames side by side (idle, stride, bob)."""
    sheet = Image.new("RGBA", (T * 3, T), (0, 0, 0, 0))
    for i, rows in enumerate((PLAYER, PLAYER_STRIDE, PLAYER_BOB)):
        sheet.paste(draw(rows, PLAYER_COLORS, T), (i * T, 0))
    sheet.save(OUT / "player.png")


def build_icons():
    ui = OUT / "ui"
    ui.mkdir(exist_ok=True)
    draw(STAR, {"#": "#e3b341"}, 12).save(ui / "star.png")
    draw(STAR, {"#": "#4a5563"}, 12).save(ui / "star_empty.png")
    draw(HEART, {"#": "#d9534f"}, 12).save(ui / "heart.png")
    draw(HEART, {"#": "#4a5563"}, 12).save(ui / "heart_empty.png")


if __name__ == "__main__":
    OUT.mkdir(exist_ok=True)
    build_tiles()
    build_player()
    build_icons()
    print("wrote tiles, player sheet and ui icons to", OUT)
