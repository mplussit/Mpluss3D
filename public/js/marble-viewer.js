/**
 * 3D-visning av kulespillet, satt sammen av de fem delene: hoveddel, to
 * sidedeler, papirbrett og pinne, med hullarket på papirbrettet.
 *
 * Delene er faste STL-filer (tegnet i SolidCraft), snudd slik de skrives ut.
 * «place» i konfigurasjonen setter hver del på plass. Alt ligger i gruppen
 * «game», som er vippet slik spillet står på bordet. Hoveddelen (A, B eller C)
 * kan byttes med setBoard(). Arket er hullarket fra serveren, tegnet som SVG og
 * lagt som tekstur, så innholdet syns gjennom hullene slik det vil gjøre på
 * det ferdige spillet.
 */
import * as THREE from 'three';
import { ModelViewer } from './viewer.js';
import { pageSvg } from './sheet-svg.js';

const VIEWS = {
    iso:   [0.55, -1.15, 1.25],
    top:   [0, -0.002, 1],
    front: [0, -1, 0.3],
};

const BOARD = 0xf36d21;
const SIDE = 0x3fb56e;
const TRAY = 0xc3cad4;
const PIN = 0x2e6db4;
const PAPER = 0.1;              // arkets tykkelse
const LIFT = 150;               // så høyt spillet løftes for å vise arket
const PX_PER_MM = 8;

export class MarbleViewer extends ModelViewer {
    /** @param {object} schema  fra api.php?action=schema: files.parts, sheet og stand */
    constructor(container, schema) {
        super(container, VIEWS);
        this.fitFactor = 1.05;
        this.parts = schema.files.parts;
        this.board = null;
        this.pin = null;
        this.lift = 0;
        this.liftTarget = 0;
        this.sheetKey = '';
        this.boardUrl = '';
        this.geometries = new Map();     // url → Promise<BufferGeometry>
        const material = (color, roughness) => new THREE.MeshStandardMaterial({ color, roughness, metalness: 0, flatShading: true });
        this.boardMat = material(BOARD, 0.55);
        this.sideMat = material(SIDE, 0.6);
        this.trayMat = material(TRAY, 0.7);
        this.pinMat = material(PIN, 0.55);
        this.sheetMat = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.9 });

        this.game = new THREE.Group();
        this.game.rotation.x = THREE.MathUtils.degToRad(schema.stand.angle);
        this.game.position.z = schema.stand.lift;
        this.scene.add(this.game);

        this.sheet = new THREE.Mesh(sheetGeometry(schema.sheet), this.sheetMat);
        this.sheet.position.z = schema.sheet.z + PAPER;
        this.sheet.receiveShadow = true;
        this.game.add(this.sheet);
        this.setFocus(new THREE.Vector3(0, -45, 35), 150, false, { fade: [220, 520], min: 120, max: 1400, shadow: 180 });
        this.setView('iso', false);
    }

    /** Henter en STL-fil (én gang per fil). */
    geometry(url) {
        if (!this.geometries.has(url)) {
            this.geometries.set(url, (async () => {
                const res = await fetch(url);
                if (!res.ok) throw new Error('Kunne ikke hente ' + url);
                return this.loader.parse(await res.arrayBuffer());
            })());
        }
        return this.geometries.get(url);
    }

    /** Laster alle delene. Hoveddelen og pinnen løftes sammen. */
    async load(boardUrl) {
        this.boardUrl = boardUrl;
        const keys = Object.keys(this.parts);
        const loaded = await Promise.all(keys.map((k) => this.geometry(this.parts[k].path)));
        // Brettet kan ha blitt byttet mens filene ble hentet: bruk det siste.
        const board = await this.geometry(this.boardUrl);
        const add = (geometry, material) => {
            const mesh = new THREE.Mesh(geometry, material);
            mesh.castShadow = true;
            mesh.receiveShadow = true;
            this.game.add(mesh);
            return mesh;
        };
        const mats = { right: this.sideMat, left: this.sideMat, pin: this.pinMat };
        keys.forEach((k, i) => {
            const mesh = add(loaded[i], mats[k] ?? this.trayMat);
            const m = new THREE.Matrix4().set(...this.parts[k].place, 0, 0, 0, 1);
            m.decompose(mesh.position, mesh.quaternion, mesh.scale);
            if (k === 'pin') this.pin = mesh;
        });
        this.pinZ = this.pin.position.z;
        this.board = add(board, this.boardMat);
        this.placeBoard();
    }

    /** Bytter spillbrett (A, B eller C). De andre delene er de samme. */
    async setBoard(url) {
        this.boardUrl = url;
        if (!this.board) return;            // load() bruker boardUrl når filene er hentet
        const g = await this.geometry(url);
        if (url === this.boardUrl) this.board.geometry = g;
    }

    /** Hullarket (en side fra describe().pages) som tekstur på arket. */
    async setSheet(page, sheet) {
        const key = JSON.stringify(page.items);
        if (key === this.sheetKey) return;
        this.sheetKey = key;
        const w = Math.round(sheet.width * PX_PER_MM);
        const h = Math.round(sheet.height * PX_PER_MM);
        // På PDF-siden er arket dreid 90° i en gruppe. Teksturen bruker elementene
        // i gruppen, som har arkets egne (udreide) koordinater.
        const board = page.items.find((it) => it.k === 'group')?.items;
        const svg = pageSvg(board ? { ...page, items: board } : page,
            { view: [sheet.x, sheet.y, sheet.width, sheet.height], width: w, height: h });
        const url = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }));
        try {
            const img = new Image();
            img.src = url;
            await img.decode();
            if (key !== this.sheetKey) return;
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            canvas.getContext('2d').drawImage(img, 0, 0, w, h);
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

    /** Løfter hoveddelen fra sidedelene så arket syns (animert). */
    setLifted(on) {
        this.liftTarget = on ? LIFT : 0;
    }

    placeBoard() {
        if (!this.board) return;
        this.board.position.z = this.lift;
        this.pin.position.z = this.pinZ + this.lift;
    }

    tick() {
        if (Math.abs(this.lift - this.liftTarget) > 0.01) {
            this.lift += (this.liftTarget - this.lift) * 0.15;
            if (Math.abs(this.lift - this.liftTarget) < 0.05) this.lift = this.liftTarget;
            this.placeBoard();
        }
        super.tick();
    }
}

/** Arket med rund topp, i spillets koordinater. Teksturen dekker hele rektangelet rundt. */
function sheetGeometry({ width, length, top_y: top, arc_r: r }) {
    const w = width / 2;
    const bottom = top - length;
    const shape = new THREE.Shape();
    shape.moveTo(-w, bottom);
    shape.lineTo(w, bottom);
    shape.absarc(0, top - r, r, 0, Math.PI, false);
    shape.closePath();
    const g = new THREE.ShapeGeometry(shape, 48);
    const { position, uv } = g.attributes;
    for (let i = 0; i < position.count; i++) {
        uv.setXY(i, (position.getX(i) + w) / width, (position.getY(i) - bottom) / length);
    }
    return g;
}
