extends Node2D
## Light and atmosphere for the building, made from the map once it is built:
##   - a dim ambient tone over everything (CanvasModulate), so lights can glow
##   - ceiling lamps in every room, tinted per floor type
##   - sun shafts slanting in under each window, with dust drifting in them
##   - glow from screens, desk lamps, machines, escalators and the TV
##   - computers that still need doing pulse gold, done ones turn green,
##     the boss terminal and the locked Exam Hall door pulse red
##   - a soft vignette over the screen (under the HUD)
## The lights are drawn at screen resolution, so they stay smooth over the pixel art.
##
## A map can set its own mood in "lighting": "ambient" and "lamp" colours,
## "lamp_energy", and "windows": "sun" (shafts of sunlight) or "space" (a faint blue glow).

const AMBIENT := Color("#8d8393")
const LAMP_SPACING := 5
## floor type -> [colour, energy] of its ceiling lamps
const LAMPS := {
	"exam": [Color("#ffb59a"), 0.26],
	"server": [Color("#9fcfff"), 0.34],
	"terrace": [Color("#fff4d8"), 0.62],
	"cafe": [Color("#ffc480"), 0.48],
	"lounge": [Color("#ffc98f"), 0.44],
	"library": [Color("#ffd49a"), 0.44],
}
const LAMP_DEFAULT := [Color("#ffe6c4"), 0.42]
const SUN := Color("#fff0c8")
const GOLD := Color("#ffd36b")
const GREEN := Color("#7fe39a")
const RED := Color("#ff5a4a")

const VIGNETTE_SHADER := """
shader_type canvas_item;
uniform float strength = 0.5;
void fragment() {
	vec2 p = (UV - 0.5) * vec2(1.0, 0.8);
	float v = smoothstep(0.32, 0.78, length(p));
	COLOR = vec4(0.06, 0.03, 0.07, v * strength);
}
"""

var main: Node
var _glow: Texture2D
var _beam: Texture2D
var _dot: Texture2D
## station cell -> [light, pulse tween]
var _station_lights := {}
var _boss_lights: Array = []


func build() -> void:
	_glow = _radial_texture()
	_beam = _beam_texture()
	_dot = _dot_texture()
	var ambient := CanvasModulate.new()
	var mood: Dictionary = main.map.get("lighting", {})
	ambient.color = Color(str(mood.get("ambient", AMBIENT.to_html(false))))
	add_child(ambient)
	_ceiling_lamps()
	_windows()
	_props()
	_vignette()


## The computer is done: its gold pulse turns into a steady green glow.
func station_done(cell: Vector2i) -> void:
	if not _station_lights.has(cell):
		return
	var parts: Array = _station_lights[cell]
	(parts[1] as Tween).kill()
	var light: PointLight2D = parts[0]
	light.color = GREEN
	light.energy = 0.7


func boss_door_opened() -> void:
	for light in _boss_lights:
		light.color = GREEN


# ---------------------------------------------------------------- lights

func _light(at: Vector2, color: Color, energy: float, radius_cells: float, texture: Texture2D = null) -> PointLight2D:
	var light := PointLight2D.new()
	light.texture = texture if texture else _glow
	light.color = color
	light.energy = energy
	light.texture_scale = radius_cells * main.TILE * 2.0 / light.texture.get_width()
	light.position = at
	# lights skip the openings to the floor below (light mask 2), so they stay dark
	light.range_item_cull_mask = 1
	add_child(light)
	return light


func _pulse(light: PointLight2D, low: float, high: float, period: float) -> Tween:
	var tween := create_tween().set_loops()
	tween.tween_property(light, "energy", high, period / 2.0).set_trans(Tween.TRANS_SINE)
	tween.tween_property(light, "energy", low, period / 2.0).set_trans(Tween.TRANS_SINE)
	return tween


func _ceiling_lamps() -> void:
	for room in main.rooms:
		var origin: Vector2i = main.levels[room.level].rect.position
		var style: Array = LAMPS.get(room.floor, LAMP_DEFAULT)
		var mood: Dictionary = main.map.get("lighting", {})
		if mood.has("lamp") and room.floor != "core":
			style = [Color(str(mood.lamp)), float(mood.get("lamp_energy", 0.45))]
		elif room.floor == "core":
			style = [Color("#6fe8f0"), 0.38]
		var placed := 0
		for cell in room.cells:
			var local: Vector2i = cell - origin
			if local.x % LAMP_SPACING == 2 and local.y % LAMP_SPACING == 2:
				_light(main._cell_center(cell), style[0], style[1], 3.6)
				placed += 1
		if placed == 0:
			_light(room.label * main.TILE, style[0], style[1], 4.0)


## Sunlight from each window: a slanted shaft on the floor below it, with dust.
func _windows() -> void:
	for y in main.grid_size.y:
		for x in main.grid_size.x:
			var cell := Vector2i(x, y)
			if main._char_at(cell) != "W" or not main._has_floor(cell + Vector2i.DOWN):
				continue
			var top := Vector2(cell.x * main.TILE + main.TILE / 2.0, (cell.y + 1) * main.TILE)
			if str(main.map.get("lighting", {}).get("windows", "sun")) == "space":
				# no sun out there: a cold glow from the stars and the planet
				_light(top + Vector2(0, 10), Color("#7fb8ff"), 0.35, 1.8)
				continue
			var light := _light(top, SUN, 0.6, 2.5, _beam)
			# the beam texture's top edge sits under the window
			light.offset = Vector2(_beam.get_width() * 0.3, _beam.get_height() / 2.0)
			_dust(top + Vector2(18, 56))


func _dust(at: Vector2) -> void:
	var dust := CPUParticles2D.new()
	dust.position = at
	dust.amount = 6
	dust.lifetime = 7.0
	dust.preprocess = 7.0
	dust.texture = _dot
	dust.emission_shape = CPUParticles2D.EMISSION_SHAPE_RECTANGLE
	dust.emission_rect_extents = Vector2(22, 44)
	dust.direction = Vector2(0.3, 1)
	dust.spread = 40.0
	dust.gravity = Vector2(0, 1.5)
	dust.initial_velocity_min = 1.0
	dust.initial_velocity_max = 4.0
	dust.color = Color(1, 0.97, 0.85, 0.55)
	dust.z_index = 2
	var fade_curve := Gradient.new()
	fade_curve.set_color(0, Color(1, 1, 1, 0))
	fade_curve.add_point(0.3, Color(1, 1, 1, 1))
	fade_curve.set_color(fade_curve.get_point_count() - 1, Color(1, 1, 1, 0))
	dust.color_ramp = fade_curve
	add_child(dust)


## Glow from things that give off light.
func _props() -> void:
	for y in main.grid_size.y:
		for x in main.grid_size.x:
			var cell := Vector2i(x, y)
			var center: Vector2 = main._cell_center(cell)
			match main._char_at(cell):
				"G":
					var tank := _light(center + Vector2(0, -6), Color("#5fe8d0"), 0.7, 1.6)
					_pulse(tank, 0.5, 0.85, 2.4 + randf())
				"R":
					_light(center + Vector2(0, -12), Color("#7fe6ec"), 0.75, 1.7)
				"H":
					_light(center + Vector2(0, -6), Color("#bff6fa"), 0.5, 1.2)
				"F", "N":
					_light(center + Vector2(0, -4), Color("#7fe6ec"), 0.3, 0.9)
				"u":
					_light(center + Vector2(0, -14), Color("#8cc8ff"), 0.45, 1.1)
				"C":
					var light := _light(center + Vector2(0, -14), GOLD, 0.8, 1.8)
					_station_lights[cell] = [light, _pulse(light, 0.45, 1.1, 1.6)]
				"B":
					var boss := _light(center + Vector2(0, -12), RED, 1.0, 2.6)
					_pulse(boss, 0.6, 1.3, 1.2)
				"L":
					var door := _light(center + Vector2(0, 10), RED, 0.7, 1.6)
					_boss_lights.append(door)
				"v":
					_light(center + Vector2(0, -8), Color("#ff9a8a"), 0.55, 1.4)
				"w", "i":
					_light(center + Vector2(0, -8), Color("#8fd0ff"), 0.4, 1.0)
				"T":
					if main._has_floor(cell + Vector2i.DOWN):
						_light(center + Vector2(0, 20), Color("#6fb6ff"), 0.6, 1.6)
				"m":
					_light(center + Vector2(0, -10), Color("#ffb070"), 0.5, 1.2)
				"k":
					if str(main._prop_tile(cell)).begins_with("desk_b"):
						_light(center + Vector2(6, -6), Color("#ffcf7a"), 0.55, 1.2)
	for esc in main.escalators:
		var middle: Vector2 = (Vector2(esc.cells[0]) + Vector2(esc.size) / 2.0) * main.TILE
		_light(middle, Color("#e8f4ff"), 0.45, 2.4)


func _vignette() -> void:
	var layer := CanvasLayer.new()
	layer.layer = 4
	add_child(layer)
	var rect := ColorRect.new()
	rect.set_anchors_preset(Control.PRESET_FULL_RECT)
	rect.mouse_filter = Control.MOUSE_FILTER_IGNORE
	var shader := Shader.new()
	shader.code = VIGNETTE_SHADER
	var material := ShaderMaterial.new()
	material.shader = shader
	rect.material = material
	layer.add_child(rect)


# ---------------------------------------------------------------- textures

## A soft round glow, bright in the middle.
func _radial_texture() -> Texture2D:
	var gradient := Gradient.new()
	gradient.set_color(0, Color(1, 1, 1, 1))
	gradient.add_point(0.35, Color(0.62, 0.62, 0.62, 1))
	gradient.add_point(0.7, Color(0.18, 0.18, 0.18, 1))
	gradient.set_color(gradient.get_point_count() - 1, Color(0, 0, 0, 1))
	var texture := GradientTexture2D.new()
	texture.gradient = gradient
	texture.fill = GradientTexture2D.FILL_RADIAL
	texture.fill_from = Vector2(0.5, 0.5)
	texture.fill_to = Vector2(1.0, 0.5)
	texture.width = 256
	texture.height = 256
	return texture


## A shaft of sunlight falling down and to the right, fading as it goes.
func _beam_texture() -> Texture2D:
	var w := 112
	var h := 176
	var image := Image.create(w, h, false, Image.FORMAT_RGBA8)
	for y in h:
		var t := float(y) / h
		var left := 10.0 + y * 0.42
		var right := left + 34.0 + y * 0.12
		for x in w:
			var edge := minf(x - left, right - x)
			var a := clampf(edge / 8.0, 0.0, 1.0) * pow(1.0 - t, 1.4) * minf(t * 6.0, 1.0)
			image.set_pixel(x, y, Color(a, a, a, 1.0))
	return ImageTexture.create_from_image(image)


func _dot_texture() -> Texture2D:
	var image := Image.create(2, 2, false, Image.FORMAT_RGBA8)
	image.fill(Color.WHITE)
	return ImageTexture.create_from_image(image)
