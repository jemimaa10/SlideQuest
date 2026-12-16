extends Node
## Sound: short effects (a few players so they can overlap), quiet footsteps, and
## a music loop per map. Whether music plays is remembered between games
## (user://settings.cfg, which the browser keeps in its storage).

const SOUNDS := {
	"select": preload("res://assets/sfx/select.wav"),
	"correct": preload("res://assets/sfx/correct.wav"),
	"wrong": preload("res://assets/sfx/wrong.wav"),
	"hit": preload("res://assets/sfx/hit.wav"),
	"hurt": preload("res://assets/sfx/hurt.wav"),
	"door": preload("res://assets/sfx/door.wav"),
	"win": preload("res://assets/sfx/win.wav"),
	"step": preload("res://assets/sfx/step.wav"),
}
const MUSIC := {
	"campus": preload("res://assets/sfx/music_campus.wav"),
	"lab": preload("res://assets/sfx/music_lab.wav"),
}
const SETTINGS_PATH := "user://settings.cfg"
const MUSIC_DB := -14.0

var music_on := true
var _players: Array[AudioStreamPlayer] = []
var _steps: AudioStreamPlayer
var _music: AudioStreamPlayer


func _ready() -> void:
	for i in 4:
		var player := AudioStreamPlayer.new()
		player.volume_db = -8.0
		add_child(player)
		_players.append(player)
	_steps = AudioStreamPlayer.new()
	_steps.stream = SOUNDS.step
	_steps.volume_db = -16.0
	add_child(_steps)
	_music = AudioStreamPlayer.new()
	_music.volume_db = MUSIC_DB
	_music.finished.connect(func(): if music_on: _music.play())
	add_child(_music)
	var settings := ConfigFile.new()
	if settings.load(SETTINGS_PATH) == OK:
		music_on = bool(settings.get_value("sound", "music", true))


func play(sound: String) -> void:
	if not SOUNDS.has(sound):
		return
	var player := _players[0]
	for p in _players:
		if not p.playing:
			player = p
			break
	player.stream = SOUNDS[sound]
	player.play()


## A footstep, a little higher or lower each time so it does not sound like a machine.
func step() -> void:
	_steps.pitch_scale = randf_range(0.85, 1.15)
	_steps.play()


## Start the map's music (after a click: browsers only allow sound after one).
func play_music(name: String) -> void:
	_music.stream = MUSIC.get(name, MUSIC.campus)
	if music_on:
		_music.play()


func set_music(on: bool) -> void:
	music_on = on
	if on and _music.stream and not _music.playing:
		_music.play()
	elif not on:
		_music.stop()
	var settings := ConfigFile.new()
	settings.load(SETTINGS_PATH)
	settings.set_value("sound", "music", on)
	settings.save(SETTINGS_PATH)
