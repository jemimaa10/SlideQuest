"""Generate the game's pixel art: 32x32 tiles in a cosy 3/4 top-down style.

Writes:
  assets/tiles.png    floors, rugs and wall shadows: 32x32 tiles
  assets/objects.png  walls, railings and props: 32x48 tiles, the bottom 32 px
                      are the cell, the top 16 px rise over the cell above
  assets/shadows.png  the soft shadow each prop casts on the floor (48x56)
  assets/escalator_up.png, escalator_down.png   4 animation frames each
  assets/tiles.json   the names in each atlas (main.gd looks tiles up by name);
                      atlases are grids of tiles, "columns" wide
  assets/player.png   3 frames of the player (idle, step, step)
  assets/npcs.png     one frame per NPC who stays put
  assets/walkers.png  the students walking round: one row each, 3 frames
  assets/ui/*.png     24x24 star and heart icons

Name conventions main.gd relies on:
  floor_<type>_<0..3>        floor variants, picked per cell
  shade_<1..7>               floor shadow: bit 1 wall above, 2 wall left, 4 wall right
  wall_top_<0..15>           wall seen from above; bits are open sides N=1 E=2 S=4 W=8
  wall_face_<0..7>           wall with its face showing; bits N=1 E=2 W=4
  <prop>_<s|l|m|r>           props that join with neighbours on the same row:
                             single, left end, middle, right end

Everything is drawn from code so it can be regenerated or tweaked. To use real
art, replace the PNGs and keep the tile names in tiles.json.

Run from the project folder:  python tools/make_placeholder_art.py
"""
import json
import random
from pathlib import Path

from PIL import Image, ImageDraw, ImageFilter

T = 32
LIFT = 16
PH = T + LIFT
OUT = Path(__file__).resolve().parent.parent / "assets"
FLOOR_VARIANTS = 4
JOINS = ("s", "l", "m", "r")
INK = (38, 24, 30)
SHADOW = (58, 36, 30)


# ---------------------------------------------------------------- colour helpers

def hexrgb(c):
    c = c.lstrip("#")
    return tuple(int(c[i:i + 2], 16) for i in (0, 2, 4))


def mix(a, b, t):
    a, b = hexrgb(a), hexrgb(b)
    return "#%02x%02x%02x" % tuple(max(0, min(255, round(a[i] + (b[i] - a[i]) * t))) for i in range(3))


def lit(c, t):
    return mix(c, "#fff6e4", t)


def dim(c, t):
    return mix(c, "#2a1a20", t)


def tint(c, t):
    return lit(c, t) if t >= 0 else dim(c, -t)


class Canvas:
    def __init__(self, w=T, h=T):
        self.w, self.h = w, h
        self.img = Image.new("RGBA", (w, h), (0, 0, 0, 0))
        self.p = self.img.load()

    def px(self, x, y, c):
        if 0 <= x < self.w and 0 <= y < self.h:
            self.p[x, y] = hexrgb(c) + (255,)

    def rect(self, x0, y0, x1, y1, c):
        rgba = hexrgb(c) + (255,)
        for y in range(max(y0, 0), min(y1, self.h - 1) + 1):
            for x in range(max(x0, 0), min(x1, self.w - 1) + 1):
                self.p[x, y] = rgba

    def hline(self, x0, x1, y, c):
        self.rect(x0, y, x1, y, c)

    def vline(self, x, y0, y1, c):
        self.rect(x, y0, x, y1, c)

    def ellipse(self, cx, cy, rx, ry, c):
        for y in range(int(cy - ry) - 1, int(cy + ry) + 2):
            for x in range(int(cx - rx) - 1, int(cx + rx) + 2):
                if ((x + 0.5 - cx) / rx) ** 2 + ((y + 0.5 - cy) / ry) ** 2 <= 1.0:
                    self.px(x, y, c)

    def frame(self, x0, y0, x1, y1, c):
        self.hline(x0, x1, y0, c)
        self.hline(x0, x1, y1, c)
        self.vline(x0, y0, y1, c)
        self.vline(x1, y0, y1, c)

    def solid(self, x, y):
        return 0 <= x < self.w and 0 <= y < self.h and self.p[x, y][3] == 255

    def outline(self):
        """Give every shape a dark rim, a darker version of the colour it borders."""
        adds = []
        for y in range(self.h):
            for x in range(self.w):
                if self.p[x, y][3]:
                    continue
                for dx, dy in ((0, 1), (0, -1), (1, 0), (-1, 0)):
                    if self.solid(x + dx, y + dy):
                        r, g, b, _ = self.p[x + dx, y + dy]
                        adds.append((x, y, (round(r * .3 + INK[0] * .7), round(g * .3 + INK[1] * .7),
                                            round(b * .3 + INK[2] * .7), 255)))
                        break
        for x, y, c in adds:
            self.p[x, y] = c
        return self

    def shadow(self, cx, cy, rx, ry, alpha=70):
        """A soft contact shadow, only where nothing is drawn yet."""
        for y in range(int(cy - ry) - 1, int(cy + ry) + 2):
            for x in range(int(cx - rx) - 1, int(cx + rx) + 2):
                d = ((x + 0.5 - cx) / rx) ** 2 + ((y + 0.5 - cy) / ry) ** 2
                if d <= 1.0 and 0 <= x < self.w and 0 <= y < self.h and self.p[x, y][3] == 0:
                    a = alpha if d < 0.55 else alpha * 0.55
                    self.p[x, y] = SHADOW + (int(a),)

    def crop(self, x0, w):
        out = Canvas(w, self.h)
        out.img = self.img.crop((x0, 0, x0 + w, self.h))
        out.p = out.img.load()
        return out


def joined(j, draw, h=PH):
    """Draw a piece that joins with its neighbours on a 3-tile strip, keep the middle.

    draw(c, x0, x1, mx) gets the piece's span on the strip and the middle tile's left x.
    Ends of the piece that fall outside the middle tile are cut off, so a row of tiles
    s / l m r reads as one long piece."""
    c = Canvas(3 * T, h)
    x0 = 0 if j in ("m", "r") else T
    x1 = 3 * T - 1 if j in ("l", "m") else 2 * T - 1
    draw(c, x0, x1, T)
    c.outline()
    return c.crop(T, T)


# ---------------------------------------------------------------- floors

def floor_plank(base, seed, plank_h=8):
    """Long horizontal boards; a board ends in about half the tiles, so rows run on."""
    rnd = random.Random(seed)
    c = Canvas()
    seam = dim(base, .22)
    for row in range(T // plank_h):
        y0 = row * plank_h
        joint = rnd.randrange(3, T - 4) if rnd.random() < .5 else None
        t_left, t_right = rnd.choice((-.04, -.02, 0, .02, .04)), rnd.choice((-.04, -.02, 0, .02, .04))
        for y in range(y0, y0 + plank_h):
            for x in range(T):
                col = tint(base, t_left if joint is None or x < joint else t_right)
                if y == y0:
                    col = lit(col, .07)
                elif y == y0 + plank_h - 1:
                    col = seam
                c.px(x, y, col)
        if joint is not None:
            c.vline(joint, y0, y0 + plank_h - 2, seam)
        for _ in range(2):
            gx, gy = rnd.randrange(T), rnd.randrange(y0 + 2, y0 + plank_h - 2)
            c.hline(gx, gx + rnd.randrange(3, 7), gy, dim(base, .06))
        if rnd.random() < .15:
            kx, ky = rnd.randrange(2, T - 3), y0 + plank_h // 2 - 1
            c.rect(kx, ky, kx + 1, ky, dim(base, .14))
    return c


def floor_squares(base, seed, size=16):
    rnd = random.Random(seed)
    c = Canvas()
    for sy in range(0, T, size):
        for sx in range(0, T, size):
            t = rnd.choice((-.03, 0, 0, .03))
            sq = tint(base, t)
            c.rect(sx, sy, sx + size - 1, sy + size - 1, sq)
            c.hline(sx, sx + size - 2, sy, lit(sq, .18))
            c.vline(sx, sy, sy + size - 2, lit(sq, .12))
            c.hline(sx, sx + size - 1, sy + size - 1, dim(sq, .22))
            c.vline(sx + size - 1, sy, sy + size - 1, dim(sq, .22))
            c.hline(sx + 1, sx + size - 2, sy + size - 2, dim(sq, .06))
            for _ in range(4):
                c.px(sx + rnd.randrange(2, size - 2), sy + rnd.randrange(2, size - 2), dim(sq, .07))
            if rnd.random() < .5:
                c.rect(sx + 2, sy + 2, sx + 4, sy + 2, lit(sq, .3))
    return c


def floor_marble(base, seed):
    rnd = random.Random(seed)
    c = floor_squares(base, seed, 32)
    x, y = rnd.randrange(T), 1
    for _ in range(40):
        c.px(x, y, dim(base, .1))
        x = (x + rnd.choice((-1, 0, 1, 1))) % T
        y += rnd.choice((0, 1))
        if y > T - 3:
            break
    return c


def floor_carpet(base, seed):
    rnd = random.Random(seed)
    c = Canvas()
    c.rect(0, 0, T - 1, T - 1, base)
    for y in range(T):
        for x in range(T):
            r = rnd.random()
            if r < .12:
                c.px(x, y, dim(base, .07))
            elif r < .19:
                c.px(x, y, lit(base, .06))
    for ox, oy in ((8, 8), (24, 24)):
        for dx, dy in ((0, -2), (-1, -1), (1, -1), (-2, 0), (2, 0), (-1, 1), (1, 1), (0, 2)):
            c.px(ox + dx, oy + dy, lit(base, .14))
        c.px(ox, oy, dim(base, .16))
    return c


def floor_grate(base, seed):
    rnd = random.Random(seed)
    c = Canvas()
    for sy in range(0, T, 16):
        for sx in range(0, T, 16):
            c.rect(sx, sy, sx + 15, sy + 15, base)
            c.hline(sx, sx + 15, sy, lit(base, .14))
            c.vline(sx, sy, sy + 15, lit(base, .1))
            c.hline(sx, sx + 15, sy + 15, dim(base, .4))
            c.vline(sx + 15, sy, sy + 15, dim(base, .4))
            for y in (4, 7, 10):
                c.hline(sx + 4, sx + 11, sy + y, dim(base, .45))
                c.hline(sx + 4, sx + 11, sy + y + 1, lit(base, .06))
            for rx, ry in ((2, 2), (13, 2), (2, 13), (13, 13)):
                c.px(sx + rx, sy + ry, lit(base, .3))
            if rnd.random() < .3:
                c.px(sx + rnd.randrange(3, 13), sy + 12, "#6cc070")
    return c


def floor_parquet(base, seed):
    rnd = random.Random(seed)
    c = Canvas()
    for by in range(4):
        for bx in range(4):
            col = tint(base, rnd.choice((-.03, -.01, 0, .02)))
            x0, y0 = bx * 8, by * 8
            c.rect(x0, y0, x0 + 7, y0 + 7, col)
            if (bx + by) % 2 == 0:
                for y in (y0 + 3, y0 + 7):
                    c.hline(x0, x0 + 7, y, dim(col, .12))
            else:
                for x in (x0 + 3, x0 + 7):
                    c.vline(x, y0, y0 + 7, dim(col, .12))
    return c


FLOORS = {
    # name: (style, base colour); main.gd's FLOOR_COLORS keeps the minimap close to these
    "lobby": (floor_squares, "#e7dccb"),
    "atrium": (floor_marble, "#ddd5c7"),
    "library": (floor_plank, "#b07b4c"),
    "lab": (floor_plank, "#d7b688"),
    "server": (floor_grate, "#566070"),
    "classroom": (floor_plank, "#c99a62"),
    "lounge": (floor_carpet, "#b57d66"),
    "study": (floor_carpet, "#9db08c"),
    "exam": (floor_parquet, "#c8a273"),
}


def floor_door():
    c = floor_squares("#cfc3ad", 7, 8)
    return c


def shade(mask):
    """Shadow a wall casts on the floor next to it."""
    c = Canvas()
    levels_n = (96, 76, 58, 42, 30, 20, 12, 6)
    levels_side = (54, 34, 18, 8)
    for y in range(T):
        for x in range(T):
            a = 0
            if mask & 1 and y < len(levels_n):
                a = max(a, levels_n[y])
            if mask & 2 and x < len(levels_side):
                a = max(a, levels_side[x])
            if mask & 4 and T - 1 - x < len(levels_side):
                a = max(a, levels_side[T - 1 - x] * .6)
            if a:
                c.p[x, y] = SHADOW + (int(a),)
    return c


# ---------------------------------------------------------------- walls

CAP = "#e6d7b8"
CAP_LINE = "#3b2c30"
FACE = "#efe4cc"
BASE_WOOD = "#8c5a35"


def cap(c, x0, y0, x1, y1, n=False, e=False, s=False, w=False, seed=0):
    rnd = random.Random(seed)
    c.rect(x0, y0, x1, y1, CAP)
    for _ in range((x1 - x0 + 1) * (y1 - y0 + 1) // 18):
        c.px(rnd.randrange(x0, x1 + 1), rnd.randrange(y0, y1 + 1), rnd.choice((lit(CAP, .2), dim(CAP, .06))))
    if n:
        c.hline(x0, x1, y0, CAP_LINE)
        c.hline(x0, x1, y0 + 1, lit(CAP, .4))
    if w:
        c.vline(x0, y0, y1, CAP_LINE)
        c.vline(x0 + 1, y0 + (2 if n else 0), y1, lit(CAP, .3))
    if e:
        c.vline(x1, y0, y1, CAP_LINE)
        c.vline(x1 - 1, y0 + (2 if n else 0), y1, dim(CAP, .12))
    if s:
        c.hline(x0, x1, y1, CAP_LINE)
        c.hline(x0 + (2 if w else 0), x1 - (2 if e else 0), y1 - 1, dim(CAP, .14))


def face(c, x0, x1, oy=LIFT, seed=0):
    """Wall face from oy to oy+31: cream paint, a rail and a wood baseboard
    (or the station's white panels, with the lab theme)."""
    if THEME.get("wall") == "panel":
        panel_face(c, x0, x1, oy, seed)
        return
    if THEME.get("wall") == "library":
        library_face(c, x0, x1, oy, seed)
        return
    rnd = random.Random(seed)
    c.rect(x0, oy, x1, oy + 31, FACE)
    c.hline(x0, x1, oy, dim(FACE, .38))
    c.hline(x0, x1, oy + 1, dim(FACE, .2))
    c.hline(x0, x1, oy + 2, dim(FACE, .08))
    for x in range(x0, x1 + 1):
        if x % 6 == 0:
            c.vline(x, oy + 3, oy + 21, lit(FACE, .25))
    for _ in range((x1 - x0 + 1) // 6):
        c.px(rnd.randrange(x0, x1 + 1), rnd.randrange(oy + 4, oy + 20), dim(FACE, .05))
    c.hline(x0, x1, oy + 22, lit(FACE, .3))
    c.hline(x0, x1, oy + 23, "#d6c4a2")
    c.hline(x0, x1, oy + 24, dim("#d6c4a2", .2))
    c.rect(x0, oy + 25, x1, oy + 26, dim(FACE, .06))
    c.hline(x0, x1, oy + 27, lit(BASE_WOOD, .3))
    c.rect(x0, oy + 28, x1, oy + 30, BASE_WOOD)
    c.hline(x0, x1, oy + 31, dim(BASE_WOOD, .45))


def wall_top(mask):
    c = Canvas(T, PH)
    cap(c, 0, LIFT, T - 1, PH - 1, n=mask & 1, e=mask & 2, s=mask & 4, w=mask & 8, seed=mask)
    return c


def wall_face(mask, seed=0):
    c = Canvas(T, PH)
    n, e, w = mask & 1, mask & 2, mask & 4
    cap(c, 0, 0, T - 1, LIFT - 1, n=n, e=e, w=w, seed=seed + 20)
    c.hline(0, T - 1, LIFT - 1, dim(CAP, .2))
    face(c, 0, T - 1, seed=seed)
    if w:
        c.vline(0, LIFT, PH - 1, CAP_LINE)
        c.vline(1, LIFT, PH - 1, dim(FACE, .1))
    if e:
        c.vline(T - 1, LIFT, PH - 1, CAP_LINE)
        c.vline(T - 2, LIFT, PH - 1, dim(FACE, .18))
    return c


def window_glass(c, x0, y0, x1, y1, seed=0):
    rnd = random.Random(seed)
    h = y1 - y0
    for y in range(y0, y1 + 1):
        c.hline(x0, x1, y, mix("#6fbde6", "#c4e7f6", (y - y0) / max(h, 1)))
    for _ in range(2):
        cx, cy = rnd.randrange(x0 + 3, x1 - 3), rnd.randrange(y0 + 2, y0 + max(3, h // 2))
        c.ellipse(cx, cy, 3.5, 1.6, "#f6fbff")
        c.ellipse(cx + 2.5, cy - 1, 2.2, 1.6, "#ffffff")
        c.hline(cx - 2, cx + 3, cy + 1, "#dcedf7")
    for i in range(3):
        c.px(x0 + 2 + i, y1 - 2 - i, "#e8f6fd")


def deco_window(c, x0=0):
    ox, oy = x0, LIFT
    c.rect(ox + 3, oy + 3, ox + 28, oy + 21, "#4b3d3c")
    c.rect(ox + 4, oy + 4, ox + 27, oy + 20, "#f4efe4")
    window_glass(c, ox + 6, oy + 6, ox + 25, oy + 18, seed=x0 + 3)
    c.rect(ox + 15, oy + 6, ox + 16, oy + 18, "#f4efe4")
    c.hline(ox + 6, ox + 25, oy + 12, "#f4efe4")
    c.hline(ox + 6, ox + 14, oy + 6, dim("#6fbde6", .15))
    c.rect(ox + 2, oy + 21, ox + 29, oy + 22, "#fbf7ee")
    c.hline(ox + 2, ox + 29, oy + 23, dim(FACE, .3))


def deco_tv(c, x0=0):
    ox, oy = x0, LIFT
    c.rect(ox + 3, oy + 3, ox + 28, oy + 19, "#1f232b")
    for y in range(oy + 5, oy + 18):
        c.hline(ox + 5, ox + 26, y, mix("#2b5d92", "#3f8fc9", (y - oy - 5) / 12))
    c.rect(ox + 7, oy + 7, ox + 16, oy + 9, "#f2c14e")
    c.rect(ox + 7, oy + 11, ox + 20, oy + 11, "#cfe6f7")
    c.rect(ox + 7, oy + 13, ox + 17, oy + 13, "#cfe6f7")
    for i, hgt in enumerate((3, 5, 4, 7)):
        c.rect(ox + 20 + i * 2, oy + 16 - hgt, ox + 20 + i * 2, oy + 16, "#7fd18b")
    c.hline(ox + 4, ox + 27, oy + 4, "#3a404c")
    c.rect(ox + 14, oy + 20, ox + 17, oy + 20, "#2b3038")


def deco_clock(c, x0=0):
    cx, cy = x0 + 16, LIFT + 11
    c.ellipse(cx, cy, 8, 8, "#6b4a33")
    c.ellipse(cx, cy, 6.5, 6.5, "#fdfaf2")
    for dx, dy in ((0, -5), (5, 0), (0, 5), (-5, 0)):
        c.px(cx + dx - 1 if dx > 0 else cx + dx, cy + dy - 1 if dy > 0 else cy + dy, "#6b4a33")
    c.vline(cx - 1, cy - 4, cy - 1, "#2b2b2b")
    c.hline(cx - 1, cx + 2, cy - 1, "#2b2b2b")
    c.px(cx + 1, cy + 1, "#d9534f")
    c.px(cx + 2, cy + 2, "#d9534f")
    c.px(cx - 4, cy - 4, lit("#6b4a33", .4))


def deco_poster(c, x0=0):
    ox, oy = x0, LIFT
    c.rect(ox + 8, oy + 2, ox + 23, oy + 21, "#3b2c30")
    c.rect(ox + 9, oy + 3, ox + 22, oy + 20, "#f6efe0")
    for y in range(oy + 4, oy + 14):
        c.hline(ox + 10, ox + 21, y, mix("#f2a65a", "#f7d58b", (y - oy - 4) / 9))
    c.ellipse(ox + 18, oy + 7, 2.2, 2.2, "#fff4c9")
    for x in range(ox + 10, ox + 22):
        top = oy + 13 - max(0, 4 - abs(x - ox - 14))
        c.vline(x, top, oy + 13, "#5a8a5a")
    c.hline(ox + 11, ox + 20, oy + 16, "#3b2c30")
    c.hline(ox + 11, ox + 17, oy + 18, "#9a8c80")
    c.px(ox + 15, oy + 1, "#d9534f")


def board_strip(c, x0, x1, mx):
    oy = LIFT
    c.rect(x0 + 2, oy + 2, x1 - 2, oy + 19, "#8d96a0")
    c.rect(x0 + 3, oy + 3, x1 - 3, oy + 18, "#fafbfb")
    c.hline(x0 + 3, x1 - 3, oy + 3, "#ffffff")
    rnd = random.Random(x0 * 7 + x1)
    for x in range(mx, mx + T, 8):
        if x0 + 5 <= x <= x1 - 12:
            col = rnd.choice(("#3f7fc4", "#d9534f", "#3f8f4d", "#3f7fc4"))
            c.hline(x + 1, x + 6, oy + 6, col)
            c.hline(x + 1, x + rnd.randrange(3, 7), oy + 9, dim("#9aa5b1", .1))
            c.hline(x + 1, x + rnd.randrange(2, 6), oy + 12, dim("#9aa5b1", .1))
            if rnd.random() < .5:
                c.frame(x + 1, oy + 14, x + 5, oy + 16, col)
    c.rect(x0 + 1, oy + 19, x1 - 1, oy + 21, "#aab2bb")
    c.hline(x0 + 1, x1 - 1, oy + 19, "#d4d9de")
    for x in range(mx + 6, mx + T, 14):
        if x0 + 4 <= x <= x1 - 6:
            c.rect(x, oy + 18, x + 3, oy + 18, rnd.choice(("#3f7fc4", "#d9534f", "#2b2b2b")))


def entrance_strip(c, x0, x1, mx):
    oy = LIFT
    c.rect(x0, oy, x1, oy + 31, "#5f6b78")
    c.rect(x0 + 2, oy + 2, x1 - 2, oy + 31, "#4c5763")
    for x in range(mx, mx + T):
        if x0 + 3 <= x <= x1 - 3:
            seam = (x - mx) in (0, 31)
            for y in range(oy + 3, oy + 31):
                c.px(x, y, "#4c5763" if seam else mix("#9fd2ee", "#d6eef9", (y - oy) / 30))
    for x in range(mx + 4, mx + 28, 9):
        for i in range(10):
            c.px(x + i // 2, oy + 6 + i, "#eef8fd")
    c.rect(mx + 26, oy + 14, mx + 27, oy + 22, "#c9d0d6")
    c.rect(mx + 4, oy + 14, mx + 5, oy + 22, "#c9d0d6")
    c.hline(x0, x1, oy + 31, "#3a4049")


def entrance_south_strip(c, x0, x1, mx):
    cap(c, x0, LIFT, x1, PH - 1, n=True, s=True)
    c.rect(x0 + 1, LIFT + 10, x1 - 1, LIFT + 21, "#5f6b78")
    for x in range(x0 + 1, x1):
        c.vline(x, LIFT + 12, LIFT + 19, "#4c5763" if (x - mx) % 32 in (0, 31) else "#a9d7ef")
    for x in range(mx + 5, mx + 27, 8):
        c.px(x, LIFT + 13, "#eef8fd")
        c.px(x + 1, LIFT + 14, "#eef8fd")


def boss_strip(open_):
    def draw(c, x0, x1, mx):
        oy = LIFT
        mid = (x0 + x1) // 2
        c.rect(x0, oy, x1, oy + 31, "#3e2a28")
        c.rect(mid - 4, oy - 8, mid + 4, oy - 4, "#2b3038")
        c.rect(mid - 3, oy - 7, mid + 3, oy - 5, "#6cc070" if open_ else "#e5534b")
        if open_:
            for y in range(oy + 2, oy + 32):
                c.hline(x0 + 3, x1 - 3, y, mix("#7a6650", "#c8a273", (y - oy) / 22))
            c.rect(x0 + 3, oy + 2, x0 + 5, oy + 31, "#8a3b33")
            c.rect(x1 - 5, oy + 2, x1 - 3, oy + 31, "#8a3b33")
        else:
            c.rect(x0 + 3, oy + 2, x1 - 3, oy + 31, "#8a3b33")
            for px0 in range(mx, mx + T, 16):
                if x0 + 3 <= px0 + 2 and px0 + 13 <= x1 - 3:
                    c.frame(px0 + 3, oy + 5, px0 + 12, oy + 14, dim("#8a3b33", .3))
                    c.frame(px0 + 3, oy + 18, px0 + 12, oy + 28, dim("#8a3b33", .3))
                    c.hline(px0 + 4, px0 + 11, oy + 6, lit("#8a3b33", .2))
                    c.hline(px0 + 4, px0 + 11, oy + 19, lit("#8a3b33", .2))
            c.vline(mid, oy + 2, oy + 31, "#4a2420")
            c.rect(mid - 3, oy + 15, mid - 2, oy + 18, "#f2c14e")
            c.rect(mid + 2, oy + 15, mid + 3, oy + 18, "#f2c14e")
    return draw


def decorated(draw):
    c = wall_face(1)
    draw(c)
    return c


def window_south():
    c = Canvas(T, PH)
    cap(c, 0, LIFT, T - 1, PH - 1, n=True, s=True, seed=5)
    c.rect(3, LIFT + 11, 28, LIFT + 20, "#4b3d3c")
    window_glass(c, 4, LIFT + 12, 27, LIFT + 19, seed=9)
    c.vline(15, LIFT + 12, LIFT + 19, "#f4efe4")
    return c


def wall_strip(j, draw, south=False):
    """A decoration that spans several wall cells (whiteboard, glass doors, double door)."""
    def full(c, x0, x1, mx):
        if not south:
            cap(c, 0, 0, 3 * T - 1, LIFT - 1, n=True)
            c.hline(0, 3 * T - 1, LIFT - 1, dim(CAP, .2))
            face(c, 0, 3 * T - 1)
        draw(c, x0, x1, mx)
    c = Canvas(3 * T, PH)
    x0 = 0 if j in ("m", "r") else T
    x1 = 3 * T - 1 if j in ("l", "m") else 2 * T - 1
    full(c, x0, x1, T)
    return c.crop(T, T)


# ---------------------------------------------------------------- props

WOOD = "#c98d55"
WOOD_FRONT = "#9b643a"
WOOD_DARK = "#5a3622"


def desk_body(c, x0, x1, mx, top=None, front=None):
    # read the colours now, not when the function was defined, so themes apply
    top = top or WOOD
    front = front or WOOD_FRONT
    rnd = random.Random(x0 + x1 * 3)
    c.rect(x0, 21, x1, 32, top)
    c.hline(x0, x1, 21, dim(top, .08))
    for _ in range((x1 - x0) // 5):
        gx, gy = rnd.randrange(x0 + 1, x1 - 4), rnd.randrange(23, 31)
        c.hline(gx, gx + rnd.randrange(3, 8), gy, dim(top, .07))
    c.hline(x0, x1, 32, lit(top, .28))
    c.rect(x0, 33, x1, 43, front)
    c.hline(x0, x1, 33, dim(front, .2))
    c.rect(x0 + 13, 37, x1 - 13, 43, WOOD_DARK)
    c.hline(x0 + 13, x1 - 13, 37, dim(WOOD_DARK, .3))
    for px0 in (x0 + 1, x1 - 11):
        c.rect(px0, 34, px0 + 10, 44, front)
        for y in (38, 41):
            c.hline(px0 + 1, px0 + 9, y, dim(front, .3))
        c.hline(px0 + 1, px0 + 9, 35, lit(front, .1))
        c.rect(px0 + 4, 36, px0 + 6, 36, "#e8c27a")
        c.rect(px0 + 4, 39, px0 + 6, 39, "#e8c27a")
    c.rect(x0 + 1, 45, x0 + 3, 46, WOOD_DARK)
    c.rect(x1 - 3, 45, x1 - 1, 46, WOOD_DARK)


def monitor(c, mx, screen):
    c.rect(mx + 6, 5, mx + 25, 20, "#2c3340")
    c.hline(mx + 6, mx + 25, 5, "#454e5e")
    c.rect(mx + 14, 21, mx + 17, 24, "#3a4250")
    c.rect(mx + 10, 25, mx + 21, 26, "#3a4250")
    c.hline(mx + 10, mx + 21, 25, "#566072")
    screen(c, mx + 8, 7, mx + 23, 18)


def screen_idle(c, x0, y0, x1, y1):
    for y in range(y0, y1 + 1):
        c.hline(x0, x1, y, mix("#4d6f8f", "#7fa3c0", (y - y0) / (y1 - y0)))
    c.hline(x0, x1, y0, "#cfe0ee")
    c.rect(x0 + 2, y0 + 3, x0 + 7, y0 + 6, "#dbe8f2")
    c.hline(x0 + 9, x1 - 2, y0 + 4, "#a9c3d8")
    c.hline(x0 + 9, x1 - 4, y0 + 6, "#a9c3d8")
    c.hline(x0 + 2, x1 - 3, y0 + 9, "#a9c3d8")


def screen_quiz(c, x0, y0, x1, y1):
    for y in range(y0, y1 + 1):
        c.hline(x0, x1, y, mix("#2f7fd0", "#59b0f0", (y - y0) / (y1 - y0)))
    c.rect(x0 + 2, y0 + 2, x1 - 2, y1 - 2, "#f6fbff")
    q = [".##.", "#..#", "..#.", ".#..", "....", ".#.."]
    for dy, row in enumerate(q):
        for dx, ch in enumerate(row):
            if ch == "#":
                c.px(x0 + 6 + dx, y0 + 3 + dy, "#e3a21a")
    c.hline(x0 + 3, x0 + 4, y1 - 3, "#59b0f0")
    c.hline(x1 - 4, x1 - 3, y1 - 3, "#59b0f0")


def screen_done(c, x0, y0, x1, y1):
    for y in range(y0, y1 + 1):
        c.hline(x0, x1, y, mix("#2f8a48", "#5cc479", (y - y0) / (y1 - y0)))
    for dx, dy in ((0, 0), (1, 1), (2, 2), (3, 1), (4, 0), (5, -1), (6, -2), (7, -3)):
        c.rect(x0 + 4 + dx, y0 + 7 + dy, x0 + 4 + dx, y0 + 8 + dy, "#f0fff2")


def keyboard(c, mx):
    c.rect(mx + 7, 27, mx + 22, 30, "#3d4552")
    c.hline(mx + 7, mx + 22, 27, "#5a6474")
    for x in range(mx + 8, mx + 22, 2):
        c.px(x, 28, "#8a94a4")
        c.px(x + 1, 29, "#8a94a4")
    c.rect(mx + 25, 28, mx + 26, 30, "#d9dde2")


def deco_papers(c, mx):
    c.rect(mx + 4, 24, mx + 14, 30, "#f6f1e4")
    c.rect(mx + 5, 23, mx + 15, 29, "#fffdf6")
    for y in (25, 27):
        c.hline(mx + 7, mx + 13, y, "#b9b2a4")
    c.rect(mx + 22, 23, mx + 25, 28, "#d9534f")
    c.hline(mx + 22, mx + 25, 23, lit("#d9534f", .3))
    c.rect(mx + 26, 24, mx + 26, 26, "#d9534f")
    c.rect(mx + 17, 29, mx + 21, 29, "#f2c14e")


def deco_lamp(c, mx):
    for i, col in enumerate(("#4f7fb5", "#6cb466", "#e98a4f")):
        c.rect(mx + 3, 28 - i * 2, mx + 13, 29 - i * 2, col)
        c.hline(mx + 3, mx + 13, 28 - i * 2, lit(col, .25))
    c.rect(mx + 20, 28, mx + 26, 29, "#3a3a3a")
    c.vline(mx + 23, 14, 27, "#c8773a")
    c.vline(mx + 24, 14, 27, dim("#c8773a", .2))
    shade_c = THEME.get("lamp_shade", "#d0803f")
    c.rect(mx + 18, 10, mx + 26, 14, shade_c)
    c.hline(mx + 18, mx + 26, 10, lit(shade_c, .3))
    c.rect(mx + 19, 15, mx + 25, 15, "#fff1b8")


def prop_desk(j, deco):
    def draw(c, x0, x1, mx):
        desk_body(c, x0, x1, mx)
        deco(c, mx)
    return joined(j, draw)


def deco_pc(screen):
    def draw(c, mx):
        monitor(c, mx, screen)
        keyboard(c, mx)
    return draw


def deco_quiz_pc(c, mx):
    deco_pc(screen_quiz)(c, mx)
    c.rect(mx + 24, 6, mx + 27, 9, "#f7d154")


def deco_boss(c, mx):
    c.rect(mx + 1, 1, mx + 30, 22, "#22262c")
    c.hline(mx + 1, mx + 30, 1, "#3a3f49")
    for y in range(3, 21):
        c.hline(mx + 3, mx + 28, y, mix("#7a1f1f", "#d24a3f", (y - 3) / 17))
    for dx, dy in ((0, 0), (1, 1), (2, 1), (3, 2)):
        c.px(mx + 7 + dx, 7 + dy, "#ffd2c8")
        c.px(mx + 24 - dx, 7 + dy, "#ffd2c8")
    c.rect(mx + 9, 10, mx + 11, 12, "#ffd2c8")
    c.rect(mx + 20, 10, mx + 22, 12, "#ffd2c8")
    c.rect(mx + 9, 15, mx + 22, 17, "#ffd2c8")
    for x in range(mx + 10, mx + 22, 3):
        c.vline(x, 15, 17, "#7a1f1f")
    c.rect(mx + 13, 23, mx + 18, 26, "#3a3f49")
    keyboard(c, mx)


def prop_table(j):
    top, front = THEME["table"]

    def draw(c, x0, x1, mx):
        c.rect(x0, 24, x1, 35, top)
        c.hline(x0, x1, 24, dim(top, .06))
        c.hline(x0, x1, 35, lit(top, .3))
        c.rect(x0, 36, x1, 38, front)
        for lx in (x0 + 1, x1 - 3):
            c.rect(lx, 39, lx + 2, 46, dim(front, .15))
        c.rect(mx + 6, 27, mx + 25, 32, "#fffaf0")
        c.vline(mx + 15, 27, 32, "#d8cfbd")
        c.vline(mx + 16, 27, 32, "#c4b9a5")
        for y in (28, 30):
            c.hline(mx + 8, mx + 13, y, "#b9b2a4")
            c.hline(mx + 18, mx + 23, y, "#b9b2a4")
    return joined(j, draw)


def prop_coffee():
    c = Canvas(T, PH)
    c.rect(3, 30, 28, 37, "#8f5e3a")
    c.hline(3, 28, 30, dim("#8f5e3a", .1))
    c.hline(3, 28, 37, lit("#8f5e3a", .3))
    c.rect(3, 38, 28, 40, "#6a4128")
    c.rect(4, 41, 6, 44, "#4f3020")
    c.rect(25, 41, 27, 44, "#4f3020")
    c.rect(7, 32, 14, 35, "#e8e2d4")
    c.hline(7, 14, 32, "#4f8fc9")
    c.ellipse(20, 33, 2, 1.5, "#f4f1ea")
    c.px(20, 33, "#7a4a2a")
    c.ellipse(24, 34, 1.6, 1.2, "#d9534f")
    c.outline()
    c.shadow(16, 45, 13, 2.5)
    return c


def office_chair(color):
    c = Canvas(T, PH)
    c.rect(7, 30, 24, 34, dim(color, .25))
    c.rect(9, 13, 22, 30, color)
    c.rect(10, 12, 21, 12, color)
    c.vline(10, 14, 28, lit(color, .2))
    c.vline(21, 14, 29, dim(color, .2))
    c.hline(10, 21, 13, lit(color, .3))
    c.rect(12, 17, 19, 25, lit(color, .08))
    c.rect(14, 35, 17, 39, "#3a3f49")
    c.rect(8, 40, 23, 41, "#2f343d")
    for x in (8, 15, 22):
        c.rect(x, 42, x + 1, 43, "#1f232a")
    c.outline()
    c.shadow(16, 44, 9, 2)
    return c


def armchair(color):
    c = Canvas(T, PH)
    c.rect(6, 14, 25, 30, color)
    c.hline(6, 25, 14, lit(color, .3))
    c.rect(8, 16, 23, 27, lit(color, .06))
    for x0 in (3, 23):
        c.rect(x0, 22, x0 + 5, 39, dim(color, .12))
        c.hline(x0, x0 + 5, 22, lit(color, .25))
    c.rect(9, 28, 22, 34, lit(color, .14))
    c.hline(9, 22, 28, lit(color, .3))
    c.rect(9, 35, 22, 39, dim(color, .2))
    c.rect(4, 40, 6, 42, WOOD_DARK)
    c.rect(25, 40, 27, 42, WOOD_DARK)
    c.outline()
    c.shadow(16, 44, 13, 2)
    return c


def prop_bench(j, color="#5d9a6a"):
    def draw(c, x0, x1, mx):
        c.rect(x0, 27, x1, 33, lit(color, .1))
        c.hline(x0, x1, 27, lit(color, .3))
        for x in range(mx + 8, mx + T, 16):
            if x0 + 2 < x < x1 - 2:
                c.px(x, 30, dim(color, .2))
        c.rect(x0, 34, x1, 38, dim(color, .2))
        c.rect(x0 + 2, 39, x0 + 3, 45, "#5a616c")
        c.rect(x1 - 3, 39, x1 - 2, 45, "#5a616c")
    c = joined(j, draw)
    c.shadow(16, 45, 15, 2)
    return c


BOOKS = ("#4f7fb5", "#e3b341", "#5fa060", "#c9544b", "#8d6bb5", "#e98a4f", "#3f8f8a", "#d8cbb0", "#6a4a8a")


def prop_shelf(j, n):
    frame_c = THEME["shelf"]

    def draw(c, x0, x1, mx):
        rnd = random.Random(n * 31 + 7)
        c.rect(x0, 2, x1, 46, frame_c)
        c.rect(x0, 2, x1, 5, lit(frame_c, .25))
        c.hline(x0, x1, 2, lit(frame_c, .4))
        for sy in (8, 21, 34):
            c.rect(mx + 2, sy, mx + 29, sy + 9, "#3e2618")
            c.hline(mx + 2, mx + 29, sy, dim("#3e2618", .3))
            x = mx + 3
            while x < mx + 28:
                if rnd.random() < .1:
                    x += 3
                    continue
                w = rnd.choice((2, 2, 3))
                if x + w > mx + 29:
                    break
                hgt = rnd.randrange(6, 10)
                col = rnd.choice(BOOKS)
                c.rect(x, sy + 10 - hgt, x + w - 1, sy + 9, col)
                c.hline(x, x + w - 1, sy + 10 - hgt, lit(col, .3))
                c.hline(x, x + w - 1, sy + 6, lit(col, .2))
                c.vline(x + w - 1, sy + 11 - hgt, sy + 9, dim(col, .2))
                x += w
            c.rect(mx + 1, sy + 10, mx + 30, sy + 11, lit(frame_c, .1))
        c.rect(mx + 0, 6, mx + 1, 46, dim(frame_c, .1))
        c.rect(mx + 30, 6, mx + 31, 46, dim(frame_c, .25))
        c.rect(x0, 45, x1, 46, dim(frame_c, .35))
    c = joined(j, draw)
    c.shadow(16, 46, 15, 1.6, 60)
    return c


def foliage(c, blobs, dark="#3b6e2f", mid="#5c9a3a", light="#8cc152"):
    for cx, cy, r in blobs:
        c.ellipse(cx, cy + 1, r, r * .9, dark)
    for cx, cy, r in blobs:
        c.ellipse(cx - .5, cy - .5, r - 1.2, r * .9 - 1.2, mid)
    rnd = random.Random(len(blobs))
    for cx, cy, r in blobs:
        c.ellipse(cx - r * .35, cy - r * .4, r * .45, r * .35, light)
        for _ in range(4):
            c.px(int(cx + rnd.uniform(-r, r) * .7), int(cy + rnd.uniform(-r, r) * .7), dim(mid, .25))


def plant_pot(c, top=34):
    pot = THEME["pot"]
    c.rect(9, top, 22, top + 2, lit(pot, .15))
    c.hline(9, 22, top, lit(pot, .35))
    for i, y in enumerate(range(top + 3, 46)):
        inset = i // 4
        c.hline(10 + inset, 21 - inset, y, pot)
        c.px(11 + inset, y, lit(pot, .2))
        c.px(20 - inset, y, dim(pot, .2))


def prop_plant(variant):
    c = Canvas(T, PH)
    if variant == 0:
        plant_pot(c)
        foliage(c, [(16, 14, 8), (9, 21, 6.5), (23, 21, 6.5), (16, 26, 7), (11, 11, 5), (21, 11, 5)])
    else:
        plant_pot(c, 36)
        leaves = [(16, 6, 3, 9), (10, 12, 3, 8), (22, 12, 3, 8), (6, 21, 3, 7), (26, 21, 3, 7), (13, 22, 3, 9),
                  (19, 22, 3, 9)]
        for cx, cy, rx, ry in leaves:
            c.ellipse(cx, cy, rx, ry, "#2f6b3a")
        for cx, cy, rx, ry in leaves:
            c.ellipse(cx - .5, cy - .5, rx - 1, ry - 1, "#4f9a4f")
            c.vline(cx, cy - ry + 3, cy + ry - 2, "#7cc46e")
        c.vline(16, 26, 35, "#3b6e2f")
    c.outline()
    c.shadow(16, 46, 8, 1.6)
    return c


def prop_vending():
    c = Canvas(T, PH)
    body = "#c23b34"
    c.rect(4, 0, 27, 46, body)
    c.rect(4, 0, 27, 3, lit(body, .3))
    c.vline(4, 4, 46, lit(body, .15))
    c.vline(27, 4, 46, dim(body, .25))
    c.rect(7, 6, 20, 33, "#252b36")
    for row, y in enumerate((8, 15, 22, 29)):
        c.hline(7, 20, y + 4, "#566072")
        for i, x in enumerate(range(8, 20, 3)):
            col = BOOKS[(row * 4 + i) % len(BOOKS)]
            c.rect(x, y, x + 1, y + 3, col)
            c.px(x, y, lit(col, .4))
    for i in range(6):
        c.px(9 + i, 7 + i * 2, "#5d6b80")
    c.rect(22, 7, 25, 12, "#1f232a")
    c.rect(23, 8, 24, 9, "#7fd18b")
    for y in (15, 18, 21):
        c.rect(22, y, 25, y + 1, "#e8e8e8")
    c.rect(23, 25, 24, 28, "#2a2a2a")
    c.rect(7, 37, 20, 41, "#14171d")
    c.hline(7, 20, 37, "#3a404c")
    c.rect(8, 43, 23, 44, lit(body, .2))
    c.outline()
    c.shadow(16, 46, 13, 2)
    return c


def prop_water():
    c = Canvas(T, PH)
    c.rect(11, 2, 20, 19, "#8fcfee")
    c.rect(13, 0, 18, 2, "#4f8fc9")
    c.vline(12, 4, 17, "#d4efff")
    c.vline(13, 5, 9, "#ffffff")
    c.hline(11, 20, 10, "#6fb6dc")
    c.rect(8, 20, 23, 45, "#eef0f2")
    c.rect(8, 20, 23, 22, "#ffffff")
    c.vline(23, 23, 45, "#c9ced4")
    c.rect(10, 26, 21, 33, "#d6dbe0")
    c.rect(12, 27, 13, 29, "#4f8fc9")
    c.rect(18, 27, 19, 29, "#d9534f")
    c.rect(11, 32, 20, 33, "#9aa3ad")
    c.outline()
    c.shadow(16, 46, 9, 1.8)
    return c


def prop_counter(j):
    top, front = THEME["counter"]

    def draw(c, x0, x1, mx):
        c.rect(x0, 16, x1, 23, top)
        c.hline(x0, x1, 16, dim(top, .08))
        c.hline(x0, x1, 23, lit(top, .3))
        c.rect(x0, 24, x1, 45, front)
        c.hline(x0, x1, 24, dim(front, .3))
        for x in range(mx + 3, mx + T, 10):
            if x0 + 2 <= x <= x1 - 8:
                c.rect(x, 27, x + 6, 42, lit(front, .08))
                c.vline(x + 6, 27, 42, dim(front, .22))
                c.hline(x, x + 6, 42, dim(front, .22))
        c.rect(x0, 31, x1, 32, "#3f8f8a")
        c.hline(x0, x1, 46, dim(front, .4))
        c.rect(mx + 9, 18, mx + 15, 21, "#fffdf6")
        c.rect(mx + 20, 18, mx + 22, 20, "#e3b341")
    return joined(j, draw)


def prop_sofa(j, color="#4f7fa8"):
    def draw(c, x0, x1, mx):
        c.rect(x0, 14, x1, 29, color)
        c.hline(x0, x1, 14, lit(color, .3))
        c.rect(x0, 28, x1, 36, lit(color, .14))
        c.hline(x0, x1, 28, lit(color, .32))
        c.vline(mx + 15, 16, 26, dim(color, .15))
        c.vline(mx + 16, 29, 35, dim(color, .15))
        c.rect(x0, 37, x1, 41, dim(color, .22))
        for ax in (x0, x1 - 5):
            c.rect(ax, 20, ax + 5, 41, dim(color, .1))
            c.hline(ax, ax + 5, 20, lit(color, .25))
        c.rect(x0 + 2, 42, x0 + 4, 44, WOOD_DARK)
        c.rect(x1 - 4, 42, x1 - 2, 44, WOOD_DARK)
    c = joined(j, draw)
    c.shadow(16, 45, 15, 2)
    return c


def prop_rack(j):
    body = "#2a2f38"

    def draw(c, x0, x1, mx):
        rnd = random.Random(x0 * 13 + x1)
        c.rect(x0, 0, x1, 46, body)
        c.rect(x0, 0, x1, 4, "#4a5260")
        c.hline(x0, x1, 0, "#626c7c")
        c.rect(mx, 5, mx + 1, 46, "#1c2027")
        c.rect(mx + 30, 5, mx + 31, 46, "#1c2027")
        for y in range(7, 44, 5):
            c.rect(mx + 3, y, mx + 28, y + 3, "#3a414d")
            c.hline(mx + 3, mx + 28, y, "#4d5565")
            for x in range(mx + 14, mx + 27, 2):
                c.px(x, y + 2, "#262b33")
            for i in range(3):
                c.px(mx + 5 + i * 2, y + 1, rnd.choice(("#6cc070", "#6cc070", "#f2c14e", "#4f9fe0", "#2c323b")))
    c = joined(j, draw)
    c.shadow(16, 46, 15, 1.6)
    return c


def prop_locker():
    c = Canvas(T, PH)
    body = THEME["locker"]
    c.rect(3, 2, 28, 46, body)
    c.rect(3, 2, 28, 5, lit(body, .3))
    for x0 in (4, 16):
        c.rect(x0, 7, x0 + 11, 45, lit(body, .05))
        c.vline(x0 + 11, 7, 45, dim(body, .3))
        for y in (10, 12, 14):
            c.hline(x0 + 2, x0 + 9, y, dim(body, .35))
        c.rect(x0 + 8, 24, x0 + 9, 28, "#dfe4e8")
        c.rect(x0 + 3, 18, x0 + 6, 19, "#f3efe4")
    c.outline()
    c.shadow(16, 46, 13, 1.8)
    return c


def prop_printer():
    c = Canvas(T, PH)
    body = "#d5d9de"
    c.rect(3, 24, 28, 43, body)
    c.rect(3, 18, 28, 24, lit(body, .35))
    c.rect(3, 18, 28, 19, dim(body, .1))
    c.rect(5, 20, 22, 23, "#8d949e")
    c.rect(23, 20, 27, 23, "#3a404c")
    c.px(24, 21, "#6cc070")
    c.px(26, 21, "#f2c14e")
    c.rect(6, 28, 25, 30, "#2f343d")
    c.rect(8, 27, 23, 29, "#ffffff")
    c.hline(3, 28, 33, dim(body, .2))
    c.hline(3, 28, 38, dim(body, .2))
    c.rect(13, 35, 18, 36, dim(body, .35))
    c.rect(13, 40, 18, 41, dim(body, .35))
    c.rect(4, 44, 27, 45, "#3a404c")
    c.outline()
    c.shadow(16, 46, 13, 1.8)
    return c


def prop_bin():
    c = Canvas(T, PH)
    for i, y in enumerate(range(33, 46)):
        inset = i // 5
        c.hline(10 + inset, 21 - inset, y, "#7d8792")
        if y % 2:
            for x in range(11 + inset, 21 - inset, 2):
                c.px(x, y, "#6a737d")
    c.rect(9, 31, 22, 33, "#9aa3ad")
    c.ellipse(16, 31, 6, 1.6, "#4a515c")
    c.ellipse(13, 30, 2.4, 1.8, "#f6f1e4")
    c.ellipse(18, 30.5, 2, 1.5, "#ffffff")
    c.outline()
    c.shadow(16, 46, 7, 1.5)
    return c


# ---------------------------------------------------------------- more floors

def floor_checker(base, seed, size=16):
    rnd = random.Random(seed)
    c = Canvas()
    other = "#c4744f"
    for sy in range(0, T, size):
        for sx in range(0, T, size):
            col = base if (sx // size + sy // size) % 2 == 0 else other
            col = tint(col, rnd.choice((-.02, 0, .02)))
            c.rect(sx, sy, sx + size - 1, sy + size - 1, col)
            c.hline(sx, sx + size - 2, sy, lit(col, .15))
            c.hline(sx, sx + size - 1, sy + size - 1, dim(col, .18))
            c.vline(sx + size - 1, sy, sy + size - 1, dim(col, .18))
    return c


def floor_terrazzo(base, seed):
    rnd = random.Random(seed)
    c = Canvas()
    c.rect(0, 0, T - 1, T - 1, base)
    for _ in range(46):
        x, y = rnd.randrange(T), rnd.randrange(T)
        col = rnd.choice(("#f6f1e6", dim(base, .25), "#c98d55", "#7a9a8a", lit(base, .2)))
        c.px(x, y, col)
        if rnd.random() < .3:
            c.px((x + 1) % T, y, col)
    return c


def floor_deck(base, seed):
    """Outdoor decking: vertical boards with screw heads."""
    rnd = random.Random(seed)
    c = Canvas()
    for bx in range(0, T, 8):
        col = tint(base, rnd.choice((-.05, -.02, 0, .03)))
        c.rect(bx, 0, bx + 7, T - 1, col)
        c.vline(bx + 7, 0, T - 1, dim(base, .35))
        c.vline(bx, 0, T - 1, lit(col, .1))
        for y in (5, 21):
            c.px(bx + 2, y, dim(base, .3))
            c.px(bx + 5, y, dim(base, .3))
        for _ in range(2):
            gy = rnd.randrange(T - 5)
            c.vline(bx + rnd.randrange(2, 6), gy, gy + rnd.randrange(3, 6), dim(col, .08))
    return c


FLOORS.update({
    "cafe": (floor_checker, "#efe5d0"),
    "gallery": (floor_terrazzo, "#d9d2c6"),
    "corridor": (floor_squares, "#d8cfc0"),
    "terrace": (floor_deck, "#a87a52"),
    # the central library: dark parquet, old boards, green and red carpets, worn stone
    "readinghall": (floor_parquet, "#a8743f"),
    "stacks": (floor_plank, "#6e4329"),
    "greencarpet": (floor_carpet, "#3f6650"),
    "redcarpet": (floor_carpet, "#7c3a3a"),
    "libstone": (floor_marble, "#cdbf9f"),
})


def void_floor(seed, edge=False):
    """Looking down an opening to the floor below: dark, with the lower floor's pattern."""
    rnd = random.Random(seed)
    c = floor_marble("#ddd5c7", seed)
    for y in range(T):
        for x in range(T):
            r, g, b, _ = c.p[x, y]
            c.p[x, y] = (int(r * .2 + 12), int(g * .2 + 13), int(b * .2 + 20), 255)
    for _ in range(6):
        c.px(rnd.randrange(T), rnd.randrange(T), "#343b4a")
    if edge:
        # under the slab: a deep shadow fading down
        for y in range(14):
            for x in range(T):
                r, g, b, _ = c.p[x, y]
                k = 0.25 + 0.75 * y / 14
                c.p[x, y] = (int(r * k), int(g * k), int(b * k), 255)
    return c


RUGS = {
    "red": ("#9c3b33", "#e3b341", "#c8574a"),
    "teal": ("#2f6f6a", "#e6d7b8", "#3d8b85"),
    "gold": ("#a8742a", "#5a3622", "#c99442"),
}


def rug(style, pos):
    """One of 9 pieces of a rug: pos is n/s/e/w/c and their corner pairs."""
    body, border, pattern = RUGS[style]
    c = Canvas()
    c.rect(0, 0, T - 1, T - 1, body)
    rnd = random.Random(len(pos) + len(style))
    for _ in range(40):
        c.px(rnd.randrange(T), rnd.randrange(T), dim(body, .08))
    if pos == "c" or True:
        for ox, oy in ((8, 8), (24, 24), (24, 8), (8, 24)):
            for d in range(4):
                c.px(ox + d, oy - 3 + d, pattern)
                c.px(ox - d, oy + 3 - d, pattern)
                c.px(ox - 3 + d, oy - d, pattern)
                c.px(ox + 3 - d, oy + d, pattern)
    if "n" in pos:
        c.rect(0, 0, T - 1, 4, border)
        c.hline(0, T - 1, 5, dim(body, .3))
        for x in range(0, T, 2):
            c.px(x, 0, lit(border, .3))
    if "s" in pos:
        c.rect(0, T - 5, T - 1, T - 1, border)
        c.hline(0, T - 1, T - 6, dim(body, .3))
        for x in range(0, T, 2):
            c.px(x, T - 1, lit(border, .3))
    if "w" in pos:
        c.rect(0, 0, 4, T - 1, border)
        c.vline(5, 0, T - 1, dim(body, .3))
    if "e" in pos:
        c.rect(T - 5, 0, T - 1, T - 1, border)
        c.vline(T - 6, 0, T - 1, dim(body, .3))
    return c


RUG_PIECES = ("nw", "n", "ne", "w", "c", "e", "sw", "s", "se")


# ---------------------------------------------------------------- railings round an opening

GLASS = (170, 214, 236)


def glass_px(c, x, y, alpha=120):
    if 0 <= x < c.w and 0 <= y < c.h:
        c.p[x, y] = GLASS + (alpha,)


def railing(mask):
    """Glass balustrade on the sides of a void cell that border floor: bits N=1 E=2 S=4 W=8."""
    c = Canvas(T, PH)
    metal, post = "#b9c0c8", "#7d8792"
    if mask & 1:
        # slab edge, then the glass panel standing on it, seen from the front
        c.rect(0, LIFT + 4, T - 1, LIFT + 7, "#8a8f99")
        c.hline(0, T - 1, LIFT + 8, "#4a505c")
        for y in range(LIFT - 8, LIFT + 4):
            for x in range(T):
                glass_px(c, x, y, 95 if (x + y) % 7 else 150)
        c.hline(0, T - 1, LIFT - 10, metal)
        c.hline(0, T - 1, LIFT - 9, dim(metal, .3))
        for x in (0, 16):
            c.rect(x, LIFT - 9, x + 1, LIFT + 4, post)
    if mask & 4:
        for y in range(PH - 12, PH - 1):
            for x in range(T):
                glass_px(c, x, y, 80)
        c.hline(0, T - 1, PH - 13, metal)
        c.hline(0, T - 1, PH - 1, "#6a707c")
    if mask & 8:
        for y in range(LIFT - 8, PH - 1):
            glass_px(c, 1, y, 140)
            glass_px(c, 2, y, 90)
        c.vline(0, LIFT - 10, PH - 1, metal)
        for y in range(LIFT, PH, 16):
            c.rect(0, y, 2, y + 1, post)
    if mask & 2:
        for y in range(LIFT - 8, PH - 1):
            glass_px(c, T - 2, y, 140)
            glass_px(c, T - 3, y, 90)
        c.vline(T - 1, LIFT - 10, PH - 1, metal)
        for y in range(LIFT, PH, 16):
            c.rect(T - 3, y, T - 1, y + 1, post)
    return c


# ---------------------------------------------------------------- escalators

ESC_W, ESC_CELLS = 2 * T, 4
ESC_H = ESC_CELLS * T + LIFT
ESC_FRAMES = 4


def escalator(up, frame):
    """A 2x4-cell escalator running north-south, plus its cast shadow on the right.

    Up: board at the south end and ride north (steps brighten as they rise).
    Down: board at the north end and ride south into the dark opening."""
    shadow_w = 10
    c = Canvas(ESC_W + shadow_w, ESC_H)
    top, bottom = LIFT, ESC_H - 1          # footprint rows on the canvas
    # cast shadow, longer toward the high end
    for y in range(top, bottom + 1):
        t = (bottom - y) / (bottom - top) if up else (y - top) / (bottom - top)
        reach = int(2 + t * (shadow_w - 2))
        for x in range(ESC_W - 2, ESC_W - 2 + reach):
            c.p[x, y] = SHADOW + (int(70 * (1 - (x - ESC_W + 2) / max(reach, 1))),)
    # skirt and truss
    c.rect(0, top, ESC_W - 1, bottom, "#3a404c")
    c.rect(ESC_W - 4, top, ESC_W - 1, bottom, "#2b3038")
    # steps
    x0, x1 = 11, ESC_W - 12
    step = 8
    run_top, run_bottom = top + 18, bottom - 18
    span = run_bottom - run_top + 1
    shift = (frame * 2) % step
    for y in range(run_top, run_bottom + 1):
        k = (y - run_top + (shift if up else -shift)) % step
        t = (y - run_top) / span
        tread = mix("#9aa3ae", "#5d6572", t) if up else mix("#7d8693", "#1f232b", t)
        if k < 2:
            col = dim(tread, .45)
        else:
            col = tread
        c.hline(x0, x1, y, col)
        if k >= 2:
            for gx in range(x0 + 1, x1, 3):
                c.px(gx, y, dim(tread, .18))
        if k == 2:
            c.px(x0, y, "#e3b341")
            c.px(x1, y, "#e3b341")
    if not up:
        # the far end drops away into the floor below
        for y in range(run_bottom - 22, run_bottom + 1):
            a = (y - run_bottom + 22) / 22
            for x in range(x0, x1 + 1):
                r, g, b, _ = c.p[x, y]
                c.p[x, y] = (int(r * (1 - a * .8)), int(g * (1 - a * .8)), int(b * (1 - a * .7) + a * 8), 255)
    # landings: comb plates with a yellow safety edge
    for ly0, ly1, edge in ((top, run_top - 1, run_top - 1), (run_bottom + 1, bottom, run_bottom + 1)):
        c.rect(x0 - 1, ly0, x1 + 1, ly1, "#aab2bb")
        for y in range(ly0 + 1, ly1, 2):
            c.hline(x0, x1, y, "#c4cbd2")
        c.hline(x0 - 1, x1 + 1, edge, "#e3b341")
    if not up:
        c.rect(x0 - 1, run_bottom + 1, x1 + 1, bottom, "#14171d")
    # arrow on the boarding landing
    ax = (x0 + x1) // 2
    ay = (bottom - 9) if up else (top + 9)
    arrow = "#5cc479" if up else "#e5534b"
    for i in range(5):
        if up:
            c.hline(ax - i, ax + i, ay - 2 + i, arrow)
        else:
            c.hline(ax - i, ax + i, ay + 2 - i, arrow)
    # balustrades: glass with a black rubber handrail on top
    for bx in (2, ESC_W - 11):
        for y in range(top - 6, bottom - 2):
            for x in range(bx, bx + 8):
                a = 150 if x in (bx, bx + 7) else 90
                if (x + y) % 9 == 0:
                    a = 190
                c.p[x, y] = GLASS + (a,)
        c.rect(bx + 2, top - 9, bx + 5, bottom - 2, "#22262c")
        c.vline(bx + 3, top - 9, bottom - 2, "#3d4350")
        c.rect(bx + 1, bottom - 3, bx + 6, bottom, "#7d8792")
        c.rect(bx + 1, top - 9, bx + 6, top - 7, "#7d8792")
    return c


# ---------------------------------------------------------------- more props

def prop_round_table():
    c = Canvas(T, PH)
    c.ellipse(16, 31, 12, 6.5, "#8f5e3a")
    c.ellipse(16, 30, 12, 6, "#c98d55")
    c.ellipse(14, 28.5, 7, 2.5, lit("#c98d55", .18))
    c.rect(15, 37, 17, 43, "#4f3020")
    c.rect(11, 43, 21, 44, "#3a2418")
    c.ellipse(11, 29, 2.2, 1.6, "#f4f1ea")
    c.px(11, 29, "#6a3d22")
    c.ellipse(21, 31, 2.2, 1.6, "#f4f1ea")
    c.px(21, 31, "#6a3d22")
    c.rect(15, 26, 18, 27, "#e3b341")
    c.outline()
    c.shadow(16, 44, 9, 2)
    return c


def prop_espresso(j):
    top, front = "#f3ede1", "#9b643a"

    def draw(c, x0, x1, mx):
        prop_counter_body(c, x0, x1, mx, top, front)
        c.rect(mx + 6, 2, mx + 25, 17, "#3a404c")
        c.rect(mx + 6, 2, mx + 25, 4, "#5a6474")
        c.rect(mx + 9, 7, mx + 22, 11, "#c9d0d6")
        c.rect(mx + 11, 12, mx + 12, 15, "#22262c")
        c.rect(mx + 19, 12, mx + 20, 15, "#22262c")
        c.px(mx + 15, 8, "#e5534b")
        c.px(mx + 17, 8, "#5cc479")
        c.ellipse(mx + 12, 19, 2, 1.4, "#f4f1ea")
        for i in range(3):
            c.px(mx + 12 + (i % 2), 13 - i * 2 - 6, "#e6e6e6")
    return joined(j, draw)


def prop_counter_body(c, x0, x1, mx, top, front):
    c.rect(x0, 16, x1, 23, top)
    c.hline(x0, x1, 16, dim(top, .08))
    c.hline(x0, x1, 23, lit(top, .3))
    c.rect(x0, 24, x1, 45, front)
    c.hline(x0, x1, 24, dim(front, .3))
    for x in range(mx + 3, mx + T, 10):
        if x0 + 2 <= x <= x1 - 8:
            c.rect(x, 27, x + 6, 42, lit(front, .08))
            c.vline(x + 6, 27, 42, dim(front, .22))
            c.hline(x, x + 6, 42, dim(front, .22))
    c.rect(x0, 31, x1, 32, "#3d8b85")
    c.hline(x0, x1, 46, dim(front, .4))


def prop_planter(j):
    wood = "#8a5a34"

    def draw(c, x0, x1, mx):
        c.rect(x0, 26, x1, 45, wood)
        c.rect(x0, 26, x1, 29, lit(wood, .25))
        for x in range(mx, mx + T, 8):
            if x0 < x < x1:
                c.vline(x, 30, 45, dim(wood, .25))
        c.rect(x0 + 2, 24, x1 - 2, 27, "#4a3022")
        blobs = [(mx + 6, 19, 6), (mx + 16, 16, 7), (mx + 26, 19, 6)]
        foliage(c, blobs)
        if x0 < mx:
            foliage(c, [(mx - 2, 20, 5)])
        for fx in (mx + 9, mx + 22):
            c.px(fx, 14, "#f2c14e")
            c.px(fx + 1, 15, "#e98a4f")
    c = joined(j, draw)
    c.shadow(16, 46, 15, 1.6)
    return c


def prop_parasol():
    c = Canvas(T, PH)
    c.ellipse(16, 38, 10, 5, "#d8d2c6")
    c.ellipse(16, 37, 10, 4.5, "#f3ede1")
    c.vline(16, 6, 40, "#5a616c")
    for i, y in enumerate(range(0, 13)):
        w = 3 + i
        col = "#e5534b" if (y // 2) % 2 == 0 else "#f6efe0"
        c.hline(16 - w, 16 + w, y + 2, col)
    c.hline(1, 31, 15, dim("#e5534b", .3))
    c.ellipse(12, 36, 2, 1.4, "#ffffff")
    c.outline()
    c.shadow(18, 44, 12, 3, 60)
    return c


def prop_kiosk():
    c = Canvas(T, PH)
    c.rect(8, 6, 23, 30, "#2c3340")
    c.rect(10, 8, 21, 27, "#3f8fd8")
    c.rect(11, 9, 20, 12, "#f6fbff")
    for y in (15, 18, 21, 24):
        c.hline(11, 19, y, "#cfe6f7")
    c.rect(14, 31, 17, 42, "#5a616c")
    c.rect(9, 43, 22, 45, "#3a404c")
    c.outline()
    c.shadow(16, 46, 8, 1.6)
    return c


def shadow_of(obj):
    """A soft shadow the object casts on the floor, down and to the right.

    48x56 so it can spill past the cell: the object canvas sits at (8, 0)."""
    sw, sh = T + 16, PH + 8
    mask = Image.new("L", (sw, sh), 0)
    src = obj.img.split()[3].point(lambda a: 255 if a >= 250 else 0)
    # a tall thing throws a longer shadow: shear the silhouette to the right
    # output x' = x + 0.4 * (height above the base), so input x = x' + 0.4 * y - 0.4 * 47
    sheared = src.transform(src.size, Image.AFFINE, (1, 0.4, -0.4 * (PH - 1), 0, 1, 0), resample=Image.NEAREST)
    mask.paste(sheared, (8 + 3, 3), sheared)
    mask = mask.filter(ImageFilter.GaussianBlur(2.2))
    out = Image.new("RGBA", (sw, sh), SHADOW + (0,))
    alpha = mask.point(lambda a: int(a * 0.55))
    out.putalpha(alpha)
    c = Canvas(sw, sh)
    c.img = out
    c.p = out.load()
    return c


# ---------------------------------------------------------------- themes

# Every colour that changes between the campus and the research station.
CAMPUS_THEME = {
    "cap": "#e6d7b8", "cap_line": "#3b2c30", "face": "#efe4cc", "base": "#8c5a35",
    "wall": "paint", "window": "sky",
    "wood": "#c98d55", "wood_front": "#9b643a", "wood_dark": "#5a3622",
    "shelf": "#8a5a34", "pot": "#b8643a", "table": ("#d8a76c", "#a8743f"),
    "counter": ("#f3ede1", "#9b643a"), "sofa": "#4f7fa8", "chair": "#3f6f9f",
    "armchair": "#3d8b85", "locker": "#6f8aa3", "dual": False,
}
LAB_THEME = {
    "cap": "#d6e1e6", "cap_line": "#22303a", "face": "#eef3f5", "base": "#2f7f8a",
    "wall": "panel", "window": "space",
    "wood": "#e9eff1", "wood_front": "#c2ced4", "wood_dark": "#52626c",
    "shelf": "#cdd8dd", "pot": "#e9eff1", "table": ("#f3f7f8", "#b4c1c8"),
    "counter": ("#f3f7f8", "#9fb0b8"), "sofa": "#cdd7db", "chair": "#e6edf0",
    "armchair": "#4fb3b8", "locker": "#dde5e9", "dual": True,
}
# The central library: dark wood panelling under green wallpaper, mahogany furniture,
# green leather chairs, burgundy sofas and green banker's lamps.
LIBRARY_THEME = {
    "cap": "#3d2b21", "cap_line": "#140b07", "face": "#2f5a45", "base": "#4a2b1a",
    "wall": "library", "window": "sky",
    "wood": "#8f5733", "wood_front": "#66391f", "wood_dark": "#3a2012",
    "shelf": "#5a341c", "pot": "#b08a42", "table": ("#9a6238", "#683c22"),
    "counter": ("#9a6238", "#5a341c"), "sofa": "#7a2e34", "chair": "#2f6b4a",
    "armchair": "#7a2e34", "locker": "#6a4a30", "dual": False, "lamp_shade": "#2f7a4f",
}
THEME = dict(CAMPUS_THEME)


def apply_theme(theme):
    """Point the drawing code at a theme's colours."""
    global CAP, CAP_LINE, FACE, BASE_WOOD, WOOD, WOOD_FRONT, WOOD_DARK
    THEME.clear()
    THEME.update(theme)
    CAP, CAP_LINE, FACE, BASE_WOOD = theme["cap"], theme["cap_line"], theme["face"], theme["base"]
    WOOD, WOOD_FRONT, WOOD_DARK = theme["wood"], theme["wood_front"], theme["wood_dark"]


def library_face(c, x0, x1, oy, seed):
    """Library wall: green wallpaper with small gold motifs, a brass picture rail,
    and dark wood panelling below."""
    rnd = random.Random(seed)
    paper = FACE
    c.rect(x0, oy, x1, oy + 31, paper)
    c.hline(x0, x1, oy, dim(paper, .45))
    c.hline(x0, x1, oy + 1, dim(paper, .25))
    for x in range(x0, x1 + 1):
        for y in range(oy + 4, oy + 14):
            if (x + 2 * (y // 5)) % 8 == 0 and y % 5 == 1:
                c.px(x, y, "#b89a52")
            elif (x + 2 * (y // 5)) % 8 == 4 and y % 5 == 3:
                c.px(x, y, lit(paper, .12))
    # brass picture rail
    c.hline(x0, x1, oy + 15, "#d9b45a")
    c.hline(x0, x1, oy + 16, dim("#d9b45a", .35))
    # wood panelling with raised panels
    wood = lit(BASE_WOOD, .25)
    c.rect(x0, oy + 17, x1, oy + 28, wood)
    c.hline(x0, x1, oy + 17, lit(wood, .35))
    for x in range(x0, x1 + 1):
        if x % 16 in (2, 13):
            c.vline(x, oy + 19, oy + 26, dim(wood, .3) if x % 16 == 13 else lit(wood, .3))
    for x in range(x0, x1 + 1):
        if 2 <= x % 16 <= 13:
            c.px(x, oy + 19, lit(wood, .3))
            c.px(x, oy + 26, dim(wood, .3))
    for _ in range((x1 - x0 + 1) // 5):
        c.px(rnd.randrange(x0, x1 + 1), rnd.randrange(oy + 20, oy + 26), dim(wood, .08))
    c.rect(x0, oy + 29, x1, oy + 30, BASE_WOOD)
    c.hline(x0, x1, oy + 31, dim(BASE_WOOD, .5))


def panel_face(c, x0, x1, oy, seed):
    """Station wall: white panels with seams, a glowing teal strip and a teal base."""
    c.rect(x0, oy, x1, oy + 31, FACE)
    c.hline(x0, x1, oy, dim(FACE, .42))
    c.hline(x0, x1, oy + 1, dim(FACE, .22))
    c.hline(x0, x1, oy + 2, dim(FACE, .08))
    for x in range(x0, x1 + 1):
        if x % 16 == 0:
            c.vline(x, oy + 3, oy + 24, dim(FACE, .14))
            c.vline(x + 1, oy + 3, oy + 24, lit(FACE, .4))
    c.hline(x0, x1, oy + 11, dim(FACE, .07))
    c.hline(x0, x1, oy + 18, "#7fe6ec")
    c.hline(x0, x1, oy + 19, "#3fc4cf")
    c.hline(x0, x1, oy + 20, dim(FACE, .12))
    c.hline(x0, x1, oy + 25, lit(BASE_WOOD, .35))
    c.rect(x0, oy + 26, x1, oy + 30, BASE_WOOD)
    c.hline(x0, x1, oy + 31, dim(BASE_WOOD, .5))


def stars(c, x0, y0, x1, y1, seed):
    rnd = random.Random(seed)
    for y in range(y0, y1 + 1):
        c.hline(x0, x1, y, mix("#050b1f", "#16245a", (y - y0) / max(y1 - y0, 1)))
    for _ in range((x1 - x0 + 1) * (y1 - y0 + 1) // 18):
        x, y = rnd.randrange(x0, x1 + 1), rnd.randrange(y0, y1 + 1)
        c.px(x, y, rnd.choice(("#ffffff", "#cfe6ff", "#9fb8ff", "#ffe9b8")))
    if rnd.random() < .35:
        x, y = rnd.randrange(x0 + 2, x1 - 1), rnd.randrange(y0 + 1, y1 - 1)
        c.px(x, y, "#ffffff")
        for dx, dy in ((1, 0), (-1, 0), (0, 1), (0, -1)):
            c.px(x + dx, y + dy, "#9fb8ff")


def space_window_strip(c, x0, x1, mx):
    """A long window onto space, framed in dark metal; a planet in some panes."""
    oy = LIFT
    c.rect(x0 + 1, oy + 2, x1 - 1, oy + 23, "#22303a")
    stars(c, x0 + 3, oy + 4, x1 - 3, oy + 21, seed=x0 * 7 + mx)
    if (mx // T) % 3 == 1 and x1 - x0 > T:
        cx, cy = mx + 22, oy + 26
        for y in range(oy + 4, oy + 22):
            for x in range(max(x0 + 3, mx), min(x1 - 3, mx + T + 12)):
                d = ((x - cx) / 18) ** 2 + ((y - cy) / 14) ** 2
                if d <= 1:
                    col = "#2f7fc4" if (x * 3 + y * 5) % 11 else "#5fb06a"
                    if d > .8:
                        col = "#8fd0ff"
                    c.px(x, y, col)
    for x in range(mx, mx + T):
        if x0 + 2 < x < x1 - 2 and (x - mx) in (0, 31):
            c.vline(x, oy + 2, oy + 23, "#22303a")
    c.hline(x0 + 1, x1 - 1, oy + 2, "#46596a")
    c.hline(x0 + 1, x1 - 1, oy + 24, "#7fe6ec")


def space_window_south_strip(c, x0, x1, mx):
    cap(c, x0, LIFT, x1, PH - 1, n=True, s=True)
    c.rect(x0 + 1, LIFT + 10, x1 - 1, LIFT + 21, "#22303a")
    stars(c, x0 + 2, LIFT + 12, x1 - 2, LIFT + 19, seed=x0 + mx)


def sky_window_strip(c, x0, x1, mx):
    deco_window(c, mx)


def sky_window_south_strip(c, x0, x1, mx):
    win = window_south()
    c.img.paste(win.img, (mx, 0))
    c.p = c.img.load()


# ---------------------------------------------------------------- station floors

def floor_core(base, seed):
    rnd = random.Random(seed)
    c = Canvas()
    c.rect(0, 0, T - 1, T - 1, base)
    for i in (0, 16):
        c.hline(0, T - 1, i, "#1f6f7a")
        c.vline(i, 0, T - 1, "#1f6f7a")
    c.px(0, 0, "#7fe6ec")
    c.px(16, 16, "#7fe6ec")
    for _ in range(10):
        c.px(rnd.randrange(T), rnd.randrange(T), lit(base, .12))
    return c


FLOORS.update({
    "cleanroom": (floor_squares, "#dcecec"),
    "labtile": (floor_squares, "#e7ecee"),
    "deckmetal": (floor_grate, "#8c98a2"),
    "quarters": (floor_carpet, "#c3ced4"),
    "core": (floor_core, "#16232c"),
})


# ---------------------------------------------------------------- station props

TEAL = "#3fc4cf"


def deco_dual(screen):
    """Two screens side by side on one desk, and a keyboard."""
    def draw(c, mx):
        for ox in (1, 16):
            c.rect(mx + ox, 7, mx + ox + 14, 19, "#26323c")
            c.hline(mx + ox, mx + ox + 14, 7, "#3c4a56")
            screen(c, mx + ox + 2, 9, mx + ox + 12, 17)
            c.rect(mx + ox + 6, 20, mx + ox + 8, 23, "#3a4652")
        c.rect(mx + 8, 24, mx + 23, 25, "#3a4652")
        keyboard(c, mx)
    return draw


def screen_teal(c, x0, y0, x1, y1):
    for y in range(y0, y1 + 1):
        c.hline(x0, x1, y, mix("#1d6f7a", "#3fc4cf", (y - y0) / max(y1 - y0, 1)))
    for y in range(y0 + 2, y1, 2):
        c.hline(x0 + 1, x0 + 1 + (y * 7) % (x1 - x0 - 1), y, "#bff6fa")


def lab_bench(j, variant):
    top, front = "#f1f5f6", "#c7d2d8"

    def draw(c, x0, x1, mx):
        c.rect(x0, 22, x1, 33, top)
        c.hline(x0, x1, 22, dim(top, .08))
        c.hline(x0, x1, 33, TEAL)
        c.rect(x0, 34, x1, 44, front)
        c.hline(x0, x1, 34, dim(front, .2))
        for x in range(mx + 1, mx + T, 10):
            if x0 + 1 <= x <= x1 - 9:
                c.rect(x, 36, x + 8, 43, lit(front, .1))
                c.hline(x + 2, x + 6, 38, dim(front, .35))
        c.rect(x0 + 1, 45, x0 + 3, 46, "#52626c")
        c.rect(x1 - 3, 45, x1 - 1, 46, "#52626c")
        if variant == 0:
            # flasks and a rack of test tubes
            c.rect(mx + 5, 15, mx + 7, 22, "#dff3f6")
            c.rect(mx + 4, 23, mx + 8, 29, "#dff3f6")
            c.rect(mx + 4, 25, mx + 8, 29, "#4f9fe0")
            c.ellipse(mx + 15, 26, 4, 3.5, "#dff3f6")
            c.ellipse(mx + 15, 27, 3.4, 2.4, "#6cd08a")
            c.rect(mx + 14, 19, mx + 16, 23, "#dff3f6")
            c.rect(mx + 20, 24, mx + 28, 26, "#7d8792")
            for i, col in enumerate(("#e5534b", "#e3b341", "#3fc4cf", "#8d6bb5")):
                c.rect(mx + 21 + i * 2, 17, mx + 21 + i * 2, 23, col)
                c.px(mx + 21 + i * 2, 16, "#f6fbff")
        else:
            # microscope with a slide on the stage
            c.rect(mx + 10, 26, mx + 21, 29, "#3a4652")
            c.rect(mx + 17, 12, mx + 19, 26, "#3a4652")
            c.rect(mx + 12, 10, mx + 18, 13, "#52626c")
            c.rect(mx + 12, 14, mx + 14, 20, "#26323c")
            c.rect(mx + 11, 21, mx + 16, 22, "#c7d2d8")
            c.rect(mx + 12, 21, mx + 14, 21, "#bff6fa")
            c.px(mx + 13, 9, TEAL)
            c.rect(mx + 23, 27, mx + 28, 29, "#f6fbff")
            c.hline(mx + 24, mx + 27, 28, "#e5534b")
    return joined(j, draw)


def fume_hood():
    c = Canvas(T, PH)
    c.rect(2, 0, 29, 46, "#cfd9de")
    c.rect(2, 0, 29, 3, "#e9eff1")
    c.rect(5, 1, 26, 2, "#7d8792")
    for y in range(6, 30):
        for x in range(5, 27):
            t = (y - 6) / 24
            c.px(x, y, mix("#bff6fa", "#5fb8c4", t) if (x + y) % 9 else "#e8fbfd")
    c.rect(5, 16, 26, 17, "#9fb0b8")
    c.rect(8, 22, 11, 29, "#dff3f6")
    c.rect(8, 25, 11, 29, "#e3b341")
    c.rect(18, 24, 22, 29, "#dff3f6")
    c.rect(5, 30, 26, 31, "#52626c")
    c.rect(3, 32, 28, 45, "#c2ced4")
    c.vline(15, 33, 45, dim("#c2ced4", .25))
    c.rect(11, 38, 13, 39, "#52626c")
    c.rect(18, 38, 20, 39, "#52626c")
    c.px(25, 34, "#5cc479")
    c.outline()
    c.shadow(16, 46, 13, 1.8)
    return c


def sample_fridge():
    c = Canvas(T, PH)
    c.rect(4, 2, 27, 46, "#eef3f5")
    c.rect(4, 2, 27, 5, "#ffffff")
    c.rect(7, 8, 24, 36, "#a9dfe6")
    for y in (14, 22, 30):
        c.hline(7, 24, y, "#7d8792")
        for x in range(8, 24, 3):
            col = ("#e5534b", "#3fc4cf", "#e3b341", "#8d6bb5")[(x + y) % 4]
            c.rect(x, y - 5, x + 1, y - 1, col)
            c.px(x, y - 6, "#f6fbff")
    for i in range(5):
        c.px(9 + i, 10 + i * 4, "#e8fbfd")
    c.rect(22, 38, 25, 40, "#26323c")
    c.px(23, 39, TEAL)
    c.hline(4, 27, 42, TEAL)
    c.outline()
    c.shadow(16, 46, 12, 1.8)
    return c


def specimen_tank():
    c = Canvas(T, PH)
    c.rect(7, 1, 24, 5, "#7d8792")
    c.hline(7, 24, 1, "#aab2bb")
    for y in range(6, 39):
        t = (y - 6) / 33
        for x in range(8, 24):
            edge = x in (8, 23)
            col = mix("#5fe8d0", "#1a8f9a", t)
            if edge:
                col = lit(col, .35)
            if x in (10, 11):
                col = lit(col, .3)
            c.px(x, y, col)
    c.ellipse(16, 22, 4.5, 6, "#16585f")
    c.ellipse(15, 20, 1.5, 1.5, "#0e3a40")
    rnd = random.Random(5)
    for _ in range(9):
        c.px(rnd.randrange(10, 23), rnd.randrange(8, 36), "#e8fffb")
    c.rect(6, 39, 25, 45, "#52626c")
    c.hline(6, 25, 39, "#7d8792")
    c.hline(9, 22, 42, TEAL)
    c.outline()
    c.shadow(16, 46, 10, 1.8)
    return c


def sleep_pod():
    c = Canvas(T, PH)
    c.rect(3, 12, 28, 19, "#2f7f8a")
    c.hline(3, 28, 12, lit("#2f7f8a", .3))
    c.rect(3, 20, 28, 41, "#eef3f5")
    c.rect(6, 21, 25, 26, "#ffffff")
    c.hline(6, 25, 26, "#cdd7db")
    c.rect(4, 29, 27, 40, "#4fb3b8")
    c.hline(4, 27, 29, lit("#4fb3b8", .3))
    c.hline(4, 27, 34, dim("#4fb3b8", .15))
    c.rect(3, 41, 28, 44, "#c2ced4")
    c.px(25, 15, "#7fe6ec")
    c.outline()
    c.shadow(16, 46, 13, 2)
    return c


def galley(j, variant):
    top, front = "#f3f7f8", "#9fb0b8"

    def draw(c, x0, x1, mx):
        prop_counter_body(c, x0, x1, mx, top, front)
        if variant == 0:
            c.rect(mx + 7, 17, mx + 24, 22, "#aab2bb")
            c.rect(mx + 9, 18, mx + 22, 21, "#7d8792")
            c.rect(mx + 15, 12, mx + 16, 17, "#c9d0d6")
            c.rect(mx + 15, 12, mx + 19, 13, "#c9d0d6")
        else:
            c.rect(mx + 5, 16, mx + 26, 22, "#22262c")
            c.ellipse(mx + 11, 19, 3.6, 2, "#4a505c")
            c.ellipse(mx + 21, 19, 3.6, 2, "#4a505c")
            c.ellipse(mx + 11, 19, 2, 1, "#e5534b")
            c.rect(mx + 14, 10, mx + 19, 15, "#7d8792")
            c.hline(mx + 14, mx + 19, 10, "#aab2bb")
    return joined(j, draw)


def holo_table():
    c = Canvas(T, PH)
    c.ellipse(16, 36, 11, 5, "#26323c")
    c.ellipse(16, 35, 10, 4, "#3a4652")
    c.ellipse(16, 35, 6, 2, TEAL)
    c.rect(13, 39, 19, 45, "#26323c")
    c.outline()
    # the hologram floats above, see-through
    for y in range(6, 31):
        for x in range(5, 28):
            d = ((x - 16) / 10) ** 2 + ((y - 18) / 11) ** 2
            if d <= 1 and ((y % 3 == 0) or abs(d - .9) < .1 or (x - 16) % 5 == 0):
                c.p[x, y] = (127, 230, 236, 150 if d > .8 else 95)
    c.shadow(16, 45, 10, 2)
    return c


def crates():
    c = Canvas(T, PH)
    for x0, y0, x1, y1, col in ((3, 28, 28, 45, "#8c98a2"), (7, 12, 24, 27, "#b4c1c8")):
        c.rect(x0, y0, x1, y1, col)
        c.rect(x0, y0, x1, y0 + 2, lit(col, .3))
        c.frame(x0 + 2, y0 + 4, x1 - 2, y1 - 2, dim(col, .2))
        c.hline(x0 + 2, x1 - 2, (y0 + y1) // 2, TEAL)
    c.rect(10, 35, 15, 38, "#f6fbff")
    c.hline(11, 14, 36, "#26323c")
    c.outline()
    c.shadow(16, 46, 13, 2)
    return c


# ---------------------------------------------------------------- characters

PLAYER = {"skin": "#f1c7a5", "hair": "#4a2e22", "style": "short", "glasses": True,
          "shirt": "#f4f4f1", "inner": "#a9d3ee", "tie": "#3f7fc4", "pants": "#3c4652", "shoes": "#2a2224",
          "coat": True}
NPC_LOOKS = [
    # receptionist, librarian, student, IT staff
    {"skin": "#f3cfb0", "hair": "#c8602b", "style": "bun", "shirt": "#3f8f8a", "inner": "#f4f4f1",
     "pants": "#2f3540", "shoes": "#2a2224", "scarf": "#f2c14e"},
    {"skin": "#eec5a3", "hair": "#b9bcc2", "style": "short", "glasses": True, "shirt": "#8d6bb5",
     "inner": "#f4f4f1", "pants": "#4a3b2b", "shoes": "#2a2224"},
    {"skin": "#d9a57e", "hair": "#2a201c", "style": "spiky", "shirt": "#4f7fb5", "inner": "#4f7fb5",
     "pants": "#3c4652", "shoes": "#f4f4f1", "straps": "#c9544b"},
    {"skin": "#c98f68", "hair": "#1f1c1a", "style": "long", "glasses": True, "shirt": "#3e4550",
     "inner": "#3e4550", "pants": "#2b3038", "shoes": "#2a2224", "lanyard": "#6cc070"},
    # barista, professor
    {"skin": "#e9b892", "hair": "#6a3d22", "style": "bun", "shirt": "#f4f4f1", "inner": "#f4f4f1",
     "pants": "#3c4652", "shoes": "#2a2224", "scarf": "#2f6f6a"},
    {"skin": "#f1c7a5", "hair": "#9a9da3", "style": "short", "glasses": True, "shirt": "#6b4a33",
     "inner": "#f4f4f1", "tie": "#9c3b33", "pants": "#3c4652", "shoes": "#2a2224", "coat": True},
]


def walker_looks(count=12, seed=42):
    """Students for the people walking round the building: varied skin, hair and clothes."""
    rnd = random.Random(seed)
    skins = ["#f3cfb0", "#eec5a3", "#e1ad85", "#d9a57e", "#c98f68", "#b07a55", "#8f5f42"]
    hairs = ["#1f1c1a", "#2a201c", "#4a2e22", "#6a3d22", "#8a5a34", "#c8602b", "#b9bcc2", "#3a2a4a"]
    shirts = ["#4f7fb5", "#c9544b", "#5d9a6a", "#e3b341", "#8d6bb5", "#3d8b85", "#e98a4f", "#f4f4f1",
              "#2f3540", "#d97fa0", "#6b4a33", "#9fb58f"]
    pants = ["#3c4652", "#2b3038", "#4a3b2b", "#5a6474", "#2f4a6a", "#6b5a4a"]
    shoes = ["#2a2224", "#f4f4f1", "#c9544b", "#3a404c"]
    looks = []
    for i in range(count):
        shirt = shirts[i % len(shirts)]
        look = {
            "skin": rnd.choice(skins), "hair": rnd.choice(hairs),
            "style": ("short", "bun", "long", "spiky")[i % 4],
            "shirt": shirt, "inner": rnd.choice((shirt, "#f4f4f1", lit(shirt, .3))),
            "pants": rnd.choice(pants), "shoes": rnd.choice(shoes),
            "glasses": rnd.random() < .3,
        }
        extra = rnd.random()
        if extra < .4:
            look["straps"] = rnd.choice(("#2f3540", "#c9544b", "#e3b341", "#4f7fb5"))
        elif extra < .55:
            look["lanyard"] = rnd.choice(("#6cc070", "#4f7fb5", "#e5534b"))
        elif extra < .7:
            look["scarf"] = rnd.choice(("#e3b341", "#c9544b", "#3d8b85"))
        looks.append(look)
    return looks


def character(look, frame):
    c = Canvas(T, T)
    skin, hair, shirt = look["skin"], look["hair"], look["shirt"]
    bob = -1 if frame else 0
    # legs and shoes; frame 1 steps with the left foot, frame 2 with the right
    for side, lx in ((1, 12), (2, 17)):
        low = frame == side
        high = frame and not low
        bottom = 27 + (1 if low else 0) - (1 if high else 0)
        c.rect(lx, 23, lx + 2, bottom, look["pants"])
        c.vline(lx + 2, 23, bottom, dim(look["pants"], .2))
        sx = lx - 1 if side == 1 else lx
        c.rect(sx, bottom + 1, sx + 3, bottom + 2, look["shoes"])
        c.hline(sx, sx + 3, bottom + 1, lit(look["shoes"], .25))
    oy = bob
    # arms (hands swing with the step)
    for side, ax in ((1, 8), (2, 22)):
        swing = (-1 if frame == side else 1 if frame else 0)
        sleeve = shirt if not look.get("coat") else look["shirt"]
        c.rect(ax, 16 + oy, ax + 1, 22 + oy + swing, sleeve)
        c.vline(ax + (1 if side == 2 else 0), 16 + oy, 22 + oy + swing, dim(sleeve, .15))
        c.rect(ax, 23 + oy + swing, ax + 1, 24 + oy + swing, skin)
    # torso
    c.rect(10, 15 + oy, 21, 23 + oy, shirt)
    c.hline(11, 20, 14 + oy, shirt)
    c.vline(10, 15 + oy, 23 + oy, lit(shirt, .15))
    c.rect(20, 15 + oy, 21, 23 + oy, dim(shirt, .15))
    if look.get("coat"):
        c.rect(10, 23 + oy, 21, 25 + oy, shirt)
        c.rect(14, 15 + oy, 17, 22 + oy, look["inner"])
        c.rect(15, 16 + oy, 16, 21 + oy, look["tie"])
        c.vline(13, 15 + oy, 25 + oy, dim(shirt, .18))
        c.vline(18, 15 + oy, 25 + oy, dim(shirt, .18))
        c.px(12, 20 + oy, "#4f7fb5")
    else:
        c.hline(10, 21, 23 + oy, dim(shirt, .25))
        c.rect(14, 15 + oy, 17, 16 + oy, look["inner"])
    if look.get("scarf"):
        c.rect(12, 14 + oy, 19, 15 + oy, look["scarf"])
        c.rect(17, 16 + oy, 18, 19 + oy, look["scarf"])
    if look.get("straps"):
        c.vline(12, 15 + oy, 22 + oy, look["straps"])
        c.vline(19, 15 + oy, 22 + oy, look["straps"])
    if look.get("lanyard"):
        c.vline(14, 15 + oy, 18 + oy, look["lanyard"])
        c.vline(17, 15 + oy, 18 + oy, look["lanyard"])
        c.rect(14, 19 + oy, 17, 21 + oy, "#f4f4f1")
        c.hline(15, 16, 20 + oy, "#4f7fb5")
    # head
    c.rect(10, 5 + oy, 21, 12 + oy, skin)
    c.hline(11, 20, 4 + oy, skin)
    c.hline(11, 20, 13 + oy, skin)
    c.hline(12, 19, 14 + oy, dim(skin, .15))
    c.vline(21, 6 + oy, 12 + oy, dim(skin, .1))
    # hair
    style = look["style"]
    c.hline(12, 19, 2 + oy, hair)
    c.rect(10, 3 + oy, 21, 6 + oy, hair)
    c.rect(10, 7 + oy, 11, 9 + oy, hair)
    c.rect(20, 7 + oy, 21, 9 + oy, hair)
    c.rect(12, 7 + oy, 15, 7 + oy, hair)
    c.hline(13, 17, 3 + oy, lit(hair, .25))
    c.px(14, 4 + oy, lit(hair, .25))
    if style == "bun":
        c.ellipse(16, 1.5 + oy, 3.2, 2.4, hair)
        c.px(15, 0 + oy, lit(hair, .3))
    elif style == "long":
        c.rect(9, 6 + oy, 11, 15 + oy, hair)
        c.rect(20, 6 + oy, 22, 15 + oy, hair)
    elif style == "spiky":
        for x in (11, 14, 17, 20):
            c.rect(x, 1 + oy, x + 1, 2 + oy, hair)
    # face
    for ex in (13, 18):
        c.rect(ex, 9 + oy, ex, 10 + oy, "#2a1f24")
        c.hline(ex - 1, ex + 1, 8 + oy, dim(hair, .2) if style != "short" or hair != "#b9bcc2" else "#9a9da3")
    c.px(12, 11 + oy, mix(skin, "#e88a8a", .45))
    c.px(19, 11 + oy, mix(skin, "#e88a8a", .45))
    c.hline(15, 16, 12 + oy, dim(skin, .3))
    if look.get("glasses"):
        for gx in (11, 16):
            c.frame(gx, 8 + oy, gx + 4, 11 + oy, "#2a2a30")
        c.hline(15, 16, 9 + oy, "#2a2a30")
        c.px(13, 9 + oy, "#2a1f24")
        c.px(18, 9 + oy, "#2a1f24")
    c.outline()
    c.shadow(16, 29.5, 8, 2.2, 75)
    return c.img


GRID_COLUMNS = 24


def grid(images, w, h):
    """Images in rows of GRID_COLUMNS, so no atlas is wider than a browser allows."""
    rows = (len(images) + GRID_COLUMNS - 1) // GRID_COLUMNS
    sheet = Image.new("RGBA", (w * GRID_COLUMNS, h * rows), (0, 0, 0, 0))
    for i, img in enumerate(images):
        sheet.paste(img, ((i % GRID_COLUMNS) * w, (i // GRID_COLUMNS) * h))
    return sheet


def strip(images, w=T, h=None):
    h = h or images[0].height
    sheet = Image.new("RGBA", (w * len(images), h), (0, 0, 0, 0))
    for i, img in enumerate(images):
        sheet.paste(img, (i * w, 0))
    return sheet


# ---------------------------------------------------------------- UI icons

def icon(points, color):
    s = 24
    c = Canvas(s, s)
    mask = Image.new("L", (s, s), 0)
    ImageDraw.Draw(mask).polygon(points, fill=255)
    m = mask.load()
    for y in range(s):
        for x in range(s):
            if m[x, y]:
                c.px(x, y, color)
    for y in range(s):
        for x in range(s):
            if m[x, y] and (x == 0 or not m[x - 1, y] or y == 0 or not m[x, y - 1]):
                c.px(x, y, lit(color, .45))
            elif m[x, y] and (x == s - 1 or not m[x + 1, y] or y == s - 1 or not m[x, y + 1]):
                c.px(x, y, dim(color, .25))
    c.outline()
    return c.img


def star_points():
    import math
    pts = []
    for i in range(10):
        r = 10.5 if i % 2 == 0 else 4.5
        a = -math.pi / 2 + i * math.pi / 5
        pts.append((12 + r * math.cos(a), 12.6 + r * math.sin(a)))
    return pts


def heart_points():
    import math
    pts = []
    for i in range(64):
        t = i / 64 * 2 * math.pi
        x = 16 * math.sin(t) ** 3
        y = 13 * math.cos(t) - 5 * math.cos(2 * t) - 2 * math.cos(3 * t) - math.cos(4 * t)
        pts.append((12 + x * .62, 11 - y * .62))
    return pts


# ---------------------------------------------------------------- build

def themed_objects():
    """Walls, wall decorations and the furniture both maps share, in the current theme."""
    o = {}
    for m in range(16):
        o["wall_top_%d" % m] = wall_top(m)
    for m in range(8):
        o["wall_face_%d" % m] = wall_face(m, seed=m)
    o["wall_tv"] = decorated(deco_tv)
    o["wall_clock"] = decorated(deco_clock)
    o["wall_poster"] = decorated(deco_poster)
    space = THEME["window"] == "space"
    for j in JOINS:
        o["wall_window_" + j] = wall_strip(j, space_window_strip if space else sky_window_strip)
        o["wall_window_south_" + j] = wall_strip(j, space_window_south_strip if space else sky_window_south_strip, south=True)
        o["wall_board_" + j] = wall_strip(j, board_strip)
        o["entrance_" + j] = wall_strip(j, entrance_strip)
        o["entrance_s_" + j] = wall_strip(j, entrance_south_strip, south=True)
        o["boss_door_" + j] = wall_strip(j, boss_strip(False))
        o["boss_door_open_" + j] = wall_strip(j, boss_strip(True))
        o["desk_" + j] = prop_desk(j, deco_papers)
        o["desk_b_" + j] = prop_desk(j, deco_lamp)
        pc_screen = deco_dual(screen_teal) if THEME["dual"] else deco_pc(screen_idle)
        o["desk_pc_" + j] = prop_desk(j, pc_screen)
        o["pc_" + j] = prop_desk(j, deco_quiz_pc)
        o["pc_done_" + j] = prop_desk(j, deco_pc(screen_done))
        o["boss_" + j] = prop_desk(j, deco_boss)
        o["table_" + j] = prop_table(j)
        o["bench_" + j] = prop_bench(j)
        o["counter_" + j] = prop_counter(j)
        o["sofa_" + j] = prop_sofa(j, THEME["sofa"])
        o["rack_" + j] = prop_rack(j)
        for n in range(3):
            o["shelf_%s_%d" % (j, n)] = prop_shelf(j, n)
    o["coffee"] = prop_coffee()
    o["office_chair"] = office_chair(THEME["chair"])
    o["armchair"] = armchair(THEME["armchair"])
    o["plant"] = prop_plant(0)
    o["plant_b"] = prop_plant(1)
    o["vending"] = prop_vending()
    o["water"] = prop_water()
    o["locker"] = prop_locker()
    o["printer"] = prop_printer()
    o["bin"] = prop_bin()
    return o


def build_tiles():
    tiles = {}
    for name, (style, base) in FLOORS.items():
        for v in range(FLOOR_VARIANTS):
            tiles["floor_%s_%d" % (name, v)] = style(base, sum(map(ord, name)) + v * 101)
    tiles["floor_door_0"] = floor_door()
    for m in range(1, 8):
        tiles["shade_%d" % m] = shade(m)

    objects = {}
    for theme, prefix in ((CAMPUS_THEME, ""), (LAB_THEME, "lab/"), (LIBRARY_THEME, "library/")):
        apply_theme(theme)
        objects.update({prefix + name: tile for name, tile in themed_objects().items()})
    apply_theme(CAMPUS_THEME)
    tiles["void_0"] = void_floor(3)
    tiles["void_edge"] = void_floor(3, edge=True)
    for style in RUGS:
        for pos in RUG_PIECES:
            tiles["rug_%s_%s" % (style, pos)] = rug(style, pos)
    for m in range(1, 16):
        objects["rail_%d" % m] = railing(m)
    objects["round_table"] = prop_round_table()
    objects["parasol"] = prop_parasol()
    objects["kiosk"] = prop_kiosk()
    for j in JOINS:
        objects["espresso_" + j] = prop_espresso(j)
        objects["planter_" + j] = prop_planter(j)
        objects["labbench_" + j] = lab_bench(j, 0)
        objects["labbench_b_" + j] = lab_bench(j, 1)
        objects["galley_" + j] = galley(j, 0)
        objects["galley_b_" + j] = galley(j, 1)
    objects["fume_hood"] = fume_hood()
    objects["sample_fridge"] = sample_fridge()
    objects["specimen_tank"] = specimen_tank()
    objects["sleep_pod"] = sleep_pod()
    objects["holo_table"] = holo_table()
    objects["crates"] = crates()

    # a soft floor shadow for every prop (walls and railings shade the floor in other ways)
    shadows = {}
    for name, obj in objects.items():
        if not name.split("/")[-1].startswith(("wall_", "entrance", "boss_door", "rail_")):
            shadows[name] = shadow_of(obj)

    grid([t.img for t in tiles.values()], T, T).save(OUT / "tiles.png")
    grid([o.img for o in objects.values()], T, PH).save(OUT / "objects.png")
    grid([s.img for s in shadows.values()], T + 16, PH + 8).save(OUT / "shadows.png")
    for up in (True, False):
        strip([escalator(up, f).img for f in range(ESC_FRAMES)], ESC_W + 10, ESC_H).save(
            OUT / ("escalator_up.png" if up else "escalator_down.png"))
    (OUT / "tiles.json").write_text(json.dumps({
        "tile_size": T,
        "columns": GRID_COLUMNS,
        "floor_variants": FLOOR_VARIANTS,
        "tiles": list(tiles),
        "object_height": PH,
        "objects": list(objects),
        "shadow_size": [T + 16, PH + 8],
        "shadows": list(shadows),
        "escalator": {"cells": [2, ESC_CELLS], "frames": ESC_FRAMES, "frame_size": [ESC_W + 10, ESC_H]},
    }, indent=1))
    return len(tiles) + len(objects)


def build_characters():
    strip([character(PLAYER, f) for f in range(3)]).save(OUT / "player.png")
    strip([character(look, 0) for look in NPC_LOOKS]).save(OUT / "npcs.png")
    # one row per student, 3 frames each (idle, step, step), like the player
    rows = [strip([character(look, f) for f in range(3)]) for look in walker_looks()]
    sheet = Image.new("RGBA", (T * 3, T * len(rows)), (0, 0, 0, 0))
    for i, row in enumerate(rows):
        sheet.paste(row, (0, i * T))
    sheet.save(OUT / "walkers.png")


def build_icons():
    ui = OUT / "ui"
    ui.mkdir(exist_ok=True)
    icon(star_points(), "#e3b341").save(ui / "star.png")
    icon(star_points(), "#4a5563").save(ui / "star_empty.png")
    icon(heart_points(), "#d9534f").save(ui / "heart.png")
    icon(heart_points(), "#4a5563").save(ui / "heart_empty.png")


if __name__ == "__main__":
    OUT.mkdir(exist_ok=True)
    count = build_tiles()
    build_characters()
    build_icons()
    print("wrote %d tiles, player, npcs and ui icons to %s" % (count, OUT))
