extends Control
## Full map overlay, opened with M or Tab: one floor at a time (tabs at the top,
## or the left and right arrow keys), room names, every computer, and where you
## are. Reads from `main` like the radar does.

const Radar := preload("res://scripts/ui/radar.gd")
const TEXT := Color("#e8e4dc")
const DIM := Color("#9aa7b4")
const OUTLINE := Color("#1d2228")

var main: Node
var shown_level := 0
var _tabs: Array = []


func _ready() -> void:
	set_anchors_and_offsets_preset(Control.PRESET_FULL_RECT)
	mouse_filter = Control.MOUSE_FILTER_STOP


## Called when the map opens: fill the screen (the layer was hidden, so the
## control may not have been laid out yet) and draw.
func open() -> void:
	position = Vector2.ZERO
	size = get_viewport_rect().size
	shown_level = main.current_level
	queue_redraw()


func _input(event: InputEvent) -> void:
	if not is_visible_in_tree():
		return
	var count: int = main.levels.size()
	if event is InputEventKey and event.pressed and not event.echo:
		if event.physical_keycode in [KEY_LEFT, KEY_A, KEY_PAGEDOWN]:
			shown_level = maxi(shown_level - 1, 0)
		elif event.physical_keycode in [KEY_RIGHT, KEY_D, KEY_PAGEUP]:
			shown_level = mini(shown_level + 1, count - 1)
		elif event.physical_keycode >= KEY_1 and event.physical_keycode < KEY_1 + count:
			shown_level = event.physical_keycode - KEY_1
		else:
			return
		queue_redraw()
		get_viewport().set_input_as_handled()
	elif event is InputEventMouseButton and event.pressed and event.button_index == MOUSE_BUTTON_LEFT:
		for i in _tabs.size():
			if (_tabs[i] as Rect2).has_point(event.position):
				shown_level = i
				queue_redraw()
				get_viewport().set_input_as_handled()
				return
		# a tap anywhere else closes the map: on a phone there is no M or Esc key
		get_viewport().set_input_as_handled()
		main._toggle_map()


func _draw() -> void:
	draw_rect(Rect2(Vector2.ZERO, size), Color(0.05, 0.06, 0.08, 0.93))
	if main == null:
		return
	var font := get_theme_default_font()
	_text(font, Vector2(size.x / 2.0, 20), tr("Campus map  -  %s") % tr(str(main.map.get("name", ""))), 15, TEXT)
	_text(font, Vector2(size.x / 2.0, 34), tr("Tap, M or Esc to close  ·  left / right: other floors"), 10, DIM)

	# floor tabs, with how many computers still wait on each
	var waiting := {}
	for blip in main.blips():
		if blip.todo:
			waiting[blip.level] = int(waiting.get(blip.level, 0)) + 1
	_tabs.clear()
	var tab_w := 92.0
	var tabs_x: float = (size.x - tab_w * main.levels.size() - 6.0 * (main.levels.size() - 1)) / 2.0
	for i in main.levels.size():
		var tab := Rect2(tabs_x + i * (tab_w + 6.0), 42, tab_w, 18)
		_tabs.append(tab)
		var on: bool = i == shown_level
		draw_rect(tab, Color("#d9a866") if on else Color(1, 1, 1, 0.08))
		var label: String = main.levels[i].short + ("  (%d)" % waiting[i] if waiting.has(i) else "")
		if i == main.current_level:
			label += "  " + tr("(you)")
		draw_string(font, tab.position + Vector2(0, 13), label, HORIZONTAL_ALIGNMENT_CENTER, tab_w, 10, Color("#2a1a20") if on else TEXT)

	var floor_rect: Rect2i = main.levels[shown_level].rect
	var grid := Vector2(floor_rect.size)
	var available := size - Vector2(40, 120)
	var zoom := floorf(minf(available.x / grid.x, available.y / grid.y))
	var map_size := grid * zoom
	var origin := ((size - map_size) / 2.0).floor() + Vector2(0, 14)
	var to_map := func(cells: Vector2) -> Vector2: return origin + (cells - Vector2(floor_rect.position)) * zoom
	draw_rect(Rect2(origin - Vector2(3, 3), map_size + Vector2(6, 6)), TEXT, false, 2.0)
	var pad := Vector2(main.MINIMAP_PAD, main.MINIMAP_PAD)
	draw_texture_rect_region(main.minimap_texture, Rect2(origin, map_size), Rect2(pad + Vector2(floor_rect.position), grid))

	for room in main.rooms:
		if room.level == shown_level:
			_text(font, to_map.call(room.label) + Vector2(0, 3), tr(room.name), 9, Color.WHITE)

	for blip in main.blips():
		if blip.level != shown_level:
			continue
		var at: Vector2 = to_map.call(blip.tile)
		var radius := 4.0 if blip.big else 3.0
		draw_circle(at, radius + 1.0, OUTLINE)
		draw_circle(at, radius, blip.color)
	if shown_level == main.current_level:
		Radar.draw_arrow(self, to_map.call(main.player_tile()), main.facing, 7.0)

	var legend := [
		[main.BLIP_TODO, tr("Computer to use")],
		[main.BLIP_DONE, tr("Done")],
		[main.BLIP_BOSS, tr("Boss room")],
		[main.BLIP_LOCKED, tr("Locked")],
	]
	var gap := 22.0
	var width := font.get_string_size(tr("You"), HORIZONTAL_ALIGNMENT_LEFT, -1, 10).x + 10.0
	for entry in legend:
		width += 8.0 + font.get_string_size(entry[1], HORIZONTAL_ALIGNMENT_LEFT, -1, 10).x + gap
	var x := (size.x - width) / 2.0
	var y := origin.y + map_size.y + 20.0
	for entry in legend:
		draw_circle(Vector2(x, y - 4), 4.0, OUTLINE)
		draw_circle(Vector2(x, y - 4), 3.0, entry[0])
		draw_string(font, Vector2(x + 8, y), entry[1], HORIZONTAL_ALIGNMENT_LEFT, -1, 10, TEXT)
		x += 8.0 + font.get_string_size(entry[1], HORIZONTAL_ALIGNMENT_LEFT, -1, 10).x + gap
	Radar.draw_arrow(self, Vector2(x, y - 4), Vector2.UP, 6.0)
	draw_string(font, Vector2(x + 10, y), tr("You"), HORIZONTAL_ALIGNMENT_LEFT, -1, 10, TEXT)


func _text(font: Font, center: Vector2, text: String, size_px: int, color: Color) -> void:
	var at := Vector2(center.x - 300, center.y)
	draw_string_outline(font, at, text, HORIZONTAL_ALIGNMENT_CENTER, 600, size_px, 4, OUTLINE)
	draw_string(font, at, text, HORIZONTAL_ALIGNMENT_CENTER, 600, size_px, color)
