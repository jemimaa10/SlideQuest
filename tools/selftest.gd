extends SceneTree
## Plays the whole building without a window: every computer, then the boss.
## The first computer is played with a mistake on purpose.
##
## Run from the project folder:
##   C:\Godot\Godot_v4.8-stable_win64_console.exe --headless --path . -s res://tools/selftest.gd

const RESULT_TIMEOUT := 20.0

var failures := 0


func _initialize() -> void:
	_run.call_deferred()


func _run() -> void:
	var main: Node = load("res://scenes/main.tscn").instantiate()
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
	print("NPCs: %d, computers: %d" % [main.npcs.size(), cells.size() - 1])
	print("whole building: %d of %d right" % [main.total_correct, main.total_questions])
	print("SELFTEST PASS" if failures == 0 else "SELFTEST FAIL (%d)" % failures)
	quit(failures)


func _reachable(main: Node, station: Vector2i) -> bool:
	for d in main.DIRS:
		var next: Vector2i = station + d
		if main._walkable(next) and (next == main.player_cell or not main.astar.get_id_path(main.player_cell, next).is_empty()):
			return true
	return false


func _fail(message: String) -> void:
	failures += 1
	print("FAIL: " + message)
