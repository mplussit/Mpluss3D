/**
 * 3D-visning av regnenøkkelen, med papirstrimmel og snor som valg.
 * Papiret og snoren er bare illustrasjon og er aldri med i filene.
 */
import * as THREE from 'three';
import { ModelViewer } from './viewer.js';

const VIEWS = {
    iso:    [0.35, -1.1, 1.2],
    top:    [0, -0.002, 1],
    bottom: [0, -0.002, -1],
};
const LIFT = 3;                 // nøkkelen løftes litt, så snoren på baksiden ikke ligger i bakken
const GAP = 0.15;               // papirets avstand fra platen
// Eksempel: uttrykk n på startsiden hører sammen med svaret ved hakk ANSWER[n - 1].
const ANSWER = [4, 9, 2, 7, 10, 1, 6, 3, 8, 5];

export class WrapKeyViewer extends ModelViewer {
    constructor(container) {
        super(container, VIEWS);
        this.fitFactor = 0.8;
        this.body = new THREE.Group();
        this.body.position.z = LIFT;
        this.paper = new THREE.Group();
        this.cord = new THREE.Group();
        this.paper.visible = false;
        this.cord.visible = false;
        this.body.add(this.paper, this.cord);
        this.scene.add(this.body);
        this.mesh = null;
        this.material = new THREE.MeshStandardMaterial({ color: 0xf36d21, roughness: 0.6, metalness: 0, flatShading: true });
        this.cordMaterial = new THREE.MeshStandardMaterial({ color: 0x2e6db4, roughness: 0.8 });
        this.setFocus(new THREE.Vector3(86, 0, 4), 90, false);
        this.setView('iso', false);
    }

    /** @param {ArrayBuffer} buffer  @param {object} model describe() fra serveren */
    setModel(buffer, model) {
        const geometry = this.loader.parse(buffer);
        if (this.mesh) {
            this.body.remove(this.mesh);
            this.mesh.geometry.dispose();
        }
        this.mesh = new THREE.Mesh(geometry, this.material);
        this.mesh.castShadow = true;
        this.mesh.receiveShadow = true;
        this.body.add(this.mesh);
        this.buildPaper(model);
        this.buildCord(model);

        const { length, width, thickness } = model.dimensions;
        const changed = Math.abs((this.length ?? 0) - length) > 5;
        this.length = length;
        this.setFocus(new THREE.Vector3(length / 2, 0, LIFT + thickness / 2), Math.hypot(length, width) / 2, changed);
    }

    showPaper(on) { this.paper.visible = on; }

    showCord(on) { this.cord.visible = on; }

    clear(group) {
        for (const m of [...group.children]) {
            group.remove(m);
            m.geometry.dispose();
            m.material.map?.dispose();
            if (m.material !== this.cordMaterial) m.material.dispose();
        }
    }

    buildPaper(model) {
        this.clear(this.paper);
        const t = model.dimensions.thickness;
        const length = model.paper.half - t / 2;
        const add = (z, back) => {
            const mesh = new THREE.Mesh(
                new THREE.PlaneGeometry(length, model.paper.width),
                new THREE.MeshBasicMaterial({ map: this.texture(model, length, back) }),
            );
            mesh.position.set(length / 2, 0, z);
            if (back) mesh.rotation.x = Math.PI;      // snudd: ser ned, samme x-retning
            this.paper.add(mesh);
        };
        add(t + GAP, false);
        add(-GAP, true);
        const end = new THREE.Mesh(
            new THREE.BoxGeometry(GAP, model.paper.width, t + 2 * GAP),
            new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.9 }),
        );
        end.position.set(-GAP / 2, 0, t / 2);
        this.paper.add(end);
    }

    /** Forsiden har uttrykk og svar, baksiden har strekene snoren skal ligge på. */
    texture(model, length, back) {
        const px = 8;
        const w = Math.round(length * px);
        const h = Math.round(model.paper.width * px);
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, w, h);
        const x = (n) => model.notch_x[n - 1] * px;
        if (back) {
            // Sett bakfra er startsiden øverst.
            ctx.strokeStyle = '#161616';
            ctx.lineWidth = 4;
            // Strekene peker mot hakkene, som ligger litt utenfor papiret.
            const out = (model.notch_y + model.cord / 2) * px - h / 2;
            for (let n = 1; n < 10; n++) {
                ctx.beginPath();
                ctx.moveTo(x(ANSWER[n - 1]), h + out);
                ctx.lineTo(x(n + 1), -out);
                ctx.stroke();
            }
        } else {
            ctx.fillStyle = '#161616';
            ctx.font = `600 ${4.4 * px}px Arial, Helvetica, sans-serif`;
            ctx.textBaseline = 'middle';
            const text = (s, n, y, align) => {        // leses med håndtaket ned
                ctx.save();
                ctx.translate(x(n), y);
                ctx.rotate(-Math.PI / 2);
                ctx.textAlign = align;
                ctx.fillText(s, 0, 0);
                ctx.restore();
            };
            for (let n = 1; n <= 10; n++) {
                text(`${n} + 10`, n, h - 2 * px, 'left');
                text(String(n + 10), ANSWER[n - 1], 2 * px, 'right');
            }
        }
        const tex = new THREE.CanvasTexture(canvas);
        tex.colorSpace = THREE.SRGBColorSpace;
        tex.anisotropy = this.renderer.capabilities.getMaxAnisotropy();
        return tex;
    }

    buildCord(model) {
        this.clear(this.cord);
        const r = model.cord / 2;
        const front = model.dimensions.thickness + GAP + r;
        const back = -GAP - r;
        const y = model.notch_y + r;
        const hole = model.cord_hole;
        const x = (n) => model.notch_x[n - 1];
        const pts = [[hole.x, hole.y, front], [hole.x, hole.y, back], [x(1), -y, back]];
        for (let n = 1; n <= 10; n++) {
            pts.push([x(n), -y, front], [x(ANSWER[n - 1]), y, front]);
            if (n < 10) pts.push([x(ANSWER[n - 1]), y, back], [x(n + 1), -y, back]);
        }
        const v = pts.map((p) => new THREE.Vector3(...p));
        for (let i = 0; i + 1 < v.length; i++) {
            const tube = new THREE.TubeGeometry(new THREE.LineCurve3(v[i], v[i + 1]), 1, r, 10);
            this.cord.add(new THREE.Mesh(tube, this.cordMaterial));
        }
        for (const p of v) this.ball(p, r);
        this.ball(v[0], r * 2);                       // knuten på forsiden
    }

    ball(p, r) {
        const mesh = new THREE.Mesh(new THREE.SphereGeometry(r, 14, 10), this.cordMaterial);
        mesh.position.copy(p);
        this.cord.add(mesh);
    }
}
