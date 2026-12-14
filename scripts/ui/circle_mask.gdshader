shader_type canvas_item;
// Cuts a control's drawing to a circle (used by the radar).

uniform vec2 rect_size = vec2(96.0, 96.0);
varying vec2 local_pos;

void vertex() {
	local_pos = VERTEX;
}

void fragment() {
	if (distance(local_pos, rect_size * 0.5) > rect_size.x * 0.5) {
		discard;
	}
}
