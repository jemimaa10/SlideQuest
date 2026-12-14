extends Node2D
## SlideQuest lab map. Three rooms in a row; each computer runs one game mode
## built from the game pack, and clearing every computer in a room opens the
## door to the next one. The last room holds the boss terminal.
##
## The map is plain text (LAYOUT) so it can be changed without the TileMap
## editor. Swap assets/tiles.png for a real tileset later (same tile order).

const TILE := 16
const ROOM_W := 16 # columns per room, the shared wall counted once
const STEP_TIME := 0.11
const NO_CELL := Vector2i(-1, -1)
const PACK_PATH := "res://data/sample_pack.json"

const PackBuilder := preload("res://scripts/pack_builder.gd")
const StationWindow := preload("res://scripts/station_window.gd")
const Sfx := preload("res://scripts/sfx.gd")
const TILES_TEXTURE := preload("res://assets/tiles.png")
const PLAYER_TEXTURE := preload("res://assets/player.png")
const STAR := preload("res://assets/ui/star.png")
const STAR_EMPTY := preload("res://assets/ui/star_empty.png")
const COLOR_ACCENT := Color("#5fa8d3")
const COLOR_DIM := Color("#9aa7b4")
const BACKGROUND := Color("#14161a")

## Column of each tile in assets/tiles.png (one row of 16x16 tiles).
enum T { FLOOR, FLOOR_ALT, WALL, WALL_TOP, DESK, PC, PC_DONE, DOOR_CLOSED, DOOR_OPEN, BOSS, SHELF, PLANT }

## Game mode of each computer, per room, in reading order (top to bottom,
## then left to right). A mode the pack has too little content for falls back
## to multiple choice. The boss terminal always runs the boss fight.
const ROOM_MODES := {0: ["term_match"], 1: ["order_up", "sort"]}
const MODE_NAMES := {
	"mcq": "Quick Quiz",
	"term_match": "Term Match",
	"order_up": "Order Up",
	"sort": "Sort It Out",
	"boss": "Boss Fight",
}

## Legend: # wall, . floor, D desk, C computer, B boss terminal,
## | locked door, S shelf, p plant, P player start.
const LAYOUT := [
	"#################################################",
	"#SS...p.....SS.p#S.SS.....p..SS.#SS..SS...SS..SS#",
	"#...............#...............#...............#",
	"#.DDD......DDD..#..DDCD...DDDD..#...p.......p...#",
	"#.DCD......DDD..#...............#...............#",
	"#...............|...............|...............#",
	"#...............#......DCD......#......DBD......#",
	"#.......P.......#...............#...............#",
	"#p.DDD.....DDD..#.DDD.......DDD.#..p.........p..#",
	"#...............#p.............p#...............#",
	"#################################################",
]
const SOLID := ["#", "D", "C", "B", "|", "S", "p"]
const DIRS: Array[Vector2i] = [Vector2i.LEFT, Vector2i.RIGHT, Vector2i.UP, Vector2i.DOWN]

var map_layer: TileMapLayer
var astar := AStarGrid2D.new()
var grid_size := Vector2i.ZERO
var room_count := 1
var current_room := 0

var player: Sprite2D
var player_cell := Vector2i.ZERO
var camera: Camera2D
var path: Array[Vector2i] = []
var moving := false
var step_count := 0
var pending_station := NO_CELL
var active_station := NO_CELL
var started := false

## cell -> {"room": int, "mode": String, "boss": bool, "done": bool}
var stations := {}
## room index -> cell of the door that leads out of it
var doors := {}

var pack := {}
var total_correct := 0
var total_questions := 0

var window: CanvasLayer
var sfx: Node
var room_label: Label
var marker: Label
var marker_tween: Tween
var shade_left: ColorRect
var shade_right: ColorRect
var title_layer: CanvasLayer
var end_layer: CanvasLayer


func _ready() -> void:
	RenderingServer.set_default_clear_color(BACKGROUND)
	pack = PackBuilder.load_pack(PACK_PATH)
	sfx = Sfx.new()
	add_child(sfx)
	_build_map()
	_spawn_player()
	_setup_camera()
	_build_shade()
	_build_hud()
	window = StationWindow.new()
	window.sfx = sfx
	add_child(window)
	window.finished.connect(_on_station_finished)
	_update_marker()
	_build_title_screen()
	_maybe_capture()


# ---------------------------------------------------------------- map

@warning_ignore("integer_division")
func _build_map() -> void:
	grid_size = Vector2i(LAYOUT[0].length(), LAYOUT.size())
	room_count = (grid_size.x - 1) / ROOM_W

	map_layer = TileMapLayer.new()
	map_layer.tile_set = _make_tile_set()
	add_child(map_layer)

	astar.region = Rect2i(Vector2i.ZERO, grid_size)
	astar.cell_size = Vector2(TILE, TILE)
	astar.diagonal_mode = AStarGrid2D.DIAGONAL_MODE_NEVER
	astar.update()

	for y in grid_size.y:
		for x in grid_size.x:
			var cell := Vector2i(x, y)
			var ch := _char_at(cell)
			_set_tile(cell, _tile_for(ch, cell))
			if ch in SOLID:
				astar.set_point_solid(cell, true)
			match ch:
				"P":
					player_cell = cell
				"C", "B":
					stations[cell] = {"room": x / ROOM_W, "mode": "boss" if ch == "B" else "mcq", "boss": ch == "B", "done": false}
				"|":
					doors[x / ROOM_W - 1] = cell
	_assign_modes()


## Give each computer its mode from ROOM_MODES, in reading order per room.
func _assign_modes() -> void:
	for room in ROOM_MODES:
		var modes: Array = ROOM_MODES[room]
		var cells := _stations_in_room(room).filter(func(c): return not stations[c].boss)
		for i in mini(cells.size(), modes.size()):
			stations[cells[i]].mode = modes[i]


func _stations_in_room(room: int) -> Array:
	var cells := stations.keys().filter(func(c): return stations[c].room == room)
	cells.sort_custom(func(a, b): return a.y < b.y or (a.y == b.y and a.x < b.x))
	return cells


func _make_tile_set() -> TileSet:
	var tile_set := TileSet.new()
	tile_set.tile_size = Vector2i(TILE, TILE)
	var atlas := TileSetAtlasSource.new()
	atlas.texture = TILES_TEXTURE
	atlas.texture_region_size = Vector2i(TILE, TILE)
	tile_set.add_source(atlas, 0)
	for i in T.size():
		atlas.create_tile(Vector2i(i, 0))
	return tile_set


func _char_at(cell: Vector2i) -> String:
	return LAYOUT[cell.y][cell.x]


func _tile_for(ch: String, cell: Vector2i) -> int:
	match ch:
		"#":
			var below := cell + Vector2i.DOWN
			if below.y < grid_size.y and _char_at(below) != "#":
				return T.WALL
			return T.WALL_TOP
		"D":
			return T.DESK
		"C":
			return T.PC
		"B":
			return T.BOSS
		"|":
			return T.DOOR_CLOSED
		"S":
			return T.SHELF
		"p":
			return T.PLANT
	return T.FLOOR_ALT if (cell.x + cell.y) % 2 == 0 else T.FLOOR


func _set_tile(cell: Vector2i, tile: int) -> void:
	map_layer.set_cell(cell, 0, Vector2i(tile, 0))


func _walkable(cell: Vector2i) -> bool:
	return astar.region.has_point(cell) and not astar.is_point_solid(cell)


func _cell_center(cell: Vector2i) -> Vector2:
	return Vector2(cell) * TILE + Vector2(TILE, TILE) / 2.0


@warning_ignore("integer_division")
func _room_of(cell: Vector2i) -> int:
	return clampi((cell.x - 1) / ROOM_W, 0, room_count - 1)


func _room_center(room: int) -> Vector2:
	var center_col := room * ROOM_W + ROOM_W / 2.0
	return Vector2(center_col * TILE + TILE / 2.0, grid_size.y * TILE / 2.0)


# ---------------------------------------------------------------- player and camera

func _spawn_player() -> void:
	player = Sprite2D.new()
	player.texture = PLAYER_TEXTURE
	player.hframes = 3
	player.z_index = 2
	player.position = _cell_center(player_cell)
	add_child(player)


func _setup_camera() -> void:
	camera = Camera2D.new()
	camera.zoom = Vector2(2, 2)
	add_child(camera)
	current_room = _room_of(player_cell)
	camera.position = _room_center(current_room)
	camera.make_current()


func _process(_delta: float) -> void:
	if not started or moving or window.visible or end_layer:
		return
	var dir := _input_dir()
	if dir != Vector2i.ZERO:
		# keyboard takes over from a click path
		path.clear()
		pending_station = NO_CELL
		var next := player_cell + dir
		if _walkable(next):
			_step_to(next)
		elif dir.x != 0:
			player.flip_h = dir.x < 0
		return
	if not path.is_empty():
		_step_to(path.pop_front())
		return
	if pending_station != NO_CELL:
		var station := pending_station
		pending_station = NO_CELL
		if _is_adjacent(player_cell, station):
			_open_station(station)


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
	var room := _room_of(player_cell)
	if room != current_room:
		_go_to_room(room)


func _go_to_room(room: int) -> void:
	current_room = room
	_update_shade()
	var tween := create_tween().set_trans(Tween.TRANS_SINE).set_ease(Tween.EASE_IN_OUT)
	tween.tween_property(camera, "position", _room_center(room), 0.35)
	_update_room_label()


func _unhandled_input(event: InputEvent) -> void:
	if not started or window.visible or end_layer:
		return
	if event is InputEventKey and event.pressed and not event.echo:
		if event.physical_keycode in [KEY_E, KEY_SPACE, KEY_ENTER]:
			var station := _adjacent_station(player_cell)
			if station != NO_CELL:
				_open_station(station)
	elif event is InputEventMouseButton and event.pressed and event.button_index == MOUSE_BUTTON_LEFT:
		# taps arrive here too (Godot turns touches into mouse clicks by default)
		_on_click(get_global_mouse_position())


## Click or tap: walk to the floor cell, or walk to the computer and use it.
func _on_click(world_pos: Vector2) -> void:
	var cell := map_layer.local_to_map(map_layer.to_local(world_pos))
	if not astar.region.has_point(cell):
		return
	if stations.has(cell):
		if _is_adjacent(player_cell, cell):
			_open_station(cell)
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
		pending_station = cell
	elif _walkable(cell):
		var route := astar.get_id_path(player_cell, cell)
		if route.is_empty():
			return
		route.remove_at(0)
		path = route
		pending_station = NO_CELL


func _is_adjacent(a: Vector2i, b: Vector2i) -> bool:
	return absi(a.x - b.x) + absi(a.y - b.y) == 1


func _adjacent_station(cell: Vector2i) -> Vector2i:
	for d in DIRS:
		if stations.has(cell + d):
			return cell + d
	return NO_CELL


# ---------------------------------------------------------------- stations

func _open_station(cell: Vector2i) -> void:
	var station: Dictionary = stations[cell]
	active_station = cell
	var mode: String = station.mode
	var data := PackBuilder.mode_data(pack, mode)
	if data.is_empty():
		mode = "mcq"
		data = PackBuilder.mode_data(pack, mode)
	var title := "Lab %d  -  %s" % [station.room + 1, MODE_NAMES[mode]]
	if station.boss:
		title = "BOSS  -  %s" % pack.get("deck", "Final exam")
	window.open(title, mode, data)


func _on_station_finished(correct: int, total: int) -> void:
	var station: Dictionary = stations[active_station]
	if not station.done:
		station.done = true
		total_correct += correct
		total_questions += total
		if not station.boss:
			_set_tile(active_station, T.PC_DONE)
		if _room_done(station.room) and doors.has(station.room):
			var door: Vector2i = doors[station.room]
			_set_tile(door, T.DOOR_OPEN)
			astar.set_point_solid(door, false)
			sfx.play("door")
	_update_marker()
	if station.boss:
		_show_end_screen()


func _room_done(room: int) -> bool:
	for cell in _stations_in_room(room):
		if not stations[cell].done:
			return false
	return true


func _all_done() -> bool:
	for cell in stations:
		if not stations[cell].done:
			return false
	return true


## The next computer to use: lowest room first, then reading order.
func _next_station() -> Vector2i:
	for room in room_count:
		for cell in _stations_in_room(room):
			if not stations[cell].done:
				return cell
	return NO_CELL


# ---------------------------------------------------------------- shade, HUD, screens

## Hide the rooms the player is not in, so the camera never shows a peek of them.
func _build_shade() -> void:
	shade_left = ColorRect.new()
	shade_right = ColorRect.new()
	for shade in [shade_left, shade_right]:
		shade.color = BACKGROUND
		shade.z_index = 1
		shade.mouse_filter = Control.MOUSE_FILTER_IGNORE
		add_child(shade)
	_update_shade()


func _update_shade() -> void:
	var room_left := current_room * ROOM_W * TILE
	var room_right := (current_room * ROOM_W + ROOM_W + 1) * TILE
	var height := grid_size.y * TILE + 400
	shade_left.position = Vector2(room_left - 2000, -200)
	shade_left.size = Vector2(2000, height)
	shade_right.position = Vector2(room_right, -200)
	shade_right.size = Vector2(2000, height)


func _build_hud() -> void:
	var hud := CanvasLayer.new()
	add_child(hud)

	room_label = _hud_label(14)
	room_label.position = Vector2(10, 6)
	hud.add_child(room_label)

	var hint := _hud_label(11)
	hint.text = "Move: WASD / arrows / click    Use computer: E or click it"
	hint.anchor_top = 1.0
	hint.anchor_bottom = 1.0
	hint.offset_left = 10
	hint.offset_top = -22
	hint.offset_bottom = -6
	hud.add_child(hint)

	# bouncing "!" over the next computer to use
	marker = Label.new()
	marker.text = "!"
	marker.z_index = 3
	marker.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
	marker.custom_minimum_size = Vector2(16, 16)
	marker.add_theme_font_size_override("font_size", 14)
	marker.add_theme_color_override("font_color", Color("#e3b341"))
	marker.add_theme_color_override("font_outline_color", Color("#1d2228"))
	marker.add_theme_constant_override("outline_size", 4)
	add_child(marker)
	_update_room_label()


func _hud_label(size: int) -> Label:
	var label := Label.new()
	label.add_theme_font_size_override("font_size", size)
	label.add_theme_color_override("font_outline_color", Color.BLACK)
	label.add_theme_constant_override("outline_size", 4)
	return label


func _update_room_label() -> void:
	if _all_done():
		room_label.text = "Lab cleared!"
	elif current_room == room_count - 1:
		room_label.text = "Lab %d / %d  -  Boss room" % [current_room + 1, room_count]
	else:
		var left := _stations_in_room(current_room).filter(func(c): return not stations[c].done).size()
		var suffix := "" if left == 0 else "  -  %d computer%s left" % [left, "" if left == 1 else "s"]
		room_label.text = "Lab %d / %d%s" % [current_room + 1, room_count, suffix]


func _update_marker() -> void:
	if marker_tween:
		marker_tween.kill()
	var target := _next_station()
	marker.visible = target != NO_CELL
	_update_room_label()
	if target == NO_CELL:
		return
	var base := _cell_center(target) + Vector2(-8, -28)
	marker.position = base
	marker_tween = create_tween().set_loops()
	marker_tween.tween_property(marker, "position:y", base.y - 3, 0.4)
	marker_tween.tween_property(marker, "position:y", base.y, 0.4)


## Full-screen overlay with a centered column; returns [layer, column].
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
	column.custom_minimum_size.x = 420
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
	column.add_child(_screen_label("Today's slides: %s" % pack.get("deck", ""), 14, Color.WHITE))
	column.add_child(_screen_label("Use every computer in the lab to open the next door, then beat the boss.", 12, COLOR_DIM))
	var start := Button.new()
	start.text = "Start"
	start.custom_minimum_size = Vector2(160, 34)
	start.size_flags_horizontal = Control.SIZE_SHRINK_CENTER
	start.pressed.connect(_start_game)
	column.add_child(start)
	start.grab_focus.call_deferred()


func _start_game() -> void:
	if title_layer:
		title_layer.queue_free()
		title_layer = null
	started = true


func _show_end_screen() -> void:
	var parts := _overlay(20)
	end_layer = parts[0]
	var column: VBoxContainer = parts[1]
	column.add_child(_screen_label("Lab cleared!", 32, COLOR_ACCENT))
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
	column.add_child(_screen_label("%d of %d right across the whole lab" % [total_correct, total_questions], 15, Color.WHITE))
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

## Screenshot helper. Run with `-- --shot=<file.png>` plus one of:
##   --shot-title           the title screen
##   --shot-mode=<mode>     open the first computer with that mode (term_match, order_up, sort, boss)
##   --shot-result          play Term Match with one mistake and show its result screen
##   --shot-room2           finish lab 1 and walk into lab 2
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
	if "--shot-room2" in args:
		for cell in _stations_in_room(0):
			active_station = cell
			_on_station_finished(3, 4)
		_on_click(_cell_center(doors[0] + Vector2i(2, 0)))
		await get_tree().create_timer(4.0).timeout
	if "--shot-end" in args:
		total_correct = 17
		total_questions = 20
		_show_end_screen()
		await get_tree().create_timer(0.4).timeout
	get_viewport().get_texture().get_image().save_png(out)
	get_tree().quit()
