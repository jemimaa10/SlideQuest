extends VBoxContainer
## Base for the game modes shown inside the station window (scripts/station_window.gd).
## A mode builds its own controls in start(), plays, then calls finish().

signal done(correct: int, total: int, misses: Array)

const COLOR_OK := Color("#7fd18b")
const COLOR_BAD := Color("#e57b6f")
const COLOR_PICK := Color("#e3b341")
const COLOR_DIM := Color("#9aa7b4")
const COLOR_ACCENT := Color("#5fa8d3")

## The station window: play_sfx(name) and shake().
var host: Node
## Optional line for the result screen, e.g. "Boss defeated!".
var result_note := ""
## False when the round was lost (only the boss can be lost); read by main.gd.
var won := true


func _init() -> void:
	add_theme_constant_override("separation", 6)


func start(_data: Dictionary) -> void:
	pass


func instructions() -> String:
	return ""


## Test hook for tools/selftest.gd: play the mode to the end.
## `perfect` false makes at least one mistake.
func debug_solve(_perfect: bool) -> void:
	pass


## misses: [{"text": String, "slide": int}] for the "see slide N" list.
func finish(correct: int, total: int, misses: Array) -> void:
	done.emit(correct, total, misses)


func sfx(sound: String) -> void:
	if host:
		host.play_sfx(sound)


func shake() -> void:
	if host:
		host.shake()


func make_label(text: String, size: int, color := Color.WHITE) -> Label:
	var label := Label.new()
	label.text = text
	label.autowrap_mode = TextServer.AUTOWRAP_WORD_SMART
	label.add_theme_font_size_override("font_size", size)
	label.add_theme_color_override("font_color", color)
	return label


func make_button(text: String, size := 13) -> Button:
	var button := Button.new()
	button.text = text
	button.autowrap_mode = TextServer.AUTOWRAP_WORD_SMART
	button.add_theme_font_size_override("font_size", size)
	return button


func make_bar(max_value: float, color: Color) -> ProgressBar:
	var bar := ProgressBar.new()
	bar.max_value = max_value
	bar.value = max_value
	bar.show_percentage = false
	bar.custom_minimum_size = Vector2(0, 8)
	bar.size_flags_horizontal = Control.SIZE_EXPAND_FILL
	var fill := StyleBoxFlat.new()
	fill.bg_color = color
	bar.add_theme_stylebox_override("fill", fill)
	return bar


## Focus a control on the next frame, if it is still on screen by then.
func focus_later(control: Control) -> void:
	(func():
		if is_instance_valid(control) and control.is_inside_tree():
			control.grab_focus()
	).call_deferred()


func clear(container: Node) -> void:
	for child in container.get_children():
		container.remove_child(child)
		child.queue_free()
