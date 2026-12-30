import map from './map.json';

/**
 * A crowd of coins that builds one picture after another: the mark of FedhaDesk, savings, a group around its box,
 * a market stall, a pair of scales, and the country. Plain WebGL 2, and the graphics card does the moving:
 * each picture is a buffer, and the shader takes every coin from its place in one to its place in the next.
 */
const COUNT = 2200;
const [GOLD, CORAL, SKY, VIOLET, WHITE, TEAL] = [0, 1, 2, 3, 4, 5];
const PALETTE = [[0.99, 0.72, 0.36], [0.96, 0.53, 0.38], [0.56, 0.76, 0.9], [0.5, 0.52, 0.8], [1, 0.95, 0.87], [0.3, 0.62, 0.59]];
const chance = (i, salt) => { const x = Math.sin(i * 127.1 + salt * 311.7) * 43758.5453; return x - Math.floor(x); };
const TAU = Math.PI * 2;

/** Each builder calls put(place, the way the coin faces, its size, its colour). */
const pictures = {
    rain(put) {
        for (let i = 0; i < COUNT; i++) {
            put([(chance(i, 1) - 0.5) * 16, 5 + chance(i, 2) * 14, (chance(i, 3) - 0.5) * 8], [chance(i, 4) - 0.5, chance(i, 5) - 0.5, chance(i, 6) - 0.5], 0.1, i % 7 ? GOLD : CORAL);
        }
    },

    /** One large coin with the building of our mark on it. */
    mark(put) {
        const isMark = (x, y) => {
            const roof = y > 0.52 && y < 1.42 && Math.abs(x) < (1.5 - y) * 1.75;
            const eye = Math.hypot(x, y - 0.86) < 0.15;
            const beam = y > 0.3 && y <= 0.52 && Math.abs(x) < 1.45;
            const column = y > -0.72 && y <= 0.3 && [-1.05, -0.35, 0.35, 1.05].some(at => Math.abs(x - at) < 0.17);
            const foot = y > -1.16 && y <= -0.72 && Math.abs(x) < (y > -0.94 ? 1.35 : 1.6);

            return (roof && ! eye) || beam || column || foot;
        };
        for (let i = 0; i < 1640; i++) {
            const r = 2.32 * Math.sqrt((i + 0.5) / 1640);
            const a = i * 2.39996;
            const [x, y] = [Math.cos(a) * r, Math.sin(a) * r];
            const up = isMark(x, y);
            put([x, y, up ? 0.2 : 0], [0, 0, 1], up ? 0.092 : 0.078, up ? WHITE : CORAL);
        }
        for (let i = 0; i < 560; i++) {
            const a = (i / 140) * TAU;
            const layer = Math.floor(i / 140);
            put([Math.cos(a) * 2.52, Math.sin(a) * 2.52, layer * 0.1 - 0.12], [Math.cos(a) * 0.3, Math.sin(a) * 0.3, 1], 0.1, GOLD);
        }
    },

    /** Savings: stacks that grow. */
    savings(put) {
        const heights = [8, 13, 11, 19, 24, 31, 40];
        heights.forEach((height, column) => {
            for (let row = 0; row < 3; row++) {
                for (let level = 0; level < height * (1 - row * 0.3); level++) {
                    for (let half = 0; half < 5; half++) {
                        const [dx, dz] = half === 4 ? [0, 0] : [[-0.17, -0.17], [0.17, -0.17], [0.17, 0.17], [-0.17, 0.17]][half];
                        const wobble = (chance(level * 9 + column, half + row) - 0.5) * 0.03;
                        put([(column - 3) * 0.86 + dx + wobble, level * 0.088 - 1.75, row * 0.8 + dz - 0.7], [wobble, 1, wobble], 0.165, [GOLD, SKY, VIOLET][row]);
                    }
                }
            }
        });
    },

    /** A group sits in a circle with the cash box in the middle. */
    circle(put) {
        const people = 14;
        for (let person = 0; person < people; person++) {
            const a = (person / people) * TAU + 0.2;
            const [cx, cz] = [Math.cos(a) * 2.55, Math.sin(a) * 2.55];
            const color = [CORAL, SKY, VIOLET, TEAL, GOLD][person % 5];
            for (let i = 0; i < 90; i++) {
                const level = Math.floor(i / 9);
                const b = (i % 9) / 9 * TAU + level;
                const wide = 0.34 - level * 0.022;
                put([cx + Math.cos(b) * wide, level * 0.095 - 0.95, cz + Math.sin(b) * wide], [Math.cos(b) * 0.35, 1, Math.sin(b) * 0.35], 0.115, color);
            }
            for (let i = 0; i < 34; i++) {
                const y = 1 - (i + 0.5) / 34 * 2;
                const r = Math.sqrt(1 - y * y);
                const b = i * 2.39996;
                put([cx + Math.cos(b) * r * 0.21, y * 0.21 + 0.24, cz + Math.sin(b) * r * 0.21], [Math.cos(b) * r, y, Math.sin(b) * r], 0.075, WHITE);
            }
        }
        for (let i = 0; i < 392; i++) {
            const [x, z, y] = [i % 7, Math.floor(i / 7) % 7, Math.floor(i / 49)];
            put([(x - 3) * 0.17, y * 0.11 - 0.95, (z - 3) * 0.17], [0, 1, 0], 0.085, y === 7 ? WHITE : GOLD);
        }
    },

    /** The stall that the loan filled. */
    stall(put) {
        for (let i = 0; i < 28; i++) {
            for (let j = 0; j < 22; j++) {
                const depth = j / 21;
                put([(i - 13.5) * 0.165, 1.62 - depth * 0.75 + Math.sin(depth * Math.PI) * 0.12, depth * 2 - 0.75], [0, 1, 0.42], 0.1, Math.floor(i / 4) % 2 ? WHITE : CORAL);
            }
            for (let k = 0; k < 3; k++) { put([(i - 13.5) * 0.165, 0.78 - k * 0.1 - (i % 4 === 1 || i % 4 === 2 ? 0.07 : 0), 1.3], [0, 0, 1], 0.092, Math.floor(i / 4) % 2 ? WHITE : CORAL); }
        }
        for (const x of [-2.1, 2.1]) { for (const z of [-0.65, 1.1]) { for (let i = 0; i < (z > 0 ? 31 : 39); i++) { put([x, i * 0.082 - 1.75, z], [0, 1, 0], 0.085, TEAL); } } }
        for (let i = 0; i < 26; i++) {
            for (let j = 0; j < 9; j++) { put([(i - 12.5) * 0.158, -1.7 + j * 0.115, 0.95], [0, 0, 1], 0.082, TEAL); }
            for (let j = 0; j < 7; j++) { put([(i - 12.5) * 0.158, -0.66, 0.9 - j * 0.16], [0, 1, 0], 0.09, GOLD); }
        }
        // Heaps of goods on the counter.
        [[-1.5, CORAL], [-0.5, GOLD], [0.5, VIOLET], [1.5, SKY]].forEach(([at, color]) => {
            for (let i = 0; i < 100; i++) {
                const y = i / 100;
                const r = (1 - y) * 0.42;
                const a = i * 2.39996;
                put([at + Math.cos(a) * r, -0.56 + y * 0.52, 0.42 + Math.sin(a) * r], [Math.cos(a), 0.8, Math.sin(a)], 0.088, color);
            }
        });
    },

    /** Debit on one side, credit on the other. */
    scales(put) {
        for (let i = 0; i < 230; i++) { const a = i * 2.39996; const r = Math.sqrt(i / 230) * 1.05; put([Math.cos(a) * r, -1.95 + (1 - r / 1.05) * 0.16, Math.sin(a) * r], [0, 1, 0], 0.1, TEAL); }
        for (let i = 0; i < 160; i++) { const a = i * 1.7; put([Math.cos(a) * 0.07, i * 0.0232 - 1.8, Math.sin(a) * 0.07], [0, 1, 0], 0.1, TEAL); }
        for (let i = 0; i < 210; i++) { const x = (i / 209 - 0.5) * 4.7; put([x, 1.72 + Math.cos(x * 0.62) * 0.12, (i % 3 - 1) * 0.06], [1, 0, 0], 0.09, GOLD); }
        for (let i = 0; i < 60; i++) { const y = 1 - (i + 0.5) / 30; const a = i * 2.39996; const r = Math.sqrt(Math.max(0, 1 - y * y)); i < 60 && put([Math.cos(a) * r * 0.2, 2.08 + y * 0.2, Math.sin(a) * r * 0.2], [Math.cos(a) * r, y, Math.sin(a) * r], 0.07, CORAL); }
        for (const side of [-1, 1]) {
            for (let line = 0; line < 3; line++) {
                const a = line / 3 * TAU + 0.5;
                for (let i = 0; i < 26; i++) { const k = i / 25; put([side * 2.3 + Math.cos(a) * k * 0.88, 1.7 - k * 2.05, Math.sin(a) * k * 0.88], [0, 1, 0], 0.036, WHITE); }
            }
            for (let i = 0; i < 250; i++) { const a = i * 2.39996; const r = Math.sqrt(i / 250) * 0.95; put([side * 2.3 + Math.cos(a) * r, -0.46 + r * r * 0.14, Math.sin(a) * r], [0, 1, 0], 0.085, GOLD); }
            for (let i = 0; i < 441; i++) {
                const [spot, level] = [i % 21, Math.floor(i / 21)];
                const a = spot * 2.39996;
                const r = Math.sqrt(spot / 21) * 0.68;
                level < 15 && put([side * 2.3 + Math.cos(a) * r, -0.3 + level * 0.078, Math.sin(a) * r], [0, 1, 0], 0.135, side < 0 ? SKY : VIOLET);
            }
        }
    },

    /** Tanzania: a pile for each spot, and the regions told apart by colour. */
    country(put) {
        const spots = map.length / 3;
        let spare = COUNT - spots;
        for (let i = 0; i < spots; i++) {
            const [x, y, region] = [map[i * 3], map[i * 3 + 1], map[i * 3 + 2]];
            const high = 1 + Math.floor(chance(region, 7) * 2.99) * (chance(i, 8) > 0.35 ? 1 : 0);
            for (let level = 0; level < (high > 1 && spare-- > 0 ? 2 : 1); level++) {
                put([(x - 300) / 106, level * 0.1 - 0.1 + chance(region, 9) * 0.22, (y - 300) / 106], [0, 1, 0], 0.062, [GOLD, CORAL, SKY, VIOLET, TEAL][Math.floor(chance(region, 3) * 5)]);
            }
        }
    },
};

/** Where the eye stands: turn, height, how much room the picture needs, and what it looks at. */
const VIEWS = [
    { turn: 0, up: 0.1, room: 5.8, y: 0 }, { turn: -0.3, up: 0.04, room: 6, y: 0 }, { turn: -0.5, up: 0.3, room: 6.7, y: 0.1 }, { turn: 0.2, up: 0.5, room: 6.4, y: -0.35 },
    { turn: -0.42, up: 0.2, room: 5.7, y: -0.05 }, { turn: 0.02, up: 0.1, room: 6.6, y: 0.1, swing: 0.5 }, { turn: 0, up: 1.08, room: 6.3, y: 0, swing: 0.4 },
];
const FLOATS = 8;

function build(picture) {
    const made = [];
    picture((place, face, size, color) => made.push([...place, ...face, size, color]));
    // Every coin gets a place by chance, so that neighbours come from everywhere. The ones left over wait unseen.
    const order = [...Array(COUNT).keys()].sort((a, b) => chance(a, 31) - chance(b, 31));
    const data = new Float32Array(COUNT * FLOATS);
    const step = Math.max(1, made.length / COUNT);
    order.forEach((slot, i) => {
        const one = made[Math.floor(i * step)];
        data.set(one ?? [...made[i % made.length].slice(0, 6), 0, 0], slot * FLOATS);
    });

    return data;
}

function coin(sides) {
    const out = [];
    const thick = 0.3;
    const at = i => [Math.cos(i / sides * TAU), Math.sin(i / sides * TAU)];
    for (let i = 0; i < sides; i++) {
        const [a, b] = [at(i), at(i + 1)];
        for (const y of [thick / 2, -thick / 2]) {
            const n = [0, Math.sign(y), 0];
            out.push(0, y, 0, ...n, a[0], y, a[1], ...n, b[0], y, b[1], ...n);
        }
        const wall = [[a, 1], [a, -1], [b, 1], [b, 1], [a, -1], [b, -1]];
        for (const [p, s] of wall) { out.push(p[0], s * thick / 2, p[1], p[0], 0, p[1]); }
    }

    return new Float32Array(out);
}

const VERTEX = `#version 300 es
layout(location=0) in vec3 at; layout(location=1) in vec3 normal;
layout(location=2) in vec4 placeA; layout(location=3) in vec4 lookA;
layout(location=4) in vec4 placeB; layout(location=5) in vec4 lookB;
layout(location=6) in float seed;
uniform mat4 eye; uniform float mixed, time, wide, tall; uniform vec2 shift, finger; uniform vec3 palette[6];
out vec3 vNormal, vColor, vAt; out float vFar;
float some(float n){ return fract(sin(seed*91.7+n*47.3)*43758.5); }
void main(){
  float k = clamp((mixed - some(1.)*.45)/.55, 0., 1.); k = k*k*(3.-2.*k);
  float arc = sin(3.14159*k);
  vec3 place = mix(vec3(placeA.xyz), placeB.xyz, k);
  vec3 face = vec3(placeA.w, lookA.xy); vec3 faceB = vec3(placeB.w, lookB.xy);
  float size = mix(lookA.z, lookB.z, k);
  place += arc*vec3((some(2.)-.5)*3.2, (some(3.)-.25)*2.4, (some(4.)-.4)*3.2);
  place.y += sin(time*.9 + place.x*1.3 + place.z)*.018;
  face = normalize(mix(normalize(face), normalize(faceB), k) + arc*vec3(sin(seed*40.+time*3.), some(5.)-.5, cos(seed*30.+time*3.))*1.3 + 1e-4);
  vec3 side = normalize(cross(abs(face.y) < .9 ? vec3(0,1,0) : vec3(1,0,0), face)); vec3 other = cross(face, side);
  mat3 turn = mat3(side, face, other);
  vec4 middle = eye*vec4(place, 1.);
  vec2 away = middle.xy/middle.w + shift - finger; away.x *= wide/tall;
  float push = exp(-dot(away,away)*26.);
  place += turn*vec3(0.) + normalize(vec3(away, .6))*push*.55;
  gl_Position = eye*vec4(place + turn*(at*size), 1.);
  gl_Position.xy += shift*gl_Position.w;
  vNormal = turn*normal; vAt = at; vFar = gl_Position.w;
  vColor = mix(palette[int(lookA.w)], palette[int(lookB.w)], k);
}`;
const FRAGMENT = `#version 300 es
precision highp float; in vec3 vNormal, vColor, vAt; in float vFar; uniform float near; out vec4 color;
void main(){
  vec3 n = normalize(vNormal); float r = length(vAt.xz);
  bool cap = abs(vAt.y) > .149;
  float light = .56 + .5*max(dot(n, normalize(vec3(-.45,.8,.55))), 0.) + .34*max(dot(n, normalize(vec3(.35,.15,.9))), 0.);
  float stamp = cap ? 1. - .2*smoothstep(.66,.7,r)*(1.-smoothstep(.76,.8,r)) - .09*(1.-smoothstep(.2,.66,r)) : .8;
  float shine = pow(max(dot(n, normalize(vec3(-.3,.62,.85))), 0.), 38.)*.4;
  vec3 c = vColor*light*stamp + shine;
  float fog = clamp((vFar-near)/16., 0., .5);
  color = vec4(mix(c, vec3(.075,.185,.18), fog), 1.);
}`;

const multiply = (a, b) => { const o = new Float32Array(16); for (let c = 0; c < 4; c++) { for (let r = 0; r < 4; r++) { for (let k = 0; k < 4; k++) { o[c * 4 + r] += a[k * 4 + r] * b[c * 4 + k]; } } } return o; };
const smooth = k => { const x = Math.min(1, Math.max(0, k)); return x * x * (3 - 2 * x); };
const between = (a, b, k) => a + (b - a) * k;

/** Null when the browser cannot draw it; the page reads just as well without. */
export default function coins(canvas, isStill) {
    const gl = canvas.getContext('webgl2', { antialias: true, alpha: true, powerPreference: 'high-performance' });
    if (! gl) { return null; }

    const program = gl.createProgram();
    for (const [type, source] of [[gl.VERTEX_SHADER, VERTEX], [gl.FRAGMENT_SHADER, FRAGMENT]]) {
        const shader = gl.createShader(type);
        gl.shaderSource(shader, source);
        gl.compileShader(shader);
        gl.attachShader(program, shader);
    }
    gl.linkProgram(program);
    if (! gl.getProgramParameter(program, gl.LINK_STATUS)) { console.warn(gl.getProgramInfoLog(program)); return null; }
    gl.useProgram(program);
    const spot = Object.fromEntries(['eye', 'mixed', 'time', 'wide', 'tall', 'shift', 'finger', 'palette', 'near'].map(name => [name, gl.getUniformLocation(program, name)]));
    gl.uniform3fv(spot.palette, PALETTE.flat());

    const load = data => { const buffer = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, buffer); gl.bufferData(gl.ARRAY_BUFFER, data, gl.STATIC_DRAW); return buffer; };
    const body = coin(innerWidth < 1024 ? 12 : 18);
    load(body);
    [0, 1].forEach(slot => { gl.enableVertexAttribArray(slot); gl.vertexAttribPointer(slot, 3, gl.FLOAT, false, 24, slot * 12); });
    load(new Float32Array(COUNT).map((_, i) => chance(i, 77)));
    gl.enableVertexAttribArray(6); gl.vertexAttribPointer(6, 1, gl.FLOAT, false, 0, 0); gl.vertexAttribDivisor(6, 1);
    const buffers = Object.values(pictures).map(picture => load(build(picture)));
    const use = (first, buffer) => {
        gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
        [0, 1].forEach(part => { gl.enableVertexAttribArray(first + part); gl.vertexAttribPointer(first + part, 4, gl.FLOAT, false, FLOATS * 4, part * 16); gl.vertexAttribDivisor(first + part, 1); });
    };
    gl.enable(gl.DEPTH_TEST);

    const state = { goal: 0, now: 0, opening: isStill ? 1 : 0, time: 4, last: 0, playing: false, sharp: 1.6, slow: 0, finger: [9, 9], aim: [0, 0], lean: [0, 0] };

    function draw() {
        const ratio = Math.min(devicePixelRatio, state.sharp);
        const [w, h] = [canvas.clientWidth, canvas.clientHeight];
        if (w < 2 || h < 2) { return; }
        if (canvas.width !== Math.round(w * ratio) || canvas.height !== Math.round(h * ratio)) { canvas.width = Math.round(w * ratio); canvas.height = Math.round(h * ratio); }
        gl.viewport(0, 0, canvas.width, canvas.height);
        gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);

        const isOpening = state.opening < 1;
        const p = Math.min(buffers.length - 2, Math.max(0, state.now));
        const from = isOpening ? 0 : 1 + Math.min(buffers.length - 2, Math.floor(p));
        const to = Math.min(buffers.length - 1, from + 1);
        // Each picture stands for a while before the coins move on.
        const k = isOpening ? state.opening : Math.min(1, Math.max(0, (p - Math.floor(p) - 0.3) / 0.6));
        use(2, buffers[from]); use(4, buffers[to]);

        const s = smooth(k);
        const [a, b] = [VIEWS[from], VIEWS[to]];
        const narrow = w < 1024;
        const f = 1 / Math.tan(0.3);
        const room = between(a.room, b.room, s);
        const share = narrow ? [0.94, 0.5] : [0.52, 0.74];
        const far = Math.max(room * f * h / w / share[0] / 2, room * 0.86 * f / share[1] / 2) * (1 + 0.14 * Math.sin(Math.PI * s));
        const turn = between(a.turn, b.turn, s) + (isStill ? 0 : Math.sin(state.time * 0.35) * 0.16 * between(a.swing ?? 1, b.swing ?? 1, s)) + state.lean[0] * 0.22;
        const up = between(a.up, b.up, s) + state.lean[1] * 0.1;
        const y = between(a.y, b.y, s);
        const [ct, st, cu, su] = [Math.cos(turn), Math.sin(turn), Math.cos(up), Math.sin(up)];
        const view = new Float32Array([ct, -st * su, st * cu, 0, 0, cu, su, 0, -st, -ct * su, ct * cu, 0, 0, -y * cu, -y * su - far, 1]);
        const lens = new Float32Array([f * h / w, 0, 0, 0, 0, f, 0, 0, 0, 0, -1.01, -1, 0, 0, -0.4, 0]);
        gl.uniformMatrix4fv(spot.eye, false, multiply(lens, view));
        gl.uniform1f(spot.mixed, k); gl.uniform1f(spot.time, state.time); gl.uniform1f(spot.wide, w); gl.uniform1f(spot.tall, h);
        gl.uniform2f(spot.shift, narrow ? 0 : 0.42, narrow ? 0.42 : -0.03);
        gl.uniform2f(spot.finger, ...state.finger); gl.uniform1f(spot.near, far - 0.6);
        gl.drawArraysInstanced(gl.TRIANGLES, 0, body.length / 6, COUNT);
    }

    function loop(stamp) {
        if (! state.playing) { return; }
        const step = state.last ? Math.min(0.2, (stamp - state.last) / 1000) : 0.016;
        // A slow graphics card gets fewer dots, not fewer pictures.
        state.slow = step > 0.034 ? state.slow + 1 : Math.max(0, state.slow - 1);
        if (state.slow > 14 && state.sharp > 0.7) { state.sharp *= 0.75; state.slow = 0; }
        state.last = stamp;
        state.time += step;
        state.opening = Math.min(1, state.opening + step / (state.goal > 0.25 ? 0.5 : 2.1));
        state.now += (state.goal - state.now) * Math.min(1, step * 7);
        [0, 1].forEach(i => { state.lean[i] += (state.aim[i] - state.lean[i]) * step * 3; });
        draw();
        requestAnimationFrame(loop);
    }

    return {
        go(progress) { state.goal = progress; if (isStill) { state.now = Math.round(progress); draw(); } },
        point(x, y) { state.finger = [x, y]; state.aim = Math.abs(x) > 1.5 ? [0, 0] : [x, y]; },
        play(on) {
            if (isStill) { draw(); return; }
            if (on && ! state.playing) { state.playing = true; state.last = 0; requestAnimationFrame(loop); }
            state.playing = on;
        },
    };
}
