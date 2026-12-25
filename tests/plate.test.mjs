/**
 * Tester for byggeplaten (public/js/plate.js) og slicerne (public/js/slicers.js).
 *
 *   node --test tests/plate.test.mjs
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import { arrange, parseStl, partFiles, writeStl, write3mf } from '../public/js/plate.js';
import { SLICERS, slicerLink } from '../public/js/slicers.js';

const read = (f) => {
    const b = fs.readFileSync(new URL(`../public/assets/kulespill/${f}`, import.meta.url));
    return b.buffer.slice(b.byteOffset, b.byteOffset + b.byteLength);
};
const item = (id, f, count, rot = 0) => {
    const bytes = read(f);
    return { id, label: f, filename: f, bytes, size: parseStl(bytes).size, count, rot };
};
const volume = (m) => {
    let v = 0;
    const p = m.positions;
    for (let i = 0; i < p.length; i += 9) {
        v += (p[i] * (p[i + 4] * p[i + 8] - p[i + 5] * p[i + 7]) - p[i + 1] * (p[i + 3] * p[i + 8] - p[i + 5] * p[i + 6])
            + p[i + 2] * (p[i + 3] * p[i + 7] - p[i + 4] * p[i + 6])) / 6;
    }
    return v;
};
const items = [item(1, 'sidedel-hoyre.stl', 1), item(2, 'pinne.stl', 3, 90)];
const layout = arrange(items, 256, 256, 256, 5);

test('STL med hele platen: alle figurene, riktig plassert, uten speiling', () => {
    assert.equal(layout.placed.length, 4);
    const stl = writeStl(items, layout);
    const m = parseStl(stl.buffer);
    const [a, b] = items.map((it) => parseStl(it.bytes));
    assert.equal(m.count, a.count + 3 * b.count);
    assert.ok(Math.abs(volume(m) - volume(a) - 3 * volume(b)) < 1, 'volumet stemmer (og er positivt)');
    assert.ok(Math.abs(m.min[2]) < 1e-4);
    const edge = (f, k) => f(...layout.placed.map((p) => (k ? p.cy : p.cx) + (f === Math.min ? -1 : 1) * (k ? p.d : p.w) / 2));
    for (const k of [0, 1]) {
        assert.ok(Math.abs(m.min[k] - edge(Math.min, k)) < 0.01);
        assert.ok(Math.abs(m.max[k] - edge(Math.max, k)) < 0.01);
    }
    assert.ok(!new TextDecoder().decode(stl.slice(0, 5)).startsWith('solid'));
});

test('én STL per figur, med antallet og ulike navn', () => {
    const same = [...items, { ...items[1], id: 3, rot: 0 }];
    const files = partFiles(same, arrange(same, 256, 256, 256, 5));
    assert.deepEqual(files.map((f) => f.name), ['sidedel-hoyre.stl', 'pinne_x3.stl', 'pinne_x3-2.stl']);
    assert.deepEqual(new Uint8Array(read('pinne.stl')), files[1].bytes);
});

test('lenkene til slicerne', () => {
    const url = 'https://3d.mpluss.no/api.php?action=plate&id=abc&fil=/terning.3mf';
    const enc = encodeURIComponent(url);
    assert.equal(slicerLink('bambu', url, 'Windows'), `bambustudio://open?file=${enc}`);
    assert.equal(slicerLink('bambu', url, 'MacIntel'), `bambustudioopen://${enc}`);
    assert.equal(slicerLink('orca', url), `orcaslicer://open?file=${enc}`);
    assert.equal(slicerLink('cura', url), `cura://open?file=${enc}`);
    for (const id of ['prusa', 'creality', 'annen', '', 'finnesikke']) assert.equal(slicerLink(id, url), null);
    assert.equal(new Set(SLICERS.map((s) => s.id)).size, SLICERS.length);
});

test('3MF-filen til PHP-testen', async () => {
    const bytes = await write3mf(items, layout, 'Prøve');
    assert.equal(String.fromCharCode(bytes[0], bytes[1]), 'PK');
    if (process.env.PLATE_OUT) fs.writeFileSync(process.env.PLATE_OUT, bytes);
});
