/* Groupcade sound kit. Every sound is made live in the browser with Web Audio (oscillators and
   noise), so there are no audio files to load and nothing to license. Used by assets/sfx.html. */
var GCSfx = (function(){
  var A = { ctx: null, out: null, noise: null, vol: 0.9 };
  function ctx(){
    if (A.ctx) return A.ctx;
    var C = window.AudioContext || window.webkitAudioContext; if (!C) return null;
    try { A.ctx = new C(); } catch(e){ return null; }
    var comp = A.ctx.createDynamicsCompressor();
    comp.threshold.value = -14; comp.knee.value = 12; comp.ratio.value = 4; comp.attack.value = 0.003; comp.release.value = 0.2;
    A.out = A.ctx.createGain(); A.out.gain.value = A.vol;
    A.out.connect(comp); comp.connect(A.ctx.destination);
    return A.ctx;
  }
  // iPhone: Web Audio counts as "ambient" sound, so Silent Mode mutes it, even on an AirPlay TV.
  // big = this page is the TV screen: ask for media playback, which Silent Mode leaves alone.
  function session(big){
    try { if (navigator.audioSession) navigator.audioSession.type = big ? 'playback' : 'auto'; } catch(e){}
  }
  function noiseBuf(){
    if (A.noise) return A.noise;
    var c = A.ctx, n = c.sampleRate * 2, b = c.createBuffer(1, n, c.sampleRate), d = b.getChannelData(0);
    for (var i = 0; i < n; i++) d[i] = Math.random() * 2 - 1;
    return (A.noise = b);
  }
  function now(){ return A.ctx ? A.ctx.currentTime : 0; }
  // Gain envelope: quick attack, exponential fall.
  function env(t, peak, a, d){
    var g = A.ctx.createGain();
    g.gain.setValueAtTime(0.0001, t);
    g.gain.exponentialRampToValueAtTime(Math.max(peak, 0.0002), t + a);
    g.gain.exponentialRampToValueAtTime(0.0001, t + a + d);
    return g;
  }
  // One oscillator note. o: {type, f2 (glide to), gain, a, d, lp (lowpass Hz), lp2 (sweep to), det, vib}
  function tone(f, t, o){
    o = o || {};
    var c = A.ctx, os = c.createOscillator(), a = o.a || 0.005, d = o.d || 0.2;
    os.type = o.type || 'sine';
    os.frequency.setValueAtTime(f, t);
    if (o.f2) os.frequency.exponentialRampToValueAtTime(o.f2, t + (o.glide || (a + d)));
    if (o.det) os.detune.value = o.det;
    if (o.vib) { var l = c.createOscillator(), lg = c.createGain(); l.frequency.value = 5.5; lg.gain.value = o.vib; l.connect(lg); lg.connect(os.frequency); l.start(t + 0.15); l.stop(t + a + d + 0.05); }
    var g = env(t, o.gain || 0.3, a, d), node = os;
    if (o.lp) {
      var f1 = c.createBiquadFilter(); f1.type = 'lowpass'; f1.Q.value = o.q || 0.8;
      f1.frequency.setValueAtTime(o.lp, t);
      if (o.lp2) f1.frequency.exponentialRampToValueAtTime(o.lp2, t + a + d);
      os.connect(f1); node = f1;
    }
    node.connect(g); g.connect(o.to || A.out);
    os.start(t); os.stop(t + a + d + 0.05);
  }
  // Filtered noise burst. o: {type (filter), f, f2, q, gain, a, d}
  function hiss(t, o){
    o = o || {};
    var c = A.ctx, s = c.createBufferSource(), a = o.a || 0.002, d = o.d || 0.1;
    s.buffer = noiseBuf(); s.loop = true;
    var fl = c.createBiquadFilter(); fl.type = o.type || 'bandpass'; fl.Q.value = o.q || 1;
    fl.frequency.setValueAtTime(o.f || 2000, t);
    if (o.f2) fl.frequency.exponentialRampToValueAtTime(o.f2, t + a + d);
    var g = env(t, o.gain || 0.2, a, d);
    s.connect(fl); fl.connect(g); g.connect(o.to || A.out);
    s.start(t, Math.random() * 1.5); s.stop(t + a + d + 0.05);
  }
  function chord(fs, t, o){ fs.forEach(function(f, i){ tone(f, t, Object.assign({}, o, { det: (i % 2 ? 6 : -6) })); }); }
  var N = function(semi){ return 440 * Math.pow(2, semi / 12); }; // semitones from A4

  var S = {
    // Clock tick, alternating tick and tock. hi = the last seconds.
    tick: function(t, alt, hi){
      tone(hi ? 2300 : (alt ? 1250 : 1650), t, { type: 'triangle', gain: hi ? 0.32 : 0.22, a: 0.001, d: 0.05 });
      hiss(t, { f: hi ? 5200 : 3800, q: 3, gain: hi ? 0.18 : 0.12, d: 0.025 });
    },
    // Low double thump under the last 20 seconds.
    heart: function(t, k){
      k = k || 1;
      tone(105, t, { f2: 48, gain: 0.55 * k, a: 0.004, d: 0.2, glide: 0.16 });
      tone(95, t + 0.21, { f2: 45, gain: 0.38 * k, a: 0.004, d: 0.18, glide: 0.14 });
    },
    // 3, 2, 1 beeps; n = 1 is the highest.
    count: function(t, n){
      var f = n === 1 ? 1318 : n === 2 ? 1175 : 1047;
      tone(f, t, { type: 'square', gain: 0.13, a: 0.004, d: 0.16, lp: 3200 });
      tone(f * 2, t, { type: 'sine', gain: 0.08, a: 0.003, d: 0.1 });
    },
    // Time's up: a low, rude buzzer.
    timeup: function(t){
      [98, 103.5, 147].forEach(function(f){ tone(f, t, { type: 'sawtooth', gain: 0.2, a: 0.01, d: 0.65, lp: 1400, lp2: 500 }); });
      hiss(t, { type: 'lowpass', f: 900, gain: 0.16, d: 0.3 });
    },
    // Air rushing in before a big moment.
    whoosh: function(t, len){
      len = len || 0.45;
      hiss(t, { f: 350, f2: 4200, q: 1.4, gain: 0.32, a: len * 0.8, d: len * 0.25 });
    },
    // A question lands: whoosh, then two big minor hits.
    question: function(t){
      S.whoosh(t, 0.32);
      var h = t + 0.3;
      tone(55, h, { f2: 38, gain: 0.7, a: 0.004, d: 0.5 });
      chord([N(-24), N(-12), N(-9), N(-5)], h, { type: 'sawtooth', gain: 0.1, a: 0.006, d: 0.22, lp: 3800, lp2: 500 });
      hiss(h, { type: 'highpass', f: 3000, gain: 0.12, d: 0.12 });
      var h2 = h + 0.26;
      tone(55, h2, { f2: 36, gain: 0.8, a: 0.004, d: 0.9 });
      chord([N(-22), N(-10), N(-7), N(-3), N(2)], h2, { type: 'sawtooth', gain: 0.11, a: 0.008, d: 0.95, lp: 4200, lp2: 380 });
      hiss(h2, { type: 'highpass', f: 5000, gain: 0.14, a: 0.003, d: 0.9 });
    },
    // A softer "here we go" for writing and drawing rounds.
    go: function(t){
      S.whoosh(t, 0.25);
      [N(3), N(7), N(10), N(15)].forEach(function(f, i){ tone(f, t + 0.22 + i * 0.07, { type: 'triangle', gain: 0.18, a: 0.004, d: 0.22 }); });
      tone(N(-21), t + 0.22, { f2: N(-24), gain: 0.4, d: 0.35 });
    },
    // One drum roll hit (snare). Called many times in a row by the roller.
    snare: function(t, k){
      hiss(t, { f: 1800 + Math.random() * 600, q: 0.7, gain: (0.06 + 0.24 * k) * (0.8 + Math.random() * 0.4), a: 0.001, d: 0.05 });
      tone(190 + Math.random() * 20, t, { type: 'triangle', gain: 0.05 + 0.08 * k, a: 0.001, d: 0.04 });
    },
    // Cymbal crash.
    crash: function(t, k){
      k = k || 1;
      hiss(t, { type: 'highpass', f: 5200, gain: 0.32 * k, a: 0.002, d: 1.6 });
      hiss(t, { f: 9000, q: 0.6, gain: 0.12 * k, a: 0.002, d: 0.9 });
    },
    // The answer appears: crash, kick and a bright major chord.
    reveal: function(t){
      S.crash(t);
      tone(70, t, { f2: 40, gain: 0.8, a: 0.003, d: 0.45 });
      chord([N(3), N(7), N(10), N(15), N(19)], t, { type: 'sawtooth', gain: 0.075, a: 0.01, d: 1.25, lp: 5200, lp2: 1200 });
      chord([N(15), N(22)], t, { type: 'triangle', gain: 0.1, a: 0.01, d: 1.1 });
    },
    // Players knocked out: a sinking "bwomp".
    out: function(t){
      tone(330, t, { type: 'sawtooth', f2: 70, glide: 0.55, gain: 0.22, a: 0.01, d: 0.6, lp: 1600, lp2: 300 });
      tone(160, t + 0.05, { type: 'square', f2: 50, glide: 0.5, gain: 0.12, a: 0.01, d: 0.55, lp: 900 });
      tone(60, t + 0.45, { f2: 38, gain: 0.6, d: 0.35 });
    },
    // Nobody out / everyone missed: a quick happy lift.
    phew: function(t){
      [N(7), N(11), N(14), N(19)].forEach(function(f, i){ tone(f, t + i * 0.06, { type: 'triangle', gain: 0.17, a: 0.004, d: 0.3 }); });
    },
    // Fell for a fake: a honky two-note raspberry.
    fooled: function(t){
      tone(311, t, { type: 'square', gain: 0.16, a: 0.01, d: 0.22, lp: 1100, vib: 12 });
      tone(233, t + 0.24, { type: 'square', f2: 196, glide: 0.5, gain: 0.17, a: 0.01, d: 0.55, lp: 900, lp2: 400, vib: 18 });
    },
    // Found the truth: sparkle up.
    truth: function(t){
      [N(15), N(19), N(22), N(27), N(31)].forEach(function(f, i){ tone(f, t + i * 0.055, { type: 'triangle', gain: 0.17, a: 0.003, d: 0.35 }); });
      hiss(t + 0.2, { type: 'highpass', f: 7000, gain: 0.08, d: 0.6 });
      tone(N(-9), t, { gain: 0.3, d: 0.4 });
    },
    // Someone locked in an answer (soft, so 50 phones in a row isn't too much).
    lock: function(t){ tone(1568, t, { type: 'sine', gain: 0.09, a: 0.002, d: 0.08 }); tone(2093, t + 0.04, { type: 'sine', gain: 0.06, a: 0.002, d: 0.08 }); },
    // Someone guessed the drawing.
    bling: function(t){ tone(1047, t, { type: 'triangle', gain: 0.2, d: 0.12 }); tone(1568, t + 0.08, { type: 'triangle', gain: 0.22, d: 0.35 }); },
    // A player joined the lobby.
    join: function(t){ tone(420, t, { f2: 980, glide: 0.08, type: 'sine', gain: 0.28, a: 0.003, d: 0.14 }); hiss(t, { f: 2500, q: 2, gain: 0.06, d: 0.04 }); },
    // Category reel: one click, and the landing.
    click: function(t){ tone(2600, t, { type: 'square', gain: 0.05, a: 0.001, d: 0.02, lp: 4000 }); },
    land: function(t){ tone(N(10), t, { type: 'triangle', gain: 0.22, d: 0.4 }); tone(N(17), t + 0.06, { type: 'triangle', gain: 0.2, d: 0.5 }); tone(N(-14), t, { gain: 0.35, d: 0.3 }); },
    // Scores add up.
    tally: function(t){
      for (var i = 0; i < 10; i++) tone(700 + i * 90, t + i * 0.055, { type: 'square', gain: 0.05, a: 0.001, d: 0.04, lp: 3000 });
      tone(N(15), t + 0.6, { type: 'triangle', gain: 0.2, d: 0.4 }); tone(N(22), t + 0.6, { type: 'triangle', gain: 0.15, d: 0.5 });
    },
    // Game starts.
    start: function(t){
      tone(110, t, { type: 'sawtooth', f2: 440, glide: 0.6, gain: 0.12, a: 0.3, d: 0.35, lp: 600, lp2: 4000 });
      hiss(t, { f: 300, f2: 5000, gain: 0.18, a: 0.55, d: 0.1 });
      S.reveal(t + 0.62);
    },
    // Winner: a short brassy fanfare.
    win: function(t){
      var br = { type: 'sawtooth', gain: 0.1, a: 0.015, lp: 2600 };
      [[N(-2), 0], [N(3), 0.14], [N(7), 0.28]].forEach(function(n){ tone(n[0], t + n[1], Object.assign({}, br, { d: 0.14 })); tone(n[0] / 2, t + n[1], Object.assign({}, br, { d: 0.14, gain: 0.06 })); });
      var h = t + 0.44;
      chord([N(3), N(7), N(10), N(15)], h, Object.assign({}, br, { d: 1.6, vib: 4, lp2: 900 }));
      chord([N(-21), N(-9)], h, { type: 'triangle', gain: 0.22, a: 0.01, d: 1.5 });
      S.crash(h, 1.1);
      [N(22), N(27), N(31), N(34)].forEach(function(f, i){ tone(f, h + 0.3 + i * 0.08, { type: 'triangle', gain: 0.1, d: 0.4 }); });
    }
  };

  // A drum roll that runs until stop(at), getting louder. Scheduled a little ahead in small steps.
  var roll = null;
  function rollStart(){
    if (!A.ctx || roll) return;
    roll = { t: now() + 0.02, t0: now(), end: 0, iv: null };
    roll.iv = setInterval(function(){
      if (!roll) return;
      var c = now(), until = c + 0.15;
      if (roll.end && until > roll.end) until = roll.end;
      while (roll.t < until) {
        var k = Math.min(1, (roll.t - roll.t0) / 2.2);
        S.snare(roll.t, k);
        roll.t += 0.048 - 0.01 * k;
      }
      if (roll.end && c >= roll.end) { clearInterval(roll.iv); roll = null; }
    }, 40);
  }
  function rollStop(at){ if (roll) roll.end = at || now(); }
  function rollKill(){ if (roll) { clearInterval(roll.iv); roll = null; } }

  // Quiet background music for the long, silent parts. Each tune is chords plus little patterns, one
  // character per eighth note: a digit picks a chord note (4 and up = an octave higher), a dot is a rest.
  // Some notes drop out at random, so a 90 second round doesn't sound like a short loop. All in C major
  // or A minor, the same notes as the sounds above. Chords are semitones from A4.
  var TUNES = {
    // Lobby: warm and easy.
    lobby: { bpm: 100, swing: 0.1, snap: 0, chords: [[-4, 0, 3, 7], [-2, 2, 5, 9], [-5, -2, 2, 5], [0, 3, 7, 10]],
      lead: ['0.2.3...', '1.3.2...', '0.2.3.5.', '4..3.2..'], bass: '0..0..2.' },
    // Drawing and looking at sketches: bouncy.
    draw: { bpm: 112, swing: 0.16, snap: 1, chords: [[3, 7, 10, 14], [0, 3, 7, 10], [5, 8, 12, 15], [-2, 2, 5, 8], [-5, -2, 2, 5], [0, 3, 7, 10], [5, 8, 12, 15], [-2, 2, 5, 8]],
      lead: ['0.1.2.4.', '3..2.1..', '0.2.4.2.', '1.2.3...'], bass: '0...2...' },
    // Writing, voting and trivia questions: sneaky.
    think: { bpm: 92, swing: 0.2, snap: 1, chords: [[0, 3, 7, 10], [0, 3, 7, 10], [-7, -4, 0, 3], [-5, -1, 2, 5]],
      lead: ['0..2..1.', '....3.2.', '0..2..4.', '3.2.1...'], bass: '0..0.2..' }
  };
  var mus = null, musBus = null;
  function musicStep(m, t){
    var u = TUNES[m.name], i = m.i % 8, bar = Math.floor(m.i / 8), ch = u.chords[bar % u.chords.length], to = { to: m.g };
    function note(k){ return N(ch[k % 4] + 12 * Math.floor(k / 4)); }
    var b = u.bass.charAt(i), l = u.lead[bar % u.lead.length].charAt(i);
    if (i === 0) ch.forEach(function(x){ tone(N(x - 12), t, Object.assign({ type: 'triangle', gain: 0.035, a: 0.12, d: 1.9, lp: 900 }, to)); });
    if (b !== '.') tone(N(ch[+b] - 24), t, Object.assign({ type: 'triangle', gain: 0.2, a: 0.01, d: 0.32, lp: 700 }, to));
    if (l !== '.' && (i === 0 || Math.random() > 0.18)) {
      tone(note(+l), t, Object.assign({ type: 'triangle', gain: 0.13, a: 0.004, d: 0.3, lp: 2600, lp2: 700 }, to));
      tone(note(+l) * 2, t, Object.assign({ gain: 0.03, a: 0.003, d: 0.12 }, to));
    }
    if (i % 2) hiss(t, Object.assign({ type: 'highpass', f: 7000, gain: 0.018, d: 0.04 }, to));
    if (u.snap && (i === 2 || i === 6)) hiss(t, Object.assign({ f: 2100, q: 2.5, gain: 0.05, d: 0.06 }, to));
  }
  // Write every note up to `until` (audio clock seconds).
  function musicPump(until){
    var m = mus; if (!m) return;
    var u = TUNES[m.name], e = 30 / u.bpm, c = now();
    if (m.t < c) m.t = c + 0.05; // The page stalled: carry on from here instead of playing a burst.
    while (m.t < until) { musicStep(m, m.t + (m.i % 2 ? e * u.swing : 0)); m.i++; m.t += e; }
  }
  // music('draw', 1) starts or changes the tune, or just its level; music('') fades it out.
  function music(name, level){
    if (!A.ctx) return;
    var c = now();
    if (mus && mus.name !== name) {
      var old = mus; mus = null; clearInterval(old.iv);
      old.g.gain.cancelScheduledValues(c); old.g.gain.setTargetAtTime(0, c, 0.2);
      setTimeout(function(){ try { old.g.disconnect(); } catch(e){} }, 2500);
    }
    if (!name || !TUNES[name]) return;
    if (!mus) {
      if (!musBus) { musBus = A.ctx.createGain(); musBus.gain.value = 0.55; musBus.connect(A.out); }
      mus = { name: name, level: -1, i: 0, t: c + 0.6, g: A.ctx.createGain(), iv: setInterval(function(){ musicPump(now() + 0.4); }, 100) };
      mus.g.gain.setValueAtTime(0, c); mus.g.connect(musBus);
    }
    if (mus.level !== level) { mus.level = level; mus.g.gain.setTargetAtTime(level, c, 0.6); }
  }

  return {
    ctx: ctx,
    music: music, musicPump: musicPump, playing: function(){ return mus ? mus.name : ''; }, tunes: Object.keys(TUNES),
    session: session,
    now: now,
    ready: function(){ return !!(A.ctx && A.ctx.state === 'running'); },
    unlock: function(){ var c = ctx(); if (c && c.state !== 'running') { try { c.resume(); } catch(e){} } return c; },
    volume: function(v){ A.vol = v; if (A.out) A.out.gain.value = v; },
    // play('tick', delaySeconds, ...args)
    play: function(name, delay){
      if (!A.ctx || A.ctx.state !== 'running' || !S[name]) return;
      var args = Array.prototype.slice.call(arguments, 2);
      S[name].apply(null, [now() + 0.01 + (delay || 0)].concat(args));
    },
    rollStart: rollStart, rollStop: rollStop, rollKill: rollKill, rolling: function(){ return !!roll; },
    names: Object.keys(S)
  };
})();
