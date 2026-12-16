extends Node2D
## SlideQuest: walk around a campus building, use the computers (each one runs
## a game mode built from the lecture slides), then beat the boss in the Exam Hall.
##
## The building comes from data/maps/*.json (made by tools/make_map.py): one set
## of text rows per floor, rooms found by flood fill from a cell inside each,
## escalators between floors, NPCs and rugs. The floors are laid side by side in
## one grid, LEVEL_GAP cells apart, so a cell names a place on any floor and the
## camera keeps to the floor the player is on. Tiles are looked up by name in
## assets/tiles.json, so the art can change without touching this file.

const TILE := 32
## Walls and props are drawn this many pixels taller than their cell, rising over the cell above.
const LIFT := 16
const STEP_TIME := 0.11
const NO_CELL := Vector2i(-1, -1)
const PACK_PATH := "res://data/sample_pack.json"
## Where the SlideQuest website runs (backend/). In the browser it is the page's own
## address; on desktop, data/config.json ("api_url") or `-- --api=http://host:port`.
## A game started on the website carries its play token: `?play=TOKEN` in the page
## address, or `-- --play=TOKEN` on desktop. Without one the sample pack is played.
const DEFAULT_API_URL := "http://127.0.0.1:8000"
const CONFIG_PATH := "res://data/config.json"
const HTTP_TIMEOUT := 15.0
## Maps live in data/maps/<id>.json. Which one is played: `?map=<id>` in the page
## address (the website adds it), or `-- --map=<id>` on desktop.
const MAPS_DIR := "res://data/maps/"
const DEFAULT_MAP := "cs_building"
const TILES_INFO_PATH := "res://assets/tiles.json"
## Empty tiles around the minimap image, so the radar can look past the map edge.
const MINIMAP_PAD := 24
## Empty columns between floors in the combined grid.
const LEVEL_GAP := 6
const ESCALATOR_RIDE_TIME := 0.9

const PackBuilder := preload("res://scripts/pack_builder.gd")
const StationWindow := preload("res://scripts/station_window.gd")
const Sfx := preload("res://scripts/sfx.gd")
const Radar := preload("res://scripts/ui/radar.gd")
const MapView := preload("res://scripts/ui/map_view.gd")
const WorldFx := preload("res://scripts/world_fx.gd")
const Walkers := preload("res://scripts/walkers.gd")
const I18n := preload("res://scripts/i18n.gd")
const TILES_TEXTURE := preload("res://assets/tiles.png")
const OBJECTS_TEXTURE := preload("res://assets/objects.png")
const SHADOWS_TEXTURE := preload("res://assets/shadows.png")
const ESCALATOR_UP := preload("res://assets/escalator_up.png")
const ESCALATOR_DOWN := preload("res://assets/escalator_down.png")
const PLAYER_TEXTURE := preload("res://assets/player.png")
const NPC_TEXTURE := preload("res://assets/npcs.png")
const STAR := preload("res://assets/ui/star.png")
const STAR_EMPTY := preload("res://assets/ui/star_empty.png")

const COLOR_ACCENT := Color("#5fa8d3")
const COLOR_DIM := Color("#9aa7b4")
const COLOR_GOLD := Color("#f2c14e")
const BACKGROUND := Color("#252a35")
const BLIP_TODO := Color("#f2c14e")
const BLIP_DONE := Color("#6cc070")
const BLIP_BOSS := Color("#e5534b")
const BLIP_LOCKED := Color("#8a93a0")

## Map characters for props, drawn over the floor. They all block walking.
const PROPS := {
	"u": "desk_pc", "k": "desk", "t": "table", "c": "coffee",
	"h": "office_chair", "g": "bench", "q": "armchair",
	"S": "shelf", "p": "plant", "v": "vending", "w": "water", "r": "counter",
	"f": "sofa", "x": "rack", "l": "locker", "P": "printer", "b": "bin",
	"C": "pc", "B": "boss",
	"a": "round_table", "m": "espresso", "j": "planter", "Y": "parasol", "i": "kiosk",
	"A": "labbench", "H": "fume_hood", "F": "sample_fridge", "G": "specimen_tank",
	"N": "sleep_pod", "Q": "galley", "R": "holo_table", "U": "crates",
}
## Escalator footprints: "^" carries you up (board at its south end), "V" down
## (board at its north end). Which floor each one reaches is in the map's "escalators".
const ESCALATOR_CHARS := ["^", "V"]
## An opening onto the floor below, with a glass railing round it.
const VOID_CHAR := ":"
const DOOR_CHAR := "D"
## Props and wall decorations that join with the same group on their left and right
## into one long piece: their tiles end in _s (single), _l, _m or _r.
const JOIN_GROUPS := {
	"u": "desk", "k": "desk", "C": "desk", "B": "desk", "t": "table", "g": "bench",
	"S": "shelf", "r": "counter", "m": "counter", "f": "sofa", "x": "rack", "j": "planter",
	"M": "board", "E": "entrance", "L": "boss_door", "W": "window",
	"A": "labbench", "Q": "galley",
}
## Map characters for decorated wall faces.
const WALL_DECOR := {
	"W": "wall_window", "M": "wall_board", "T": "wall_tv", "K": "wall_clock",
	"O": "wall_poster", "E": "entrance", "L": "boss_door",
}
## Decorations on a wall with no floor below it (the building's south side) are seen from above.
const WALL_DECOR_SOUTH := {"W": "wall_window_south", "E": "entrance_s"}
## Minimap colour per floor type (close to the floor art).
const FLOOR_COLORS := {
	"lobby": Color("#e7dccb"), "atrium": Color("#ddd5c7"), "library": Color("#b07b4c"),
	"lab": Color("#d7b688"), "server": Color("#566070"), "classroom": Color("#c99a62"),
	"lounge": Color("#b57d66"), "study": Color("#9db08c"), "exam": Color("#c8a273"),
	"cafe": Color("#e3c9a8"), "gallery": Color("#d9d2c6"), "corridor": Color("#d8cfc0"),
	"terrace": Color("#a87a52"), "cleanroom": Color("#dcecec"), "labtile": Color("#e7ecee"),
	"deckmetal": Color("#8c98a2"), "quarters": Color("#c3ced4"), "core": Color("#1f4a55"),
	"readinghall": Color("#a8743f"), "stacks": Color("#6e4329"), "greencarpet": Color("#3f6650"),
	"redcarpet": Color("#7c3a3a"), "libstone": Color("#cdbf9f"),
}
const MINIMAP_VOID := Color("#1a1d26")
const MINIMAP_ESCALATOR := Color("#7fd18b")
const MINIMAP_WALL := Color("#675f52")
const MINIMAP_DOOR := Color("#cfc3ad")
const MODE_NAMES := {
	"mcq": "Quick Quiz",
	"term_match": "Term Match",
	"order_up": "Order Up",
	"sort": "Sort It Out",
	"boss": "Boss Fight",
}
const DIRS: Array[Vector2i] = [Vector2i.LEFT, Vector2i.RIGHT, Vector2i.UP, Vector2i.DOWN]

var map := {}
var map_id := DEFAULT_MAP
## The map's art theme ("" = campus, "lab" = research station): a tile named
## "<theme>/<name>" is used instead of "<name>" where the atlas has one.
var theme := ""
## Every floor's rows side by side, LEVEL_GAP apart.
var rows: Array = []
## [{"name": String, "short": String ("1F"), "rect": Rect2i in the combined grid}]
var levels: Array = []
var current_level := 0
## [{"name", "level", "floor" (floor type), "mode", "cells": {cell: true}, "label": Vector2 (centre, in cells)}]
var rooms: Array = []
## cell -> index in rooms
var room_of := {}
var grid_size := Vector2i.ZERO
## tile name -> [atlas source, atlas coords]: 0 floors, rugs and wall shade, 1 walls and
## props, 2 prop shadows (named "~" + the prop's tile)
var tile_index := {}
var floor_variants := 1
var ground: TileMapLayer
var decals: TileMapLayer
var shade: TileMapLayer
var shadows: TileMapLayer
## the openings to the floor below; unlit, so they read as a drop
var pit: TileMapLayer
## Walls, props, the player and people are y-sorted together in here, so whoever is
## lower on screen is drawn in front.
var world: Node2D
var walls: TileMapLayer
var props: TileMapLayer
var astar := AStarGrid2D.new()
## [{"cells": Array[Vector2i], "up": bool, "entry": Array[Vector2i], "to": Vector2i, "to_level": int, "sprite": Sprite2D}]
var escalators: Array = []
## footprint cell -> index in escalators
var escalator_of := {}
var riding := false
## students walking round (scripts/walkers.gd)
var crowd: Node
## how long a click path has been waiting for a student to get out of the way
var path_blocked := 0.0
var fade: ColorRect
var fx: Node2D

var player: Sprite2D
var player_cell := Vector2i.ZERO
var facing := Vector2.DOWN
var camera: Camera2D
var path: Array[Vector2i] = []
var moving := false
var step_count := 0
var pending_target := NO_CELL
var active_station := NO_CELL
var started := false
var current_room := ""

## cell -> {"room": String, "mode": String, "boss": bool, "done": bool}
var stations := {}
## cell -> {"name": String, "line": String}
var npcs := {}
var boss_doors: Array[Vector2i] = []
var boss_open := false
## station cell -> bouncing "!" label
var markers := {}

var pack := {}
var sample_pack := {}
var api_url := DEFAULT_API_URL
## True after saving the result failed for want of an answer: the end screen's button tries again.
var _save_failed := false
## The website's play token; "" when playing the sample pack offline.
var play_token := ""
## Where the website shows this game's result, once it is saved.
var history_url := ""
## One row per computer finished: {"room", "mode", "correct", "total"}, sent with the result.
var station_results: Array = []
var active_mode := ""
## Keys of the items played at computers so far (PackBuilder), so none repeat.
var used_items := {}
var modes_played: Array = []
## A game left halfway, as the website saved it (see _save_progress); empty if none.
var saved_progress := {}
var total_correct := 0
var total_questions := 0

var window: CanvasLayer
## Phone or tablet: bigger buttons, a Use button, no keyboard hints.
var touch := false
var sfx: Node
var radar: Control
var map_layer: CanvasLayer
var map_view: Control
var minimap_image: Image
var minimap_texture: ImageTexture
var hud: CanvasLayer
var room_label: Label
var progress_label: Label
var toast: Label
var toast_tween: Tween
var title_layer: CanvasLayer
var end_layer: CanvasLayer


func _ready() -> void:
	RenderingServer.set_default_clear_color(BACKGROUND)
	sample_pack = PackBuilder.load_pack(PACK_PATH)
	pack = sample_pack
	api_url = _load_api_url()
	play_token = _load_play_token()
	I18n.setup(_url_or_arg("lang", "en"))
	touch = DisplayServer.is_touchscreen_available() or "--touch" in OS.get_cmdline_user_args()
	_load_tiles()
	map_id = _load_map_id()
	_load_map(MAPS_DIR + map_id + ".json")
	theme = str(map.get("theme", ""))
	sfx = Sfx.new()
	add_child(sfx)
	_build_world()
	_spawn_player()
	fx = WorldFx.new()
	fx.main = self
	add_child(fx)
	fx.build()
	crowd = Walkers.new()
	crowd.main = self
	add_child(crowd)
	var lines: Array = map.get("walker_lines_id", []) if I18n.is_indonesian() and map.has("walker_lines_id") else map.get("walker_lines", [])
	crowd.spawn(map.get("walkers", []), lines)
	_build_minimap()
	_build_hud()
	window = StationWindow.new()
	window.sfx = sfx
	window.touch = touch
	add_child(window)
	window.finished.connect(_on_station_finished)
	window.closed.connect(_on_station_closed)
	_update_room()
	_update_progress()
	_build_title_screen()
	_maybe_capture()


# ---------------------------------------------------------------- loading

func _load_tiles() -> void:
	var info = JSON.parse_string(FileAccess.get_file_as_string(TILES_INFO_PATH))
	floor_variants = int(info.get("floor_variants", 1))
	var columns := int(info.get("columns", 1 << 20))
	var lists := [info.get("tiles", []), info.get("objects", []), info.get("shadows", [])]
	for source in lists.size():
		var names: Array = lists[source]
		for i in names.size():
			var key: String = ("~" if source == 2 else "") + str(names[i])
			tile_index[key] = [source, Vector2i(i % columns, i / columns)]


func _load_map(file_path: String) -> void:
	map = JSON.parse_string(FileAccess.get_file_as_string(file_path))
	var level_defs: Array = map.get("levels", [{"name": "", "short": "", "rows": map.get("rows", [])}])
	var height := 0
	for def in level_defs:
		height = maxi(height, def.rows.size())
	rows.resize(height)
	rows.fill("")
	var x0 := 0
	for def in level_defs:
		var width := 0
		for row in def.rows:
			width = maxi(width, str(row).length())
		for y in height:
			var row: String = str(def.rows[y]) if y < def.rows.size() else ""
			rows[y] = str(rows[y]).rpad(x0) + row.rpad(width)
		levels.append({"name": str(def.get("name", "")), "short": str(def.get("short", "")),
			"rect": Rect2i(x0, 0, width, height)})
		x0 += width + LEVEL_GAP
	for y in height:
		rows[y] = str(rows[y]).rpad(x0 - LEVEL_GAP)
	grid_size = Vector2i(x0 - LEVEL_GAP, height)
	for room in map.get("rooms", []):
		var level := int(room.get("level", 0))
		var at: Array = room.get("at", [0, 0])
		rooms.append({
			"name": str(room.name),
			"level": level,
			"floor": str(room.floor),
			"mode": str(room.mode) if room.get("mode") != null else "",
			"seed": level_cell(level, Vector2i(int(at[0]), int(at[1]))),
			"label_at": room.get("label", []),
		})
	_fill_rooms()


## A cell given on one floor, as a cell of the combined grid.
func level_cell(level: int, cell: Vector2i) -> Vector2i:
	return cell + levels[level].rect.position


func level_of(cell: Vector2i) -> int:
	for i in levels.size():
		if levels[i].rect.has_point(cell):
			return i
	return 0


## Each room is the floor reachable from its seed without crossing a wall or a doorway.
func _fill_rooms() -> void:
	for index in rooms.size():
		var room: Dictionary = rooms[index]
		var cells := {}
		var todo: Array[Vector2i] = [room.seed]
		cells[room.seed] = true
		var sum := Vector2.ZERO
		while not todo.is_empty():
			var cell: Vector2i = todo.pop_back()
			sum += Vector2(cell)
			room_of[cell] = index
			for d in DIRS:
				var next: Vector2i = cell + d
				if cells.has(next) or room_of.has(next):
					continue
				var ch := _char_at(next)
				if ch == " " or ch == DOOR_CHAR or _is_wall_char(ch):
					continue
				cells[next] = true
				todo.append(next)
		room["cells"] = cells
		# the label goes on the room's cell nearest its centre (an L or C shape's
		# centre can fall outside it)
		var centre := sum / maxf(cells.size(), 1.0)
		var best: Vector2i = room.seed
		for cell in cells:
			if Vector2(cell).distance_squared_to(centre) < Vector2(best).distance_squared_to(centre):
				best = cell
		room["label"] = Vector2(best) + Vector2(0.5, 0.5)
		var label_at: Array = room.label_at
		if label_at.size() == 2:
			room["label"] = Vector2(level_cell(room.level, Vector2i(int(label_at[0]), int(label_at[1])))) + Vector2(0.5, 0.5)


func _make_tile_set() -> TileSet:
	var tile_set := TileSet.new()
	tile_set.tile_size = Vector2i(TILE, TILE)
	# a picture bigger than its cell is centred on it; the origin moves it back so
	# its bottom sits on the cell's bottom edge
	var sources := [
		[TILES_TEXTURE, Vector2i(TILE, TILE), Vector2i.ZERO],
		[OBJECTS_TEXTURE, Vector2i(TILE, TILE + LIFT), Vector2i(0, LIFT / 2)],
		# shadows spill 8 px to each side and below: the prop's picture sits at (8, 0) in them
		[SHADOWS_TEXTURE, Vector2i(TILE + 16, TILE + LIFT + 8), Vector2i(0, LIFT / 2 - 4)],
	]
	var atlases := []
	for i in sources.size():
		var atlas := TileSetAtlasSource.new()
		atlas.texture = sources[i][0]
		atlas.texture_region_size = sources[i][1]
		tile_set.add_source(atlas, i)
		atlases.append(atlas)
	for entry in tile_index.values():
		var atlas: TileSetAtlasSource = atlases[entry[0]]
		atlas.create_tile(entry[1])
		atlas.get_tile_data(entry[1], 0).texture_origin = sources[entry[0]][2]
	return tile_set


# ---------------------------------------------------------------- world

func _build_world() -> void:
	var tile_set := _make_tile_set()
	# floor, rugs, wall shade and prop shadows lie flat; the rest is y-sorted in `world`
	ground = _flat_layer(tile_set)
	decals = _flat_layer(tile_set)
	shade = _flat_layer(tile_set)
	shadows = _flat_layer(tile_set)
	pit = _flat_layer(tile_set)
	pit.light_mask = 2
	world = Node2D.new()
	world.y_sort_enabled = true
	add_child(world)
	walls = TileMapLayer.new()
	walls.tile_set = tile_set
	walls.y_sort_enabled = true
	world.add_child(walls)
	props = TileMapLayer.new()
	props.tile_set = tile_set
	props.y_sort_enabled = true
	world.add_child(props)

	astar.region = Rect2i(Vector2i.ZERO, grid_size)
	astar.cell_size = Vector2(TILE, TILE)
	astar.diagonal_mode = AStarGrid2D.DIAGONAL_MODE_NEVER
	astar.update()

	var npc_defs := {}
	for npc in map.get("npcs", []):
		if not npc_defs.has(npc.room):
			npc_defs[npc.room] = []
		npc_defs[npc.room].append(npc)

	for y in grid_size.y:
		for x in grid_size.x:
			var cell := Vector2i(x, y)
			var ch := _char_at(cell)
			if ch == " ":
				astar.set_point_solid(cell, true)
				continue
			if ch == VOID_CHAR:
				_set_tile(pit, cell, "void_0")
				if _has_floor(cell + Vector2i.UP) and _char_at(cell + Vector2i.UP) != VOID_CHAR:
					_set_tile(pit, cell, "void_edge")
				var rail := _rail_mask(cell)
				if rail != 0:
					_set_tile(walls, cell, "rail_%d" % rail)
				astar.set_point_solid(cell, true)
				continue
			if ch == "#":
				_set_tile(walls, cell, _wall_tile(cell))
				astar.set_point_solid(cell, true)
				continue
			if WALL_DECOR.has(ch):
				_set_tile(walls, cell, _decor_tile(cell, WALL_DECOR[ch]))
				astar.set_point_solid(cell, true)
				if ch == "L":
					boss_doors.append(cell)
				continue
			var room := _room_at(cell)
			_set_tile(ground, cell, _floor_tile(room, cell))
			_add_floor_shade(cell)
			if PROPS.has(ch):
				var tile := _prop_tile(cell)
				_set_tile(props, cell, tile)
				if tile_index.has("~" + tile):
					_set_tile(shadows, cell, "~" + tile)
				astar.set_point_solid(cell, true)
			if ch in ESCALATOR_CHARS:
				astar.set_point_solid(cell, true)
			match ch:
				"@":
					player_cell = cell
				"C", "B":
					var mode: String = room.get("mode", "")
					stations[cell] = {
						"room": room.get("name", ""),
						"mode": "boss" if ch == "B" else (mode if mode != "" else "mcq"),
						"boss": ch == "B",
						"done": false,
					}
					_add_marker(cell)
					markers[cell].visible = ch != "B" # the boss marker shows once the door opens
				"n":
					astar.set_point_solid(cell, true)
					var defs: Array = npc_defs.get(room.get("name", ""), [])
					if not defs.is_empty():
						_spawn_npc(cell, defs.pop_front())
	_place_rugs()
	_build_escalators()


func _flat_layer(tile_set: TileSet) -> TileMapLayer:
	var layer := TileMapLayer.new()
	layer.tile_set = tile_set
	# small chunks, so each is lit by only a few lights
	layer.rendering_quadrant_size = 8
	add_child(layer)
	return layer


## Which sides of an opening border floor: N=1 E=2 S=4 W=8 (where the railing stands).
func _rail_mask(cell: Vector2i) -> int:
	var mask := 0
	var bits := [[Vector2i.UP, 1], [Vector2i.RIGHT, 2], [Vector2i.DOWN, 4], [Vector2i.LEFT, 8]]
	for b in bits:
		var ch := _char_at(cell + b[0])
		if ch != VOID_CHAR and ch != " " and not _is_wall_char(ch):
			mask |= b[1]
	return mask


## Rugs from the map: 9-piece pictures stretched over a rectangle of floor.
func _place_rugs() -> void:
	for rug in map.get("rugs", []):
		var r: Array = rug.rect
		var origin := level_cell(int(rug.get("level", 0)), Vector2i(int(r[0]), int(r[1])))
		var w := int(r[2])
		var h := int(r[3])
		for dy in h:
			for dx in w:
				var v := "n" if dy == 0 else ("s" if dy == h - 1 else "")
				var u := "w" if dx == 0 else ("e" if dx == w - 1 else "")
				var piece := v + u if v + u != "" else "c"
				var cell := origin + Vector2i(dx, dy)
				if _has_floor(cell) and _char_at(cell) != VOID_CHAR:
					_set_tile(decals, cell, "rug_%s_%s" % [rug.get("style", "red"), piece])


## Escalator footprints from the rows, matched with where each ride ends.
func _build_escalators() -> void:
	for def in map.get("escalators", []):
		var level := int(def.get("level", 0))
		var at: Array = def.at
		var top_left := level_cell(level, Vector2i(int(at[0]), int(at[1])))
		var ch := _char_at(top_left)
		if not ch in ESCALATOR_CHARS:
			push_warning("No escalator at %s" % [at])
			continue
		var cells: Array[Vector2i] = []
		var size := Vector2i.ZERO
		while _char_at(top_left + Vector2i(size.x, 0)) == ch:
			size.x += 1
		while _char_at(top_left + Vector2i(0, size.y)) == ch:
			size.y += 1
		for dy in size.y:
			for dx in size.x:
				cells.append(top_left + Vector2i(dx, dy))
		var up := ch == "^"
		var entry: Array[Vector2i] = []
		for dx in size.x:
			entry.append(top_left + Vector2i(dx, size.y if up else -1))
		var to: Array = def.to
		var esc := {
			"cells": cells, "up": up, "entry": entry, "size": size,
			"to_level": int(to[0]), "to": level_cell(int(to[0]), Vector2i(int(to[1]), int(to[2]))),
		}
		var sprite := Sprite2D.new()
		sprite.texture = ESCALATOR_UP if up else ESCALATOR_DOWN
		sprite.hframes = 4
		sprite.centered = false
		sprite.position = Vector2(top_left) * TILE
		sprite.offset = Vector2(0, -LIFT)
		world.add_child(sprite)
		esc["sprite"] = sprite
		for cell in cells:
			escalator_of[cell] = escalators.size()
		escalators.append(esc)


## Ride an escalator to the other floor: along the steps, fade, and arrive.
func _ride(index: int) -> void:
	var esc: Dictionary = escalators[index]
	var start := player_cell
	var dir := Vector2i.UP if esc.up else Vector2i.DOWN
	riding = true
	path.clear()
	pending_target = NO_CELL
	facing = Vector2(dir)
	player.frame = 0
	player.z_index = 1
	sfx.play("door")
	var steps: int = esc.size.y
	var tween := create_tween()
	tween.tween_property(player, "position", _cell_center(start + dir * (steps + 1)) - Vector2(0, 6 if esc.up else -6), ESCALATOR_RIDE_TIME)
	tween.parallel().tween_property(fade, "color:a", 1.0, 0.3).set_delay(ESCALATOR_RIDE_TIME - 0.3)
	await tween.finished
	player.z_index = 0
	player_cell = esc.to
	player.position = _cell_center(player_cell)
	_enter_level(esc.to_level)
	camera.reset_smoothing()
	_update_room()
	var back := create_tween()
	back.tween_property(fade, "color:a", 0.0, 0.35)
	await back.finished
	riding = false
	show_toast("%s · %s" % [levels[current_level].short, tr(levels[current_level].name)], 2.0)


## Keep the camera to one floor.
func _enter_level(level: int) -> void:
	current_level = level
	var r: Rect2i = levels[level].rect
	camera.limit_left = r.position.x * TILE
	camera.limit_right = r.end.x * TILE
	camera.limit_top = 0
	camera.limit_bottom = r.end.y * TILE


## Escalator footprint that an entry cell leads onto, walking in `dir`; -1 if none.
func _escalator_from(cell: Vector2i, dir: Vector2i) -> int:
	var index: int = escalator_of.get(cell + dir, -1)
	if index < 0:
		return -1
	var esc: Dictionary = escalators[index]
	if cell in esc.entry and dir == (Vector2i.UP if esc.up else Vector2i.DOWN):
		return index
	return -1


## Can the player get next to `target` from where they stand, riding escalators if needed?
## (The selftest uses this; walking itself only paths within a floor.)
func can_reach(target: Vector2i) -> bool:
	var seen := {player_cell: true}
	var todo: Array[Vector2i] = [player_cell]
	while not todo.is_empty():
		var cell: Vector2i = todo.pop_back()
		if _is_adjacent(cell, target) or cell == target:
			return true
		var nexts: Array[Vector2i] = []
		for d in DIRS:
			nexts.append(cell + d)
		for esc in escalators:
			if cell in esc.entry:
				nexts.append(esc.to)
		for next in nexts:
			if not seen.has(next) and _walkable(next):
				seen[next] = true
				todo.append(next)
	return false


## The map character at a cell; " " outside the map.
func _char_at(cell: Vector2i) -> String:
	if cell.y < 0 or cell.y >= rows.size() or cell.x < 0:
		return " "
	var row: String = rows[cell.y]
	return row[cell.x] if cell.x < row.length() else " "


func _is_wall_char(ch: String) -> bool:
	return ch == "#" or WALL_DECOR.has(ch)


## A cell a wall's edge shows against: floor, or outside the map.
func _is_open(cell: Vector2i) -> bool:
	return not _is_wall_char(_char_at(cell))


func _has_floor(cell: Vector2i) -> bool:
	var ch := _char_at(cell)
	return ch != " " and not _is_wall_char(ch)


## A wall with floor below shows its face; otherwise only its top. The number says
## which sides border floor or the outside, so the edges get an outline there.
func _wall_tile(cell: Vector2i) -> String:
	var n := _is_open(cell + Vector2i.UP)
	var e := _is_open(cell + Vector2i.RIGHT)
	var w := _is_open(cell + Vector2i.LEFT)
	if _has_floor(cell + Vector2i.DOWN):
		return "wall_face_%d" % (int(n) | int(e) << 1 | int(w) << 2)
	var s := _is_open(cell + Vector2i.DOWN)
	return "wall_top_%d" % (int(n) | int(e) << 1 | int(s) << 2 | int(w) << 3)


func _decor_tile(cell: Vector2i, base: String) -> String:
	var ch := _char_at(cell)
	if not _has_floor(cell + Vector2i.DOWN) and WALL_DECOR_SOUTH.has(ch):
		base = WALL_DECOR_SOUTH[ch]
	return base + _join_suffix(cell)


## _s, _l, _m or _r for a piece that joins with its neighbours; "" for one that does not.
func _join_suffix(cell: Vector2i) -> String:
	var group: String = JOIN_GROUPS.get(_char_at(cell), "")
	if group == "":
		return ""
	var left: bool = JOIN_GROUPS.get(_char_at(cell + Vector2i.LEFT), "") == group
	var right: bool = JOIN_GROUPS.get(_char_at(cell + Vector2i.RIGHT), "") == group
	if left and right:
		return "_m"
	if left:
		return "_r"
	if right:
		return "_l"
	return "_s"


## A number that looks random but is the same for a cell every time.
func _cell_hash(cell: Vector2i) -> int:
	return posmod(cell.x * 73856093 ^ cell.y * 19349663, 1000003)


func _prop_tile(cell: Vector2i, base := "") -> String:
	var ch := _char_at(cell)
	if base == "":
		base = PROPS[ch]
	if ch == "k" and posmod(cell.x + cell.y, 2) == 1:
		base = "desk_b"
	if ch == "p" and _cell_hash(cell) % 2 == 1:
		base = "plant_b"
	if ch == "A" and posmod(cell.x, 3) == 1:
		base = "labbench_b"
	if ch == "Q" and posmod(cell.x, 2) == 1:
		base = "galley_b"
	var name := base + _join_suffix(cell)
	if ch == "S":
		name += "_%d" % posmod(cell.x * 2 + cell.y, 3)
	return name


func _floor_tile(room: Dictionary, cell: Vector2i) -> String:
	if room.is_empty() or _char_at(cell) == DOOR_CHAR:
		return "floor_door_0"
	return "floor_%s_%d" % [room.floor, _cell_hash(cell) % floor_variants]


func _casts_shade(cell: Vector2i) -> bool:
	var ch := _char_at(cell)
	return _is_wall_char(ch) or ch == VOID_CHAR


## Shadow a wall casts on the floor below it and beside it.
func _add_floor_shade(cell: Vector2i) -> void:
	var mask := int(_casts_shade(cell + Vector2i.UP)) \
		| int(_casts_shade(cell + Vector2i.LEFT)) << 1 \
		| int(_casts_shade(cell + Vector2i.RIGHT)) << 2
	if mask != 0:
		_set_tile(shade, cell, "shade_%d" % mask)


func _room_at(cell: Vector2i) -> Dictionary:
	var index: int = room_of.get(cell, -1)
	return rooms[index] if index >= 0 else {}


func _themed(tile_name: String) -> String:
	if theme == "":
		return tile_name
	var shadow := tile_name.begins_with("~")
	var key := ("~" if shadow else "") + theme + "/" + tile_name.trim_prefix("~")
	return key if tile_index.has(key) else tile_name


func _set_tile(layer: TileMapLayer, cell: Vector2i, tile_name: String) -> void:
	tile_name = _themed(tile_name)
	if not tile_index.has(tile_name):
		push_warning("Missing tile: " + tile_name)
		return
	var entry: Array = tile_index[tile_name]
	layer.set_cell(cell, entry[0], entry[1])


func _walkable(cell: Vector2i) -> bool:
	return astar.region.has_point(cell) and not astar.is_point_solid(cell)


func _cell_center(cell: Vector2i) -> Vector2:
	return Vector2(cell) * TILE + Vector2(TILE, TILE) / 2.0


func _spawn_npc(cell: Vector2i, def: Dictionary) -> void:
	var sprite := Sprite2D.new()
	sprite.texture = NPC_TEXTURE
	sprite.hframes = maxi(NPC_TEXTURE.get_width() / TILE, 1)
	sprite.frame = int(def.get("sprite", 0)) % sprite.hframes
	sprite.position = _cell_center(cell)
	world.add_child(sprite)
	var bob := create_tween().set_loops()
	bob.tween_property(sprite, "offset:y", -1.0, 0.6).set_delay(randf() * 0.6)
	bob.tween_property(sprite, "offset:y", 0.0, 0.6)
	var line: String = str(def.get("line_id", def.get("line", ""))) if I18n.is_indonesian() else str(def.get("line", ""))
	npcs[cell] = {"name": str(def.get("name", "")), "line": line}


## Bouncing "!" over a computer that still needs doing.
func _add_marker(cell: Vector2i) -> void:
	var marker := Label.new()
	marker.text = "!"
	marker.z_index = 3
	marker.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
	marker.custom_minimum_size = Vector2(24, 24)
	marker.add_theme_font_size_override("font_size", 20)
	marker.add_theme_color_override("font_color", COLOR_GOLD)
	marker.add_theme_color_override("font_outline_color", Color("#2a1a20"))
	marker.add_theme_constant_override("outline_size", 6)
	var base := _cell_center(cell) + Vector2(-12, -54)
	marker.position = base
	add_child(marker)
	var bob := create_tween().set_loops()
	bob.tween_property(marker, "position:y", base.y - 3, 0.4)
	bob.tween_property(marker, "position:y", base.y, 0.4)
	markers[cell] = marker


# ---------------------------------------------------------------- player

func _spawn_player() -> void:
	player = Sprite2D.new()
	player.texture = PLAYER_TEXTURE
	player.hframes = 3
	player.position = _cell_center(player_cell)
	world.add_child(player)
	camera = Camera2D.new()
	camera.position_smoothing_enabled = true
	camera.position_smoothing_speed = 8.0
	player.add_child(camera)
	camera.make_current()
	_enter_level(level_of(player_cell))


## Player position in tiles (cell + 0.5 at the centre of a cell), for the radar.
func player_tile() -> Vector2:
	return player.position / TILE


func _process(_delta: float) -> void:
	if radar:
		radar.refresh()
	var frame := int(Time.get_ticks_msec() / 110.0) % 4
	for esc in escalators:
		esc.sprite.frame = frame
	if not started or moving or riding or window.visible or end_layer or map_layer.visible:
		return
	var dir := _input_dir()
	if dir != Vector2i.ZERO:
		# keyboard takes over from a click path
		path.clear()
		pending_target = NO_CELL
		facing = Vector2(dir)
		var next := player_cell + dir
		var esc := _escalator_from(player_cell, dir)
		if esc >= 0:
			_ride(esc)
		elif _walkable(next) and not crowd.has_walker(next):
			_step_to(next)
		elif dir.x != 0:
			player.flip_h = dir.x < 0
		return
	if not path.is_empty():
		if crowd.has_walker(path[0]):
			# someone is in the way: wait for them, give up after a while
			path_blocked += _delta
			if path_blocked > 2.0:
				path.clear()
				pending_target = NO_CELL
				path_blocked = 0.0
			return
		path_blocked = 0.0
		_step_to(path.pop_front())
		return
	if pending_target != NO_CELL:
		var target := pending_target
		pending_target = NO_CELL
		if _is_adjacent(player_cell, target):
			_interact(target)


func _input_dir() -> Vector2i:
	if Input.is_action_pressed("ui_left") or Input.is_physical_key_pressed(KEY_A):
		return Vector2i.LEFT
	if Input.is_action_pressed("ui_right") or Input.is_physical_key_pressed(KEY_D):
		return Vector2i.RIGHT
	if Input.is_action_pressed("ui_up") or Input.is_physical_key_pressed(KEY_W):
		return Vector2i.UP
	if Input.is_action_pressed("ui_down") or Input.is_physical_key_pressed(KEY_S):
		return Vector2i.DOWN
	return Vector2i.ZERO


func _step_to(cell: Vector2i) -> void:
	var dir := cell - player_cell
	facing = Vector2(dir)
	if dir.x != 0:
		player.flip_h = dir.x < 0
	player_cell = cell
	moving = true
	step_count += 1
	sfx.step()
	player.frame = 1 + step_count % 2
	var tween := create_tween()
	tween.tween_property(player, "position", _cell_center(cell), STEP_TIME)
	tween.finished.connect(_on_step_done)


func _on_step_done() -> void:
	moving = false
	if path.is_empty() and _input_dir() == Vector2i.ZERO:
		player.frame = 0
	_update_room()


func _update_room() -> void:
	var room := _room_at(player_cell)
	if room.is_empty() or room.name == current_room:
		return
	current_room = room.name
	room_label.text = "%s · %s" % [levels[room.level].short, tr(current_room)] if levels.size() > 1 else tr(current_room)


func _unhandled_input(event: InputEvent) -> void:
	if event is InputEventKey and event.pressed and not event.echo:
		if event.physical_keycode in [KEY_M, KEY_TAB]:
			if map_layer.visible or (started and not window.visible and not end_layer):
				_toggle_map()
				get_viewport().set_input_as_handled()
				return
		if event.physical_keycode == KEY_ESCAPE and map_layer.visible:
			_toggle_map()
			get_viewport().set_input_as_handled()
			return
	if not started or riding or window.visible or end_layer or map_layer.visible:
		return
	if event is InputEventKey and event.pressed and not event.echo:
		if event.physical_keycode in [KEY_E, KEY_SPACE, KEY_ENTER]:
			var target := _adjacent_interactable(player_cell)
			if target != NO_CELL:
				_interact(target)
	elif event is InputEventMouseButton and event.pressed and event.button_index == MOUSE_BUTTON_LEFT:
		# taps arrive here too (Godot turns touches into mouse clicks by default)
		_on_click(get_global_mouse_position())


## The on-screen "Use" button: like pressing E.
func _on_use_pressed() -> void:
	if not started or riding or moving or window.visible or end_layer or map_layer.visible:
		return
	var target := _adjacent_interactable(player_cell)
	if target != NO_CELL:
		_interact(target)


func _is_interactable(cell: Vector2i) -> bool:
	return stations.has(cell) or npcs.has(cell) or escalator_of.has(cell) or crowd.has_walker(cell)


## Click or tap: walk to a floor cell, or walk next to a computer or person and use it.
func _on_click(world_pos: Vector2) -> void:
	var cell := ground.local_to_map(ground.to_local(world_pos))
	if not astar.region.has_point(cell):
		return
	if escalator_of.has(cell):
		_walk_to_escalator(escalator_of[cell])
		return
	if _is_interactable(cell):
		if _is_adjacent(player_cell, cell):
			_interact(cell)
			return
		var best: Array[Vector2i] = []
		for d in DIRS:
			var next: Vector2i = cell + d
			if not _walkable(next):
				continue
			var route := astar.get_id_path(player_cell, next)
			if not route.is_empty() and (best.is_empty() or route.size() < best.size()):
				best = route
		if best.is_empty():
			return
		best.remove_at(0)
		path = best
		pending_target = cell
	elif _walkable(cell):
		var route := astar.get_id_path(player_cell, cell)
		if route.is_empty():
			return
		route.remove_at(0)
		path = route
		pending_target = NO_CELL


## Walk to the boarding end of an escalator, then ride it.
func _walk_to_escalator(index: int) -> void:
	var esc: Dictionary = escalators[index]
	var dir := Vector2i.UP if esc.up else Vector2i.DOWN
	if player_cell in esc.entry:
		_ride(index)
		return
	var best: Array[Vector2i] = []
	for cell in esc.entry:
		if not _walkable(cell):
			continue
		var route := astar.get_id_path(player_cell, cell)
		if not route.is_empty() and (best.is_empty() or route.size() < best.size()):
			best = route
	if best.is_empty():
		return
	best.remove_at(0)
	path = best
	pending_target = best[-1] + dir if not best.is_empty() else player_cell + dir


func _is_adjacent(a: Vector2i, b: Vector2i) -> bool:
	return absi(a.x - b.x) + absi(a.y - b.y) == 1


func _adjacent_interactable(cell: Vector2i) -> Vector2i:
	for d in DIRS:
		if _is_interactable(cell + d):
			return cell + d
	return NO_CELL


func _interact(cell: Vector2i) -> void:
	if crowd.has_walker(cell):
		var said: Dictionary = crowd.talk(cell)
		show_toast("%s: %s" % [said.name, said.line], 4.5)
	elif escalator_of.has(cell):
		var index: int = escalator_of[cell]
		var esc: Dictionary = escalators[index]
		if player_cell in esc.entry:
			_ride(index)
		else:
			_walk_to_escalator(index)
	elif stations.has(cell):
		_open_station(cell)
	elif npcs.has(cell):
		var npc: Dictionary = npcs[cell]
		show_toast("%s: %s" % [tr(npc.name), npc.line], 6.0)


# ---------------------------------------------------------------- stations

func _open_station(cell: Vector2i) -> void:
	var station: Dictionary = stations[cell]
	active_station = cell
	# a mode the pack cannot fill is swapped for another, and questions already
	# asked at other computers come last
	var picked := PackBuilder.pick(pack, station.mode, used_items, modes_played)
	var mode: String = picked[0]
	var data: Dictionary = picked[1]
	for key in data.get("keys", []):
		used_items[key] = true
	if not mode in modes_played:
		modes_played.append(mode)
	var title := "%s  -  %s" % [tr(station.room), MODE_NAMES[mode]]
	if station.boss:
		title = "BOSS  -  %s" % pack.get("deck", tr("Final exam"))
	active_mode = mode
	window.open(title, mode, data)


func _on_station_finished(correct: int, total: int) -> void:
	var station: Dictionary = stations[active_station]
	if station.boss and not window.last_won:
		# the boss is still standing: no pass yet. The terminal stays open for a
		# rematch, which asks what has not come up yet first.
		show_toast(tr("The boss wins this time. Review the slides, then try again."), 5.0)
		return
	if not station.done:
		station.done = true
		total_correct += correct
		total_questions += total
		var missed := []
		for miss in window.last_misses.slice(0, 40):
			missed.append({"text": str(miss.get("text", "")).left(300), "slide": int(miss.get("slide", 0))})
		station_results.append({"room": station.room, "mode": active_mode, "correct": correct, "total": total, "missed": missed})
		markers[active_station].visible = false
		if not station.boss:
			_set_tile(props, active_station, _prop_tile(active_station, "pc_done"))
			fx.station_done(active_station)
			_save_progress()
			var left := computers_left()
			if left == 0:
				_open_boss_door()
			else:
				show_toast(tr("1 computer left. Your radar shows where.") if left == 1
					else tr("%d computers left. Your radar shows where.") % left, 3.5)
	_update_progress()
	if station.boss:
		_show_end_screen()


## Send the game so far to the website after each computer, so a closed tab or a
## phone that went to sleep carries on from here (api/plays/TOKEN/progress).
func _save_progress() -> void:
	if play_token == "":
		return
	var done := []
	for cell in stations:
		if stations[cell].done and not stations[cell].boss:
			done.append("%d,%d" % [cell.x, cell.y])
	_post_json("%s/api/plays/%s/progress" % [api_url, play_token.uri_encode()], {
		"done": done,
		"results": station_results,
		"used": used_items.keys(),
		"modes": modes_played,
		"cell": [player_cell.x, player_cell.y],
	})


## Put back a saved game: cleared computers, their results, the questions already
## asked and where the player stood.
func _restore_progress(saved: Dictionary) -> void:
	for key in saved.get("done", []):
		var xy := str(key).split(",")
		var cell := Vector2i(int(xy[0]), int(xy[1])) if xy.size() == 2 else NO_CELL
		if not stations.has(cell) or stations[cell].boss:
			continue
		stations[cell].done = true
		markers[cell].visible = false
		_set_tile(props, cell, _prop_tile(cell, "pc_done"))
		fx.station_done(cell)
	for row in saved.get("results", []):
		if not row is Dictionary:
			continue
		var clean: Dictionary = row.duplicate(true)
		clean.correct = int(row.get("correct", 0))
		clean.total = int(row.get("total", 0))
		for miss in clean.get("missed", []):
			miss.slide = int(miss.get("slide", 0))
		station_results.append(clean)
		total_correct += clean.correct
		total_questions += clean.total
	for key in saved.get("used", []):
		used_items[str(key)] = true
	for mode in saved.get("modes", []):
		if not mode in modes_played:
			modes_played.append(str(mode))
	var spot: Array = saved.get("cell", [])
	if spot.size() == 2:
		var cell := Vector2i(int(spot[0]), int(spot[1]))
		if _walkable(cell):
			player_cell = cell
			player.position = _cell_center(cell)
			_enter_level(level_of(cell))
			camera.reset_smoothing()
			_update_room()
	_update_progress()
	if computers_left() == 0:
		_open_boss_door()
	else:
		show_toast(tr("Welcome back! %d computers left. Your radar shows where.") % computers_left(), 4.5)


## The player left a computer before finishing: it stays to do.
func _on_station_closed() -> void:
	show_toast(tr("Come back to this computer when you are ready."), 3.0)


## Name of the room the boss waits in ("Exam Hall", "Reactor Core").
func _boss_room() -> String:
	for cell in stations:
		if stations[cell].boss:
			return str(stations[cell].room)
	return "Exam Hall"


func computers_left() -> int:
	var left := 0
	for cell in stations:
		if not stations[cell].boss and not stations[cell].done:
			left += 1
	return left


func _computers_total() -> int:
	return stations.keys().filter(func(c): return not stations[c].boss).size()


func _open_boss_door() -> void:
	boss_open = true
	for cell in boss_doors:
		_set_tile(walls, cell, "boss_door_open" + _join_suffix(cell))
		astar.set_point_solid(cell, false)
		minimap_image.set_pixelv(cell + Vector2i(MINIMAP_PAD, MINIMAP_PAD), MINIMAP_DOOR)
	minimap_texture.update(minimap_image)
	for cell in stations:
		if stations[cell].boss:
			markers[cell].visible = true
	fx.boss_door_opened()
	sfx.play("door")
	show_toast(tr("All computers done! The %s is open. Go beat the boss.") % tr(_boss_room()), 5.0)


## Dots for the radar and the map: computers to do, done, and the boss.
func blips() -> Array:
	var list := []
	for cell in stations:
		var station: Dictionary = stations[cell]
		var color := BLIP_DONE if station.done else BLIP_TODO
		if station.boss:
			color = BLIP_DONE if station.done else (BLIP_BOSS if boss_open else BLIP_LOCKED)
		list.append({"tile": Vector2(cell) + Vector2(0.5, 0.5), "color": color, "big": not station.done,
			"level": level_of(cell), "todo": not station.done and (not station.boss or boss_open)})
	return list


# ---------------------------------------------------------------- minimap

func _build_minimap() -> void:
	var size := grid_size + Vector2i(MINIMAP_PAD, MINIMAP_PAD) * 2
	minimap_image = Image.create(size.x, size.y, false, Image.FORMAT_RGBA8)
	minimap_image.fill(Radar.BACKGROUND)
	for y in grid_size.y:
		for x in grid_size.x:
			var cell := Vector2i(x, y)
			minimap_image.set_pixelv(cell + Vector2i(MINIMAP_PAD, MINIMAP_PAD), _minimap_color(cell))
	minimap_texture = ImageTexture.create_from_image(minimap_image)


func _minimap_color(cell: Vector2i) -> Color:
	var ch := _char_at(cell)
	if ch == " ":
		return Radar.BACKGROUND
	if ch == "L":
		return BLIP_BOSS.darkened(0.3)
	if ch == VOID_CHAR:
		return MINIMAP_VOID
	if ch in ESCALATOR_CHARS:
		return MINIMAP_ESCALATOR
	if _is_wall_char(ch):
		return MINIMAP_WALL
	var room := _room_at(cell)
	var color: Color = FLOOR_COLORS.get(room.get("floor", ""), MINIMAP_DOOR)
	if ch == DOOR_CHAR:
		color = MINIMAP_DOOR
	if PROPS.has(ch) or ch == "n":
		color = color.darkened(0.22)
	return color


func _toggle_map() -> void:
	map_layer.visible = not map_layer.visible
	if map_layer.visible:
		path.clear()
		pending_target = NO_CELL
		map_view.open()


# ---------------------------------------------------------------- HUD and screens

func _build_hud() -> void:
	hud = CanvasLayer.new()
	hud.layer = 5
	add_child(hud)

	room_label = _hud_label(14)
	room_label.position = Vector2(10, 6)
	hud.add_child(room_label)
	progress_label = _hud_label(11)
	progress_label.position = Vector2(10, 25)
	progress_label.add_theme_color_override("font_color", COLOR_GOLD)
	hud.add_child(progress_label)

	var hint := _hud_label(10)
	hint.text = "WASD / click: move    E: use or talk    M: map"
	hint.horizontal_alignment = HORIZONTAL_ALIGNMENT_RIGHT
	hint.anchor_left = 1.0
	hint.anchor_right = 1.0
	hint.anchor_top = 1.0
	hint.anchor_bottom = 1.0
	hint.offset_left = -330
	hint.offset_right = -10
	hint.offset_top = -20
	hint.offset_bottom = -4
	# on a touch screen the keys mean nothing; the website page explains tapping
	hint.visible = not touch
	hud.add_child(hint)

	radar = Radar.new()
	radar.main = self
	radar.anchor_top = 1.0
	radar.anchor_bottom = 1.0
	radar.offset_left = 10
	radar.offset_right = 106
	radar.offset_top = -120
	radar.offset_bottom = -24
	hud.add_child(radar)

	var map_button := Button.new()
	map_button.text = "Map (M)"
	map_button.add_theme_font_size_override("font_size", 10)
	map_button.anchor_top = 1.0
	map_button.anchor_bottom = 1.0
	map_button.offset_left = 30
	map_button.offset_right = 86
	map_button.offset_top = -142
	map_button.offset_bottom = -124
	map_button.focus_mode = Control.FOCUS_NONE
	map_button.pressed.connect(func():
		if started and not window.visible and not end_layer:
			_toggle_map())
	hud.add_child(map_button)

	# music on/off, top right; remembered between games
	var music_button := Button.new()
	music_button.toggle_mode = true
	music_button.button_pressed = sfx.music_on
	music_button.text = "Music"
	music_button.add_theme_font_size_override("font_size", 10)
	music_button.focus_mode = Control.FOCUS_NONE
	music_button.anchor_left = 1.0
	music_button.anchor_right = 1.0
	music_button.offset_left = -70
	music_button.offset_right = -10
	music_button.offset_top = 8
	music_button.offset_bottom = 26
	music_button.modulate = Color.WHITE if sfx.music_on else Color(1, 1, 1, 0.5)
	music_button.toggled.connect(func(on: bool):
		sfx.set_music(on)
		music_button.modulate = Color.WHITE if on else Color(1, 1, 1, 0.5))
	hud.add_child(music_button)

	# on phones and tablets: a big button to use a computer or talk (E on a keyboard)
	if touch:
		# fingers need bigger targets than a mouse
		map_button.text = "Map"
		map_button.add_theme_font_size_override("font_size", 13)
		map_button.offset_left = 24
		map_button.offset_right = 96
		map_button.offset_top -= 12
		music_button.add_theme_font_size_override("font_size", 13)
		music_button.offset_left = -86
		music_button.offset_bottom = 36
		var use_button := Button.new()
		use_button.text = "Use"
		use_button.add_theme_font_size_override("font_size", 14)
		use_button.focus_mode = Control.FOCUS_NONE
		use_button.anchor_left = 1.0
		use_button.anchor_right = 1.0
		use_button.anchor_top = 1.0
		use_button.anchor_bottom = 1.0
		use_button.offset_left = -84
		use_button.offset_right = -14
		use_button.offset_top = -96
		use_button.offset_bottom = -30
		var round_style := StyleBoxFlat.new()
		round_style.bg_color = Color("#e3a21a", 0.9)
		round_style.border_color = Color("#5a3622")
		round_style.set_border_width_all(2)
		round_style.set_corner_radius_all(40)
		use_button.add_theme_stylebox_override("normal", round_style)
		use_button.add_theme_stylebox_override("hover", round_style)
		use_button.add_theme_stylebox_override("pressed", round_style)
		use_button.add_theme_color_override("font_color", Color("#3a2820"))
		use_button.pressed.connect(_on_use_pressed)
		hud.add_child(use_button)

	toast = _hud_label(12)
	toast.autowrap_mode = TextServer.AUTOWRAP_WORD_SMART
	toast.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
	var style := StyleBoxFlat.new()
	style.bg_color = Color("#3a2820", 0.93)
	style.border_color = Color("#d9a866")
	style.set_border_width_all(2)
	style.set_corner_radius_all(3)
	style.set_content_margin_all(8)
	style.shadow_color = Color(0, 0, 0, 0.35)
	style.shadow_size = 3
	toast.add_theme_stylebox_override("normal", style)
	toast.anchor_left = 0.5
	toast.anchor_right = 0.5
	toast.offset_left = -200
	toast.offset_right = 200
	toast.offset_top = 44
	toast.modulate.a = 0.0
	hud.add_child(toast)

	var fade_layer := CanvasLayer.new()
	fade_layer.layer = 9
	add_child(fade_layer)
	fade = ColorRect.new()
	fade.color = Color(0.05, 0.05, 0.07, 0.0)
	fade.mouse_filter = Control.MOUSE_FILTER_IGNORE
	fade.set_anchors_preset(Control.PRESET_FULL_RECT)
	fade_layer.add_child(fade)

	map_layer = CanvasLayer.new()
	map_layer.layer = 15
	map_layer.visible = false
	add_child(map_layer)
	map_view = MapView.new()
	map_view.main = self
	map_layer.add_child(map_view)


func _hud_label(size: int) -> Label:
	var label := Label.new()
	label.add_theme_font_size_override("font_size", size)
	label.add_theme_color_override("font_outline_color", Color.BLACK)
	label.add_theme_constant_override("outline_size", 4)
	return label


func show_toast(text: String, seconds := 3.0) -> void:
	if toast_tween:
		toast_tween.kill()
	toast.text = text
	toast_tween = create_tween()
	toast_tween.tween_property(toast, "modulate:a", 1.0, 0.15)
	toast_tween.tween_interval(seconds)
	toast_tween.tween_property(toast, "modulate:a", 0.0, 0.4)


func _update_progress() -> void:
	var left := computers_left()
	if stations.values().any(func(s): return s.boss and s.done):
		progress_label.text = "Exam passed!"
	elif left == 0:
		progress_label.text = tr("%s open: beat the boss!") % tr(_boss_room())
	else:
		progress_label.text = tr("Computers %d / %d") % [_computers_total() - left, _computers_total()]


## Full-screen overlay with a centred column; returns [layer, column].
func _overlay(layer_index: int) -> Array:
	var layer := CanvasLayer.new()
	layer.layer = layer_index
	add_child(layer)
	var bg := ColorRect.new()
	bg.color = Color(BACKGROUND, 0.94)
	bg.set_anchors_preset(Control.PRESET_FULL_RECT)
	layer.add_child(bg)
	var center := CenterContainer.new()
	center.set_anchors_preset(Control.PRESET_FULL_RECT)
	layer.add_child(center)
	var column := VBoxContainer.new()
	column.custom_minimum_size.x = 440
	column.add_theme_constant_override("separation", 10)
	center.add_child(column)
	return [layer, column]


func _screen_label(text: String, size: int, color: Color) -> Label:
	var label := _hud_label(size)
	label.text = text
	label.add_theme_color_override("font_color", color)
	label.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
	label.autowrap_mode = TextServer.AUTOWRAP_WORD_SMART
	return label


func _build_title_screen() -> void:
	var parts := _overlay(20)
	title_layer = parts[0]
	var column: VBoxContainer = parts[1]
	column.add_child(_screen_label("SlideQuest", 40, COLOR_ACCENT))
	column.add_child(_screen_label(
		tr("Find the %d computers in the %s (your radar shows them). Clear them all and the %s opens for the boss.")
		% [_computers_total(), tr(str(map.get("name", "building"))), tr(_boss_room())], 12, COLOR_DIM))
	var deck_label := _screen_label(tr("Slides: %s") % sample_pack.get("deck", ""), 13, Color.WHITE)
	column.add_child(deck_label)
	var server_label := _screen_label("", 11, COLOR_DIM)
	column.add_child(server_label)

	var start := Button.new()
	start.text = "Start"
	start.custom_minimum_size = Vector2(160, 34)
	start.size_flags_horizontal = Control.SIZE_SHRINK_CENTER
	start.pressed.connect(_start_game)
	column.add_child(start)
	if play_token == "":
		server_label.text = "Playing the sample slides. Upload your own on the SlideQuest website."
		start.grab_focus.call_deferred()
		_tell_page("slidequest:ready")
		return
	start.disabled = true
	server_label.text = "Loading your slides..."
	_load_play_pack(deck_label, server_label, start)


## Load the deck of the game started on the website.
func _load_play_pack(deck_label: Label, server_label: Label, start: Button) -> void:
	var url := "%s/api/plays/%s" % [api_url, play_token.uri_encode()]
	var reply := await _request(url, HTTPClient.METHOD_GET)
	if reply.code == 0 or reply.code >= 500:
		# a dropped connection or a busy server: one more try before giving up
		reply = await _request(url, HTTPClient.METHOD_GET)
	if not is_instance_valid(start):
		return
	var data = reply.data if reply.code == 200 else null
	if data is Dictionary and not data.get("items", []).is_empty():
		pack = data
		deck_label.text = tr("Slides: %s") % pack.get("deck", "")
		var greeting := "Practice: only the questions from the slides you missed. Good luck, %s!" if data.get("practice", false) \
			else "Good luck, %s! Your result goes to your history."
		server_label.text = tr(greeting) % data.get("player", "")
		if data.get("progress") is Dictionary and not (data.progress.get("done", []) as Array).is_empty():
			saved_progress = data.progress
			server_label.text = tr("Welcome back, %s! %d of %d computers are done already.") \
				% [data.get("player", ""), (saved_progress.done as Array).size(), _computers_total()]
			start.text = "Continue"
	elif reply.code == 410:
		play_token = ""
		server_label.text = "This game is already finished or too old, so the sample slides are used. Start a new game from the deck."
	else:
		play_token = ""
		server_label.text = "This game could not be loaded (it may be finished already), so the sample slides are used."
	start.disabled = false
	start.grab_focus()
	_tell_page("slidequest:ready")


## A message to the website page around the game (resources/views/plays/show.blade.php).
func _tell_page(type: String) -> void:
	if OS.has_feature("web"):
		JavaScriptBridge.eval("window.parent.postMessage({type: %s}, window.location.origin)" % JSON.stringify(type), true)


func _start_game() -> void:
	if title_layer:
		title_layer.queue_free()
		title_layer = null
	started = true
	sfx.play_music("lab" if theme == "lab" else "campus")
	if not saved_progress.is_empty():
		_restore_progress(saved_progress)
		return
	show_toast(tr("Today's slides: %s. Talk to the people here, or follow the yellow dots on your radar.") % pack.get("deck", ""), 5.0)


## GET a URL and parse the JSON body; null on any failure (server off, timeout, bad JSON).
func _get_json(url: String) -> Variant:
	return await _request_json(url, HTTPClient.METHOD_GET)


## POST a JSON body; the parsed reply, or null on any failure.
func _post_json(url: String, body: Dictionary) -> Variant:
	return await _request_json(url, HTTPClient.METHOD_POST, JSON.stringify(body))


func _request_json(url: String, method: HTTPClient.Method, body := "") -> Variant:
	var reply := await _request(url, method, body)
	return reply.data if reply.code == 200 else null


## {"code": HTTP status, or 0 when there was no answer at all; "data": parsed JSON or null}.
func _request(url: String, method: HTTPClient.Method, body := "") -> Dictionary:
	var http := HTTPRequest.new()
	http.timeout = HTTP_TIMEOUT
	add_child(http)
	var headers := PackedStringArray(["Accept: application/json", "Content-Type: application/json"])
	if http.request(url, headers, method, body) != OK:
		http.queue_free()
		return {"code": 0, "data": null}
	var response: Array = await http.request_completed
	http.queue_free()
	if response[0] != HTTPRequest.RESULT_SUCCESS:
		return {"code": 0, "data": null}
	return {"code": int(response[1]), "data": JSON.parse_string((response[3] as PackedByteArray).get_string_from_utf8())}


func _load_api_url() -> String:
	if OS.has_feature("web"):
		return str(JavaScriptBridge.eval("window.location.origin", true))
	for arg in OS.get_cmdline_user_args():
		if arg.begins_with("--api="):
			return arg.trim_prefix("--api=").trim_suffix("/")
	if FileAccess.file_exists(CONFIG_PATH):
		var config = JSON.parse_string(FileAccess.get_file_as_string(CONFIG_PATH))
		if config is Dictionary and str(config.get("api_url", "")) != "":
			return str(config.api_url).trim_suffix("/")
	return DEFAULT_API_URL


## A setting from the page address (`?name=value`, in the browser) or the command
## line (`-- --name=value`, on desktop); `fallback` when neither has it.
func _url_or_arg(name: String, fallback := "") -> String:
	var value := ""
	if OS.has_feature("web"):
		var found = JavaScriptBridge.eval("new URLSearchParams(window.location.search).get('%s') || ''" % name, true)
		value = str(found) if found != null else ""
	for arg in OS.get_cmdline_user_args():
		if arg.begins_with("--%s=" % name):
			value = arg.trim_prefix("--%s=" % name)
	return value if value != "" else fallback


## Which map to play: from the page address or the command line, if that map exists.
func _load_map_id() -> String:
	var id := ""
	if OS.has_feature("web"):
		var value = JavaScriptBridge.eval("new URLSearchParams(window.location.search).get('map') || ''", true)
		id = str(value) if value != null else ""
	for arg in OS.get_cmdline_user_args():
		if arg.begins_with("--map="):
			id = arg.trim_prefix("--map=")
	if id == "" or not id.is_valid_filename() or not FileAccess.file_exists(MAPS_DIR + id + ".json"):
		return DEFAULT_MAP
	return id


func _load_play_token() -> String:
	if OS.has_feature("web"):
		var token = JavaScriptBridge.eval("new URLSearchParams(window.location.search).get('play') || ''", true)
		return str(token) if token != null else ""
	for arg in OS.get_cmdline_user_args():
		if arg.begins_with("--play="):
			return arg.trim_prefix("--play=")
	return ""


## Send the result to the website, which puts the deck in the player's history.
func _report_result(status_label: Label, button: Button) -> void:
	_save_failed = false
	var response := await _request("%s/api/plays/%s/finish" % [api_url, play_token.uri_encode()], HTTPClient.METHOD_POST, JSON.stringify({
		"correct": total_correct,
		"total": total_questions,
		"results": station_results,
	}))
	if not is_instance_valid(status_label):
		return
	var reply = response.data
	if response.code == 200 and reply is Dictionary and reply.has("history_url"):
		history_url = str(reply.history_url)
		status_label.text = "Saved to your history."
		button.text = "See my result"
		button.disabled = false
		if OS.has_feature("web"):
			# tell the website page around the game (resources/views/plays/show.blade.php)
			JavaScriptBridge.eval("window.parent.postMessage({type: 'slidequest:finished', history_url: %s}, window.location.origin)"
				% JSON.stringify(history_url), true)
	elif response.code == 409:
		# an earlier try reached the website after all
		status_label.text = "This result is already in your history."
		button.text = "Play again"
		button.disabled = false
		play_token = ""
	elif response.code == 0 or response.code >= 500:
		# no answer, or the server had a problem: keep the result and let the player try again
		status_label.text = "Could not save the result to the website. Check the connection."
		button.text = "Try again"
		button.disabled = false
		_save_failed = true
	else:
		# the website refused it (too old, finished too fast): trying again won't help
		status_label.text = "The website did not accept this result."
		button.text = "Play again"
		button.disabled = false
		play_token = ""


func _show_end_screen() -> void:
	var parts := _overlay(20)
	end_layer = parts[0]
	var column: VBoxContainer = parts[1]
	column.add_child(_screen_label("Exam passed!", 32, COLOR_ACCENT))
	var stars := HBoxContainer.new()
	stars.alignment = BoxContainer.ALIGNMENT_CENTER
	var earned := PackBuilder.stars_for(total_correct, total_questions)
	for i in 3:
		var star := TextureRect.new()
		star.texture = STAR if i < earned else STAR_EMPTY
		star.custom_minimum_size = Vector2(36, 36)
		star.expand_mode = TextureRect.EXPAND_IGNORE_SIZE
		star.stretch_mode = TextureRect.STRETCH_KEEP_ASPECT_CENTERED
		stars.add_child(star)
	column.add_child(stars)
	column.add_child(_screen_label(tr("%d of %d right across the whole building") % [total_correct, total_questions], 15, Color.WHITE))
	column.add_child(_screen_label(str(pack.get("deck", "")), 12, COLOR_DIM))
	var save_label := _screen_label("", 11, COLOR_DIM)
	column.add_child(save_label)
	var again := Button.new()
	again.text = "Play again"
	again.custom_minimum_size = Vector2(160, 34)
	again.size_flags_horizontal = Control.SIZE_SHRINK_CENTER
	again.pressed.connect(func():
		if _save_failed:
			save_label.text = "Saving your result..."
			again.disabled = true
			_report_result(save_label, again)
		elif history_url != "" and OS.has_feature("web"):
			JavaScriptBridge.eval("window.top.location.href = %s" % JSON.stringify(history_url), true)
		elif history_url != "":
			OS.shell_open(history_url)
		else:
			get_tree().reload_current_scene())
	column.add_child(again)
	if play_token != "":
		save_label.text = "Saving your result..."
		again.disabled = true
		_report_result(save_label, again)
	again.grab_focus.call_deferred()
	sfx.play("win")


# ---------------------------------------------------------------- dev helper

## Screenshot helper. Run with `-- --shot=<file.png>` plus any of:
##   --shot-title           stay on the title screen
##   --shot-cell=X,Y[,L]    move the player to that cell (of floor L, 0 = ground) first
##   --shot-mode=<mode>     open the first computer with that mode (term_match, order_up, sort, mcq, boss)
##   --shot-result          play Term Match with one mistake and show its result screen
##   --shot-ride            ride the first escalator up
##   --shot-clean           no HUD or messages (for preview pictures)
##   --shot-map             open the full map
##   --shot-toast           show the receptionist's line
##   --shot-end             the end screen
func _maybe_capture() -> void:
	var args := OS.get_cmdline_user_args()
	var out := ""
	var mode := ""
	for arg in args:
		if arg.begins_with("--shot="):
			out = arg.trim_prefix("--shot=")
		elif arg.begins_with("--shot-mode="):
			mode = arg.trim_prefix("--shot-mode=")
		elif arg.begins_with("--shot-cell="):
			# X,Y on the ground floor, or X,Y,LEVEL (0 = ground floor)
			var xy := arg.trim_prefix("--shot-cell=").split(",")
			var level := int(xy[2]) if xy.size() > 2 else 0
			player_cell = level_cell(level, Vector2i(int(xy[0]), int(xy[1])))
			player.position = _cell_center(player_cell)
			_enter_level(level)
			camera.reset_smoothing()
			_update_room()
	if out == "":
		return
	if not "--shot-title" in args:
		_start_game()
	await get_tree().create_timer(0.8).timeout
	if "--shot-clean" in args:
		hud.visible = false
		if toast_tween:
			toast_tween.kill()
		toast.modulate.a = 0.0
		await get_tree().create_timer(0.1).timeout
	if mode != "":
		for cell in stations:
			if stations[cell].mode == mode:
				_open_station(cell)
				break
		await get_tree().create_timer(1.2).timeout
	if "--shot-result" in args:
		for cell in stations:
			if stations[cell].mode == "term_match":
				_open_station(cell)
				window.mode_node.debug_solve(false)
				break
		await get_tree().create_timer(1.0).timeout
	if "--shot-toast" in args:
		for cell in npcs:
			_interact(cell)
			break
		await get_tree().create_timer(0.4).timeout
	if "--shot-ride" in args:
		player_cell = escalators[0].entry[0]
		player.position = _cell_center(player_cell)
		_ride(0)
		await get_tree().create_timer(2.0).timeout
	if "--shot-map" in args:
		_toggle_map()
		await get_tree().create_timer(0.3).timeout
	if "--shot-end" in args:
		total_correct = 17
		total_questions = 20
		_show_end_screen()
		await get_tree().create_timer(0.4).timeout
	get_viewport().get_texture().get_image().save_png(out)
	get_tree().quit()
