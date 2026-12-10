# Trilha do reels da Black Friday: batida sintetizada e os sons do app nos momentos da animação.
# Uso: python audio.py  (grava saida/trilha.wav; os sons do app vêm de memorize-mobile/assets/audio)
# Funções de som copiadas de docs/divulgacao-nova-versao/audio.py.
import os
import wave
import numpy as np

HERE = os.path.dirname(os.path.abspath(__file__))
APP = os.path.join(HERE, '../../../../../memorize-mobile/assets/audio/')
OUT = os.path.join(HERE, 'saida/trilha.wav')
SR = 44100
DUR = 20.6
N = int(SR * DUR)
rng = np.random.default_rng(4)

music = np.zeros((N, 2))
sfx = np.zeros((N, 2))


def put(buf, t, sig, gain=1.0, pan=0.0):
    i = int(t * SR)
    if sig.ndim == 1:
        sig = np.stack([sig * (1 - max(pan, 0)), sig * (1 + min(pan, 0))], axis=1)
    j = min(N, i + len(sig))
    if j > i:
        buf[i:j] += sig[: j - i] * gain


def env(n, a=0.005, d=0.2):
    t = np.arange(n) / SR
    return np.minimum(1, t / a) * np.exp(-t / d)


def note(f):
    return 440 * 2 ** ((f - 69) / 12)


def onepole(x, cutoff):
    a = np.exp(-2 * np.pi * cutoff / SR)
    y = np.zeros_like(x)
    acc = 0.0
    for k in range(len(x)):
        acc = (1 - a) * x[k] + a * acc
        y[k] = acc
    return y


def kick():
    n = int(0.35 * SR); t = np.arange(n) / SR
    f = 45 + 95 * np.exp(-t * 28)
    return np.sin(2 * np.pi * np.cumsum(f) / SR) * np.exp(-t * 9)


def hat():
    n = int(0.06 * SR)
    x = rng.standard_normal(n); x = x - np.concatenate([[0], x[:-1]])
    return x * env(n, 0.001, 0.015) * 0.5


def clap():
    n = int(0.22 * SR)
    x = rng.standard_normal(n); x = x - onepole(x, 900)
    e = np.zeros(n)
    for off in (0, 0.012, 0.024):
        e += np.roll(env(n, 0.001, 0.05), int(off * SR))
    return x * e * 0.35


def pluck(freq, dur, bright=0.3):
    n = int(dur * SR); t = np.arange(n) / SR
    x = sum(np.sin(2 * np.pi * freq * h * t) * (bright ** (h - 1)) / h for h in range(1, 6))
    return x * env(n, 0.004, dur * 0.35)


def pad(freqs, dur, vol=0.12):
    n = int(dur * SR); t = np.arange(n) / SR
    x = sum(np.sin(2 * np.pi * f * t + 0.3 * np.sin(2 * np.pi * 0.5 * t)) + 0.3 * np.sin(2 * np.pi * 2 * f * t) for f in freqs)
    fade = np.minimum(1, t / 0.25) * np.minimum(1, (dur - t) / 0.3)
    return x * fade * vol / len(freqs)


def load(name):
    w = wave.open(APP + name)
    x = np.frombuffer(w.readframes(w.getnframes()), dtype=np.int16).astype(float) / 32768
    if w.getnchannels() == 2:
        x = x.reshape(-1, 2)
    if w.getframerate() != SR:
        idx = np.arange(0, len(x), w.getframerate() / SR).astype(int)
        x = x[idx]
    return x


def whoosh(dur=0.6):
    n = int(dur * SR); x = rng.standard_normal(n); t = np.arange(n) / SR
    out = np.zeros(n); acc = 0.0
    for k in range(n):
        a = np.exp(-2 * np.pi * (300 + 3500 * (k / n)) / SR)
        acc = (1 - a) * x[k] + a * acc
        out[k] = acc
    return out * np.sin(np.pi * t / dur) ** 2 * 2.2


def zap():
    n = int(0.7 * SR); t = np.arange(n) / SR
    f = 1800 * np.exp(-t * 6) + 80
    saw = 2 * ((np.cumsum(f) / SR) % 1) - 1
    noise = rng.standard_normal(n) * np.exp(-t * 14)
    return (saw * 0.35 + noise * 0.5) * env(n, 0.002, 0.25)


def tap():
    n = int(0.05 * SR); t = np.arange(n) / SR
    return np.sin(2 * np.pi * 1400 * t) * env(n, 0.001, 0.012)


def blip(freq):
    return pluck(freq, 0.18, 0.2)


def pop():
    n = int(0.18 * SR); t = np.arange(n) / SR
    f = 300 + 900 * (1 - np.exp(-t * 30))
    return np.sin(2 * np.pi * np.cumsum(f) / SR) * env(n, 0.002, 0.06)


def charge(dur):
    n = int(dur * SR); t = np.arange(n) / SR
    f = 220 * 2 ** (2 * t / dur)
    x = np.sin(2 * np.pi * np.cumsum(f) / SR) + 0.3 * np.sin(4 * np.pi * np.cumsum(f) / SR)
    return x * np.minimum(1, t / 0.05) * np.minimum(1, (dur - t) / 0.08) * 0.25


# ---- música: lá menor, fá, dó, sol, a 128 bpm, entrando depois do raio e das duas batidas do BLACK FRIDAY
BEAT = 60 / 128
prog = [(45, [57, 60, 64]), (41, [57, 60, 65]), (48, [60, 64, 67]), (43, [59, 62, 67])]
START, END = 1.6, 19.8
t = START
bar = 0
while t < END:
    root, chord = prog[bar % 4]
    for b in range(4):
        tb = t + b * BEAT
        if tb >= END:
            break
        put(music, tb, kick(), 0.55)
        put(music, tb + BEAT / 2, hat(), 0.22, pan=0.3)
        if b in (1, 3):
            put(music, tb, clap(), 0.45, pan=-0.1)
        for e8 in range(2):
            put(music, tb + e8 * BEAT / 2, pluck(note(root), 0.22, 0.5), 0.2)
        if b in (0, 2):
            put(music, tb + BEAT / 2, pad([note(c + 12) for c in chord], 0.28, 0.15), 1.0, pan=0.15 * (1 if b else -1))
    put(music, t, pad([note(c) for c in chord], 4 * BEAT, 0.09))
    t += 4 * BEAT
    bar += 1
put(music, END, kick(), 0.6)
put(music, END, pad([note(45), note(57), note(60), note(64), note(69)], 0.9, 0.22))

# ---- efeitos, nos mesmos segundos das cenas do reels.html
S2, S3, S4, S5 = 3.6, 8.6, 13.6, 16.6
for mid in (S2, S3, S4, S5):  # os riscos de marca-texto cobrindo e saindo
    put(sfx, mid - 0.55, whoosh(0.55), 0.28)
    put(sfx, mid + 0.02, whoosh(0.5), 0.16)
put(sfx, 0.05, zap(), 0.7)  # o raio do combo
put(sfx, 0.1, load('correct.wav'), 0.5)
for i in range(3):
    put(sfx, 0.3 + i * 0.09, blip(note(84 + [0, 4, 7][i])), 0.25)
put(sfx, 0.75, pop(), 0.45)
for at in (1.23, 1.58):  # BLACK e FRIDAY batendo na tela
    put(sfx, at, kick(), 1.0)
    put(sfx, at, clap(), 0.8)
put(sfx, 1.55, zap(), 0.35)
put(sfx, 1.95, pop(), 0.5)
for i in range(3):
    put(sfx, S2 + 1.3 + i * 0.1, pop(), 0.4)
put(sfx, S2 + 2.4, tap(), 0.55)
put(sfx, S2 + 2.55, whoosh(0.4), 0.22)
put(sfx, S2 + 3.0, load('correct.wav'), 0.85)
for i in range(3):
    at = S3 + 0.7 + i * 0.35
    put(sfx, at, whoosh(0.35), 0.18)
    for k in range(6):  # o preço descendo
        put(sfx, at + 1.0 + k * 0.13, blip(note(84 - k * 2)), 0.14)
    put(sfx, at + 1.9, blip(note(72 + [0, 4, 7][i])), 0.3)
put(sfx, S4 + 0.1, pop(), 0.45)
for i in range(5):
    put(sfx, S4 + 1.0 + i * 0.13, blip(note(76 + [0, 2, 4, 7, 9][i])), 0.28)
put(sfx, S5 + 0.1, pop(), 0.45)
put(sfx, S5 + 2.2, tap(), 0.55)
put(sfx, S5 + 2.3, load('bell-win.wav'), 0.6)

mix = music * 0.75 + sfx
fn = int(0.7 * SR)
mix[-fn:] *= np.linspace(1, 0, fn)[:, None]
mix = mix / max(1e-9, np.abs(mix).max()) * 0.89
os.makedirs(os.path.dirname(OUT), exist_ok=True)
with wave.open(OUT, 'w') as w:
    w.setnchannels(2); w.setsampwidth(2); w.setframerate(SR)
    w.writeframes((mix * 32767).astype(np.int16).tobytes())
print('ok', OUT)
