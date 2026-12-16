extends SceneTree
## Plays the whole building without a window: every computer, then the boss.
## The first computer is played with a mistake on purpose.
##
## Run from the project folder:
##   C:\Godot\Godot_v4.8-stable_win64_console.exe --headless --path . -s res://tools/selftest.gd
## Add `-- --map=science_lab` (or library) to test another map.

const RESULT_TIMEOUT := 20.0

var failures := 0


func _initialize() -> void:
	_run.call_deferred()


func _run() -> void:
	var main: Node = load("res://scenes/main.tscn").instantiate()
	if main.get_script() == null or not main.get_script().can_instantiate():
		print("SELFTEST FAIL: scripts/main.gd does not compile")
		quit(1)
		return
	root.add_child(main)
	await process_frame
	main._start_game()

	# every computer must be reachable from the start (the boss once its door is open)
	for cell in main.stations:
		if not main.stations[cell].boss and not _reachable(main, cell):
			_fail("computer at %s cannot be reached" % cell)

	var cells: Array = main.stations.keys().filter(func(c): return not main.stations[c].boss)
	cells.append_array(main.stations.keys().filter(func(c): return main.stations[c].boss))

	for i in cells.size():
		var cell: Vector2i = cells[i]
		var station: Dictionary = main.stations[cell]
		if station.boss:
			if not main.boss_open:
				_fail("Exam Hall still locked after every computer was done")
			elif not _reachable(main, cell):
				_fail("boss terminal cannot be reached with the door open")
		main._open_station(cell)
		var window = main.window
		var mode_name: String = window.current_mode
		# not awaited: the window frees the mode when it finishes, and an await
		# on a freed object's coroutine never returns
		window.mode_node.debug_solve(i != 0)
		var waited := 0.0
		while not window.showing_result and waited < RESULT_TIMEOUT:
			await create_timer(0.1).timeout
			waited += 0.1
		if not window.showing_result:
			_fail("%s at %s never showed its result screen" % [mode_name, cell])
			break
		print("%-12s %-10s  %d of %d right" % [station.room, mode_name, window._correct, window._total])
		if window._total <= 0:
			_fail("%s had nothing to play" % mode_name)
		window._on_continue()
		await process_frame
		if not station.done:
			_fail("%s at %s was not marked done" % [mode_name, cell])

	if main.end_layer == null:
		_fail("end screen did not show")
	print("NPCs: %d, students walking: %d, computers: %d" % [main.npcs.size(), main.crowd.walkers.size(), cells.size() - 1])
	if main.crowd.walkers.size() < main.map.get("walkers", []).size():
		_fail("only %d of the map's %d students walking" % [main.crowd.walkers.size(), main.map.get("walkers", []).size()])
	var moved := 0
	for walker in main.crowd.walkers:
		if walker.steps > 0:
			moved += 1
	if moved == 0:
		_fail("no student walked anywhere")
	print("whole building: %d of %d right" % [main.total_correct, main.total_questions])
	await _check_resume(main)
	_test_sort_rounds()
	print("SELFTEST PASS" if failures == 0 else "SELFTEST FAIL (%d)" % failures)
	quit(failures)


## A game saved halfway (as the website keeps it) comes back the same.
func _check_resume(played: Node) -> void:
	var computers: Array = played.stations.keys().filter(func(c): return not played.stations[c].boss)
	var done := []
	for cell in computers.slice(0, computers.size() - 1):
		done.append("%d,%d" % [cell.x, cell.y])
	var rows: Array = played.station_results.slice(0, computers.size() - 1)
	var spot: Vector2i = played.player_cell
	# through JSON, as it comes from the website (numbers turn into floats)
	var saved = JSON.parse_string(JSON.stringify({"done": done, "results": rows,
		"used": played.used_items.keys(), "modes": played.modes_played, "cell": [spot.x, spot.y]}))
	var again: Node = load("res://scenes/main.tscn").instantiate()
	root.add_child(again)
	await process_frame
	again.saved_progress = saved
	again._start_game()
	var want := 0
	for row in rows:
		want += int(row.correct)
	if again.computers_left() != 1:
		_fail("resumed game has %d computers left, expected 1" % again.computers_left())
	if again.total_correct != want or again.station_results.size() != rows.size():
		_fail("resumed game lost results")
	if again.player_cell != spot:
		_fail("resumed game put the player at %s, not %s" % [again.player_cell, spot])
	if again.used_items.size() != played.used_items.size():
		_fail("resumed game forgot the questions already asked")
	print("resume: %d of %d computers back, player at %s" % [done.size(), computers.size(), again.player_cell])
	again.queue_free()
	await process_frame


## Reachable from the start on foot, riding escalators between floors.
func _reachable(main: Node, station: Vector2i) -> bool:
	return main.can_reach(station)


func _fail(message: String) -> void:
	failures += 1
	print("FAIL: " + message)


## A Sort It Out round takes its bins from one category only, at most MAX_BINS.
func _test_sort_rounds() -> void:
	var builder = load("res://scripts/pack_builder.gd")
	var pack := {"items": [
		{"type": "category", "slide": 1, "groups": {"Stack": ["push", "pop"], "Queue": ["enqueue", "dequeue"]}},
		{"type": "category", "slide": 2, "groups": {"TCP": ["handshake", "ordered", "reliable"], "UDP": ["datagram", "no handshake", "fast"],
			"ICMP": ["ping"], "ARP": ["MAC lookup"]}},
	]}
	var used := {}
	for i in 2:
		var data: Dictionary = builder.mode_data(pack, "sort", used)
		var bins: Array = data.get("bins", [])
		var mixed: bool = ("Stack" in bins or "Queue" in bins) and ("TCP" in bins or "UDP" in bins)
		if bins.size() < 2 or bins.size() > builder.MAX_BINS or mixed:
			_fail("sort round %d mixes categories or has the wrong bins: %s" % [i + 1, bins])
		for key in data.get("keys", []):
			used[key] = true
	print("sort rounds: one category each")
