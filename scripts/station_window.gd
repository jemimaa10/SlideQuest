extends CanvasLayer
## Window that opens when the player uses a computer. It hosts one game mode
## (scripts/modes/) and shows the result screen afterwards: stars, score and
## a "see slide N" list of what was missed.

signal finished(correct: int, total: int)

const PackBuilder := preload("res://scripts/pack_builder.gd")
const MODES := {
	"mcq": preload("res://scripts/modes/mcq_mode.gd"),
	"boss": preload("res://scripts/modes/mcq_mode.gd"),
	"term_match": preload("res://scripts/modes/term_match_mode.gd"),
	"order_up": preload("res://scripts/modes/order_up_mode.gd"),
	"sort": preload("res://scripts/modes/sort_mode.gd"),
}
const STAR := preload("res://assets/ui/star.png")
const STAR_EMPTY := preload("res://assets/ui/star_empty.png")
const COLOR_ACCENT := Color("#5fa8d3")
const COLOR_DIM := Color("#9aa7b4")
const MAX_MISSES_SHOWN := 4

## Set by main: the shared sound player (scripts/sfx.gd).
var sfx: Node
## Phone or tablet: every button in the window is made tall enough for a finger.
var touch := false
var mode_node: Control
var current_mode := ""
var showing_result := false

var _panel: PanelContainer
var _title: Label
var _hint: Label
var _content: VBoxContainer
## What the last game got wrong, [{"text", "slide"}], for main.gd to send with the result.
var last_misses: Array = []
var _correct := 0
var _total := 0
var _shake: Tween


const TOUCH_BUTTON_HEIGHT := 34.0


func _ready() -> void:
	layer = 10
	visible = false
	_build()
	get_tree().node_added.connect(_on_node_added)


## Buttons come and go as the modes run (a new question, the result screen).
func _on_node_added(node: Node) -> void:
	if touch and node is Button and is_ancestor_of(node):
		var button := node as Button
		button.custom_minimum_size.y = maxf(button.custom_minimum_size.y, TOUCH_BUTTON_HEIGHT)


func open(title: String, mode: String, data: Dictionary) -> void:
	_title.text = title
	_clear_content()
	showing_result = false
	current_mode = mode
	mode_node = MODES[mode].new()
	mode_node.host = self
	mode_node.done.connect(_on_mode_done)
	_content.add_child(mode_node)
	visible = true
	mode_node.start(data)
	_hint.text = mode_node.instructions()
	_hint.visible = _hint.text != ""


func play_sfx(sound: String) -> void:
	if sfx:
		sfx.play(sound)


func shake() -> void:
	if _shake:
		_shake.kill()
	_panel.pivot_offset = _panel.size / 2.0
	_shake = create_tween()
	for angle in [-1.5, 1.5, -1.0, 0.0]:
		_shake.tween_property(_panel, "rotation_degrees", angle, 0.04)


func _build() -> void:
	var dim := ColorRect.new()
	dim.color = Color(0, 0, 0, 0.6)
	dim.set_anchors_preset(Control.PRESET_FULL_RECT)
	dim.mouse_filter = Control.MOUSE_FILTER_STOP
	add_child(dim)

	var center := CenterContainer.new()
	center.set_anchors_preset(Control.PRESET_FULL_RECT)
	add_child(center)

	_panel = PanelContainer.new()
	_panel.custom_minimum_size = Vector2(470, 0)
	var style := StyleBoxFlat.new()
	style.bg_color = Color("#1d2430")
	style.border_color = COLOR_ACCENT
	style.set_border_width_all(2)
	style.set_corner_radius_all(6)
	style.set_content_margin_all(12)
	_panel.add_theme_stylebox_override("panel", style)
	center.add_child(_panel)

	var box := VBoxContainer.new()
	box.add_theme_constant_override("separation", 6)
	_panel.add_child(box)

	_title = _label(15, COLOR_ACCENT)
	box.add_child(_title)
	_hint = _label(11, COLOR_DIM)
	box.add_child(_hint)
	_content = VBoxContainer.new()
	box.add_child(_content)


func _label(size: int, color: Color) -> Label:
	var label := Label.new()
	label.autowrap_mode = TextServer.AUTOWRAP_WORD_SMART
	label.add_theme_font_size_override("font_size", size)
	label.add_theme_color_override("font_color", color)
	return label


func _clear_content() -> void:
	for child in _content.get_children():
		_content.remove_child(child)
		child.queue_free()


func _on_mode_done(correct: int, total: int, misses: Array) -> void:
	_correct = correct
	_total = total
	last_misses = misses.duplicate()
	# the mode emitted this signal, so free it after the signal returns
	_show_result.call_deferred(misses, mode_node.result_note)


func _show_result(misses: Array, note: String) -> void:
	_clear_content()
	mode_node = null
	showing_result = true
	_hint.visible = false

	var stars := HBoxContainer.new()
	stars.alignment = BoxContainer.ALIGNMENT_CENTER
	var earned := PackBuilder.stars_for(_correct, _total)
	for i in 3:
		var star := TextureRect.new()
		star.texture = STAR if i < earned else STAR_EMPTY
		star.custom_minimum_size = Vector2(28, 28)
		star.expand_mode = TextureRect.EXPAND_IGNORE_SIZE
		star.stretch_mode = TextureRect.STRETCH_KEEP_ASPECT_CENTERED
		stars.add_child(star)
	_content.add_child(stars)

	var score := _label(16, Color.WHITE)
	score.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
	score.text = tr("%d of %d right") % [_correct, _total]
	_content.add_child(score)

	if note != "":
		var note_label := _label(13, Color("#e3b341"))
		note_label.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
		note_label.text = note
		_content.add_child(note_label)

	if not misses.is_empty():
		var review := _label(12, COLOR_DIM)
		var lines := [tr("Review these slides:")]
		for miss in misses.slice(0, MAX_MISSES_SHOWN):
			lines.append(tr("  %s  -  see slide %d") % [miss.text, miss.slide])
		if misses.size() > MAX_MISSES_SHOWN:
			lines.append(tr("  ...and %d more") % (misses.size() - MAX_MISSES_SHOWN))
		review.text = "\n".join(lines)
		_content.add_child(review)

	var next := Button.new()
	next.text = "Continue"
	next.pressed.connect(_on_continue)
	_content.add_child(next)
	next.grab_focus.call_deferred()
	play_sfx("win" if earned == 3 else "correct")


func _on_continue() -> void:
	visible = false
	showing_result = false
	_clear_content()
	finished.emit(_correct, _total)
