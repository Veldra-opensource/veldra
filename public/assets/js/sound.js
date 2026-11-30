/**
 * Mini-jeux : sons synthétisés en Web Audio.
 *
 * Aucun fichier audio : tout est généré à la volée par des oscillateurs et
 * des buffers de bruit. Les sons restent donc légers (0 octet téléchargé) et
 * suivent la règle « tout dans public/assets/js/ ».
 *
 * Sons disponibles :
 *   click   — mise posée (double tic aigu)
 *   reveal  — case / tuile sûre révélée (Mines, Tower)
 *   win     — jingle ascendant (victoire)
 *   lose    — tonalité descendante (défaite)
 *   coins   — pluie de pièces (encaissement)
 *
 * La préférence muet est persistée en localStorage et pilotée par le bouton
 * [data-sound-toggle] de la page des jeux. Le contexte audio n'est créé qu'au
 * premier son (politique d'autoplay des navigateurs : toujours après un geste
 * utilisateur, ce qui est le cas ici — les sons suivent des clics).
 */

const STORAGE_KEY = 'veldra.games.sound_muted';

let ctx = null;
let muted = false;

function ensureContext() {
    if (!ctx) {
        const AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return null;
        ctx = new AC();
    }
    if (ctx.state === 'suspended') {
        ctx.resume();
    }
    return ctx;
}

/**
 * Joue une note simple.
 *
 * @param {number} freq Fréquence de départ en Hz.
 * @param {object} [options]
 * @param {number} [options.dur=0.15] Durée en secondes.
 * @param {OscillatorType} [options.type='sine'] Forme d'onde.
 * @param {number} [options.gain=0.15] Volume crête (0-1).
 * @param {number} [options.when=0] Décalage de départ en secondes.
 * @param {number} [options.slide=0] Glissando de fréquence (Hz) sur la durée.
 */
function tone(freq, { dur = 0.15, type = 'sine', gain = 0.15, when = 0, slide = 0 } = {}) {
    const ac = ensureContext();
    if (!ac) return;
    const t0 = ac.currentTime + when;
    const osc = ac.createOscillator();
    const g = ac.createGain();
    osc.type = type;
    osc.frequency.setValueAtTime(freq, t0);
    if (slide !== 0) {
        osc.frequency.exponentialRampToValueAtTime(Math.max(1, freq + slide), t0 + dur);
    }
    g.gain.setValueAtTime(0, t0);
    g.gain.linearRampToValueAtTime(gain, t0 + 0.01);
    g.gain.exponentialRampToValueAtTime(0.0001, t0 + dur);
    osc.connect(g).connect(ac.destination);
    osc.start(t0);
    osc.stop(t0 + dur + 0.05);
}

/**
 * Joue un souffle de bruit filtré (explosion, carte…).
 *
 * @param {object} [options]
 * @param {number} [options.dur=0.2] Durée en secondes.
 * @param {number} [options.gain=0.1] Volume crête (0-1).
 * @param {number} [options.when=0] Décalage de départ en secondes.
 * @param {number} [options.filterFreq=2000] Fréquence de coupure du passe-bas.
 */
function noise({ dur = 0.2, gain = 0.1, when = 0, filterFreq = 2000 } = {}) {
    const ac = ensureContext();
    if (!ac) return;
    const t0 = ac.currentTime + when;
    const length = Math.max(1, Math.floor(ac.sampleRate * dur));
    const buffer = ac.createBuffer(1, length, ac.sampleRate);
    const data = buffer.getChannelData(0);
    for (let i = 0; i < length; i++) {
        data[i] = Math.random() * 2 - 1;
    }
    const src = ac.createBufferSource();
    src.buffer = buffer;
    const filter = ac.createBiquadFilter();
    filter.type = 'lowpass';
    filter.frequency.value = filterFreq;
    const g = ac.createGain();
    g.gain.setValueAtTime(gain, t0);
    g.gain.exponentialRampToValueAtTime(0.0001, t0 + dur);
    src.connect(filter).connect(g).connect(ac.destination);
    src.start(t0);
    src.stop(t0 + dur + 0.05);
}

const SOUNDS = {
    click() {
        tone(880, { dur: 0.06, type: 'square', gain: 0.05 });
        tone(1320, { dur: 0.05, type: 'square', gain: 0.035, when: 0.03 });
    },
    reveal() {
        tone(520, { dur: 0.08, type: 'triangle', gain: 0.1 });
    },
    win() {
        [523.25, 659.25, 783.99, 1046.5].forEach((f, i) => {
            tone(f, { dur: 0.18, type: 'triangle', gain: 0.11, when: i * 0.09 });
        });
    },
    lose() {
        tone(220, { dur: 0.3, type: 'sawtooth', gain: 0.07, slide: -60 });
        tone(160, { dur: 0.35, type: 'sawtooth', gain: 0.05, when: 0.12, slide: -40 });
    },
    coins() {
        for (let i = 0; i < 6; i++) {
            tone(1800 + Math.random() * 400, { dur: 0.05, type: 'square', gain: 0.045, when: i * 0.07 });
        }
    },
};

function play(name) {
    if (muted) return;
    const fn = SOUNDS[name];
    if (fn) fn();
}

function setMuted(value) {
    muted = Boolean(value);
    try {
        localStorage.setItem(STORAGE_KEY, muted ? '1' : '0');
    } catch {
        // localStorage indisponible : la préférence ne persiste pas, tant pis.
    }
    updateButton();
}

function toggleMute() {
    setMuted(!muted);
    return muted;
}

function updateButton() {
    const btn = document.querySelector('[data-sound-toggle]');
    const icon = document.querySelector('[data-sound-icon]');
    if (btn) {
        btn.setAttribute('aria-pressed', muted ? 'true' : 'false');
        btn.title = muted ? 'Activer les sons' : 'Couper les sons';
    }
    if (icon) icon.textContent = muted ? '🔇' : '🔊';
}

function init() {
    try {
        muted = localStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        muted = false;
    }
    const btn = document.querySelector('[data-sound-toggle]');
    if (btn) {
        btn.addEventListener('click', () => toggleMute());
    }
    updateButton();
}

window.SoundFX = {
    play,
    setMuted,
    toggleMute,
    isMuted: () => muted,
    init,
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}