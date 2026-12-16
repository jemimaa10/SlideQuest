extends "res://scripts/modes/mode_base.gd"
## Order Up: the steps of a process come shuffled. Tap two steps to swap them,
## then Check. Score counts the steps in the right place at the first check.

var _sequences: Array = []
var _seq_index := 0
var _order: Array = []
var _picked := -1
var _swaps := 0
var _checked_once := false
var _locked := false
var _correct := 0
var _total := 0
var _misses: Array = []

var _title: Label
var _rows: VBoxContainer
var _status: Label
var _check: Button


func instructions() -> String:
	return "Tap two steps to swap them. When the order looks right, press Check."


func start(data: Dictionary) -> void:
	_sequences = data.get("sequences", [])
	_title = make_label("", 14)
	add_child(_title)
	_rows = VBoxContainer.new()
	_rows.add_theme_constant_override("separation", 5)
	add_child(_rows)
	_status = make_label("", 12, COLOR_DIM)
	add_child(_status)
	_check = make_button("Check")
	_check.pressed.connect(_on_check)
	add_child(_check)
	if _sequences.is_empty():
		finish.call_deferred(0, 0, [])
		return
	_load_sequence()


func _load_sequence() -> void:
	var seq: Dictionary = _sequences[_seq_index]
	var steps: Array = seq.steps
	_title.text = tr("Put in order: %s") % seq.title
	_order = steps.duplicate()
	while _order == steps:
		_order.shuffle()
	_picked = -1
	_swaps = 0
	_checked_once = false
	_locked = false
	_check.disabled = false
	_status.text = tr("Sequence %d of %d") % [_seq_index + 1, _sequences.size()]
	_draw_rows()


func _draw_rows(marks: Array = []) -> void:
	clear(_rows)
	for i in _order.size():
		var row := make_button("%d.  %s" % [i + 1, _order[i]], 13)
		row.alignment = HORIZONTAL_ALIGNMENT_LEFT
		row.pressed.connect(_on_row.bind(i))
		if i == _picked:
			row.modulate = COLOR_PICK
		elif i < marks.size():
			row.modulate = COLOR_OK if marks[i] else COLOR_BAD
		_rows.add_child(row)


func _on_row(i: int) -> void:
	if _locked:
		return
	if _picked == -1:
		_picked = i
	elif _picked == i:
		_picked = -1
	else:
		var moved = _order[i]
		_order[i] = _order[_picked]
		_order[_picked] = moved
		_picked = -1
		_swaps += 1
	sfx("select")
	_draw_rows()


func _on_check() -> void:
	if _locked:
		return
	var seq: Dictionary = _sequences[_seq_index]
	var steps: Array = seq.steps
	var marks := []
	var right := 0
	for i in steps.size():
		var ok: bool = _order[i] == steps[i]
		marks.append(ok)
		if ok:
			right += 1
	if not _checked_once:
		_checked_once = true
		_correct += right
		_total += steps.size()
		if right < steps.size():
			_misses.append({"text": str(seq.title), "slide": int(seq.get("slide", 0))})
	_picked = -1
	_draw_rows(marks)

	if right < steps.size():
		sfx("wrong")
		shake()
		_status.text = tr("%d of %d in the right place. Keep swapping.") % [right, steps.size()]
		return

	sfx("correct")
	_locked = true
	_check.disabled = true
	_status.text = tr("In order after 1 swap!") if _swaps == 1 else tr("In order after %d swaps!") % _swaps
	await get_tree().create_timer(0.9).timeout
	if not is_inside_tree():
		return
	_seq_index += 1
	if _seq_index < _sequences.size():
		_load_sequence()
	else:
		finish(_correct, _total, _misses)


func debug_solve(perfect: bool) -> void:
	while _seq_index < _sequences.size() and is_inside_tree():
		var current := _seq_index
		if not perfect and not _checked_once:
			_on_check()
		_order = _sequences[_seq_index].steps.duplicate()
		_on_check()
		while _seq_index == current and is_inside_tree():
			await get_tree().create_timer(0.2).timeout
