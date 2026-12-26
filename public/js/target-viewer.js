/**
 * 3D-visning av blinkspillet: bunn, ark, ringer og fire katapulter satt sammen.
 * shoot() skyter en runde fra én av katapultene og sier hvilke felt brikkene landet i.
 *
 * Katapulten dreies i festet mot stedet der brikken skal lande. Banen er en kasteparabel med riktig
 * utskytingsvinkel. Hvor brikkene lander, er tilfeldig, men alltid innenfor det katapulten kan dreies.
 */
import * as THREE from 'three';
import { ModelViewer } from './viewer.js';
import { pageSvg } from './sheet-svg.js';

const VIEWS = {
    iso:   [0.35, -1, 0.85],
    top:   [0, -0.002, 1],
    front: [0, -1, 0.3],
};
const TRAY = 0xc3cad4;
const GRID = 0xffffff;
/** Fargene til spillerne: foran, høyre, bak, venstre. */
export const PLAYERS = [
    { name: 'Oransje', color: 0xf36d21 },
    { name: 'Blå', color: 0x2e6db4 },
    { name: 'Grønn', color: 0x3fb56e },
    { name: 'Lilla', color: 0x8a3fa8 },
];
const PAPER = 0.1;              // arkets tykkelse
const PX_PER_MM = 8;
const FLIGHT_MS = 750;
const GAP_MS = 600;             // mellom to skudd
const AIM_MS = 300;             // så lenge katapulten dreies før skuddet
const UP = new THREE.Vector3(0, 0, 1);

export class TargetViewer extends ModelViewer {
    constructor(container) {
        super(container, VIEWS);
        this.fitFactor = 1.0;
        const material = (color, roughness = 0.6) => new THREE.MeshStandardMaterial({ color, roughness, metalness: 0, flatShading: true });
        this.trayMat = material(TRAY, 0.7);
        this.gridMat = material(GRID, 0.6);
        this.playerMats = PLAYERS.map((p) => material(p.color));
        this.pieceMats = PLAYERS.map((p) => material(p.color));
        for (const m of [this.gridMat, ...this.pieceMats]) m.vertexColors = true;    // mørkere bokstav og tall, se shadeText()
        this.sheetMat = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.9 });
        this.game = new THREE.Group();
        this.loose = new THREE.Group();     // brikkene
        this.scene.add(this.game, this.loose);
        this.flights = [];
        this.landed = [];
        this.sheetKey = '';
        this.setFocus(new THREE.Vector3(0, 0, 10), 170, false);
        this.setView('iso', false);
    }

    /** @param {Record<string, ArrayBuffer>} stl  grid, tray, catapult og piece (eller piece-2, piece-3 …)  @param {object} model  describe() */
    setModel(stl, model) {
        this.clearShots();
        for (const m of [...this.game.children]) {
            this.game.remove(m);
            m.geometry.dispose();
        }
        Object.values(this.pieceGeometry ?? {}).forEach((g) => g.dispose());
        this.model = model;
        const add = (geometry, mat) => {
            const mesh = new THREE.Mesh(geometry, mat);
            mesh.castShadow = true;
            mesh.receiveShadow = true;
            this.game.add(mesh);
            return mesh;
        };
        const load = (key) => this.loader.parse(stl[key]);

        // Bunnen og ringene skrives ut dreid 45°, med festene på diagonalene.
        add(load('tray'), this.trayMat).rotation.z = Math.PI / 4;
        const grid = add(shadeText(load('grid'), [model.height - model.depth.tag]), this.gridMat);
        grid.rotation.z = Math.PI / 4;
        grid.position.z = model.floor + PAPER;

        const disc = new THREE.CircleGeometry(model.size / 2, 96);
        const sheet = new THREE.Mesh(disc, this.sheetMat);
        sheet.position.z = model.floor + PAPER;
        sheet.receiveShadow = true;
        this.game.add(sheet);

        // Katapulten er skrevet ut på siden: x ut fra blinken, y opp og z bredden.
        const catapult = load('catapult');
        this.catapults = PLAYERS.map((_, q) => {
            const mesh = add(q ? catapult.clone() : catapult, this.playerMats[q]);
            mesh.matrixAutoUpdate = false;
            return mesh;
        });
        this.turns = PLAYERS.map(() => 0);
        PLAYERS.forEach((_, q) => this.turnCatapult(q, 0));

        const { depth } = model;
        this.pieceGeometry = Object.fromEntries(Object.keys(stl).filter((k) => k.startsWith('piece')).map((k) =>
            [k.slice(6), shadeText(load(k), [depth.piece, model.piece.height - depth.piece])]));
        this.placeReady();
        const r = model.span / 2;
        const changed = Math.abs((this.radius ?? 0) - r) > 1;
        this.radius = r;
        this.setFocus(new THREE.Vector3(0, 0, 10), r * 1.02, changed, { fade: [r * 1.3, r * 3], min: 80, max: 1400, shadow: r * 1.1 });
    }

    /** Blinkarket fra serveren (de samme tegneelementene som i PDF-en) som tekstur. */
    async setSheet(sheet) {
        const key = JSON.stringify(sheet);
        if (key === this.sheetKey) return;
        this.sheetKey = key;
        const px = Math.round(sheet.width * PX_PER_MM);
        const svg = pageSvg({ items: sheet.items }, { view: [0, 0, sheet.width, sheet.width], width: px, height: px });
        const url = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }));
        try {
            const img = new Image();
            img.src = url;
            await img.decode();
            if (key !== this.sheetKey) return;
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = px;
            canvas.getContext('2d').drawImage(img, 0, 0, px, px);
            const tex = new THREE.CanvasTexture(canvas);
            tex.colorSpace = THREE.SRGBColorSpace;
            tex.anisotropy = this.renderer.capabilities.getMaxAnisotropy();
            this.sheetMat.map?.dispose();
            this.sheetMat.map = tex;
            this.sheetMat.needsUpdate = true;
        } finally {
            URL.revokeObjectURL(url);
        }
    }

    /* ------------------------------------------------------------ Brikkene */

    /** @param {number} [value] tallet på brikken */
    addPiece(q, value) {
        const mesh = new THREE.Mesh(this.pieceGeometry[value ?? ''], this.pieceMats[q]);
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        this.loose.add(mesh);
        return mesh;
    }

    /** Midten av festet til spiller q. Katapulten dreies rundt en loddrett akse her. */
    pivot(q) {
        return axes(q).out.multiplyScalar(this.model.edge + this.model.catapult.pivot);
    }

    /** Dreier katapulten til spiller q, i radianer mot klokka fra rett mot midten. */
    turnCatapult(q, turn) {
        const { pivot, width } = this.model.catapult;
        const { out, side } = axes(q, turn);
        this.turns[q] = turn;
        this.catapults[q].matrix.makeBasis(out, UP, side)
            .setPosition(this.pivot(q).addScaledVector(out, -pivot).addScaledVector(side, -width / 2));
        this.catapults[q].matrixWorldNeedsUpdate = true;
    }

    /** Midten av undersiden på brikken når den ligger på katapulten til spiller q, dreid $turn. */
    seat(q, turn) {
        const { seat: [x, y], pivot } = this.model.catapult;
        const p = this.pivot(q).addScaledVector(axes(q, turn).out, x - pivot);
        p.z = y;
        return p;
    }

    /** Dreiningen når brikken er vippet $tilt radianer bakover mot spilleren (rundt sideaksen). */
    lean(mesh, q, tilt, turn) {
        mesh.quaternion.setFromAxisAngle(axes(q, turn).side, tilt);
    }

    /** En brikke klar på hver katapult. */
    placeReady() {
        this.ready = PLAYERS.map((_, q) => {
            const mesh = this.addPiece(q, this.model.piece.values[0]);
            this.setReady(mesh, q);
            return mesh;
        });
    }

    /** Legger brikken på katapulten slik den er dreid nå. */
    setReady(mesh, q) {
        mesh.position.copy(this.seat(q, this.turns[q]));
        this.lean(mesh, q, this.restTilt(), this.turns[q]);
    }

    restTilt() { return THREE.MathUtils.degToRad(90 - this.model.catapult.angle); }

    /** Fjerner brikkene fra blinken og avbryter en runde som pågår. */
    clearShots() {
        this.flights = [];
        this.landed = [];
        this.loose.clear();
        const done = this.done;
        this.done = null;
        done?.(false);
    }

    /**
     * Skyter en runde fra katapulten til spiller q.
     * @returns {Promise<{ring: number, q: number|null, value?: number, owner: number}[]|null>} feltet, tallet på
     *     brikken og eieren for hver brikke, eller null hvis avbrutt
     */
    shoot(q) {
        this.clearShots();
        this.placeReady();
        const count = this.model.piece.per_player;
        const values = shuffled(this.model.piece.values);
        for (let i = 0; i < count; i++) this.landed.push(randomSpot(this.model, this.landed, q));
        // Brikker med tall skifter eier når de havner i det ytterste feltet foran en annen katapult.
        const last = this.model.sectors.length - 1;
        const cells = this.landed.map(({ cell }, i) => ({
            ...cell, value: values[i], owner: values.length && cell.ring === last ? cell.q : q,
        }));
        const z = this.model.floor + PAPER;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.landed.forEach((s, i) => this.addPiece(cells[i].owner, values[i]).position.set(s.x, s.y, z));
            this.turnCatapult(q, this.landed.at(-1).turn);
            this.setReady(this.ready[q], q);
            return Promise.resolve(cells);
        }
        const start = performance.now() + 100 + AIM_MS;
        this.flights = this.landed.map((s, i) => ({
            q, start: start + i * GAP_MS, turn: s.turn, before: i ? this.landed[i - 1].turn : this.turns[q],
            from: this.seat(q, s.turn), to: new THREE.Vector3(s.x, s.y, z), mesh: null, value: values[i], owner: cells[i].owner,
        }));
        return new Promise((resolve) => { this.done = (finished) => resolve(finished ? cells : null); });
    }

    tick() {
        if (this.flights.length) this.fly(performance.now());
        super.tick();
    }

    fly(now) {
        // Katapulten dreies mot neste mål rett før skuddet
        const next = this.flights.find((f) => now < f.start) ?? this.flights.at(-1);
        const aim = THREE.MathUtils.smoothstep(now, next.start - AIM_MS, next.start);
        this.turnCatapult(next.q, THREE.MathUtils.lerp(next.before, next.turn, aim));
        this.setReady(this.ready[next.q], next.q);
        const slope = Math.tan(THREE.MathUtils.degToRad(this.model.catapult.angle));
        const { q } = this.flights[0];
        // Brikken på katapulten kommer på plass igjen mellom skuddene.
        const last = this.flights.findLast((f) => now >= f.start);
        this.ready[q].geometry = this.pieceGeometry[next.value ?? ''];
        this.ready[q].visible = !last || (last !== this.flights.at(-1) && now - last.start > GAP_MS - AIM_MS);
        for (const f of this.flights) {
            if (now < f.start) continue;
            f.mesh ??= this.addPiece(q, f.value);
            const t = Math.min(1, (now - f.start) / FLIGHT_MS);
            if (t === 1) f.mesh.material = this.pieceMats[f.owner];     // får fargen til den som eier den nå
            const d = Math.hypot(f.to.x - f.from.x, f.to.y - f.from.y);
            f.mesh.position.lerpVectors(f.from, f.to, t);
            f.mesh.position.z = f.from.z + d * slope * t - (f.from.z + d * slope - f.to.z) * t * t;
            this.lean(f.mesh, q, this.restTilt() * (1 - t) - 2 * Math.PI * t, f.turn);
        }
        if (now >= this.flights.at(-1).start + FLIGHT_MS) {
            this.flights = [];
            const done = this.done;
            this.done = null;
            done?.(true);
        }
    }
}

/** Gjør bunnen av innfelt tekst mørkere. Den ligger flatt i en av høydene $levels. */
function shadeText(geometry, levels) {
    const { position } = geometry.attributes;
    const colors = new Float32Array(position.count * 3).fill(1);
    for (let i = 0; i < position.count; i += 3) {
        const z = position.getZ(i);
        const flat = Math.abs(position.getZ(i + 1) - z) < 1e-3 && Math.abs(position.getZ(i + 2) - z) < 1e-3;
        if (flat && levels.some((l) => Math.abs(l - z) < 0.01)) colors.fill(0.12, 3 * i, 3 * i + 9);
    }
    geometry.setAttribute('color', new THREE.BufferAttribute(colors, 3));
    return geometry;
}

function shuffled(list) {
    const out = [...list];
    for (let i = out.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        [out[i], out[j]] = [out[j], out[i]];
    }
    return out;
}

/** Retningen ut fra blinken og til siden for katapult q (0 er foran, så mot klokka), dreid $turn radianer i festet. */
function axes(q, turn = 0) {
    const a = -Math.PI / 2 + q * Math.PI / 2 + turn;
    return {
        out: new THREE.Vector3(Math.cos(a), Math.sin(a), 0),
        side: new THREE.Vector3(Math.sin(a), -Math.cos(a), 0),
    };
}

/**
 * Et tilfeldig sted der brikken ligger flatt i ett felt og ikke oppå en annen brikke, og som
 * katapulten til spiller $player kan dreies mot. turn er dreiningen (radianer).
 * @returns {{x: number, y: number, turn: number, cell: {ring: number, q: number|null}}}
 */
export function randomSpot(model, taken, player = 0, random = Math.random) {
    const max = THREE.MathUtils.degToRad(model.catapult.turn);
    const { out, side } = axes(player);
    const distance = model.edge + model.catapult.pivot;
    const r = model.piece.diameter / 2 + model.wall / 2 + 0.2;     // så langt må midten være fra midten av en vegg
    const outer = model.walls.at(-1);
    let spot = null;
    for (let tries = 0; tries < 300; tries++) {
        // Tettest rundt midten, som når elevene sikter
        const radius = outer * 0.62 * Math.sqrt(-Math.log(1 - random()));
        const angle = 2 * Math.PI * random();
        const [x, y] = [radius * Math.cos(angle), radius * Math.sin(angle)];
        const ring = model.walls.findIndex((w) => radius < w);
        if (ring < 0 || radius > model.walls[ring] - r) continue;
        // Feltet i ringen, og avstanden til den nærmeste eka
        const step = 2 * Math.PI / model.sectors[ring];
        const index = Math.round((angle + Math.PI / 2) / step);
        const off = Math.abs(angle + Math.PI / 2 - index * step);
        if (ring > 0 && (radius < model.walls[ring - 1] + r || radius * Math.sin(step / 2 - off) < r)) continue;
        // Fra festet mot stedet, regnet fra retningen mot midten
        const turn = Math.atan2(x * side.x + y * side.y, distance - x * out.x - y * out.y);
        if (Math.abs(turn) > max) continue;
        const q = ring === 0 ? null : index % model.sectors[ring];
        spot = { x, y, turn, cell: { ring, q } };
        if (taken.every((t) => Math.hypot(t.x - x, t.y - y) > model.piece.diameter)) return spot;
    }
    return spot ?? { x: 0, y: 0, turn: 0, cell: { ring: 0, q: null } };
}
