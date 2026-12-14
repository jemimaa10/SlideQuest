extends Node2D
## SlideQuest: walk around a campus building, use the computers (each one runs
## a game mode built from the lecture slides), then beat the boss in the Exam Hall.
##
## The building comes from data/maps/*.json: text rows for walls and props,
## room rectangles for floors and names, and NPCs. Tiles are looked up by name
## in assets/tiles.json, so the art can change without touching this file.

const TILE := 16
const STEP_TIME := 0.11
const NO_CELL := Vector2i(-1, -1)
const PACK_PATH := "res://data/sample_pack.json"
## Where the SlideQuest backend runs (backend/). Override in data/config.json
## ("api_url") or on the command line with `-- --api=http://host:port`.
const DEFAULT_API_URL := "http://127.0.0.1:8000"
const CONFIG_PATH := "res://data/config.json"
const HTTP_TIMEOUT := 5.0
const MAP_PATH := "res://data/maps/cs_building.json"
const TILES_INFO_PATH := "res://assets/tiles.json"
## Empty tiles around the minimap image, so the radar can look past the map edge.
const MINIMAP_PAD := 24

const PackBuilder := preload("res://scripts/pack_builder.gd")
const StationWindow := preload("res://scripts/station_window.gd")
const Sfx := preload("res://scripts/sfx.gd")
const Radar := preload("res://scripts/ui/radar.gd")
const MapView := preload("res://scripts/ui/map_view.gd")
const TILES_TEXTURE := preload("res://assets/tiles.png")
const PLAYER_TEXTURE := preload("res://assets/player.png")
const NPC_TEXTURE := preload("res://assets/npcs.png")
const STAR := preload("res://assets/ui/star.png")
const STAR_EMPTY := preload("res://assets/ui/star_empty.png")

const COLOR_ACCENT := Color("#5fa8d3")
const COLOR_DIM := Color("#9aa7b4")
const COLOR_GOLD := Color("#f2c14e")
const BACKGROUND := Color("#14161a")
const BLIP_TODO := Color("#f2c14e")
const BLIP_DONE := Color("#6cc070")
const BLIP_BOSS := Color("#e5534b")
const BLIP_LOCKED := Color("#8a93a0")

## Map characters for props, drawn over the floor. They all block walking.
const PROPS := {
	"u": "desk_pc", "k": "desk", "t": "table", "c": "coffee",
	"h": "chair_blue", "g": "chair_green", "q": "chair_red",
	"S": "shelf", "p": "plant", "v": "vending", "w": "water", "r": "counter",
	"f": "sofa", "x": "rack", "l": "locker", "P": "printer", "b": "bin",
	"C": "pc", "B": "boss",
}
## Map characters for decorated wall faces.
const WALL_DECOR := {
	"W": "wall_window", "M": "wall_board", "T": "wall_tv", "K": "wall_clock",
	"O": "wall_poster", "E": "entrance", "L": "boss_door",
}
## Minimap colour per floor type (close to the floor art).
const FLOOR_COLORS := {
	"lobby": Color("#e6e9ec"), "atrium": Color("#cfd8dc"), "library": Color("#b98a5e"),
	"lab": Color("#bcc8d4"), "server": Color("#6b7583"), "classroom": Color("#d1b48c"),
	"lounge": Color("#c9b8a0"), "study": Color("#c4d3c4"), "exam": Color("#d9d4cc"),
}
const MINIMAP_WALL := Color("#3d4552")
const MINIMAP_DOOR := Color("#d4d8dc")
const MODE_NAMES := {
	"mcq": "Quick Quiz",
	"term_match": "Term Match",
	"order_up": "Order Up",
	"sort": "Sort It Out",
	"boss": "Boss Fight",
}
const DIRS: Array[Vector2i] = [Vector2i.LEFT, Vector2i.RIGHT, Vector2i.UP, Vector2i.DOWN]

var map := {}
var rows: Array = []
## [{"name": String, "rect": Rect2i, "floor": String, "mode": String}]
var rooms: Array = []
var grid_size := Vector2i.ZERO
var tile_index := {}
var ground: TileMapLayer
var props: TileMapLayer
var astar := AStarGrid2D.new()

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
var total_correct := 0
var total_questions := 0

var window: CanvasLayer
var sfx: Node
var radar: Control
var map_layer: CanvasLayer
var map_view: Control
var minimap_image: Image
var minimap_texture: ImageTexture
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
	_load_tiles()
	_load_map(MAP_PATH)
	sfx = Sfx.new()
	add_child(sfx)
	_build_world()
	_spawn_player()
	_build_minimap()
	_build_hud()
	window = StationWindow.new()
	window.sfx = sfx
	add_child(window)
	window.finished.connect(_on_station_finished)
	_update_room()
	_update_progress()
	_build_title_screen()
	_maybe_capture()


# ---------------------------------------------------------------- loading

func _load_tiles() -> void:
	var info = JSON.parse_string(FileAccess.get_file_as_string(TILES_INFO_PATH))
	var names: Array = info.get("names", [])
	for i in names.size():
		tile_index[names[i]] = i


func _load_map(file_path: String) -> void:
	map = JSON.parse_string(FileAccess.get_file_as_string(file_path))
	rows = map.get("rows", [])
	grid_size = Vector2i(rows[0].length(), rows.size())
	for room in map.get("rooms", []):
		var r: Array = room.rect
		rooms.append({
			"name": str(room.name),
			"rect": Rect2i(int(r[0]), int(r[1]), int(r[2]), int(r[3])),
			"floor": str(room.floor),
			"mode": str(room.mode) if room.get("mode") != null else "",
		})


func _make_tile_set() -> TileSet:
	var tile_set := TileSet.new()
	tile_set.tile_size = Vector2i(TILE, TILE)
	var atlas := TileSetAtlasSource.new()
	atlas.texture = TILES_TEXTURE
	atlas.texture_region_size = Vector2i(TILE, TILE)
	tile_set.add_source(atlas, 0)
	for i in tile_index.size():
		atlas.create_tile(Vector2i(i, 0))
	return tile_set


# ---------------------------------------------------------------- world

func _build_world() -> void:
	var tile_set := _make_tile_set()
	ground = TileMapLayer.new()
	ground.tile_set = tile_set
	add_child(ground)
	props = TileMapLayer.new()
	props.tile_set = tile_set
	add_child(props)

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
			if ch == "#":
				_set_tile(ground, cell, _wall_tile(cell))
				astar.set_point_solid(cell, true)
				continue
			if WALL_DECOR.has(ch):
				_set_tile(ground, cell, WALL_DECOR[ch])
				astar.set_point_solid(cell, true)
				if ch == "L":
					boss_doors.append(cell)
				continue
			var room := _room_at(cell)
			_set_tile(ground, cell, _floor_tile(room, cell))
			if PROPS.has(ch):
				_set_tile(props, cell, PROPS[ch])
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


func _char_at(cell: Vector2i) -> String:
	var row: String = rows[cell.y]
	return row[cell.x] if cell.x < row.length() else " "


func _is_wall_char(ch: String) -> bool:
	return ch == "#" or WALL_DECOR.has(ch)


func _wall_tile(cell: Vector2i) -> String:
	var below := cell + Vector2i.DOWN
	if below.y < grid_size.y and not _is_wall_char(_char_at(below)) and _char_at(below) != " ":
		return "wall_face"
	return "wall_top"


func _floor_tile(room: Dictionary, cell: Vector2i) -> String:
	if room.is_empty():
		return "floor_door"
	var name := "floor_%s" % room.floor
	if (cell.x + cell.y) % 2 == 0 and tile_index.has(name + "_alt"):
		name += "_alt"
	return name


func _room_at(cell: Vector2i) -> Dictionary:
	for room in rooms:
		if room.rect.has_point(cell):
			return room
	return {}


func _set_tile(layer: TileMapLayer, cell: Vector2i, tile_name: String) -> void:
	if not tile_index.has(tile_name):
		push_warning("Missing tile: " + tile_name)
		return
	layer.set_cell(cell, 0, Vector2i(tile_index[tile_name], 0))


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
	sprite.z_index = 2
	add_child(sprite)
	var bob := create_tween().set_loops()
	bob.tween_property(sprite, "offset:y", -1.0, 0.6).set_delay(randf() * 0.6)
	bob.tween_property(sprite, "offset:y", 0.0, 0.6)
	npcs[cell] = {"name": str(def.get("name", "")), "line": str(def.get("line", ""))}


## Bouncing "!" over a computer that still needs doing.
func _add_marker(cell: Vector2i) -> void:
	var marker := Label.new()
	marker.text = "!"
	marker.z_index = 3
	marker.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
	marker.custom_minimum_size = Vector2(16, 16)
	marker.add_theme_font_size_override("font_size", 14)
	marker.add_theme_color_override("font_color", COLOR_GOLD)
	marker.add_theme_color_override("font_outline_color", Color("#1d2228"))
	marker.add_theme_constant_override("outline_size", 4)
	var base := _cell_center(cell) + Vector2(-8, -30)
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
	player.z_index = 2
	player.position = _cell_center(player_cell)
	add_child(player)
	camera = Camera2D.new()
	camera.zoom = Vector2(2, 2)
	camera.position_smoothing_enabled = true
	camera.position_smoothing_speed = 8.0
	camera.limit_left = 0
	camera.limit_top = 0
	camera.limit_right = grid_size.x * TILE
	camera.limit_bottom = grid_size.y * TILE
	player.add_child(camera)
	camera.make_current()


## Player position in tiles (cell + 0.5 at the centre of a cell), for the radar.
func player_tile() -> Vector2:
	return player.position / TILE


func _process(_delta: float) -> void:
	if radar:
		radar.refresh()
	if not started or moving or window.visible or end_layer or map_layer.visible:
		return
	var dir := _input_dir()
	if dir != Vector2i.ZERO:
		# keyboard takes over from a click path
		path.clear()
		pending_target = NO_CELL
		facing = Vector2(dir)
		var next := player_cell + dir
		if _walkable(next):
			_step_to(next)
		elif dir.x != 0:
			player.flip_h = dir.x < 0
		return
	if not path.is_empty():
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
	room_label.text = current_room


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
	if not started or window.visible or end_layer or map_layer.visible:
		return
	if event is InputEventKey and event.pressed and not event.echo:
		if event.physical_keycode in [KEY_E, KEY_SPACE, KEY_ENTER]:
			var target := _adjacent_interactable(player_cell)
			if target != NO_CELL:
				_interact(target)
	elif event is InputEventMouseButton and event.pressed and event.button_index == MOUSE_BUTTON_LEFT:
		# taps arrive here too (Godot turns touches into mouse clicks by default)
		_on_click(get_global_mouse_position())


func _is_interactable(cell: Vector2i) -> bool:
	return stations.has(cell) or npcs.has(cell)


## Click or tap: walk to a floor cell, or walk next to a computer or person and use it.
func _on_click(world_pos: Vector2) -> void:
	var cell := ground.local_to_map(ground.to_local(world_pos))
	if not astar.region.has_point(cell):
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


func _is_adjacent(a: Vector2i, b: Vector2i) -> bool:
	return absi(a.x - b.x) + absi(a.y - b.y) == 1


func _adjacent_interactable(cell: Vector2i) -> Vector2i:
	for d in DIRS:
		if _is_interactable(cell + d):
			return cell + d
	return NO_CELL


func _interact(cell: Vector2i) -> void:
	if stations.has(cell):
		_open_station(cell)
	elif npcs.has(cell):
		var npc: Dictionary = npcs[cell]
		show_toast("%s: %s" % [npc.name, npc.line], 6.0)


# ---------------------------------------------------------------- stations

func _open_station(cell: Vector2i) -> void:
	var station: Dictionary = stations[cell]
	active_station = cell
	var mode: String = station.mode
	var data := PackBuilder.mode_data(pack, mode)
	if data.is_empty():
		mode = "mcq"
		data = PackBuilder.mode_data(pack, mode)
	var title := "%s  -  %s" % [station.room, MODE_NAMES[mode]]
	if station.boss:
		title = "BOSS  -  %s" % pack.get("deck", "Final exam")
	window.open(title, mode, data)


func _on_station_finished(correct: int, total: int) -> void:
	var station: Dictionary = stations[active_station]
	if not station.done:
		station.done = true
		total_correct += correct
		total_questions += total
		markers[active_station].visible = false
		if not station.boss:
			_set_tile(props, active_station, "pc_done")
			var left := computers_left()
			if left == 0:
				_open_boss_door()
			else:
				show_toast("%d computer%s left. Your radar shows where." % [left, "" if left == 1 else "s"], 3.5)
	_update_progress()
	if station.boss:
		_show_end_screen()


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
		_set_tile(ground, cell, "boss_door_open")
		astar.set_point_solid(cell, false)
		minimap_image.set_pixelv(cell + Vector2i(MINIMAP_PAD, MINIMAP_PAD), MINIMAP_DOOR)
	minimap_texture.update(minimap_image)
	for cell in stations:
		if stations[cell].boss:
			markers[cell].visible = true
	sfx.play("door")
	show_toast("All computers done! The Exam Hall is open. Go beat the boss.", 5.0)


## Dots for the radar and the map: computers to do, done, and the boss.
func blips() -> Array:
	var list := []
	for cell in stations:
		var station: Dictionary = stations[cell]
		var color := BLIP_DONE if station.done else BLIP_TODO
		if station.boss:
			color = BLIP_DONE if station.done else (BLIP_BOSS if boss_open else BLIP_LOCKED)
		list.append({"tile": Vector2(cell) + Vector2(0.5, 0.5), "color": color, "big": not station.done})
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
	if _is_wall_char(ch):
		return MINIMAP_WALL
	var room := _room_at(cell)
	var color: Color = FLOOR_COLORS.get(room.get("floor", ""), MINIMAP_DOOR)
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
	var hud := CanvasLayer.new()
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
	hud.add_child(hint)

	radar = Radar.new()
	radar.main = self
	radar.anchor_top = 1.0
	radar.anchor_bottom = 1.0
	radar.offset_left = 10
	radar.offset_right = 106
	radar.offset_top = -106
	radar.offset_bottom = -10
	hud.add_child(radar)

	var map_button := Button.new()
	map_button.text = "Map (M)"
	map_button.add_theme_font_size_override("font_size", 10)
	map_button.anchor_top = 1.0
	map_button.anchor_bottom = 1.0
	map_button.offset_left = 30
	map_button.offset_right = 86
	map_button.offset_top = -128
	map_button.offset_bottom = -110
	map_button.focus_mode = Control.FOCUS_NONE
	map_button.pressed.connect(func():
		if started and not window.visible and not end_layer:
			_toggle_map())
	hud.add_child(map_button)

	toast = _hud_label(12)
	toast.autowrap_mode = TextServer.AUTOWRAP_WORD_SMART
	toast.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
	var style := StyleBoxFlat.new()
	style.bg_color = Color(0.08, 0.09, 0.11, 0.88)
	style.border_color = COLOR_ACCENT
	style.set_border_width_all(1)
	style.set_corner_radius_all(4)
	style.set_content_margin_all(8)
	toast.add_theme_stylebox_override("normal", style)
	toast.anchor_left = 0.5
	toast.anchor_right = 0.5
	toast.offset_left = -200
	toast.offset_right = 200
	toast.offset_top = 44
	toast.modulate.a = 0.0
	hud.add_child(toast)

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
		progress_label.text = "Exam Hall open: beat the boss!"
	else:
		progress_label.text = "Computers %d / %d" % [_computers_total() - left, _computers_total()]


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
		"Find the %d computers in the %s (your radar shows them). Clear them all and the Exam Hall opens for the boss."
		% [_computers_total(), map.get("name", "building")], 12, COLOR_DIM))

	var row := HBoxContainer.new()
	row.alignment = BoxContainer.ALIGNMENT_CENTER
	row.add_theme_constant_override("separation", 8)
	var picker_label := _screen_label("Slides:", 13, Color.WHITE)
	picker_label.autowrap_mode = TextServer.AUTOWRAP_OFF
	row.add_child(picker_label)
	var picker := OptionButton.new()
	picker.custom_minimum_size = Vector2(320, 30)
	picker.size_flags_vertical = Control.SIZE_SHRINK_CENTER
	picker.clip_text = true
	picker.fit_to_longest_item = false
	picker.add_theme_font_size_override("font_size", 12)
	picker.add_item("Sample: %s" % sample_pack.get("deck", ""), 0)
	row.add_child(picker)
	column.add_child(row)
	var server_label := _screen_label("Looking for the SlideQuest server...", 11, COLOR_DIM)
	column.add_child(server_label)

	var start := Button.new()
	start.text = "Start"
	start.custom_minimum_size = Vector2(160, 34)
	start.size_flags_horizontal = Control.SIZE_SHRINK_CENTER
	start.pressed.connect(_on_start_pressed.bind(picker, start, server_label))
	column.add_child(start)
	start.grab_focus.call_deferred()
	_load_deck_list(picker, server_label)


## Fill the slides picker with the decks published on the backend.
func _load_deck_list(picker: OptionButton, server_label: Label) -> void:
	var decks = await _get_json(api_url + "/api/packs")
	if not is_instance_valid(picker):
		return
	if not decks is Array:
		server_label.text = "Server offline (%s), so the sample slides are used. Start backend/ to play your own decks." % api_url
		return
	for deck in decks:
		picker.add_item("%s  (%d items)" % [deck.get("deck", "?"), int(deck.get("items", 0))], int(deck.get("id", 0)))
	if decks.is_empty():
		server_label.text = "Server connected, but no deck is published yet. Publish one on %s." % api_url
	else:
		picker.select(1) # newest published deck
		server_label.text = "Server connected: %d published deck%s." % [decks.size(), "" if decks.size() == 1 else "s"]


func _on_start_pressed(picker: OptionButton, start: Button, server_label: Label) -> void:
	var id := picker.get_selected_id()
	if id > 0:
		start.disabled = true
		server_label.text = "Loading the slides..."
		var data = await _get_json("%s/api/packs/%d" % [api_url, id])
		if data is Dictionary and not data.get("items", []).is_empty():
			pack = data
		else:
			pack = sample_pack
			show_toast("Could not load that deck, so the sample slides are used.", 4.0)
	_start_game()


func _start_game() -> void:
	if title_layer:
		title_layer.queue_free()
		title_layer = null
	started = true
	show_toast("Today's slides: %s. Talk to the receptionist, or follow the yellow dots on your radar." % pack.get("deck", ""), 5.0)


## GET a URL and parse the JSON body; null on any failure (server off, timeout, bad JSON).
func _get_json(url: String) -> Variant:
	var http := HTTPRequest.new()
	http.timeout = HTTP_TIMEOUT
	add_child(http)
	if http.request(url) != OK:
		http.queue_free()
		return null
	var response: Array = await http.request_completed
	http.queue_free()
	var result: int = response[0]
	var code: int = response[1]
	if result != HTTPRequest.RESULT_SUCCESS or code != 200:
		return null
	return JSON.parse_string((response[3] as PackedByteArray).get_string_from_utf8())


func _load_api_url() -> String:
	for arg in OS.get_cmdline_user_args():
		if arg.begins_with("--api="):
			return arg.trim_prefix("--api=").trim_suffix("/")
	if FileAccess.file_exists(CONFIG_PATH):
		var config = JSON.parse_string(FileAccess.get_file_as_string(CONFIG_PATH))
		if config is Dictionary and str(config.get("api_url", "")) != "":
			return str(config.api_url).trim_suffix("/")
	return DEFAULT_API_URL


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
	column.add_child(_screen_label("%d of %d right across the whole building" % [total_correct, total_questions], 15, Color.WHITE))
	column.add_child(_screen_label(str(pack.get("deck", "")), 12, COLOR_DIM))
	var again := Button.new()
	again.text = "Play again"
	again.custom_minimum_size = Vector2(160, 34)
	again.size_flags_horizontal = Control.SIZE_SHRINK_CENTER
	again.pressed.connect(func(): get_tree().reload_current_scene())
	column.add_child(again)
	again.grab_focus.call_deferred()
	sfx.play("win")


# ---------------------------------------------------------------- dev helper

## Screenshot helper. Run with `-- --shot=<file.png>` plus any of:
##   --shot-title           stay on the title screen
##   --shot-cell=X,Y        move the player to that cell first
##   --shot-mode=<mode>     open the first computer with that mode (term_match, order_up, sort, mcq, boss)
##   --shot-result          play Term Match with one mistake and show its result screen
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
			var xy := arg.trim_prefix("--shot-cell=").split(",")
			player_cell = Vector2i(int(xy[0]), int(xy[1]))
			player.position = _cell_center(player_cell)
			camera.reset_smoothing()
			_update_room()
	if out == "":
		return
	if not "--shot-title" in args:
		_start_game()
	await get_tree().create_timer(0.8).timeout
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
