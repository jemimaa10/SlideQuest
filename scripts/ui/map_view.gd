extends Control
## Full map overlay, opened with M or Tab: room names, every computer, and
## where you are. Reads from `main` like the radar does.

const Radar := preload("res://scripts/ui/radar.gd")
const TEXT := Color("#e8e4dc")
const DIM := Color("#9aa7b4")
const OUTLINE := Color("#1d2228")

var main: Node


func _ready() -> void:
	set_anchors_and_offsets_preset(Control.PRESET_FULL_RECT)
	mouse_filter = Control.MOUSE_FILTER_STOP


## Called when the map opens: fill the screen (the layer was hidden, so the
## control may not have been laid out yet) and draw.
func open() -> void:
	position = Vector2.ZERO
	size = get_viewport_rect().size
	queue_redraw()


func _draw() -> void:
	draw_rect(Rect2(Vector2.ZERO, size), Color(0.05, 0.06, 0.08, 0.93))
	if main == null:
		return
	var font := get_theme_default_font()
	_text(font, Vector2(size.x / 2.0, 22), "Campus map  -  %s" % main.map.get("name", ""), 15, TEXT)
	_text(font, Vector2(size.x / 2.0, 38), "M or Esc to close", 10, DIM)

	var grid := Vector2(main.grid_size)
	var available := size - Vector2(40, 110)
	var zoom := floorf(minf(available.x / grid.x, available.y / grid.y))
	var map_size := grid * zoom
	var origin := ((size - map_size) / 2.0).floor() + Vector2(0, 4)
	draw_rect(Rect2(origin - Vector2(3, 3), map_size + Vector2(6, 6)), TEXT, false, 2.0)
	var pad := Vector2(main.MINIMAP_PAD, main.MINIMAP_PAD)
	draw_texture_rect_region(main.minimap_texture, Rect2(origin, map_size), Rect2(pad, grid))

	for room in main.rooms:
		var rect: Rect2i = room.rect
		var at := origin + Vector2(rect.position.x + rect.size.x / 2.0, rect.position.y + 1.6) * zoom
		_text(font, at, room.name, 10, Color.WHITE)

	for blip in main.blips():
		var at: Vector2 = origin + blip.tile * zoom
		var radius := 4.0 if blip.big else 3.0
		draw_circle(at, radius + 1.0, OUTLINE)
		draw_circle(at, radius, blip.color)
	Radar.draw_arrow(self, origin + main.player_tile() * zoom, main.facing, 7.0)

	var legend := [
		[main.BLIP_TODO, "Computer to use"],
		[main.BLIP_DONE, "Done"],
		[main.BLIP_BOSS, "Exam Hall (boss)"],
		[main.BLIP_LOCKED, "Locked"],
	]
	var gap := 22.0
	var width := font.get_string_size("You", HORIZONTAL_ALIGNMENT_LEFT, -1, 10).x + 10.0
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
	draw_string(font, Vector2(x + 10, y), "You", HORIZONTAL_ALIGNMENT_LEFT, -1, 10, TEXT)


func _text(font: Font, center: Vector2, text: String, size_px: int, color: Color) -> void:
	var at := Vector2(center.x - 300, center.y)
	draw_string_outline(font, at, text, HORIZONTAL_ALIGNMENT_CENTER, 600, size_px, 4, OUTLINE)
	draw_string(font, at, text, HORIZONTAL_ALIGNMENT_CENTER, 600, size_px, color)
