extends Control
## Round radar in the corner, GTA style. North is up. Computers show as dots;
## a dot out of range sticks to the rim so it still points the way.
##
## Reads everything from `main` (scripts/main.gd): minimap_texture,
## MINIMAP_PAD, player_tile(), facing and blips().

const MASK := preload("res://scripts/ui/circle_mask.gdshader")
const PIXELS_PER_TILE := 4.0
const RING := Color("#e8e4dc")
const BACKGROUND := Color("#1b2028")
const OUTLINE := Color("#1d2228")

var main: Node

var _map: Control
var _overlay: Control
var _mask: ShaderMaterial


func _ready() -> void:
	mouse_filter = Control.MOUSE_FILTER_IGNORE
	_mask = ShaderMaterial.new()
	_mask.shader = MASK
	_map = _layer(_draw_map)
	_map.material = _mask
	_overlay = _layer(_draw_overlay)
	resized.connect(_on_resized)
	_on_resized()


func refresh() -> void:
	_map.queue_redraw()
	_overlay.queue_redraw()


func _layer(draw_func: Callable) -> Control:
	var layer := Control.new()
	layer.set_anchors_preset(Control.PRESET_FULL_RECT)
	layer.mouse_filter = Control.MOUSE_FILTER_IGNORE
	layer.draw.connect(draw_func)
	add_child(layer)
	return layer


func _on_resized() -> void:
	_mask.set_shader_parameter("rect_size", size)


func _draw_map() -> void:
	_map.draw_rect(Rect2(Vector2.ZERO, size), BACKGROUND)
	if main == null or main.minimap_texture == null:
		return
	var across := size / PIXELS_PER_TILE
	var center: Vector2 = main.player_tile() + Vector2(main.MINIMAP_PAD, main.MINIMAP_PAD)
	_map.draw_texture_rect_region(main.minimap_texture, Rect2(Vector2.ZERO, size), Rect2(center - across / 2.0, across))


func _draw_overlay() -> void:
	var c := size / 2.0
	var r := c.x
	if main:
		var me: Vector2 = main.player_tile()
		for blip in main.blips():
			var offset: Vector2 = (blip.tile - me) * PIXELS_PER_TILE
			var limit := r - 6.0
			if offset.length() > limit:
				offset = offset.normalized() * limit
			var radius := 3.5 if blip.big else 2.5
			_overlay.draw_circle(c + offset, radius + 1.0, OUTLINE)
			_overlay.draw_circle(c + offset, radius, blip.color)
		draw_arrow(_overlay, c, main.facing, 6.0)
	_overlay.draw_arc(c, r - 1.0, 0.0, TAU, 64, RING, 2.0, true)
	_overlay.draw_arc(c, r - 2.5, 0.0, TAU, 64, Color(0, 0, 0, 0.45), 1.0, true)
	var font := get_theme_default_font()
	var north := c + Vector2(-50, -r + 13)
	_overlay.draw_string_outline(font, north, "N", HORIZONTAL_ALIGNMENT_CENTER, 100, 10, 3, OUTLINE)
	_overlay.draw_string(font, north, "N", HORIZONTAL_ALIGNMENT_CENTER, 100, 10, RING)


## White arrow for the player, pointing where they last walked.
static func draw_arrow(canvas: CanvasItem, at: Vector2, dir: Vector2, length: float) -> void:
	var d := dir.normalized() if dir != Vector2.ZERO else Vector2.DOWN
	var side := Vector2(-d.y, d.x)
	var points := PackedVector2Array([
		at + d * length,
		at - d * length * 0.6 + side * length * 0.7,
		at - d * length * 0.25,
		at - d * length * 0.6 - side * length * 0.7,
	])
	canvas.draw_colored_polygon(points, Color.WHITE)
	var outline := points.duplicate()
	outline.append(points[0])
	canvas.draw_polyline(outline, OUTLINE, 1.0)
