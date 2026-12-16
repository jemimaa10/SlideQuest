extends "res://scripts/modes/mode_base.gd"
## Term Match: tap a term, then its definition, before the timer runs out.
## Wrong pairs cost time.

const TIME_LIMIT := 60.0
const PENALTY := 5.0

var _pairs: Array = []
var _time_left := TIME_LIMIT
var _running := false
var _matched := 0
## term -> slide, for terms paired wrong at least once or never matched
var _missed := {}
var _picked_term: Button
var _picked_def: Button

var _timer_bar: ProgressBar
var _terms_box: VBoxContainer
var _defs_box: VBoxContainer


func instructions() -> String:
	return tr("Tap a term, then its definition. Wrong pairs cost %d seconds.") % int(PENALTY)


func start(data: Dictionary) -> void:
	_pairs = data.get("pairs", [])
	_timer_bar = make_bar(TIME_LIMIT, COLOR_PICK)
	add_child(_timer_bar)

	var columns := HBoxContainer.new()
	columns.add_theme_constant_override("separation", 10)
	add_child(columns)
	_terms_box = VBoxContainer.new()
	_terms_box.custom_minimum_size.x = 120
	_terms_box.add_theme_constant_override("separation", 5)
	columns.add_child(_terms_box)
	_defs_box = VBoxContainer.new()
	_defs_box.size_flags_horizontal = Control.SIZE_EXPAND_FILL
	_defs_box.add_theme_constant_override("separation", 5)
	columns.add_child(_defs_box)

	for i in _pairs.size():
		var term := make_button(str(_pairs[i].term), 13)
		term.set_meta("pair", i)
		term.size_flags_vertical = Control.SIZE_EXPAND_FILL
		term.pressed.connect(_on_term.bind(term))
		_terms_box.add_child(term)
	var order := range(_pairs.size())
	order.shuffle()
	for i in order:
		var definition := make_button(str(_pairs[i].definition), 11)
		definition.set_meta("pair", i)
		definition.pressed.connect(_on_definition.bind(definition))
		_defs_box.add_child(definition)

	if _pairs.is_empty():
		finish.call_deferred(0, 0, [])
		return
	_running = true


func _process(delta: float) -> void:
	if not _running:
		return
	_time_left -= delta
	_timer_bar.value = _time_left
	if _time_left <= 0.0:
		_end()


func _on_term(button: Button) -> void:
	if not _running or button.disabled:
		return
	if _picked_term:
		_picked_term.modulate = Color.WHITE
	_picked_term = button
	button.modulate = COLOR_PICK
	sfx("select")
	_try_match()


func _on_definition(button: Button) -> void:
	if not _running or button.disabled:
		return
	if _picked_def:
		_picked_def.modulate = Color.WHITE
	_picked_def = button
	button.modulate = COLOR_PICK
	sfx("select")
	_try_match()


func _try_match() -> void:
	if not _picked_term or not _picked_def:
		return
	var term := _picked_term
	var definition := _picked_def
	_picked_term = null
	_picked_def = null
	if term.get_meta("pair") == definition.get_meta("pair"):
		for button in [term, definition]:
			button.disabled = true
			button.modulate = COLOR_OK
		_matched += 1
		sfx("correct")
		if _matched == _pairs.size():
			_end()
	else:
		var pair: Dictionary = _pairs[term.get_meta("pair")]
		_missed[pair.term] = int(pair.get("slide", 0))
		_time_left -= PENALTY
		sfx("wrong")
		shake()
		for button in [term, definition]:
			button.modulate = COLOR_BAD
			var tween := create_tween()
			tween.tween_interval(0.35)
			tween.tween_property(button, "modulate", Color.WHITE, 0.15)


func _end() -> void:
	if not _running:
		return
	_running = false
	for term in _terms_box.get_children():
		if not term.disabled:
			var pair: Dictionary = _pairs[term.get_meta("pair")]
			_missed[pair.term] = int(pair.get("slide", 0))
	if _time_left <= 0.0:
		result_note = "Time's up!"
	var misses := []
	for term in _missed:
		misses.append({"text": term, "slide": _missed[term]})
	finish(_pairs.size() - _missed.size(), _pairs.size(), misses)


func debug_solve(perfect: bool) -> void:
	var terms := _terms_box.get_children()
	var definitions := _defs_box.get_children()
	if not perfect and terms.size() > 1:
		for definition in definitions:
			if definition.get_meta("pair") != terms[0].get_meta("pair"):
				_on_term(terms[0])
				_on_definition(definition)
				break
	for term in terms:
		if term.disabled:
			continue
		for definition in definitions:
			if definition.get_meta("pair") == term.get_meta("pair"):
				_on_term(term)
				_on_definition(definition)
				break
