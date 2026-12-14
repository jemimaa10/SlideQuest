extends Node
## Plays the short sound effects. A few players so sounds can overlap.

const SOUNDS := {
	"select": preload("res://assets/sfx/select.wav"),
	"correct": preload("res://assets/sfx/correct.wav"),
	"wrong": preload("res://assets/sfx/wrong.wav"),
	"hit": preload("res://assets/sfx/hit.wav"),
	"hurt": preload("res://assets/sfx/hurt.wav"),
	"door": preload("res://assets/sfx/door.wav"),
	"win": preload("res://assets/sfx/win.wav"),
}

var _players: Array[AudioStreamPlayer] = []


func _ready() -> void:
	for i in 4:
		var player := AudioStreamPlayer.new()
		player.volume_db = -8.0
		add_child(player)
		_players.append(player)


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
