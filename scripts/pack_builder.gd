extends RefCounted
## Turns a game pack (the JSON contract with the slide pipeline) into the data
## each game mode plays. mode_data() returns {} when the pack has too little
## content for a mode, so the caller can fall back to multiple choice.

const TERM_MATCH_PAIRS := 4
const MCQ_QUESTIONS := 4
const BOSS_QUESTIONS := 8
const SORT_CARDS := 8
const MAX_BINS := 3


static func load_pack(file_path: String) -> Dictionary:
	var data = JSON.parse_string(FileAccess.get_file_as_string(file_path))
	if typeof(data) != TYPE_DICTIONARY:
		push_error("Could not read game pack: " + file_path)
		return {"deck": "", "items": []}
	return data


static func items_of(pack: Dictionary, type: String) -> Array:
	return pack.get("items", []).filter(func(item): return item is Dictionary and item.get("type") == type)


static func mode_data(pack: Dictionary, mode: String) -> Dictionary:
	match mode:
		"term_match":
			var definitions := items_of(pack, "definition")
			if definitions.size() < 3:
				return {}
			definitions.shuffle()
			var pairs := []
			for d in definitions.slice(0, TERM_MATCH_PAIRS):
				pairs.append({"term": str(d.term), "definition": str(d.definition), "slide": int(d.get("slide", 0))})
			return {"pairs": pairs}
		"order_up":
			var sequences := []
			for s in items_of(pack, "sequence"):
				if s.get("steps", []).size() >= 3:
					sequences.append({"title": str(s.get("title", "")), "steps": s.steps, "slide": int(s.get("slide", 0))})
			if sequences.is_empty():
				return {}
			sequences.shuffle()
			return {"sequences": sequences.slice(0, 2)}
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
			cards.shuffle()
			return {"bins": bins, "items": cards.slice(0, SORT_CARDS)}
		"mcq":
			var questions := definition_questions(pack)
			if questions.is_empty():
				questions = mcq_questions(pack)
			questions.shuffle()
			return {"questions": questions.slice(0, MCQ_QUESTIONS)}
		"boss":
			var questions := definition_questions(pack) + mcq_questions(pack)
			questions.shuffle()
			return {"questions": questions.slice(0, BOSS_QUESTIONS), "boss": true}
	return {}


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
