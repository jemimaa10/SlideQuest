"""Build the game's maps in data/maps/:
  cs_building.json   a three-storey campus building (escalators between floors)
  science_lab.json   a one-floor research station, smaller and packed with lab gear
  library.json       a two-floor central library round an open reading hall

Rooms are drawn as shapes (rectangles, octagons, cut corners, unions), walls go
round them by themselves, and windows go on the outside walls. Then the map is
checked: every floor cell belongs to a room, every computer, person and
escalator can be reached from the start, and nothing blocks a doorway.

Writes the map, and with --preview a picture of each floor in tools/previews/
(not used by the game).

Map characters (see docs/DETAILS.md, "Map format"):
  #  wall              .  floor            D  doorway        :  opening to the floor below
  ^  escalator up      V  escalator down   @  start          C / B  computer / boss terminal
  n  person            E / L  entrance / Exam Hall door      W M T K O  window, whiteboard, TV, clock, poster
  and the props listed in PROPS below.

Run from the project folder:  python tools/make_map.py [--preview]
"""
import json
import sys
from collections import deque
from pathlib import Path

# size of the floor being built; each map sets its own (see build())
W, H = 46, 30
ROOT = Path(__file__).resolve().parent.parent
MAPS_DIR = ROOT / "data" / "maps"

PROPS = set("ukCBtchgqSpvwrfxlPbamjYiAHFGNQRU")
WALL_DECOR = set("WMTKOEL")
BLOCKING = PROPS | set("n#") | WALL_DECOR | set(":^V")


# ---------------------------------------------------------------- shapes

def rect(x, y, w, h):
    return {(cx, cy) for cy in range(y, y + h) for cx in range(x, x + w)}


def cut(cells, corners, size):
    """Cut a staircase triangle of `size` off the named corners (nw, ne, sw, se)."""
    xs = [c[0] for c in cells]
    ys = [c[1] for c in cells]
    x0, x1, y0, y1 = min(xs), max(xs), min(ys), max(ys)
    out = set(cells)
    for corner in corners:
        for i in range(size):
            for j in range(size - i):
                x = x0 + j if "w" in corner else x1 - j
                y = y0 + i if "n" in corner else y1 - i
                out.discard((x, y))
    return out


def octagon(x, y, w, h, size):
    return cut(rect(x, y, w, h), ("nw", "ne", "sw", "se"), size)


# ---------------------------------------------------------------- one floor

class Level:
    def __init__(self, name, short):
        self.name = name
        self.short = short
        self.grid = [[" "] * W for _ in range(H)]
        self.rooms = []
        self.doors = []

    def room(self, name, floor, cells, mode=None, windows=True, label=None):
        for x, y in cells:
            self.grid[y][x] = "."
        seed = min(cells, key=lambda c: (c[1], c[0]))
        self.rooms.append({"name": name, "floor": floor, "cells": set(cells), "mode": mode,
                           "windows": windows, "seed": seed, "label": label})

    def door(self, x, y, w=1, h=1):
        self.doors.extend(rect(x, y, w, h))

    def walls(self):
        floor = {(x, y) for y in range(H) for x in range(W) if self.grid[y][x] == "."}
        for y in range(H):
            for x in range(W):
                if self.grid[y][x] != " ":
                    continue
                if any((x + dx, y + dy) in floor for dx in (-1, 0, 1) for dy in (-1, 0, 1)):
                    self.grid[y][x] = "#"
        # gaps between rooms that the outside cannot reach are solid wall, not holes
        outside = {(x, y) for x in range(W) for y in (0, H - 1)} | {(x, y) for y in range(H) for x in (0, W - 1)}
        outside = {c for c in outside if self.grid[c[1]][c[0]] == " "}
        queue = deque(outside)
        while queue:
            x, y = queue.popleft()
            for nx, ny in ((x + 1, y), (x - 1, y), (x, y + 1), (x, y - 1)):
                if 0 <= nx < W and 0 <= ny < H and (nx, ny) not in outside and self.grid[ny][nx] == " ":
                    outside.add((nx, ny))
                    queue.append((nx, ny))
        for y in range(H):
            for x in range(W):
                if self.grid[y][x] == " " and (x, y) not in outside:
                    self.grid[y][x] = "#"
        for x, y in self.doors:
            assert self.grid[y][x] == "#", "%s: door at %s is not in a wall" % (self.short, (x, y))
            self.grid[y][x] = "D"

    def windows(self, every=3):
        """Windows on walls with floor below and the outside above."""
        for room in self.rooms:
            if not room["windows"]:
                continue
            run = 0
            for x, y in sorted(((x, y - 1) for x, y in room["cells"]), key=lambda c: (c[1], c[0])):
                if not (0 <= y < H) or self.grid[y][x] != "#":
                    continue
                above = self.grid[y - 1][x] if y > 0 else " "
                side_ok = self.grid[y][x - 1] in "#W" and self.grid[y][x + 1] in "#W"
                if above == " " and side_ok:
                    run += 1
                    if run % every == 2:
                        self.grid[y][x] = "W"

    def put(self, x, y, text):
        for i, ch in enumerate(text):
            if ch == " ":
                continue
            cell = self.grid[y][x + i]
            if ch in WALL_DECOR:
                assert cell in "#W", "%s: %r at %s is not on a wall" % (self.short, ch, (x + i, y))
            else:
                assert cell == ".", "%s: %r at %s lands on %r" % (self.short, ch, (x + i, y), cell)
            self.grid[y][x + i] = ch

    def rows(self):
        return ["".join(row).rstrip() or " " for row in self.grid]


# ---------------------------------------------------------------- the building

def ground_floor():
    f = Level("Ground floor", "1F")
    f.room("Atrium", "atrium", octagon(13, 5, 20, 12, 3))
    f.room("Lobby", "lobby", cut(rect(15, 18, 16, 10), ("sw", "se"), 2), windows=False)
    f.room("Library", "library", rect(2, 3, 10, 10) | rect(2, 13, 5, 6) | rect(2, 19, 12, 9), mode="term_match",
           label=(6, 8))
    f.room("Reading Nook", "study", rect(8, 14, 4, 4))
    f.room("Cafe", "cafe", cut(rect(34, 3, 10, 11), ("ne",), 4))
    f.room("Lounge", "lounge", cut(rect(32, 15, 12, 13), ("se",), 3))
    f.door(21, 17, 4)      # atrium - lobby
    f.door(12, 9, 1, 2)    # library - atrium
    f.door(14, 23, 1, 2)   # library - lobby
    f.door(7, 15, 1, 2)    # library - nook
    f.door(33, 10, 1, 2)   # atrium - cafe
    f.door(37, 14, 2)      # cafe - lounge
    f.door(31, 21, 1, 2)   # lobby - lounge
    f.walls()
    f.windows()
    f.put(21, 28, "EEEE")
    # atrium: the escalator up, benches and planters round it
    f.put(20, 7, "^^")
    f.put(20, 8, "^^")
    f.put(20, 9, "^^")
    f.put(20, 10, "^^")
    f.put(16, 5, "p")
    f.put(29, 5, "p")
    f.put(15, 13, "ggg")
    f.put(28, 13, "ggg")
    f.put(16, 15, "jjj")
    f.put(27, 15, "jjj")
    f.put(13, 8, "p")
    f.put(32, 13, "p")
    f.put(26, 8, "i")
    # lobby: reception, waiting area, the way in
    # reception to the side, so the way in from the atrium stays open
    f.put(16, 19, "rrmrr")
    f.put(18, 18, "n")   # behind the counter
    f.put(25, 22, "qqq")
    f.put(26, 23, "c")
    f.put(25, 24, "qqq")
    f.put(29, 19, "p")
    f.put(17, 25, "v")
    f.put(17, 23, "i")
    f.put(22, 26, "@")
    f.put(19, 27, "p")
    f.put(26, 27, "p")
    # library
    f.put(3, 3, "SSSSSSSS")
    f.put(3, 6, "ttt")
    f.put(3, 7, "hhh")
    f.put(7, 6, "ttt")
    f.put(7, 7, "hhh")
    f.put(3, 10, "SS")
    f.put(7, 10, "SSS")
    f.put(9, 5, "n")
    f.put(11, 3, "p")
    f.put(2, 14, "S")
    f.put(2, 16, "S")
    f.put(4, 21, "kCk")
    f.put(8, 20, "SSSS")
    f.put(8, 23, "ttt")
    f.put(8, 24, "hhh")
    f.put(2, 27, "p")
    f.put(13, 27, "p")
    f.put(12, 20, "w")
    # nook
    f.put(10, 15, "tt")
    f.put(10, 16, "qq")
    f.put(11, 17, "p")
    # cafe
    f.put(35, 4, "rrmr")
    f.put(36, 3, "n")
    f.put(35, 7, "a")
    f.put(38, 7, "a")
    f.put(36, 11, "a")
    f.put(38, 10, "a")
    f.put(41, 9, "a")
    f.put(43, 12, "v")
    f.put(41, 12, "p")
    # lounge
    f.put(33, 17, "fff")
    f.put(34, 19, "c")
    f.put(38, 17, "fff")
    f.put(39, 19, "c")
    f.put(33, 23, "qtq")
    f.put(37, 23, "qtq")
    f.put(41, 20, "n")
    f.put(43, 16, "w")
    f.put(43, 23, "p")
    f.put(32, 27, "b")
    f.put(35, 14, "T")
    return f


def second_floor():
    f = Level("Second floor", "2F")
    f.room("Gallery", "gallery", octagon(13, 5, 20, 12, 3))
    for x, y in octagon(16, 10, 14, 5, 2):
        f.grid[y][x] = ":"
    f.room("Computer Lab", "lab", cut(rect(2, 4, 10, 14), ("nw", "sw"), 3), mode="mcq")
    f.room("Classroom", "classroom", rect(34, 3, 10, 9) | rect(34, 12, 5, 6), mode="order_up")
    f.room("Corridor", "corridor", rect(13, 18, 18, 3), windows=False)
    f.room("Terrace", "terrace", cut(rect(14, 22, 16, 6), ("sw", "se"), 2), windows=False)
    f.room("Study Room", "study", cut(rect(32, 19, 12, 9), ("se",), 3))
    f.door(12, 10, 1, 2)   # lab - gallery
    f.door(33, 9, 1, 2)    # classroom - gallery
    f.door(22, 17, 2)      # gallery - corridor
    f.door(21, 21, 2)      # corridor - terrace
    f.door(31, 19, 1, 2)   # corridor - study room
    f.door(35, 18, 2)      # classroom - study room
    f.walls()
    f.windows()
    # gallery: escalators either side of the opening
    for y in range(5, 9):
        f.put(18, y, "^^")
    for y in range(6, 10):
        f.put(26, y, "VV")
    f.put(16, 6, "p")
    f.put(29, 6, "p")
    f.put(13, 9, "p")
    f.put(32, 13, "p")
    f.put(14, 14, "gg")
    f.put(30, 14, "gg")
    f.put(23, 5, "i")
    # computer lab
    f.put(6, 3, "MMM")
    f.put(4, 7, "uuuuuu")
    f.put(4, 8, "hhhhhh")
    f.put(4, 11, "uuCuuu")
    f.put(4, 12, "hhhhhh")
    f.put(4, 15, "uuuuuu")
    f.put(4, 16, "hhhhhh")
    f.put(11, 4, "P")
    f.put(11, 17, "b")
    f.put(2, 10, "p")
    # classroom
    f.put(36, 2, "MMMM")
    f.put(36, 4, "kCk")
    f.put(41, 4, "n")
    f.put(35, 7, "kk")
    f.put(35, 8, "hh")
    f.put(38, 7, "kk")
    f.put(38, 8, "hh")
    f.put(41, 7, "kk")
    f.put(41, 8, "hh")
    f.put(36, 10, "kk")
    f.put(36, 11, "hh")
    f.put(39, 10, "kk")
    f.put(39, 11, "hh")
    f.put(42, 10, "kk")
    f.put(42, 11, "hh")
    f.put(34, 14, "SS")
    f.put(37, 16, "p")
    f.put(43, 3, "p")
    # corridor
    f.put(13, 18, "p")
    f.put(30, 18, "w")
    f.put(25, 20, "v")
    f.put(17, 17, "O")
    f.put(27, 17, "K")
    # terrace
    f.put(16, 23, "Y")
    f.put(26, 23, "Y")
    f.put(15, 26, "jjjj")
    f.put(25, 26, "jjjj")
    f.put(20, 25, "a")
    f.put(23, 25, "a")
    f.put(14, 22, "p")
    f.put(29, 22, "p")
    # study room
    f.put(33, 21, "ttt")
    f.put(33, 22, "qqq")
    f.put(38, 21, "ttt")
    f.put(38, 22, "qqq")
    f.put(33, 25, "ttt")
    f.put(33, 26, "qqq")
    f.put(43, 19, "S")
    f.put(43, 20, "S")
    f.put(38, 25, "l l")
    f.put(43, 24, "p")
    return f


def third_floor():
    f = Level("Third floor", "3F")
    f.room("Exam Hall", "exam", octagon(14, 2, 18, 10, 3), mode="boss")
    f.room("Sky Gallery", "gallery", cut(rect(14, 13, 18, 8), ("sw", "se"), 3), windows=False)
    for x, y in cut(rect(24, 15, 6, 4), ("se",), 2):
        f.grid[y][x] = ":"
    f.room("Server Room", "server", cut(rect(2, 6, 11, 12), ("nw", "sw"), 3), mode="sort")
    f.room("Roof Garden", "terrace", cut(rect(33, 8, 11, 15), ("ne", "sw"), 4))
    f.door(13, 15, 1, 2)   # server - gallery
    f.door(32, 16, 1, 2)   # gallery - garden
    f.walls()
    f.windows()
    f.put(22, 12, "LL")
    f.put(17, 12, "O")
    f.put(27, 12, "K")
    # sky gallery
    for y in range(14, 18):
        f.put(16, y, "VV")
    f.put(14, 13, "p")
    f.put(31, 13, "p")
    f.put(20, 19, "gg")
    f.put(26, 13, "i")
    # exam hall
    f.put(21, 3, "kBk")
    f.put(17, 6, "k k k")
    f.put(17, 7, "h h h")
    f.put(24, 6, "k k k")
    f.put(24, 7, "h h h")
    f.put(17, 9, "k k k")
    f.put(17, 10, "h h h")
    f.put(24, 9, "k k k")
    f.put(24, 10, "h h h")
    f.put(17, 2, "p")
    f.put(28, 2, "p")
    f.put(20, 1, "MMMMMM")
    # server room
    f.put(5, 7, "xx xx")
    f.put(5, 9, "xx xx")
    f.put(5, 11, "xx xx")
    f.put(10, 8, "x")
    f.put(10, 11, "x")
    f.put(4, 14, "l l l")
    f.put(9, 15, "kC")
    f.put(8, 13, "n")
    f.put(12, 6, "P")
    f.put(11, 17, "b")
    # roof garden
    f.put(35, 9, "jjjj")
    f.put(34, 12, "Y")
    f.put(40, 12, "Y")
    f.put(36, 15, "a")
    f.put(40, 16, "a")
    f.put(34, 19, "gg")
    f.put(39, 20, "jjj")
    f.put(43, 13, "p")
    f.put(43, 18, "p")
    f.put(37, 21, "p")
    f.put(41, 14, "n")
    return f


CAMPUS_ESCALATORS = [
    # the footprint's top-left cell, and where the ride ends on the other floor
    {"level": 0, "at": [20, 7], "to": [1, 23, 9]},
    {"level": 1, "at": [26, 6], "to": [0, 23, 11]},
    {"level": 1, "at": [18, 5], "to": [2, 20, 15]},
    {"level": 2, "at": [16, 14], "to": [1, 21, 9]},
]

CAMPUS_NPCS = [
    {"room": "Lobby", "sprite": 0, "name": "Receptionist",
     "line": "Welcome! Four computers are spread over three floors; take the escalators in the atrium. Then the Exam Hall on 3F opens. Press M for the map.",
             "line_id": "Selamat datang! Ada empat komputer di tiga lantai; naik escalator di atrium. Setelah itu Ruang Ujian di 3F terbuka. Tekan M untuk melihat peta."},
    {"room": "Library", "sprite": 1, "name": "Librarian",
     "line": "Quiet please... the computer by the south shelves matches terms with their meanings.",
             "line_id": "Ssst, jangan berisik... komputer di dekat rak selatan mencocokkan istilah dengan artinya."},
    {"room": "Lounge", "sprite": 2, "name": "Student",
     "line": "I always review the slides it tells me to. The boss is way easier after.",
             "line_id": "Aku selalu pelajari slide yang disarankan. Boss-nya jadi jauh lebih gampang."},
    {"room": "Server Room", "sprite": 3, "name": "IT Staff",
     "line": "Careful with the cables. That terminal sorts things into the right bins.",
             "line_id": "Hati-hati kabelnya. Terminal itu memilah barang ke kotak yang benar."},
    {"room": "Cafe", "sprite": 4, "name": "Barista",
     "line": "Coffee's on the house for anyone who beats the exam boss upstairs.",
             "line_id": "Kopi gratis buat siapa saja yang mengalahkan boss ujian di atas."},
    {"room": "Classroom", "sprite": 5, "name": "Professor",
     "line": "Put the steps in the right order on my computer, and you'll be ready for the exam.",
             "line_id": "Urutkan langkah-langkahnya dengan benar di komputerku, dan kamu siap untuk ujian."},
]

# students walking round: each starts in its room and wanders there and to the rooms next door
CAMPUS_WALKERS = [
    {"level": 0, "room": "Atrium", "name": "Andi"},
    {"level": 0, "room": "Atrium", "name": "Sari"},
    {"level": 0, "room": "Lobby", "name": "Budi"},
    {"level": 0, "room": "Library", "name": "Dewi"},
    {"level": 0, "room": "Cafe", "name": "Rizky"},
    {"level": 0, "room": "Lounge", "name": "Putri"},
    {"level": 1, "room": "Gallery", "name": "Kevin"},
    {"level": 1, "room": "Gallery", "name": "Nadia"},
    {"level": 1, "room": "Corridor", "name": "Fajar"},
    {"level": 1, "room": "Terrace", "name": "Maya"},
    {"level": 2, "room": "Sky Gallery", "name": "Dimas"},
    {"level": 2, "room": "Roof Garden", "name": "Laras"},
]

CAMPUS_WALKER_LINES = [
    "The escalators are in the atrium. Up to 2F, then up again to 3F.",
    "They say the Exam Hall only opens once all four computers are done.",
    "Press M for the map. Left and right show the other floors.",
    "I always mix up the steps in Order Up... read the slides twice!",
    "The cafe on the ground floor makes the best coffee on campus.",
    "Did you review the slides? The boss asks about everything.",
    "The server room on 3F is freezing. Bring a jacket.",
    "Term Match tip: read the definition first, then find the term.",
    "Sorry, I'm late for class!",
    "The roof garden is so nice in the afternoon.",
    "Sort It Out gets faster and faster. Don't panic.",
    "Have you seen my notes? I think I left them in the library.",
]

CAMPUS_WALKER_LINES_ID = [
    "Escalator-nya di atrium. Naik ke 2F, lalu naik lagi ke 3F.",
    "Katanya Ruang Ujian baru terbuka kalau keempat komputer sudah selesai.",
    "Tekan M untuk peta. Kiri dan kanan untuk lantai lain.",
    "Aku selalu salah urutan di Order Up... baca slide-nya dua kali!",
    "Kafe di lantai dasar punya kopi paling enak sekampus.",
    "Sudah belajar slide-nya? Boss-nya menanyakan semuanya.",
    "Ruang server di 3F dingin banget. Bawa jaket.",
    "Tips Term Match: baca definisinya dulu, baru cari istilahnya.",
    "Maaf, aku telat masuk kelas!",
    "Taman atap enak banget kalau sore.",
    "Sort It Out makin lama makin cepat. Jangan panik.",
    "Lihat catatanku nggak? Kayaknya ketinggalan di perpustakaan.",
]

CAMPUS_RUGS = [
    {"level": 0, "rect": [24, 21, 5, 5], "style": "teal"},
    {"level": 0, "rect": [32, 16, 9, 5], "style": "red"},
    {"level": 0, "rect": [34, 6, 6, 6], "style": "gold"},
    {"level": 0, "rect": [2, 5, 9, 4], "style": "red"},
    {"level": 1, "rect": [32, 20, 10, 4], "style": "teal"},
    {"level": 2, "rect": [19, 5, 9, 7], "style": "red"},
]


# ---------------------------------------------------------------- checks

def check():
    problems = []
    for li, level in enumerate(LEVELS):
        grid = level.grid
        owner = {}
        for ri, room in enumerate(level.rooms):
            seen = {tuple(room["seed"])}
            queue = deque(seen)
            while queue:
                x, y = queue.popleft()
                for dx, dy in ((1, 0), (-1, 0), (0, 1), (0, -1)):
                    nx, ny = x + dx, y + dy
                    if (nx, ny) in seen or not (0 <= nx < W and 0 <= ny < H):
                        continue
                    if grid[ny][nx] in "#WMTKOEL D":
                        continue
                    seen.add((nx, ny))
                    queue.append((nx, ny))
            for cell in seen:
                if cell in owner:
                    problems.append("%s: %s and %s share %s (missing wall or door?)" % (level.short, level.rooms[owner[cell]]["name"], room["name"], cell))
                owner[cell] = ri
        for y in range(H):
            for x in range(W):
                if grid[y][x] not in "#WMTKOEL D" and (x, y) not in owner:
                    problems.append("%s: %s belongs to no room" % (level.short, (x, y)))
        for x, y in level.doors:
            sides = {owner.get(c) for c in ((x - 1, y), (x + 1, y), (x, y - 1), (x, y + 1))} - {None}
            if len(sides) < 2:
                problems.append("%s: door %s does not join two rooms" % (level.short, (x, y)))

    # nothing may stand in a doorway: the 2 cells straight through each door, on both
    # sides, stay free (the door cells themselves are D, or L for the boss door)
    for level in LEVELS:
        grid = level.grid
        doors = set(level.doors) | {(x, y) for y in range(H) for x in range(W) if grid[y][x] == "L"}
        for x, y in doors:
            across = [(0, 1), (0, -1)] if grid[y][x - 1] in "#WMTKOEL" or grid[y][x + 1] in "#WMTKOEL" or grid[y][x] == "L" else [(1, 0), (-1, 0)]
            if (x - 1, y) in doors or (x + 1, y) in doors:
                across = [(0, 1), (0, -1)]
            elif (x, y - 1) in doors or (x, y + 1) in doors:
                across = [(1, 0), (-1, 0)]
            for dx, dy in across:
                for depth in (1, 2):
                    cx, cy = x + dx * depth, y + dy * depth
                    if not (0 <= cx < W and 0 <= cy < H):
                        continue
                    ch = grid[cy][cx]
                    if ch in "#WMTKOEL":
                        break
                    if ch in PROPS or ch in "n^V:":
                        problems.append("%s: %r at %s blocks the doorway at %s" % (level.short, ch, (cx, cy), (x, y)))

    # reachability from the start, riding escalators, boss door open
    def walkable(li, x, y):
        return 0 <= x < W and 0 <= y < H and LEVELS[li].grid[y][x] not in BLOCKING or LEVELS[li].grid[y][x] == "L"

    start = next((li, x, y) for li, lv in enumerate(LEVELS) for y in range(H) for x in range(W) if lv.grid[y][x] == "@")
    seen = {start}
    queue = deque([start])
    rides = {}
    for esc in ESCALATORS:
        li, (ax, ay) = esc["level"], esc["at"]
        ch = LEVELS[li].grid[ay][ax]
        entry_y = ay + 4 if ch == "^" else ay - 1
        for ex in (ax, ax + 1):
            rides[(li, ex, entry_y)] = tuple(esc["to"])
        tl, tx, ty = esc["to"]
        if not walkable(tl, tx, ty):
            problems.append("escalator at %s %s ends on a blocked cell" % (LEVELS[li].short, esc["at"]))
    while queue:
        li, x, y = queue.popleft()
        nexts = [(li, x + 1, y), (li, x - 1, y), (li, x, y + 1), (li, x, y - 1)]
        if (li, x, y) in rides:
            nexts.append(rides[(li, x, y)])
        for n in nexts:
            if n not in seen and walkable(*n):
                seen.add(n)
                queue.append(n)
    for li, level in enumerate(LEVELS):
        for y in range(H):
            for x in range(W):
                ch = level.grid[y][x]
                if ch in "CBn" and not any((li, x + dx, y + dy) in seen for dx, dy in ((1, 0), (-1, 0), (0, 1), (0, -1))):
                    problems.append("%s: %r at %s cannot be reached" % (level.short, ch, (x, y)))
                if ch in ".D@" and (li, x, y) not in seen:
                    problems.append("%s: floor %s cannot be reached" % (level.short, (x, y)))
    for key in rides:
        if key not in seen:
            problems.append("%s: escalator entry %s cannot be reached" % (LEVELS[key[0]].short, key[1:]))
    return problems


def preview(stem):
    from PIL import Image, ImageDraw
    colors = {"#": (103, 95, 82), ".": (215, 200, 170), "D": (240, 225, 190), ":": (30, 34, 44), " ": (37, 42, 53),
              "^": (90, 200, 120), "V": (220, 90, 80), "v": (200, 60, 60), "C": (242, 193, 78), "B": (229, 83, 75), "n": (79, 143, 201),
              "@": (255, 255, 255), "W": (140, 200, 235), "E": (140, 200, 235), "L": (180, 60, 50)}
    s = 12
    for level in LEVELS:
        img = Image.new("RGB", (W * s, H * s))
        d = ImageDraw.Draw(img)
        for y, row in enumerate(level.grid):
            for x, ch in enumerate(row):
                d.rectangle([x * s, y * s, x * s + s - 1, y * s + s - 1], fill=colors.get(ch, (150, 110, 80)))
        for room in level.rooms:
            xs = [c[0] for c in room["cells"]]
            ys = [c[1] for c in room["cells"]]
            d.text(((min(xs) + max(xs)) / 2 * s - 20, (min(ys) + 0.2) * s), room["name"], fill=(20, 20, 20))
        folder = ROOT / "tools" / "previews"
        folder.mkdir(exist_ok=True)
        (folder / ".gdignore").touch()   # keep Godot from importing the pictures
        img.save(folder / ("%s_%s.png" % (stem, level.short)))


# ---------------------------------------------------------------- the research station (science lab)

def lab_floor():
    f = Level("Research Station", "ST")
    f.room("Bio Lab", "cleanroom", cut(rect(1, 1, 14, 7), ("nw",), 2), mode="term_match", windows=False)
    f.room("Reactor Core", "core", octagon(18, 1, 8, 7, 2), mode="boss", windows=False)
    f.room("Control Room", "deckmetal", cut(rect(28, 1, 12, 7), ("ne",), 2), mode="mcq", windows=False)
    f.room("Main Hall", "labtile", cut(rect(2, 9, 37, 4), ("nw", "sw", "ne", "se"), 1), windows=False)
    f.room("Chem Lab", "cleanroom", cut(rect(1, 14, 11, 11), ("sw",), 3), mode="order_up", windows=False)
    f.room("Mess Hall", "labtile", cut(rect(13, 14, 13, 11), ("sw", "se"), 2), windows=False)
    f.room("Crew Quarters", "quarters", rect(27, 14, 7, 11), windows=False)
    f.room("Storage", "deckmetal", cut(rect(35, 14, 5, 11), ("se",), 2), mode="sort", windows=False)
    f.door(6, 8, 2)        # bio lab - hall
    f.door(33, 8, 2)       # control room - hall
    f.door(5, 13, 2)       # chem lab - hall
    f.door(18, 13, 3)      # mess hall - hall
    f.door(29, 13, 2)      # quarters - hall
    f.door(36, 13, 2)      # storage - hall
    f.door(12, 19, 1, 2)   # chem lab - mess hall
    f.door(26, 18, 1, 2)   # mess hall - quarters
    f.door(34, 20, 1, 2)   # quarters - storage
    f.walls()
    # panoramic windows onto space along the top, small ports along the bottom
    f.put(4, 0, "WWWWW")
    f.put(10, 0, "WWWW")
    f.put(20, 0, "WWWW")
    f.put(30, 0, "WWWWWW")
    f.put(4, 25, "WWW")
    f.put(16, 25, "WWWW")
    f.put(28, 25, "WWW")
    f.put(21, 8, "LL")
    f.put(12, 8, "MM")
    f.put(26, 8, "O")
    f.put(16, 8, "K")
    f.put(14, 13, "MM")
    f.put(9, 13, "O")
    f.put(23, 13, "K")
    f.put(31, 13, "T")
    # bio lab: hoods, specimen tanks and fridges on the wall, two benches, the computer
    f.put(4, 1, "HH")
    f.put(7, 1, "GGG")
    f.put(11, 1, "FF")
    f.put(14, 1, "p")
    f.put(3, 3, "AAAA")
    f.put(3, 4, "hhhh")
    f.put(9, 3, "AAAA")
    f.put(9, 4, "hhhh")
    f.put(2, 6, "G")
    f.put(4, 6, "R")
    f.put(10, 6, "kCk")
    f.put(14, 7, "b")
    f.put(13, 4, "n")
    # reactor core: the boss terminal between glowing tanks
    f.put(20, 3, "kBk")
    f.put(18, 4, "G")
    f.put(25, 4, "G")
    f.put(19, 6, "R")
    f.put(24, 6, "R")
    # control room: dual-screen workstations, servers
    f.put(29, 1, "uuu")
    f.put(29, 2, "hhh")
    f.put(33, 1, "uuu")
    f.put(33, 2, "hhh")
    f.put(28, 4, "xx")
    f.put(31, 4, "uuCu")
    f.put(31, 5, "hhhh")
    f.put(37, 4, "xx")
    f.put(28, 7, "P")
    f.put(39, 7, "w")
    f.put(38, 6, "n")
    # main hall
    f.put(3, 9, "p")
    f.put(10, 9, "i")
    f.put(16, 9, "p")
    f.put(26, 9, "p")
    f.put(31, 9, "i")
    f.put(37, 9, "p")
    f.put(8, 12, "gg")
    f.put(31, 12, "gg")
    f.put(13, 11, "R")
    f.put(20, 11, "@")
    f.put(27, 10, "n")
    # chem lab
    f.put(2, 14, "HHH")
    f.put(8, 14, "FF")
    f.put(10, 14, "SS")
    f.put(2, 16, "AAAA")
    f.put(2, 17, "hhhh")
    f.put(7, 16, "AAAA")
    f.put(7, 17, "hhhh")
    f.put(2, 19, "AAAA")
    f.put(2, 20, "hhhh")
    f.put(7, 19, "kCk")
    f.put(5, 22, "GG")
    f.put(9, 22, "UU")
    f.put(10, 24, "b")
    f.put(11, 21, "n")
    # mess hall: galley along the wall, tables
    # the galley along the wall either side of the way in
    f.put(13, 14, "QQQQ")
    f.put(22, 14, "F")
    f.put(23, 14, "v")
    f.put(24, 14, "w")
    f.put(15, 15, "n")
    f.put(15, 17, "ttt")
    f.put(15, 18, "hhh")
    f.put(20, 17, "ttt")
    f.put(20, 18, "hhh")
    f.put(15, 21, "ttt")
    f.put(15, 22, "hhh")
    f.put(20, 21, "ttt")
    f.put(20, 22, "hhh")
    f.put(16, 24, "p")
    f.put(22, 24, "p")
    f.put(25, 16, "p")
    # crew quarters: sleep pods, lockers, a sofa by the TV
    f.put(27, 14, "N")
    f.put(32, 14, "N")
    f.put(33, 16, "l")
    f.put(28, 17, "fff")
    f.put(29, 19, "c")
    f.put(27, 22, "N")
    f.put(29, 22, "N")
    f.put(31, 22, "N")
    f.put(33, 24, "S")
    f.put(27, 24, "p")
    f.put(32, 19, "n")
    # storage: crates, a rack, the sorting terminal
    f.put(35, 14, "U")
    f.put(38, 14, "UU")
    f.put(35, 16, "U")
    f.put(37, 18, "kC")
    f.put(38, 21, "xx")
    f.put(36, 23, "UU")
    return f


def science_lab():
    return {
        "file": "science_lab.json", "name": "Orbital Research Station", "size": (41, 26),
        "theme": "lab",
        "lighting": {"ambient": "#7d8a96", "lamp": "#d6f4ff", "lamp_energy": 0.42, "windows": "space"},
        "levels": lambda: [lab_floor()],
        "npcs": [
            {"room": "Main Hall", "sprite": 0, "name": "Station Guide",
             "line": "Welcome aboard! Four lab computers hold today's slides. Clear them and the Reactor Core opens. Press M for the map.",
             "line_id": "Selamat datang di stasiun! Empat komputer lab berisi slide hari ini. Selesaikan semuanya dan Inti Reaktor terbuka. Tekan M untuk peta."},
            {"room": "Bio Lab", "sprite": 5, "name": "Dr. Rahma",
             "line": "My terminal matches terms with their meanings. Read the definition first.",
             "line_id": "Terminalku mencocokkan istilah dengan artinya. Baca definisinya dulu."},
            {"room": "Chem Lab", "sprite": 1, "name": "Lab Assistant",
             "line": "Mind the fume hoods. The computer here wants the steps in the right order.",
             "line_id": "Awas lemari asam. Komputer di sini minta langkah-langkahnya diurutkan dengan benar."},
            {"room": "Control Room", "sprite": 3, "name": "Engineer",
             "line": "The quiz terminal is between the servers. Don't touch the red buttons.",
             "line_id": "Terminal kuisnya ada di antara server. Jangan sentuh tombol merah."},
            {"room": "Mess Hall", "sprite": 4, "name": "Chef",
             "line": "Space noodles again today. Eat up, the reactor boss is tough.",
             "line_id": "Mi luar angkasa lagi hari ini. Makan yang banyak, boss reaktor itu kuat."},
            {"room": "Crew Quarters", "sprite": 2, "name": "Intern",
             "line": "I sleep in pod three. Storage has a computer that sorts things into bins.",
             "line_id": "Aku tidur di kapsul tiga. Di gudang ada komputer yang memilah barang ke kotak."},
        ],
        "walkers": [
            {"level": 0, "room": "Main Hall", "name": "Arka"},
            {"level": 0, "room": "Main Hall", "name": "Nova"},
            {"level": 0, "room": "Bio Lab", "name": "Sinta"},
            {"level": 0, "room": "Mess Hall", "name": "Bayu"},
            {"level": 0, "room": "Mess Hall", "name": "Wulan"},
            {"level": 0, "room": "Control Room", "name": "Galih"},
            {"level": 0, "room": "Crew Quarters", "name": "Rara"},
        ],
        "walker_lines_id": [
            "Sudah lihat Bumi dari jendela atas? Indah banget.",
            "Inti Reaktor baru terbuka kalau keempat terminal sudah selesai.",
            "Aku menumpahkan cairan hijau di Lab Biologi. Jangan bilang siapa-siapa.",
            "Mesin kopi di ruang makan adalah barang paling penting di stasiun ini.",
            "Sort It Out di gudang makin lama makin cepat.",
            "Tekan M untuk melihat seluruh stasiun.",
            "Pelajari slide-nya dua kali, boss reaktor menanyakan semuanya.",
        ],
        "walker_lines": [
            "Did you see Earth from the top windows? Beautiful.",
            "The Reactor Core only opens when all four terminals are done.",
            "I spilled something green in the Bio Lab. Don't tell anyone.",
            "The coffee machine in the mess hall is the most important thing on board.",
            "Sort It Out in Storage gets faster and faster.",
            "Press M to see the whole station.",
            "Study the slides twice, the reactor boss asks about everything.",
        ],
    }


# ---------------------------------------------------------------- the central library

def library_ground():
    f = Level("Ground floor", "1F")
    f.room("Book Stacks", "stacks", rect(1, 2, 9, 24), mode="term_match", label=(5, 12))
    # a long rectangular hall (not the campus's octagonal atrium)
    f.room("Reading Hall", "readinghall", cut(rect(11, 3, 21, 15), ("nw", "ne", "sw", "se"), 1))
    f.room("Media Lab", "greencarpet", cut(rect(33, 2, 9, 11), ("ne",), 3), mode="mcq")
    f.room("Cafe", "cafe", cut(rect(33, 14, 9, 12), ("se",), 3))
    f.room("Entrance Hall", "libstone", cut(rect(14, 19, 18, 8), ("sw", "se"), 2), windows=False)
    f.door(10, 10, 1, 2)   # stacks - reading hall
    f.door(32, 9, 1, 2)    # reading hall - media lab
    f.door(36, 13, 2)      # media lab - cafe
    f.door(20, 18, 4)      # reading hall - entrance hall
    f.door(32, 22, 1, 2)   # entrance hall - cafe
    f.walls()
    f.windows()
    f.put(21, 27, "EEEE")
    # reading hall: long tables under the mezzanine, shelves along the walls, the escalator up
    for y in range(7, 11):
        f.put(14, y, "^^")
    f.put(16, 3, "SSSS")
    f.put(23, 3, "SSSS")
    f.put(19, 6, "ttt")
    f.put(19, 7, "hhh")
    f.put(25, 6, "ttt")
    f.put(25, 7, "hhh")
    f.put(19, 12, "ttt")
    f.put(19, 13, "hhh")
    f.put(25, 12, "ttt")
    f.put(25, 13, "hhh")
    f.put(12, 7, "p")
    f.put(30, 7, "p")
    f.put(29, 14, "i")
    f.put(13, 15, "gg")
    f.put(27, 16, "gg")
    f.put(22, 9, "n")
    # book stacks: rows of shelves with reading desks between them, the computer at the back
    f.put(2, 2, "SSSSSSS")
    f.put(2, 5, "SSS SSS")
    f.put(2, 8, "SSS")
    f.put(2, 13, "SSS")
    f.put(6, 13, "SSS")
    f.put(2, 16, "SSS SSS")
    f.put(2, 19, "ttt")
    f.put(2, 20, "hhh")
    f.put(2, 23, "kCk")
    f.put(7, 22, "SS")
    f.put(8, 25, "p")
    f.put(1, 25, "b")
    f.put(6, 9, "n")
    # media lab
    f.put(35, 1, "MMM")
    f.put(34, 4, "uuuu")
    f.put(34, 5, "hhhh")
    f.put(34, 7, "uuCu")
    f.put(34, 8, "hhhh")
    f.put(38, 10, "uu")
    f.put(38, 11, "hh")
    f.put(41, 9, "P")
    f.put(39, 5, "x")
    f.put(41, 6, "w")
    # cafe
    f.put(38, 15, "rrmr")
    f.put(41, 14, "n")
    f.put(35, 18, "a")
    f.put(39, 18, "a")
    f.put(35, 22, "a")
    f.put(38, 21, "a")
    f.put(41, 16, "v")
    f.put(33, 25, "p")
    # entrance hall: the front desk off to the side, a waiting area
    f.put(15, 20, "rrr")
    f.put(16, 19, "n")
    f.put(26, 22, "qqq")
    f.put(27, 23, "c")
    f.put(26, 24, "qqq")
    f.put(16, 24, "i")
    f.put(30, 20, "p")
    f.put(16, 26, "p")
    f.put(29, 26, "b")
    f.put(22, 25, "@")
    return f


def library_mezzanine():
    f = Level("Mezzanine", "2F")
    f.room("Mezzanine", "stacks", cut(rect(11, 3, 21, 15), ("nw", "ne", "sw", "se"), 1))
    for x, y in cut(rect(15, 7, 13, 5), ("nw", "ne", "sw", "se"), 1):
        f.grid[y][x] = ":"
    f.room("Study Rooms", "greencarpet", rect(1, 2, 9, 11), mode="order_up")
    f.room("Digital Archive", "server", rect(1, 14, 9, 12), mode="sort")
    f.room("Rare Books Room", "redcarpet", cut(rect(14, 19, 18, 8), ("sw", "se"), 2), mode="boss", windows=False)
    f.room("Roof Terrace", "terrace", cut(rect(33, 2, 9, 24), ("ne", "se"), 3))
    f.door(10, 9, 1, 2)    # study rooms - mezzanine
    f.door(4, 13, 2)       # study rooms - archive
    f.door(32, 10, 1, 2)   # mezzanine - terrace
    f.walls()
    f.windows()
    f.put(21, 18, "LL")
    f.put(17, 18, "O")
    f.put(26, 18, "K")
    # mezzanine: a walkway round the opening, the escalator down
    for y in range(7, 11):
        f.put(28, y, "VV")
    f.put(12, 6, "p")
    f.put(30, 13, "p")
    f.put(14, 15, "gg")
    f.put(16, 3, "SS")
    f.put(25, 3, "SS")
    f.put(20, 4, "i")
    f.put(28, 3, "S")
    f.put(18, 15, "qtq")
    f.put(24, 15, "qtq")
    f.put(11, 12, "S")
    f.put(12, 14, "p")
    f.put(29, 15, "jj")
    f.put(15, 4, "c")
    # study rooms: group tables with a whiteboard
    f.put(3, 1, "MMMM")
    f.put(2, 4, "ttt")
    f.put(2, 5, "hhh")
    f.put(6, 4, "ttt")
    f.put(6, 5, "hhh")
    f.put(2, 8, "kCk")
    f.put(6, 11, "ttt")
    f.put(2, 11, "S")
    f.put(8, 8, "n")
    # digital archive: racks of servers and scanners
    f.put(2, 16, "xx xx")
    f.put(2, 18, "xx xx")
    f.put(2, 21, "xx")
    f.put(6, 22, "kC")
    f.put(8, 16, "P")
    f.put(2, 25, "l l l")
    f.put(8, 19, "n")
    # rare books room: the boss terminal among glass cases
    f.put(21, 21, "kBk")
    f.put(16, 21, "SS")
    f.put(27, 21, "SS")
    f.put(17, 24, "k k")
    f.put(25, 24, "k k")
    f.put(15, 19, "p")
    f.put(30, 19, "p")
    # roof terrace
    f.put(35, 3, "jjjj")
    f.put(34, 7, "Y")
    f.put(39, 8, "Y")
    f.put(35, 12, "a")
    f.put(39, 14, "a")
    f.put(34, 18, "gg")
    f.put(38, 20, "jjj")
    f.put(36, 23, "a")
    f.put(41, 11, "p")
    f.put(40, 17, "n")
    return f


def library():
    return {
        "file": "library.json", "name": "Central Library", "size": (43, 28),
        "theme": "library",
        # warm and a little dim, like reading lamps
        "lighting": {"ambient": "#86786a", "lamp": "#ffd18f", "lamp_energy": 0.5, "windows": "sun"},
        "levels": lambda: [library_ground(), library_mezzanine()],
        "escalators": [
            {"level": 0, "at": [14, 7], "to": [1, 28, 12]},
            {"level": 1, "at": [28, 7], "to": [0, 17, 10]},
        ],
        "rugs": [
            {"level": 0, "rect": [18, 9, 8, 2], "style": "red"},
            {"level": 0, "rect": [25, 21, 5, 5], "style": "teal"},
            {"level": 0, "rect": [34, 17, 6, 6], "style": "gold"},
            {"level": 1, "rect": [2, 3, 7, 4], "style": "teal"},
            {"level": 1, "rect": [17, 22, 12, 4], "style": "red"},
        ],
        "npcs": [
            {"room": "Entrance Hall", "sprite": 0, "name": "Front Desk",
             "line": "Welcome to the library! Four computers hold today's slides, two down here and two on the mezzanine. Clear them and the Rare Books Room opens. Press M for the map.",
             "line_id": "Selamat datang di perpustakaan! Empat komputer berisi slide hari ini, dua di bawah dan dua di mezanin. Selesaikan semuanya dan Ruang Buku Langka terbuka. Tekan M untuk peta."},
            {"room": "Book Stacks", "sprite": 1, "name": "Librarian",
             "line": "Shh... the computer at the back of the stacks matches terms with their meanings.",
             "line_id": "Ssst... komputer di ujung rak mencocokkan istilah dengan artinya."},
            {"room": "Reading Hall", "sprite": 2, "name": "Student",
             "line": "The escalator up to the mezzanine is on the west side of the hall.",
             "line_id": "Escalator ke mezanin ada di sisi barat aula."},
            {"room": "Cafe", "sprite": 4, "name": "Barista",
             "line": "No coffee near the books, please! But here it's fine.",
             "line_id": "Jangan bawa kopi ke dekat buku ya! Tapi di sini boleh."},
            {"room": "Study Rooms", "sprite": 5, "name": "Tutor",
             "line": "Put the steps in the right order on my computer. Take your time.",
             "line_id": "Urutkan langkah-langkahnya dengan benar di komputerku. Pelan-pelan saja."},
            {"room": "Digital Archive", "sprite": 3, "name": "Archivist",
             "line": "Everything here gets scanned and sorted. That terminal sorts things into the right bins.",
             "line_id": "Semua di sini dipindai dan dipilah. Terminal itu memilah barang ke kotak yang benar."},
        ],
        "walkers": [
            {"level": 0, "room": "Reading Hall", "name": "Tasya"},
            {"level": 0, "room": "Reading Hall", "name": "Reza"},
            {"level": 0, "room": "Entrance Hall", "name": "Indah"},
            {"level": 0, "room": "Book Stacks", "name": "Yoga"},
            {"level": 0, "room": "Cafe", "name": "Citra"},
            {"level": 1, "room": "Mezzanine", "name": "Hendra"},
            {"level": 1, "room": "Mezzanine", "name": "Melati"},
            {"level": 1, "room": "Roof Terrace", "name": "Bagas"},
        ],
        "walker_lines": [
            "The Rare Books Room upstairs only opens when all four computers are done.",
            "I come here every day before the exam. So quiet.",
            "Press M for the map. Left and right show the other floor.",
            "The terrace upstairs has the best view of the campus.",
            "Term Match tip: read the definition first, then find the term.",
            "Did you review the slides? The boss asks about everything.",
            "Sort It Out gets faster and faster. Don't panic.",
            "I lost my library card again...",
        ],
        "walker_lines_id": [
            "Ruang Buku Langka di atas baru terbuka kalau keempat komputer sudah selesai.",
            "Aku ke sini tiap hari sebelum ujian. Tenang banget.",
            "Tekan M untuk peta. Kiri dan kanan untuk lantai lain.",
            "Teras atas punya pemandangan kampus paling bagus.",
            "Tips Term Match: baca definisinya dulu, baru cari istilahnya.",
            "Sudah belajar slide-nya? Boss-nya menanyakan semuanya.",
            "Sort It Out makin lama makin cepat. Jangan panik.",
            "Kartu perpustakaanku hilang lagi...",
        ],
    }


def campus():
    return {
        "file": "cs_building.json", "name": "Computer Science Building", "size": (46, 30),
        "levels": lambda: [ground_floor(), second_floor(), third_floor()],
        "escalators": CAMPUS_ESCALATORS, "npcs": CAMPUS_NPCS, "rugs": CAMPUS_RUGS,
        "walkers": CAMPUS_WALKERS, "walker_lines": CAMPUS_WALKER_LINES,
        "walker_lines_id": CAMPUS_WALKER_LINES_ID,
    }


def build(spec):
    """Check one map and write its JSON; returns the number of problems."""
    global W, H, LEVELS, ESCALATORS
    W, H = spec["size"]
    LEVELS = spec["levels"]()
    ESCALATORS = spec.get("escalators", [])
    problems = check()
    for p in problems:
        print("PROBLEM (%s):" % spec["file"], p)
    data = {
        "name": spec["name"],
        "levels": [{"name": lv.name, "short": lv.short, "rows": lv.rows()} for lv in LEVELS],
        "rooms": [dict({"name": r["name"], "level": li, "at": list(r["seed"]), "floor": r["floor"], "mode": r["mode"]},
                       **({"label": list(r["label"])} if r["label"] else {}))
                  for li, lv in enumerate(LEVELS) for r in lv.rooms],
        "escalators": ESCALATORS,
        "npcs": spec.get("npcs", []),
        "rugs": spec.get("rugs", []),
        "walkers": spec.get("walkers", []),
        "walker_lines": spec.get("walker_lines", []),
        "walker_lines_id": spec.get("walker_lines_id", []),
    }
    for key in ("theme", "lighting"):
        if key in spec:
            data[key] = spec[key]
    out = MAPS_DIR / spec["file"]
    out.write_text(json.dumps(data, indent=1))
    if "--preview" in sys.argv:
        preview(out.stem)
    print("wrote %s (%d problems)" % (out.relative_to(ROOT), len(problems)))
    return len(problems)


def main():
    return 1 if sum(build(spec) for spec in (campus(), science_lab(), library())) else 0


if __name__ == "__main__":
    sys.exit(main())
