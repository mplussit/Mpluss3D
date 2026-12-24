/**
 * 3D-visning av snurrebassen: plate og pinne satt sammen, liggende på en kant.
 * spin() snurrer den og lar den falle på en tilfeldig kant.
 */
import * as THREE from 'three';
import { ModelViewer } from './viewer.js';

const VIEWS = {
    iso:   [-0.45, -1, 0.75],
    top:   [0, -0.002, 1],
    front: [0, -1, 0.12],
};
const PLATE = new THREE.Color(0xf36d21);
const SYMBOL = new THREE.Color(0x161616);
const SPIN_MS = 2600;

export class SpinnerViewer extends ModelViewer {
    constructor(container) {
        super(container, VIEWS);
        this.fitFactor = 1.15;
        // yaw: retningen den faller i. lean: hellingen. body: snurringen om pinnen, med spissen i origo.
        this.yaw = new THREE.Group();
        this.lean = new THREE.Group();
        this.body = new THREE.Group();
        this.yaw.add(this.lean);
        this.lean.add(this.body);
        this.scene.add(this.yaw);
        this.plateMaterial = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.6, metalness: 0, flatShading: true });
        this.pinMaterial = new THREE.MeshStandardMaterial({ color: PLATE, roughness: 0.6, metalness: 0, flatShading: true });
        this.motion = null;
        this.sector = 0;
        this.setFocus(new THREE.Vector3(0, 0, 8), 28, false);
        this.setView('iso', false);
    }

    /** @param {ArrayBuffer} plate  @param {ArrayBuffer} pin  @param {object} model describe() fra serveren */
    setModel(plate, pin, model) {
        this.motion = null;
        for (const m of [...this.body.children]) {
            this.body.remove(m);
            m.geometry.dispose();
        }
        const g = this.loader.parse(plate);
        this.paint(g, model.color_change);
        g.translate(0, 0, model.plate_height);

        // Pinnen skrives ut liggende langs x. Her reises den, med flatene mot flatene i hullet.
        const p = this.loader.parse(pin);
        p.translate(0, 0, -model.pin.width / 2);
        p.rotateX(Math.PI / 6);
        p.rotateY(-Math.PI / 2);
        p.translate(0, 0, model.pin.length / 2);

        for (const [geometry, material] of [[g, this.plateMaterial], [p, this.pinMaterial]]) {
            const mesh = new THREE.Mesh(geometry, material);
            mesh.castShadow = true;
            mesh.receiveShadow = true;
            this.body.add(mesh);
        }
        this.model = model;
        this.sector = Math.min(this.sector, model.sides - 1);
        this.rest();
        const r = Math.max(model.dimensions.width, model.dimensions.depth) / 2;
        const changed = Math.abs((this.radius ?? 0) - r) > 1;
        this.radius = r;
        this.setFocus(new THREE.Vector3(0, 0, model.plate_height), Math.hypot(r, model.pin.length / 3), changed);
    }

    /** Alt over fargebyttet får symbolfargen, som ved filamentbytte i printeren. */
    paint(geometry, z) {
        const pos = geometry.getAttribute('position');
        const colors = new Float32Array(pos.count * 3);
        for (let i = 0; i < pos.count; i += 3) {
            const mid = (pos.getZ(i) + pos.getZ(i + 1) + pos.getZ(i + 2)) / 3;
            const c = mid > z + 0.001 ? SYMBOL : PLATE;
            for (let k = 0; k < 3; k++) c.toArray(colors, (i + k) * 3);
        }
        geometry.setAttribute('color', new THREE.BufferAttribute(colors, 3));
    }

    /** Vinkelen som gir kanten til feltet retning −y. */
    restAngle() { return (2 * Math.PI * this.sector) / this.model.sides; }

    /** Ligger på kanten til feltet this.sector. */
    rest() {
        this.body.rotation.z = this.restAngle();
        this.lean.rotation.x = THREE.MathUtils.degToRad(this.model.tilt);
    }

    /** Snurrer og stopper på en tilfeldig kant. @returns {Promise<number|null>} feltet, eller null hvis avbrutt */
    spin() {
        this.motion?.done(null);
        this.sector = Math.floor(Math.random() * this.model.sides);
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.rest();
            return Promise.resolve(this.sector);
        }
        return new Promise((resolve) => {
            this.motion = { start: performance.now(), done: resolve };
        });
    }

    tick() {
        if (this.motion) {
            const t = Math.min(1, (performance.now() - this.motion.start) / SPIN_MS);
            const left = (1 - t) ** 2;
            const fall = THREE.MathUtils.smoothstep(t, 0.6, 0.92);
            this.body.rotation.z = this.restAngle() + 14 * Math.PI * 2 * left;
            this.lean.rotation.x = THREE.MathUtils.degToRad(this.model.tilt) * fall;
            this.yaw.rotation.z = -3 * Math.PI * (1 - fall) ** 2;
            if (t >= 1) {
                const { done } = this.motion;
                this.motion = null;
                this.rest();
                done(this.sector);
            }
        }
        super.tick();
    }
}
