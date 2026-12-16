"""Generate placeholder sound effects (short beeps) and two music loops into assets/sfx/.

  music_campus.wav  warm lo-fi loop for the campus (C, Am, F, G)
  music_lab.wav     calm synth loop for the research station (Dm, Bb, F, C)

Run from the project folder:  python tools/make_placeholder_sfx.py
Replace the .wav files with real sounds later; keep the file names.
"""
import math
import random
import struct
import wave
from pathlib import Path

RATE = 22050
OUT = Path(__file__).resolve().parent.parent / "assets" / "sfx"


def tone(freq_start, freq_end, seconds, volume=0.35, shape="square"):
    n = int(RATE * seconds)
    samples = []
    phase = 0.0
    for i in range(n):
        t = i / n
        freq = freq_start + (freq_end - freq_start) * t
        phase += 2 * math.pi * freq / RATE
        if shape == "square":
            value = 1.0 if math.sin(phase) >= 0 else -1.0
        elif shape == "noise":
            value = random.uniform(-1, 1)
        else:
            value = math.sin(phase)
        envelope = min(1.0, i / (RATE * 0.005)) * (1 - t) ** 1.5  # quick attack, fade out
        samples.append(value * envelope * volume)
    return samples


def save(name, samples):
    with wave.open(str(OUT / f"{name}.wav"), "wb") as f:
        f.setnchannels(1)
        f.setsampwidth(2)
        f.setframerate(RATE)
        f.writeframes(b"".join(struct.pack("<h", int(max(-1, min(1, s)) * 32767)) for s in samples))


# ---------------------------------------------------------------- music

def note_freq(midi):
    return 440.0 * 2 ** ((midi - 69) / 12)


def render_loop(chords, bpm, bars_per_chord, voice, arp_pattern, drums, seconds_cap=30.0):
    """A seamless loop: pads hold each chord, an arpeggio walks over it, soft drums under."""
    beat = 60.0 / bpm
    total_beats = len(chords) * bars_per_chord * 4
    n = int(RATE * beat * total_beats)
    out = [0.0] * n

    def add(start, length, freq, volume, wave_fn, attack=0.01, release=0.3):
        i0 = int(start * RATE)
        count = int(length * RATE)
        phase = 0.0
        step = 2 * math.pi * freq / RATE
        for k in range(count):
            i = (i0 + k) % n  # wrap round, so the loop has no seam
            t = k / RATE
            env = min(1.0, t / attack) * min(1.0, (length - t) / release)
            out[i] += wave_fn(phase) * env * volume
            phase += step

    soft = lambda ph: math.sin(ph) * 0.7 + math.sin(2 * ph) * 0.2 + math.sin(3 * ph) * 0.1
    tri = lambda ph: 2 / math.pi * math.asin(math.sin(ph))
    pad_wave = soft if voice == "warm" else (lambda ph: math.sin(ph) * 0.6 + math.sin(ph * 1.005) * 0.4)
    for ci, chord in enumerate(chords):
        start = ci * bars_per_chord * 4 * beat
        length = bars_per_chord * 4 * beat
        for midi in chord:
            add(start, length + 0.2, note_freq(midi), 0.06, pad_wave, attack=0.4, release=0.6)
        add(start, length, note_freq(chord[0] - 12), 0.09, math.sin, attack=0.05, release=0.4)
        # arpeggio
        for b in range(bars_per_chord * 4 * 2):
            idx = arp_pattern[b % len(arp_pattern)]
            if idx is None:
                continue
            midi = chord[idx % len(chord)] + 12 * (idx // len(chord)) + 12
            add(start + b * beat / 2, beat * 0.9, note_freq(midi), 0.05, tri, attack=0.005, release=beat * 0.7)
    if drums:
        rnd = random.Random(3)
        for b in range(total_beats):
            t0 = b * beat
            if b % 4 in (0, 2):  # soft kick
                for k in range(int(0.12 * RATE)):
                    t = k / RATE
                    out[(int(t0 * RATE) + k) % n] += math.sin(2 * math.pi * (55 + 60 * math.exp(-t * 30)) * t) * math.exp(-t * 18) * 0.22
            for half in (0, 0.5):  # brushed hat
                i0 = int((t0 + half * beat) * RATE)
                for k in range(int(0.04 * RATE)):
                    out[(i0 + k) % n] += rnd.uniform(-1, 1) * math.exp(-k / RATE * 90) * (0.035 if half else 0.02)
    peak = max(abs(v) for v in out) or 1.0
    return [v / peak * 0.6 for v in out]


def campus_music():
    C, Am, F, G = (60, 64, 67, 71), (57, 60, 64, 67), (53, 57, 60, 64), (55, 59, 62, 65)
    return render_loop([C, Am, F, G], bpm=84, bars_per_chord=2, voice="warm",
                       arp_pattern=[0, 2, 1, 3, None, 2, 1, None], drums=True)


def lab_music():
    Dm, Bb, F, C = (50, 57, 62, 65), (46, 53, 58, 62), (53, 57, 60, 65), (48, 55, 60, 64)
    return render_loop([Dm, Bb, F, C], bpm=72, bars_per_chord=2, voice="space",
                       arp_pattern=[0, None, 2, None, 3, None, 1, None], drums=False)


def footstep():
    rnd = random.Random(11)
    n = int(RATE * 0.05)
    return [rnd.uniform(-1, 1) * math.exp(-i / n * 6) * 0.18 * (1 - i / n) for i in range(n)]


if __name__ == "__main__":
    random.seed(7)
    OUT.mkdir(parents=True, exist_ok=True)
    save("select", tone(520, 520, 0.04, 0.25))
    save("correct", tone(660, 660, 0.07) + tone(880, 880, 0.1))
    save("wrong", tone(170, 140, 0.18, 0.3))
    save("hit", tone(0, 0, 0.12, 0.45, "noise") + tone(300, 120, 0.08, 0.3))
    save("hurt", tone(240, 100, 0.22, 0.35))
    save("door", tone(300, 650, 0.25, 0.25, "sine"))
    save("win", sum((tone(f, f, 0.09, 0.3) for f in (523, 659, 784, 1046)), []))
    save("step", footstep())
    save("music_campus", campus_music())
    save("music_lab", lab_music())
    print("wrote", ", ".join(sorted(p.stem for p in OUT.glob("*.wav"))), "to", OUT)
