extends "res://scripts/modes/mode_base.gd"
## Sort It Out: a card falls down; send it to the right bin before it lands.
## Each card falls a little faster than the one before.

const START_TIME := 6.0
const MIN_TIME := 2.5
const SPEED_UP := 0.4
const DROP_HEIGHT := 90.0
const CARD_HEIGHT := 28.0

var _bins: Array = []
var _items: Array = []
var _index := 0
var _correct := 0
var _misses: Array = []
var _fall_time := START_TIME
var _active := false

var _status: Label
var _area: Control
var _card: Label
var _fall: Tween


func instructions() -> String:
	return tr("Send each card to the right bin before it lands. Keys 1-%d work too.") % _bins.size()


func start(data: Dictionary) -> void:
	_bins = data.get("bins", [])
	_items = data.get("items", [])

	_status = make_label("", 12, COLOR_DIM)
	add_child(_status)

	_area = Control.new()
	_area.custom_minimum_size = Vector2(0, DROP_HEIGHT + CARD_HEIGHT + 4)
	_area.clip_contents = true
	add_child(_area)
	var floor_line := ColorRect.new()
	floor_line.color = Color("#d9534f")
	floor_line.anchor_left = 0.0
	floor_line.anchor_right = 1.0
	floor_line.anchor_top = 1.0
	floor_line.anchor_bottom = 1.0
	floor_line.offset_top = -2
	_area.add_child(floor_line)

	_card = make_label("", 14)
	_card.horizontal_alignment = HORIZONTAL_ALIGNMENT_CENTER
	_card.vertical_alignment = VERTICAL_ALIGNMENT_CENTER
	var style := StyleBoxFlat.new()
	style.bg_color = Color("#2b3542")
	style.border_color = COLOR_ACCENT
	style.set_border_width_all(2)
	style.set_corner_radius_all(4)
	_card.add_theme_stylebox_override("normal", style)
	_card.anchor_left = 0.2
	_card.anchor_right = 0.8
	_card.offset_bottom = CARD_HEIGHT
	_area.add_child(_card)

	var bin_row := HBoxContainer.new()
	bin_row.add_theme_constant_override("separation", 8)
	add_child(bin_row)
	for i in _bins.size():
		var bin := make_button("%d.  %s" % [i + 1, _bins[i]], 14)
		bin.custom_minimum_size.y = 36
		bin.size_flags_horizontal = Control.SIZE_EXPAND_FILL
		bin.pressed.connect(_on_bin.bind(i))
		bin_row.add_child(bin)

	if _items.is_empty():
		finish.call_deferred(0, 0, [])
		return
	_next_card.call_deferred()


func _next_card() -> void:
	if _index >= _items.size():
		finish(_correct, _items.size(), _misses)
		return
	_card.text = str(_items[_index].text)
	_card.modulate = Color.WHITE
	_card.position.y = 0
	_status.text = tr("Card %d of %d") % [_index + 1, _items.size()]
	_active = true
	_fall = create_tween()
	_fall.tween_property(_card, "position:y", DROP_HEIGHT, _fall_time)
	_fall.finished.connect(_on_landed)


func _on_landed() -> void:
	if _active:
		_resolve(-1)


func _on_bin(i: int) -> void:
	if _active:
		_resolve(i)


func _unhandled_input(event: InputEvent) -> void:
	if not _active or not event is InputEventKey or not event.pressed or event.echo:
		return
	var n: int = event.keycode - KEY_1
	if n >= 0 and n < _bins.size():
		get_viewport().set_input_as_handled()
		_resolve(n)


## choice: bin index, or -1 when the card landed.
func _resolve(choice: int) -> void:
	_active = false
	if _fall:
		_fall.kill()
	var item: Dictionary = _items[_index]
	if choice == _bins.find(item.bin):
		_correct += 1
		_card.modulate = COLOR_OK
		_status.text = tr("Right: %s") % item.bin
		sfx("correct")
	else:
		_card.modulate = COLOR_BAD
		var reason := tr("Too slow!") if choice == -1 else tr("Wrong bin.")
		_status.text = tr("%s It goes in %s.") % [reason, item.bin]
		_misses.append({"text": "%s -> %s" % [item.text, item.bin], "slide": int(item.get("slide", 0))})
		sfx("wrong")
	_index += 1
	_fall_time = maxf(MIN_TIME, _fall_time - SPEED_UP)
	await get_tree().create_timer(0.7).timeout
	if is_inside_tree():
		_next_card()


func debug_solve(perfect: bool) -> void:
	var made_mistake := false
	while _index < _items.size() and is_inside_tree():
		if _active:
			var right := _bins.find(_items[_index].bin)
			if not perfect and not made_mistake:
				made_mistake = true
				_resolve((right + 1) % _bins.size())
			else:
				_resolve(right)
		await get_tree().create_timer(0.1).timeout
