extends "res://scripts/modes/mode_base.gd"
## Multiple choice. With "boss": true in the data it becomes the Boss Fight:
## right answers damage the boss, wrong ones cost a heart, and three right
## answers in a row charge a double-damage special attack.

const HEART := preload("res://assets/ui/heart.png")
const HEART_EMPTY := preload("res://assets/ui/heart_empty.png")
const MAX_HEARTS := 3
const STREAK_FOR_SPECIAL := 3

var _questions: Array = []
var _index := 0
var _correct := 0
var _answered := 0
var _misses: Array = []
var _boss := false
var _boss_hp := 0
var _hearts := MAX_HEARTS
var _streak := 0
var _answered_current := false

var _boss_bar: ProgressBar
var _hearts_box: HBoxContainer
var _progress: Label
var _question: Label
var _options: VBoxContainer
var _feedback: Label
var _next: Button


func instructions() -> String:
	if _boss:
		return tr("Right answers hit the boss, wrong ones cost a heart. %d in a row: double damage.") % STREAK_FOR_SPECIAL
	return "Pick the right answer."


func start(data: Dictionary) -> void:
	_questions = data.get("questions", [])
	_boss = data.get("boss", false)
	_boss_hp = _questions.size()

	if _boss:
		var row := HBoxContainer.new()
		row.add_theme_constant_override("separation", 8)
		var boss_label := make_label("BOSS", 12, COLOR_BAD)
		boss_label.autowrap_mode = TextServer.AUTOWRAP_OFF
		row.add_child(boss_label)
		_boss_bar = make_bar(maxi(_boss_hp, 1), Color("#d9534f"))
		_boss_bar.size_flags_vertical = Control.SIZE_SHRINK_CENTER
		row.add_child(_boss_bar)
		_hearts_box = HBoxContainer.new()
		row.add_child(_hearts_box)
		add_child(row)
		_update_hearts()

	_progress = make_label("", 11, COLOR_DIM)
	add_child(_progress)
	_question = make_label("", 14)
	add_child(_question)
	_options = VBoxContainer.new()
	_options.add_theme_constant_override("separation", 5)
	add_child(_options)
	_feedback = make_label("", 12)
	add_child(_feedback)
	_next = make_button("Next")
	_next.pressed.connect(_on_next)
	add_child(_next)

	if _questions.is_empty():
		finish.call_deferred(0, 0, [])
		return
	_show_question()


func _update_hearts() -> void:
	clear(_hearts_box)
	for i in MAX_HEARTS:
		var heart := TextureRect.new()
		heart.texture = HEART if i < _hearts else HEART_EMPTY
		heart.custom_minimum_size = Vector2(14, 14)
		heart.expand_mode = TextureRect.EXPAND_IGNORE_SIZE
		heart.stretch_mode = TextureRect.STRETCH_KEEP_ASPECT_CENTERED
		_hearts_box.add_child(heart)


func _show_question() -> void:
	_answered_current = false
	clear(_options)
	var q: Dictionary = _questions[_index]
	_progress.text = tr("Question %d of %d") % [_index + 1, _questions.size()]
	_question.text = str(q.question)
	_feedback.text = ""
	_next.visible = false
	for option in q.options:
		var button := make_button(str(option))
		button.pressed.connect(_on_answer.bind(button, str(option)))
		_options.add_child(button)
	focus_later(_options.get_child(0))


func _on_answer(button: Button, choice: String) -> void:
	if _answered_current:
		return
	_answered_current = true
	_answered += 1
	var q: Dictionary = _questions[_index]
	var answer := str(q.answer)
	for child in _options.get_children():
		child.disabled = true
		if child.text == answer:
			child.modulate = COLOR_OK

	if choice == answer:
		_correct += 1
		_streak += 1
		_feedback.modulate = COLOR_OK
		if _boss:
			var damage := 1
			if _streak >= STREAK_FOR_SPECIAL:
				damage = 2
				_streak = 0
				_feedback.text = "Special attack! Double damage."
			else:
				_feedback.text = "Hit!"
			_boss_hp = maxi(_boss_hp - damage, 0)
			_boss_bar.value = _boss_hp
			sfx("hit")
		else:
			_feedback.text = "Correct!"
			sfx("correct")
	else:
		_streak = 0
		button.modulate = COLOR_BAD
		_misses.append({"text": answer, "slide": int(q.get("slide", 0))})
		_feedback.text = tr("Not quite. Answer: %s  -  see slide %d") % [answer, int(q.get("slide", 0))]
		_feedback.modulate = COLOR_BAD
		if _boss:
			_hearts -= 1
			_update_hearts()
			shake()
			sfx("hurt")
		else:
			sfx("wrong")

	_next.text = "Finish" if _is_over() else "Next"
	_next.visible = true
	_next.grab_focus()


func _is_over() -> bool:
	if _boss and (_boss_hp <= 0 or _hearts <= 0):
		return true
	return _index >= _questions.size() - 1


func _on_next() -> void:
	if _is_over():
		_end()
	else:
		_index += 1
		_show_question()


func _end() -> void:
	if _boss:
		# a boss with nothing to ask has no health to take away: that counts as a win
		won = _boss_hp <= 0
		if won:
			result_note = "Boss defeated!"
		elif _hearts <= 0:
			result_note = "Out of hearts. Review the slides below and try again."
		else:
			result_note = "The boss is still standing. Review the slides below."
	finish(_correct, _answered, _misses)


func debug_solve(perfect: bool) -> void:
	var made_mistake := false
	while not _questions.is_empty():
		var q: Dictionary = _questions[_index]
		var answer := str(q.answer)
		var pick := answer
		if not perfect and not made_mistake:
			for option in q.options:
				if str(option) != answer:
					pick = str(option)
					break
			made_mistake = true
		for child in _options.get_children():
			if child.text == pick:
				_on_answer(child, pick)
				break
		var over := _is_over()
		_on_next()
		if over:
			return
