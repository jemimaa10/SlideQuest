extends Node
## Students walking round the building, so it does not feel empty.
##
## Each one starts in a room from the map ("walkers") and keeps picking a spot to
## walk to: mostly in its own room, sometimes in a room next door on the same
## floor. It walks there cell by cell (slower than the player), waits a moment,
## and picks again. Nobody walks through anybody: a student whose next cell is
## taken by the player or another student waits, and finds another way if it stays
## blocked. The player cannot walk through them either (main.gd asks has_walker).
## Talk to one with E or a click: they stop, turn to you and say their line.

const STEP_TIME := 0.32
const TEXTURE := preload("res://assets/walkers.png")
## Chance that the next walk goes to a room next door instead of staying home.
const VISIT_CHANCE := 0.3
const TALK_PAUSE := 4.0

var main: Node
## [{"sprite", "cell", "home" (room index), "path", "wait", "moving", "name", "line", "blocked", "steps"}]
var walkers: Array = []
## cell -> walker, for every cell a student stands on or is stepping into
var _by_cell := {}
var _rng := RandomNumberGenerator.new()


func spawn(defs: Array, lines: Array) -> void:
	_rng.seed = 20261215
	var looks := maxi(TEXTURE.get_height() / main.TILE, 1)
	for i in defs.size():
		var def: Dictionary = defs[i]
		var home := _room_index(str(def.get("room", "")), int(def.get("level", 0)))
		if home < 0:
			push_warning("Walker room not found: %s" % def.get("room", ""))
			continue
		var cell := _free_cell(home)
		if cell == main.NO_CELL:
			continue
		var sprite := Sprite2D.new()
		sprite.texture = TEXTURE
		sprite.hframes = 3
		sprite.vframes = looks
		sprite.frame_coords = Vector2i(0, i % looks)
		sprite.position = main._cell_center(cell)
		main.world.add_child(sprite)
		var walker := {
			"sprite": sprite, "cell": cell, "home": home, "path": [], "moving": false,
			"wait": _rng.randf_range(0.2, 2.5), "blocked": 0, "steps": 0,
			"name": str(def.get("name", "Student")),
			"line": str(lines[i % lines.size()]) if not lines.is_empty() else "Hi!",
			"row": i % looks,
		}
		_by_cell[cell] = walker
		walkers.append(walker)


## Is a student standing on (or stepping into) this cell?
func has_walker(cell: Vector2i) -> bool:
	return _by_cell.has(cell)


## Stop, face the player, and return {"name", "line"} of the student on this cell.
func talk(cell: Vector2i) -> Dictionary:
	var walker: Dictionary = _by_cell.get(cell, {})
	if walker.is_empty():
		return {}
	walker.path.clear()
	walker.wait = TALK_PAUSE
	if not walker.moving:
		walker.sprite.frame_coords = Vector2i(0, walker.row)
	var to_player: int = main.player_cell.x - walker.cell.x
	if to_player != 0:
		walker.sprite.flip_h = to_player < 0
	return {"name": walker.name, "line": walker.line}


func _process(delta: float) -> void:
	for walker in walkers:
		if walker.moving:
			continue
		if walker.wait > 0.0:
			walker.wait -= delta
			continue
		if walker.path.is_empty():
			_plan(walker)
			if walker.path.is_empty():
				walker.wait = _rng.randf_range(1.0, 2.5)
				continue
		var next: Vector2i = walker.path[0]
		if _taken(next, walker):
			walker.blocked += 1
			walker.wait = 0.45
			if walker.blocked > 3:
				walker.path.clear()
				walker.blocked = 0
			continue
		walker.blocked = 0
		walker.path.pop_front()
		_step(walker, next)


func _taken(cell: Vector2i, walker: Dictionary) -> bool:
	if cell == main.player_cell:
		return true
	var other: Dictionary = _by_cell.get(cell, {})
	return not other.is_empty() and other != walker


func _step(walker: Dictionary, next: Vector2i) -> void:
	var dir: Vector2i = next - walker.cell
	if dir.x != 0:
		walker.sprite.flip_h = dir.x < 0
	_by_cell.erase(walker.cell)
	walker.cell = next
	_by_cell[next] = walker
	walker.moving = true
	walker.steps += 1
	walker.sprite.frame_coords = Vector2i(1 + walker.steps % 2, walker.row)
	var tween := create_tween()
	tween.tween_property(walker.sprite, "position", main._cell_center(next), STEP_TIME)
	tween.finished.connect(func():
		walker.moving = false
		if walker.path.is_empty():
			walker.sprite.frame_coords = Vector2i(0, walker.row)
			walker.wait = _rng.randf_range(1.5, 5.0))


## Pick somewhere to walk to and find the way there.
func _plan(walker: Dictionary) -> void:
	var room: int = walker.home
	if _rng.randf() < VISIT_CHANCE:
		var nearby := _neighbour_rooms(walker.home)
		if not nearby.is_empty():
			room = nearby[_rng.randi() % nearby.size()]
	var target := _free_cell(room)
	if target == main.NO_CELL or target == walker.cell:
		return
	var route: Array[Vector2i] = main.astar.get_id_path(walker.cell, target)
	if route.size() < 2:
		return
	route.remove_at(0)
	walker.path = route


## A random floor cell of a room that nobody stands on and that is not where the
## player boards an escalator.
func _free_cell(room: int) -> Vector2i:
	var cells: Array = main.rooms[room].cells.keys()
	for attempt in 30:
		var cell: Vector2i = cells[_rng.randi() % cells.size()]
		if main._walkable(cell) and not _by_cell.has(cell) and cell != main.player_cell and not _boards_escalator(cell):
			return cell
	return main.NO_CELL


func _boards_escalator(cell: Vector2i) -> bool:
	for esc in main.escalators:
		if cell in esc.entry:
			return true
	return false


## Rooms on the same floor that share a doorway with this one.
func _neighbour_rooms(room: int) -> Array:
	var found := {}
	for cell in main.rooms[room].cells:
		for d in main.DIRS:
			var door: Vector2i = cell + d
			if main._char_at(door) != main.DOOR_CHAR:
				continue
			for d2 in main.DIRS:
				var other: int = main.room_of.get(door + d2, -1)
				if other >= 0 and other != room:
					found[other] = true
	return found.keys()


func _room_index(room_name: String, level: int) -> int:
	for i in main.rooms.size():
		if main.rooms[i].name == room_name and main.rooms[i].level == level:
			return i
	return -1
