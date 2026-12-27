/**
 * M+ 3D – Blinkspill. Valgene sendes til serveren, som lager delene og arkene.
 * Enkelt oppsett viser bare valgene i SIMPLE. Resten har standardverdiene til læreren slår på «Avansert».
 * «Skyt en runde» viser tilfeldige treff i 3D og regnestykket som gir poengene.
 */
import { TargetViewer, PLAYERS } from '../target-viewer.js';
import {
    API, $, fieldControl, setStatus, setFieldError, clearAllErrors, showMessage, hideMessage,
    bindHelpDialog, bindViewButtons, webglMissing, fmt, escapeHtml, CHECK_ICON,
} from '../ui.js';
import { initSheets } from '../sheets.js';

const MODEL = 'target';
const DEBOUNCE_MS = 350;
const NUMBERS = ['num_min', 'num_max', 'factor_max', 'calc_count', 'find_count', 'variants'];
const CHECKS = ['numbered', 'task_score', 'task_calc', 'task_find'];
// Valgene i enkelt oppsett. Frøet er med, så arket er det samme når «Avansert» slås på.
const SIMPLE = ['ring_type', 'num_min', 'num_max', 'numbered', 'piece_values', 'task_score', 'seed'];
const OP_LABELS = { '+': '+', '*': '·' };
const CUSTOM_START = [50, 25, 10, 5, 1];        // egne tall når læreren begynner
const HELP = {
    numbers: 'Alle feltene i en ring gir like mange poeng. Elevene ganger antall treff med poengene.',
    factors: 'Hvert felt har et gangestykke. Alle feltene i samme ring har samme siste tall.',
    expressions: 'Hvert felt har sitt eget regnestykke. De største svarene står nærmest midten.',
    custom: 'Skriv poengene selv, for eksempel tallene i en gangetabell.',
};
const HELP_NUMBERED = {
    numbers: 'Alle feltene i en ring gir like mange poeng. Elevene ganger tallet på brikken med tallet i feltet.',
    factors: 'Hvert felt har et gangestykke. Elevene regner det ut og ganger med tallet på brikken.',
    expressions: 'Hvert felt har sitt eget regnestykke. Elevene regner det ut og ganger med tallet på brikken.',
    custom: 'Skriv poengene selv, for eksempel tallene i en gangetabell. Elevene ganger dem med tallet på brikken.',
};

const state = { schema: null, values: {}, advanced: false, current: null, stlUrls: '', player: 0, answer: '', seq: 0, abort: null };
let viewer = null;
let debounceTimer;

const sheets = initSheets({
    threeD: { label: 'Blinkspillet' },
    docs: [{ key: 'pdf', request: () => ({ url: `${API}?action=pdf&model=${MODEL}&download=1`, body: settings() }) }],
    stl: () => (state.current?.parts ?? []).map((p) => ({ ...p, label: partLabel(p) })),
});

init().catch((err) => showMessage('Kunne ikke starte appen: ' + err.message));

async function init() {
    try {
        viewer = new TargetViewer($('#viewer'));
    } catch (err) {
        webglMissing($('#viewer'));
    }
    const res = await fetch(`${API}?action=schema&model=${MODEL}`);
    if (!res.ok) throw new Error('mangler kontakt med serveren');
    state.schema = await res.json();
    state.values = { ...state.schema.defaults, values: customValues(state.schema.ring_types[state.schema.defaults.ring_type].length, []), seed: newSeed() };
    buildForm();
    bindEvents();
    sync();
    generate();
}

/** Valgene som gjelder nå. De skjulte valgene i state.values huskes til «Avansert» slås på igjen. */
function settings() {
    const v = state.values;
    if (state.advanced) return v;
    const simple = Object.fromEntries(SIMPLE.map((k) => [k, v[k]]));
    return { ...state.schema.defaults, ...simple, piece_each: enoughEach(state.schema.defaults.piece_each) };
}

/** Så mange av hvert tall at spilleren får nok brikker, også når det bare er valgt ett tall. */
function enoughEach(each) {
    return Math.max(each, Math.ceil(state.schema.piece_total[0] / Math.max(1, state.values.piece_values.length)));
}

function newSeed() {
    return 1 + Math.floor(Math.random() * 2147483646);
}

/** Egne tall, fra midten og ut. De som er skrevet, beholdes når ringene byttes. */
function customValues(rings, old) {
    return Array.from({ length: rings }, (_, i) => old[i] ?? CUSTOM_START[i]);
}

/* ------------------------------------------------------------------ Skjema */

function buildForm() {
    const s = state.schema;
    fields('#board-fields', ['size', 'clearance']);
    fields('#count-fields', ['pieces']);
    fields('#each-fields', ['piece_each']);
    fields('#piece-fields', ['piece', 'spring']);
    $('#ring-options').innerHTML = Object.entries(s.ring_types).map(([type, sectors]) =>
        `<label><input type="radio" name="ring_type" value="${type}"> <strong>${type}</strong> ${sectors.reduce((a, b) => a + b)} rom</label>`).join('');
    $('#piece-values').innerHTML = Array.from({ length: s.piece_max }, (_, i) =>
        `<label><input type="checkbox" name="piece_values" value="${i + 1}"> ${i + 1}</label>`).join('');
    $('#content-options').innerHTML = Object.entries(s.contents).map(([k, label]) =>
        `<label><input type="radio" name="content" value="${k}"> ${escapeHtml(label)}</label>`).join('');
    $('#ops-options').innerHTML = Object.entries(s.operations).map(([op, name]) =>
        `<label title="${escapeHtml(name)}"><input type="checkbox" name="ops" value="${escapeHtml(op)}"> <span class="op-sign">${OP_LABELS[op]}</span></label>`).join('');
    $('#max-options').innerHTML = s.expression_max.map((m) =>
        `<label><input type="radio" name="expr_max" value="${m}"> ${m}</label>`).join('');
}

function fields(box, keys) {
    $(box).innerHTML = '';
    for (const key of keys) {
        $(box).appendChild(fieldControl(key, state.schema.parameters[key], state.values[key], (v) => {
            state.values[key] = v;
            if (key === 'piece_each') renderStock();
            schedule();
        }));
    }
}

function renderValues() {
    $('#value-fields').innerHTML = state.values.values.map((v, i) =>
        `<input type="number" class="small-number" data-index="${i}" value="${escapeHtml(v)}" min="0" max="${state.schema.custom_max}" step="1"`
        + ` inputmode="numeric" aria-label="${i ? `Poeng i ring ${i} utenfor midten` : 'Poeng i midten'}">`).join('');
}

/** «Hver spiller får 6 brikker. Skriv ut 24.» */
function renderStock() {
    const s = settings();
    const n = s.piece_values.length * s.piece_each;
    $('#stock-help').textContent = `Hver spiller begynner med ${n} brikker, til sammen ${4 * n}. `
        + 'Havner en brikke i feltet foran katapulten til en annen, skifter den eier.';
}

/** Setter kontrollene fra state.values og viser bare det som gjelder. */
function sync() {
    const v = state.values;
    const s = settings();
    $('#advanced').checked = state.advanced;
    document.querySelectorAll('#controls [data-advanced]').forEach((el) => { el.hidden = !state.advanced; });
    const pick = (name, value) => document.querySelectorAll(`input[name="${name}"]`).forEach((el) => { el.checked = el.value === String(value); });
    pick('content', v.content);
    pick('ring_type', v.ring_type);
    pick('expr_max', v.expr_max);
    pick('find_size', v.find_size);
    document.querySelectorAll('input[name="ops"]').forEach((el) => { el.checked = v.ops.includes(el.value); });
    for (const k of NUMBERS) $(`#f-${k}`).value = v[k];
    for (const k of CHECKS) $(`#f-${k}`).checked = v[k];
    document.querySelectorAll('input[name="piece_values"]').forEach((el) => { el.checked = v.piece_values.includes(Number(el.value)); });
    renderValues();
    renderStock();
    $('#content-help').textContent = (s.numbered ? HELP_NUMBERED : HELP)[s.content];
    $('#sub-numbered').hidden = !s.numbered;
    $('#count-fields').hidden = !state.advanced || s.numbered;
    $('#opt-range').hidden = !['numbers', 'factors'].includes(s.content);
    $('#opt-factor').hidden = s.content !== 'factors';
    $('#opt-custom').hidden = s.content !== 'custom';
    $('#opt-expressions').hidden = s.content !== 'expressions';
    $('#sub-calc').hidden = !v.task_calc;
    $('#sub-find').hidden = !v.task_find;
    const custom = v.content === 'custom';
    $('#make-title').textContent = custom ? 'Nye oppgaver' : 'Nye tall';
    $('#make-sub').textContent = custom ? 'Poengene på arket er de samme' : 'Nytt blinkark og nye oppgaver';
}

function bindEvents() {
    bindHelpDialog();
    bindViewButtons(viewer);
    const form = $('#controls');
    form.addEventListener('submit', (e) => e.preventDefault());
    form.addEventListener('change', (e) => {
        const t = e.target;
        const v = state.values;
        if (t.id === 'advanced') {
            state.advanced = t.checked;
            if (t.checked) {
                v.piece_each = enoughEach(v.piece_each);
                fields('#each-fields', ['piece_each']);
            }
        } else if (t.name === 'content') v.content = t.value;
        else if (t.name === 'ops') v.ops = [...document.querySelectorAll('input[name="ops"]:checked')].map((el) => el.value);
        else if (t.name === 'piece_values') v.piece_values = [...document.querySelectorAll('input[name="piece_values"]:checked')].map((el) => Number(el.value));
        else if (t.name === 'ring_type') {
            v.ring_type = t.value;
            v.values = customValues(state.schema.ring_types[t.value].length, v.values);
        } else if (t.name === 'expr_max' || t.name === 'find_size') v[t.name] = Number(t.value);
        else if (CHECKS.includes(t.id.slice(2))) v[t.id.slice(2)] = t.checked;
        else return;
        sync();
        schedule(0);
    });
    form.addEventListener('input', (e) => {
        const t = e.target;
        if (t.type !== 'number') return;
        if (t.dataset.index !== undefined) state.values.values[Number(t.dataset.index)] = t.value;
        else state.values[t.id.slice(2)] = t.value;
        schedule();
    });
    $('#make-new').addEventListener('click', () => {
        state.values.seed = newSeed();
        schedule(0);
    });
    $('#shoot').addEventListener('click', shoot);
    $('#show-answer').addEventListener('click', () => {
        $('#shot-result').textContent = state.answer;
        $('#show-answer').hidden = true;
    });
}

/* ------------------------------------------------------------------ Skudd */

async function shoot() {
    if (!viewer || !state.current) return;
    const player = state.player;
    state.player = (player + 1) % PLAYERS.length;
    clearResult();
    const hits = await viewer.shoot(player);
    if (!hits) return;                          // avbrutt av en ny runde eller nye valg
    // Brikker som havnet foran en annen katapult, gir poeng til den spilleren. Skytteren står først.
    const owners = [player, ...PLAYERS.keys()].filter((q, i, all) => all.indexOf(q) === i);
    const results = owners.map((q) => [PLAYERS[q].name, hits.filter((h) => h.owner === q)]).filter(([, list]) => list.length)
        .map(([name, list]) => ({ name, ...calculation(list, state.current.model) }));
    $('#shot-result').textContent = results.map((r) => `${r.name}: ${r.text} = ?`).join('\n');
    state.answer = results.map((r) => `${r.name}: ${r.text} = ${r.sum}`).join('\n');
    $('#show-answer').textContent = results.length > 1 ? 'Vis svarene' : 'Vis svaret';
    $('#show-answer').hidden = false;
}

function clearResult() {
    $('#shot-result').textContent = '';
    $('#show-answer').hidden = true;
}

/** Regnestykket for en runde: «2 · 9 + 3 · 7», stykkene i feltene lagt sammen, eller brikken ganger feltet. */
function calculation(hits, { cells, content }) {
    const found = hits.map((h) => cells.find((c) => c.ring === h.ring && c.q === h.q));
    if (hits[0].value) {
        return {
            text: found.map((c, i) => `${hits[i].value} · ${c.op === '+' ? `(${c.label})` : c.label}`).join(' + '),
            sum: found.reduce((s, c, i) => s + hits[i].value * c.value, 0),
        };
    }
    const sum = found.reduce((s, c) => s + c.value, 0);
    if (content === 'numbers' || content === 'custom') {
        const count = new Map();
        for (const h of hits) count.set(h.ring, (count.get(h.ring) ?? 0) + 1);
        const terms = [...count].sort((a, b) => a[0] - b[0]).map(([ring, n]) => `${n} · ${cells.find((c) => c.ring === ring).value}`);
        return { text: terms.join(' + '), sum };
    }
    return { text: found.map((c) => (c.op === '+' ? `(${c.label})` : c.label)).join(' + '), sum };
}

/* ------------------------------------------------------------- Generering */

function schedule(ms = DEBOUNCE_MS) {
    clearTimeout(debounceTimer);
    // De gamle delene skal ikke kunne legges på byggeplaten med nye valg.
    state.seq++;
    state.abort?.abort();
    state.current = null;
    $('#shoot').disabled = true;
    debounceTimer = setTimeout(generate, ms);
}

async function generate() {
    const seq = ++state.seq;
    state.abort?.abort();
    state.abort = new AbortController();
    const { signal } = state.abort;
    setStatus('Lager spillet …', true);
    try {
        const res = await fetch(`${API}?action=generate&model=${MODEL}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(settings()),
            signal,
        });
        const data = await res.json().catch(() => ({ ok: false, error: 'Ugyldig svar fra serveren.' }));
        if (seq !== state.seq) return;
        clearAllErrors();
        if (!data.ok) {
            data.errors?.forEach((e) => setFieldError(e.field, e.message));
            showMessage(data.errors ? 'Noen verdier passer ikke. Se feilmeldingen ved feltet.' : data.error || 'Genereringen mislyktes.');
            setStatus('Ingen gyldig modell', false);
            $('#model-info').innerHTML = '<span class="invalid">Visningen viser forrige modell.</span>';
            return;
        }
        // Delene endres ikke når bare arket endres. Da hentes de ikke på nytt.
        const m = data.model;
        const urls = data.parts.map((p) => p.stl_url).join();
        if (viewer && urls !== state.stlUrls) {
            const stl = Object.fromEntries(await Promise.all(data.parts.map(async (p) => {
                const r = await fetch(p.stl_url, { signal });
                if (!r.ok) throw new Error('Kunne ikke hente STL-filen.');
                return [p.key, await r.arrayBuffer()];
            })));
            if (seq !== state.seq) return;
            viewer.setModel(stl, m);
            state.stlUrls = urls;
        } else if (viewer) {
            viewer.model = m;
            viewer.clearShots();
            viewer.placeReady();
        }
        await viewer?.setSheet(m.sheet);
        if (seq !== state.seq) return;
        clearResult();
        state.current = data;
        hideMessage();
        if (data.warnings?.length) showMessage(data.warnings.join(' '), 'warn');
        $('#model-info').innerHTML = `Bunn <span class="num">${fmt(m.edge * 2)} mm</span> · med katapulter <span class="num">${fmt(m.span)} mm</span> · `
            + `<span class="valid">${CHECK_ICON}lukkede og målriktige deler</span>`;
        $('#draw-help').textContent = `Beregnet: Trykk katapulten ca. ${fmt(m.catapult.draw.middle)} mm ned for å treffe midten, `
            + `og ca. ${fmt(m.catapult.draw.far)} mm for å nå kanten på den andre siden. `
            + `Den kan dreies ${fmt(m.catapult.turn)}° til hver side for å sikte.`;
        $('#shoot').disabled = !viewer;
        setStatus(null);
    } catch (err) {
        if (err.name === 'AbortError') return;
        console.error(err);
        showMessage('Kontakten med serveren ble brutt. Prøv igjen.');
        setStatus('Feil', false);
    } finally {
        if (seq === state.seq) sheets.refresh();
    }
}

function partLabel(part) {
    const v = settings();
    const value = part.key.startsWith('piece-') ? part.key.slice(6) : null;
    if (value) return `Brikke med ${value}, ${fmt(v.piece)} mm`;
    return {
        grid: `Ringer ${v.ring_type}, ${fmt(v.size)} mm`,
        tray: `Bunn, ${fmt(v.size)} mm`,
        catapult: `Katapult, fjær ${fmt(v.spring)} mm`,
        piece: `Brikke, ${fmt(v.piece)} mm`,
    }[part.key];
}
