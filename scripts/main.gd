extends Node2D
## Lab map prototype: three rooms in a row. Each room has a computer station;
## finishing its quiz opens the door to the next room. The last room holds the
## boss terminal.
##
## The map is plain text (LAYOUT) so it can be changed without the TileMap
## editor. Swap assets/tiles.png for a real tileset later (same tile order).

const TILE := 16
const ROOM_W := 16 # columns per room, the shared wall counted once
const STEP_TIME := 0.11
const QUESTIONS_PER_STATION := 3
const BOSS_QUESTIONS := 6
const NO_CELL := Vector2i(-1, -1)
const PACK_PATH := "res://data/sample_pack.json"

const QuizUI := preload("res://scripts/quiz_ui.gd")
const TILES_TEXTURE := preload("res://assets/tiles.png")
const PLAYER_TEXTURE := preload("res://assets/player.png")

## Column of each tile in assets/tiles.png (one row of 16x16 tiles).
enum T { FLOOR, FLOOR_ALT, WALL, WALL_TOP, DESK, PC, PC_DONE, DOOR_CLOSED, DOOR_OPEN, BOSS, SHELF, PLANT }

## Legend: # wall, . floor, D desk, C computer station, B boss terminal,
## | locked door, S shelf, p plant, P player start.
const LAYOUT := [
	"#################################################",
	"#SS...p.....SS.p#S.SS.....p..SS.#SS..SS...SS..SS#",
	"#...............#...............#...............#",
	"#.DDD......DDD..#..DDDD...DDDD..#...p.......p...#",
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
var pending_station := NO_CELL
var active_station := NO_CELL

## cell -> {"room": int, "boss": bool, "done": bool}
var stations := {}
## room index -> cell of the door that leads out of it
var doors := {}

var pack := {}
var quiz: CanvasLayer
var room_label: Label
var marker: Label
var marker_tween: Tween
## dark covers to the left and right of the current room
var shade_left: ColorRect
var shade_right: ColorRect


func _ready() -> void:
	RenderingServer.set_default_clear_color(Color("#14161a"))
	pack = _load_pack(PACK_PATH)
	_build_map()
	_spawn_player()
	_setup_camera()
	_build_shade()
	_build_hud()
	quiz = QuizUI.new()
	add_child(quiz)
	quiz.finished.connect(_on_quiz_finished)
	_update_marker()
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
					stations[cell] = {"room": x / ROOM_W, "boss": ch == "B", "done": false}
				"|":
					doors[x / ROOM_W - 1] = cell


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
	if moving or quiz.visible:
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
	var tween := create_tween()
	tween.tween_property(player, "position", _cell_center(cell), STEP_TIME)
	tween.finished.connect(_on_step_done)


func _on_step_done() -> void:
	moving = false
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
	if quiz.visible:
		return
	if event is InputEventKey and event.pressed and not event.echo:
		if event.physical_keycode in [KEY_E, KEY_SPACE, KEY_ENTER]:
			var station := _adjacent_station(player_cell)
			if station != NO_CELL:
				_open_station(station)
	elif event is InputEventMouseButton and event.pressed and event.button_index == MOUSE_BUTTON_LEFT:
		# touch also arrives here (Godot turns taps into mouse clicks by default)
		_on_click(get_global_mouse_position())


## Click or tap: walk to the floor cell, or to the computer and use it.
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


# ---------------------------------------------------------------- stations and quiz

func _open_station(cell: Vector2i) -> void:
	var station: Dictionary = stations[cell]
	active_station = cell
	var title := "Computer %d" % (station.room + 1)
	if station.boss:
		title = "BOSS: " + str(pack.get("deck", "Final exam"))
	quiz.open(title, _questions_for(station), station.boss)


func _on_quiz_finished(_correct: int, _total: int) -> void:
	var station: Dictionary = stations[active_station]
	if not station.done:
		station.done = true
		if not station.boss:
			_set_tile(active_station, T.PC_DONE)
		if doors.has(station.room):
			var door: Vector2i = doors[station.room]
			_set_tile(door, T.DOOR_OPEN)
			astar.set_point_solid(door, false)
	_update_marker()


func _questions_for(station: Dictionary) -> Array:
	var definitions := _items_of_type("definition")
	var pool := []
	for d in definitions:
		pool.append(_definition_question(d, definitions))
	if station.boss:
		for m in _items_of_type("mcq"):
			pool.append(_mcq_question(m))
		pool.shuffle()
		return pool.slice(0, BOSS_QUESTIONS)
	var start: int = station.room * QUESTIONS_PER_STATION
	if start >= pool.size():
		start = 0
	return pool.slice(start, start + QUESTIONS_PER_STATION)


func _items_of_type(type: String) -> Array:
	return pack.get("items", []).filter(func(item): return item.get("type") == type)


func _definition_question(item: Dictionary, definitions: Array) -> Dictionary:
	var others := []
	for other in definitions:
		if other.term != item.term:
			others.append(other.term)
	others.shuffle()
	var options: Array = [item.term] + others.slice(0, 3)
	options.shuffle()
	return {
		"question": "Which term fits this definition?\n\"%s\"" % item.definition,
		"answer": item.term,
		"options": options,
		"slide": int(item.get("slide", 0)),
	}


func _mcq_question(item: Dictionary) -> Dictionary:
	var options: Array = [item.answer] + item.get("distractors", [])
	options.shuffle()
	return {
		"question": item.question,
		"answer": item.answer,
		"options": options,
		"slide": int(item.get("slide", 0)),
	}


func _load_pack(file_path: String) -> Dictionary:
	var data = JSON.parse_string(FileAccess.get_file_as_string(file_path))
	if typeof(data) != TYPE_DICTIONARY:
		push_error("Could not read game pack: " + file_path)
		return {"deck": "", "items": []}
	return data


## Hide the rooms the player is not in, so the camera never shows a peek of them.
func _build_shade() -> void:
	shade_left = ColorRect.new()
	shade_right = ColorRect.new()
	for shade in [shade_left, shade_right]:
		shade.color = Color("#14161a")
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


# ---------------------------------------------------------------- HUD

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
		room_label.text = "Lab %d / %d" % [current_room + 1, room_count]


func _all_done() -> bool:
	for cell in stations:
		if not stations[cell].done:
			return false
	return true


func _update_marker() -> void:
	if marker_tween:
		marker_tween.kill()
	var target := NO_CELL
	for cell in stations:
		if stations[cell].done:
			continue
		if target == NO_CELL or stations[cell].room < stations[target].room:
			target = cell
	marker.visible = target != NO_CELL
	_update_room_label()
	if target == NO_CELL:
		return
	var base := _cell_center(target) + Vector2(-8, -28)
	marker.position = base
	marker_tween = create_tween().set_loops()
	marker_tween.tween_property(marker, "position:y", base.y - 3, 0.4)
	marker_tween.tween_property(marker, "position:y", base.y, 0.4)


# ---------------------------------------------------------------- dev helper

## Run with `-- --shot=<file.png>` to save a screenshot and quit;
## add `--shot-quiz` to open the first computer before the shot, or
## `--shot-room2` to finish computer 1 and walk into the second lab.
func _maybe_capture() -> void:
	var args := OS.get_cmdline_user_args()
	var out := ""
	for arg in args:
		if arg.begins_with("--shot="):
			out = arg.trim_prefix("--shot=")
	if out == "":
		return
	await get_tree().create_timer(0.8).timeout
	if "--shot-room2" in args:
		# finish computer 1, then click the floor just past its door and walk there
		for cell in stations:
			if stations[cell].room == 0:
				active_station = cell
		_on_quiz_finished(3, 3)
		var door: Vector2i = doors[0]
		_on_click(_cell_center(door + Vector2i(2, 0)))
		print("path length to lab 2: ", path.size())
		await get_tree().create_timer(4.0).timeout
	if "--shot-quiz" in args:
		for cell in stations:
			if stations[cell].room == 0:
				_open_station(cell)
		await get_tree().create_timer(0.4).timeout
	get_viewport().get_texture().get_image().save_png(out)
	get_tree().quit()
