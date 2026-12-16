extends RefCounted
## Turns a game pack (the JSON contract with the slide pipeline) into the data
## each game mode plays. mode_data() returns {} when the pack has too little
## content for a mode, so the caller can fall back to multiple choice.

const TERM_MATCH_PAIRS := 4
const MCQ_QUESTIONS := 4
const BOSS_QUESTIONS := 8
const SORT_CARDS := 8
const MAX_BINS := 3
## A computer asks at least this many; when fewer fresh questions are left it
## asks fewer rather than repeat ones from other computers.
const MIN_QUESTIONS := 3


static func load_pack(file_path: String) -> Dictionary:
	var data = JSON.parse_string(FileAccess.get_file_as_string(file_path))
	if typeof(data) != TYPE_DICTIONARY:
		push_error("Could not read game pack: " + file_path)
		return {"deck": "", "items": []}
	return data


static func items_of(pack: Dictionary, type: String) -> Array:
	return pack.get("items", []).filter(func(item): return item is Dictionary and item.get("type") == type)


## When a mode has too little in the pack, the computer plays the first of these
## that has content (and, if possible, has not been played yet).
const FALLBACKS := {
	"order_up": ["sort", "term_match", "mcq"],
	"sort": ["order_up", "term_match", "mcq"],
	"term_match": ["mcq", "sort", "order_up"],
	"mcq": ["term_match", "sort", "order_up"],
}


## The data for `mode`, preferring items not in `used` (keys of items already
## played this game), so the computers do not repeat each other. The keys of the
## items picked are in data["keys"]; the caller adds them to `used`.
static func mode_data(pack: Dictionary, mode: String, used := {}) -> Dictionary:
	match mode:
		"term_match":
			var definitions := _fresh_first(items_of(pack, "definition"), used, func(d): return "def:" + str(d.term))
			if definitions.size() < 3:
				return {}
			var pairs := []
			var keys := []
			for d in definitions.slice(0, _how_many(definitions, used, TERM_MATCH_PAIRS, func(d): return "def:" + str(d.term))):
				pairs.append({"term": str(d.term), "definition": str(d.definition), "slide": int(d.get("slide", 0))})
				keys.append("def:" + str(d.term))
			return {"pairs": pairs, "keys": keys}
		"order_up":
			var sequences := []
			for s in items_of(pack, "sequence"):
				if s.get("steps", []).size() >= 3:
					sequences.append({"title": str(s.get("title", "")), "steps": s.steps, "slide": int(s.get("slide", 0))})
			if sequences.is_empty():
				return {}
			sequences = _fresh_first(sequences, used, func(q): return "seq:" + q.title).slice(0, 2)
			return {"sequences": sequences, "keys": sequences.map(func(q): return "seq:" + q.title)}
		"sort":
			var bins := []
			var cards := []
			for category in items_of(pack, "category"):
				var groups: Dictionary = category.get("groups", {})
				for bin in groups:
					if not bin in bins:
						if bins.size() >= MAX_BINS:
							continue
						bins.append(bin)
					for text in groups[bin]:
						cards.append({"text": str(text), "bin": str(bin), "slide": int(category.get("slide", 0))})
			if bins.size() < 2 or cards.size() < 4:
				return {}
			cards = _fresh_first(cards, used, func(c): return "card:" + c.text).slice(0, SORT_CARDS)
			return {"bins": bins, "items": cards, "keys": cards.map(func(c): return "card:" + c.text)}
		"mcq":
			# both kinds of question: definitions asked the other way round, and the deck's own
			var questions := _fresh_first(definition_questions(pack) + mcq_questions(pack), used, func(q): return q.key)
			if questions.is_empty():
				return {}
			questions = questions.slice(0, _how_many(questions, used, MCQ_QUESTIONS, func(q): return q.key))
			return {"questions": questions, "keys": questions.map(func(q): return q.key)}
		"boss":
			# the final exam: what has not come up yet first, then a mix of everything
			var questions := _fresh_first(definition_questions(pack) + mcq_questions(pack), used, func(q): return q.key)
			questions = questions.slice(0, BOSS_QUESTIONS)
			return {"questions": questions, "boss": true, "keys": questions.map(func(q): return q.key)}
	return {}


## `mode` if the pack has enough for it, else a stand-in from FALLBACKS (one not in
## `played` if possible). Returns [mode, data].
static func pick(pack: Dictionary, mode: String, used: Dictionary, played: Array) -> Array:
	var data := mode_data(pack, mode, used)
	if not data.is_empty() or mode == "boss":
		return [mode, data]
	# the stand-in with the most questions not asked yet; one not played yet wins a tie
	var best := []
	var best_score := -1.0
	for other in FALLBACKS.get(mode, ["mcq"]):
		var other_data := mode_data(pack, other, used)
		if other_data.is_empty():
			continue
		var fresh: int = other_data.get("keys", []).filter(func(k): return not used.has(k)).size()
		var score := fresh + (0.5 if not other in played else 0.0)
		if score > best_score:
			best_score = score
			best = [other, other_data]
	return best if not best.is_empty() else ["mcq", mode_data(pack, "mcq", used)]


## How many of `items` (fresh first) to play: all the fresh ones up to `most`,
## but at least MIN_QUESTIONS even if that means repeating some.
static func _how_many(items: Array, used: Dictionary, most: int, key_of: Callable) -> int:
	var fresh := items.filter(func(i): return not used.has(key_of.call(i))).size()
	return mini(clampi(fresh, MIN_QUESTIONS, most), items.size())


## Shuffled, with the items whose key is not in `used` first.
static func _fresh_first(items: Array, used: Dictionary, key_of: Callable) -> Array:
	var fresh := []
	var seen := []
	for item in items:
		(seen if used.has(key_of.call(item)) else fresh).append(item)
	fresh.shuffle()
	seen.shuffle()
	return fresh + seen


## Definitions asked the other way round: show the definition, pick the term.
static func definition_questions(pack: Dictionary) -> Array:
	var definitions := items_of(pack, "definition")
	var questions := []
	for item in definitions:
		var others := []
		for other in definitions:
			if other.term != item.term:
				others.append(str(other.term))
		others.shuffle()
		var options: Array = [str(item.term)] + others.slice(0, 3)
		options.shuffle()
		questions.append({
			"question": TranslationServer.translate("Which term fits this definition?") + "\n\"%s\"" % item.definition,
			"answer": str(item.term),
			"options": options,
			"slide": int(item.get("slide", 0)),
			"key": "def:" + str(item.term),
		})
	return questions


static func mcq_questions(pack: Dictionary) -> Array:
	var questions := []
	for item in items_of(pack, "mcq"):
		var options: Array = [str(item.answer)]
		for d in item.get("distractors", []):
			options.append(str(d))
		options.shuffle()
		questions.append({
			"question": str(item.question),
			"answer": str(item.answer),
			"options": options,
			"slide": int(item.get("slide", 0)),
			"key": "mcq:" + str(item.question),
		})
	return questions


## 3 stars from 90%, 2 from 60%, otherwise 1 (0 when nothing was played).
static func stars_for(correct: int, total: int) -> int:
	if total <= 0:
		return 0
	var ratio := float(correct) / total
	if ratio >= 0.9:
		return 3
	if ratio >= 0.6:
		return 2
	return 1
