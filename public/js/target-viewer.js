/**
 * 3D-visning av blinkspillet: bunn, ark, ringer og fire katapulter satt sammen.
 * shoot() skyter en runde fra én av katapultene og sier hvilke felt brikkene landet i.
 *
 * Banen er en kasteparabel med riktig utskytingsvinkel. Hvor brikkene lander, er tilfeldig.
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
const GAP_MS = 450;             // mellom to skudd

export class TargetViewer extends ModelViewer {
    constructor(container) {
        super(container, VIEWS);
        this.fitFactor = 1.0;
        const material = (color, roughness = 0.6) => new THREE.MeshStandardMaterial({ color, roughness, metalness: 0, flatShading: true });
        this.trayMat = material(TRAY, 0.7);
        this.gridMat = material(GRID, 0.6);
        this.playerMats = PLAYERS.map((p) => material(p.color));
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

    /** @param {Record<string, ArrayBuffer>} stl  grid, tray, catapult og piece  @param {object} model  describe() */
    setModel(stl, model) {
        this.clearShots();
        for (const m of [...this.game.children]) {
            this.game.remove(m);
            m.geometry.dispose();
        }
        this.pieceGeometry?.dispose();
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
        const grid = add(load('grid'), this.gridMat);
        grid.rotation.z = Math.PI / 4;
        grid.position.z = model.floor + PAPER;

        const disc = new THREE.CircleGeometry(model.size / 2, 96);
        const sheet = new THREE.Mesh(disc, this.sheetMat);
        sheet.position.z = model.floor + PAPER;
        sheet.receiveShadow = true;
        this.game.add(sheet);

        // Katapulten er skrevet ut på siden: x ut fra blinken, y opp og z bredden.
        const catapult = load('catapult');
        for (let q = 0; q < 4; q++) {
            const { out, side } = axes(q);
            const mesh = add(q ? catapult.clone() : catapult, this.playerMats[q]);
            mesh.matrixAutoUpdate = false;
            mesh.matrix.makeBasis(out, new THREE.Vector3(0, 0, 1), side)
                .setPosition(out.clone().multiplyScalar(model.edge).addScaledVector(side, -model.catapult.width / 2));
        }

        this.pieceGeometry = load('piece');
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

    addPiece(q) {
        const mesh = new THREE.Mesh(this.pieceGeometry, this.playerMats[q]);
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        this.loose.add(mesh);
        return mesh;
    }

    /** Midten av undersiden på brikken når den ligger på katapulten til spiller q. */
    seat(q) {
        const [x, y] = this.model.catapult.seat;
        const p = axes(q).out.multiplyScalar(this.model.edge + x);
        p.z = y;
        return p;
    }

    /** Dreiningen når brikken er vippet $tilt radianer bakover mot spilleren (rundt sideaksen). */
    lean(mesh, q, tilt) {
        mesh.quaternion.setFromAxisAngle(axes(q).side, tilt);
    }

    /** En brikke klar på hver katapult. */
    placeReady() {
        this.ready = PLAYERS.map((_, q) => {
            const mesh = this.addPiece(q);
            mesh.position.copy(this.seat(q));
            this.lean(mesh, q, this.restTilt());
            return mesh;
        });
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
     * @returns {Promise<{ring: number, q: number|null}[]|null>} feltene, eller null hvis avbrutt
     */
    shoot(q) {
        this.clearShots();
        this.placeReady();
        const count = this.model.piece.per_player;
        for (let i = 0; i < count; i++) this.landed.push(randomSpot(this.model, this.landed));
        const cells = this.landed.map((s) => s.cell);
        const z = this.model.floor + PAPER;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            for (const s of this.landed) this.addPiece(q).position.set(s.x, s.y, z);
            return Promise.resolve(cells);
        }
        const start = performance.now() + 100;
        this.flights = this.landed.map((s, i) => ({
            q, start: start + i * GAP_MS, from: this.seat(q), to: new THREE.Vector3(s.x, s.y, z), mesh: null,
        }));
        return new Promise((resolve) => { this.done = (finished) => resolve(finished ? cells : null); });
    }

    tick() {
        if (this.flights.length) this.fly(performance.now());
        super.tick();
    }

    fly(now) {
        const slope = Math.tan(THREE.MathUtils.degToRad(this.model.catapult.angle));
        const { q } = this.flights[0];
        // Brikken på katapulten kommer på plass igjen mellom skuddene.
        const last = this.flights.findLast((f) => now >= f.start);
        this.ready[q].visible = !last || (last !== this.flights.at(-1) && now - last.start > GAP_MS * 0.6);
        for (const f of this.flights) {
            if (now < f.start) continue;
            f.mesh ??= this.addPiece(q);
            const t = Math.min(1, (now - f.start) / FLIGHT_MS);
            const d = Math.hypot(f.to.x - f.from.x, f.to.y - f.from.y);
            f.mesh.position.lerpVectors(f.from, f.to, t);
            f.mesh.position.z = f.from.z + d * slope * t - (f.from.z + d * slope - f.to.z) * t * t;
            this.lean(f.mesh, q, this.restTilt() * (1 - t) - 2 * Math.PI * t);
        }
        if (now >= this.flights.at(-1).start + FLIGHT_MS) {
            this.flights = [];
            const done = this.done;
            this.done = null;
            done?.(true);
        }
    }
}

/** Retningen ut fra blinken og til siden for katapult q (0 er foran, så mot klokka). */
function axes(q) {
    const a = -Math.PI / 2 + q * Math.PI / 2;
    return {
        out: new THREE.Vector3(Math.cos(a), Math.sin(a), 0),
        side: new THREE.Vector3(Math.sin(a), -Math.cos(a), 0),
    };
}

/**
 * Et tilfeldig sted der brikken ligger flatt i ett felt og ikke oppå en annen brikke.
 * @returns {{x: number, y: number, cell: {ring: number, q: number|null}}}
 */
export function randomSpot(model, taken, random = Math.random) {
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
        // Avstanden til ekene på diagonalene
        if (ring > 0 && (radius < model.walls[ring - 1] + r || Math.min(Math.abs(x - y), Math.abs(x + y)) / Math.SQRT2 < r)) continue;
        const q = ring === 0 ? null : Math.round((angle + Math.PI / 2) / (Math.PI / 2)) % 4;
        spot = { x, y, cell: { ring, q } };
        if (taken.every((t) => Math.hypot(t.x - x, t.y - y) > model.piece.diameter)) return spot;
    }
    return spot ?? { x: 0, y: 0, cell: { ring: 0, q: null } };
}
