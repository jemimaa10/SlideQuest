"""Generate placeholder sound effects (short beeps) into assets/sfx/.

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
    print("wrote", ", ".join(sorted(p.stem for p in OUT.glob("*.wav"))), "to", OUT)
