extends CanvasLayer
## Quiz window that opens when the player uses a computer.
## Multiple choice for now; Term Match, Order Up and the other modes plug in here later.

signal finished(correct: int, total: int)

const COLOR_OK := Color("#7fd18b")
const COLOR_BAD := Color("#e57b6f")
const COLOR_ACCENT := Color("#5fa8d3")

var _title: Label
var _progress: Label
var _hp_bar: ProgressBar
var _question: Label
var _options: VBoxContainer
var _feedback: Label
var _next: Button

var _questions: Array = []
var _index := 0
var _correct := 0
var _boss := false
var _showing_result := false


func _ready() -> void:
	layer = 10
	visible = false
	_build()


func open(title: String, questions: Array, boss: bool) -> void:
	_title.text = title
	_questions = questions
	_index = 0
	_correct = 0
	_boss = boss
	_hp_bar.visible = boss
	_hp_bar.max_value = maxi(questions.size(), 1)
	_hp_bar.value = _hp_bar.max_value
	visible = true
	if _questions.is_empty():
		_show_result()
	else:
		_show_question()


func _build() -> void:
	var dim := ColorRect.new()
	dim.color = Color(0, 0, 0, 0.55)
	dim.set_anchors_preset(Control.PRESET_FULL_RECT)
	dim.mouse_filter = Control.MOUSE_FILTER_STOP
	add_child(dim)

	var center := CenterContainer.new()
	center.set_anchors_preset(Control.PRESET_FULL_RECT)
	add_child(center)

	var panel := PanelContainer.new()
	panel.custom_minimum_size = Vector2(440, 0)
	var style := StyleBoxFlat.new()
	style.bg_color = Color("#1d2430")
	style.border_color = COLOR_ACCENT
	style.set_border_width_all(2)
	style.set_corner_radius_all(6)
	style.set_content_margin_all(14)
	panel.add_theme_stylebox_override("panel", style)
	center.add_child(panel)

	var box := VBoxContainer.new()
	box.add_theme_constant_override("separation", 8)
	panel.add_child(box)

	var header := HBoxContainer.new()
	box.add_child(header)
	_title = _make_label(15, COLOR_ACCENT)
	_title.size_flags_horizontal = Control.SIZE_EXPAND_FILL
	header.add_child(_title)
	_progress = _make_label(12, Color("#9aa7b4"))
	header.add_child(_progress)

	_hp_bar = ProgressBar.new()
	_hp_bar.show_percentage = false
	_hp_bar.custom_minimum_size = Vector2(0, 8)
	var fill := StyleBoxFlat.new()
	fill.bg_color = Color("#d9534f")
	_hp_bar.add_theme_stylebox_override("fill", fill)
	box.add_child(_hp_bar)

	_question = _make_label(14, Color.WHITE)
	_question.autowrap_mode = TextServer.AUTOWRAP_WORD_SMART
	box.add_child(_question)

	_options = VBoxContainer.new()
	_options.add_theme_constant_override("separation", 6)
	box.add_child(_options)

	_feedback = _make_label(12, Color.WHITE)
	_feedback.autowrap_mode = TextServer.AUTOWRAP_WORD_SMART
	box.add_child(_feedback)

	_next = Button.new()
	_next.pressed.connect(_on_next)
	box.add_child(_next)


func _make_label(size: int, color: Color) -> Label:
	var label := Label.new()
	label.add_theme_font_size_override("font_size", size)
	label.add_theme_color_override("font_color", color)
	return label


func _show_question() -> void:
	_showing_result = false
	_clear_options()
	var q: Dictionary = _questions[_index]
	_progress.text = "%d / %d" % [_index + 1, _questions.size()]
	_question.text = q.question
	_feedback.text = ""
	_next.visible = false
	for option in q.options:
		var button := Button.new()
		button.text = str(option)
		button.autowrap_mode = TextServer.AUTOWRAP_WORD_SMART
		button.pressed.connect(_on_answer.bind(button, str(option)))
		_options.add_child(button)
	_options.get_child(0).call_deferred("grab_focus")


func _on_answer(button: Button, choice: String) -> void:
	var q: Dictionary = _questions[_index]
	var answer := str(q.answer)
	for child in _options.get_children():
		child.disabled = true
		if child.text == answer:
			child.modulate = COLOR_OK
	if choice == answer:
		_correct += 1
		_feedback.text = "Correct!"
		_feedback.modulate = COLOR_OK
		if _boss:
			_hp_bar.value -= 1
	else:
		button.modulate = COLOR_BAD
		_feedback.text = "Not quite. Answer: %s  -  see slide %d" % [answer, q.slide]
		_feedback.modulate = COLOR_BAD
	_next.text = "Next" if _index < _questions.size() - 1 else "Finish"
	_next.visible = true
	_next.grab_focus()


func _on_next() -> void:
	if _showing_result:
		visible = false
		finished.emit(_correct, _questions.size())
		return
	_index += 1
	if _index < _questions.size():
		_show_question()
	else:
		_show_result()


func _show_result() -> void:
	_showing_result = true
	_clear_options()
	_progress.text = ""
	_question.text = "You got %d of %d right." % [_correct, _questions.size()]
	if _boss:
		var won := _correct * 2 >= _questions.size()
		_feedback.text = "Boss defeated!" if won else "The boss survived. Review the slides and try again."
	else:
		_feedback.text = "The door to the next lab is open."
	_feedback.modulate = Color.WHITE
	_next.text = "Continue"
	_next.visible = true
	_next.grab_focus()


func _clear_options() -> void:
	for child in _options.get_children():
		_options.remove_child(child)
		child.queue_free()
