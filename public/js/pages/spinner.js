/**
 * M+ 3D – Snurrebass. Valgene sendes til serveren, som lager plate, pinne og PDF.
 * «Snurr» viser i 3D hvordan den legger seg på en kant og hvilken verdi som gjelder.
 */
import { SpinnerViewer } from '../spinner-viewer.js';
import {
    API, $, fieldControl, setStatus, setFieldError, clearAllErrors, showMessage, hideMessage,
    bindHelpDialog, bindViewButtons, webglMissing, fmt, escapeHtml, CHECK_ICON,
} from '../ui.js';
import { initSheets } from '../sheets.js';

const MODEL = 'spinner';
const DEBOUNCE_MS = 350;

const state = { schema: null, values: {}, current: null, field: 0, seq: 0, abort: null };
let viewer = null;
let debounceTimer;

const sheets = initSheets({
    threeD: { label: 'Snurrebassen' },
    docs: [{ key: 'pdf', request: () => ({ url: `${API}?action=pdf&model=${MODEL}&download=1`, body: { ...state.values, count: 1 } }) }],
    stl: () => (state.current?.parts ?? []).map((p) => ({ ...p, count: state.values.count, label: partLabel(p) })),
});

init().catch((err) => showMessage('Kunne ikke starte appen: ' + err.message));

async function init() {
    try {
        viewer = new SpinnerViewer($('#viewer'));
    } catch (err) {
        webglMissing($('#viewer'));
    }
    const res = await fetch(`${API}?action=schema&model=${MODEL}`);
    if (!res.ok) throw new Error('mangler kontakt med serveren');
    state.schema = await res.json();
    state.values = { ...state.schema.defaults };
    buildForm();
    bindEvents();
    generate();
}

/* ------------------------------------------------------------------ Skjema */

function buildForm() {
    const s = state.schema;
    fields('#shape-fields', ['sides', 'size', 'thickness']);
    fields('#pin-fields', ['pin_width', 'pin_length', 'clearance']);
    fields('#count-fields', ['count']);
    $('#content-options').innerHTML = Object.entries(s.contents).map(([k, label]) =>
        `<label><input type="radio" name="content" value="${k}"${k === state.values.content ? ' checked' : ''}> ${escapeHtml(label)}</label>`).join('');
    $('#shape-buttons').innerHTML = s.shapes.map((shape) => {
        const d = shape.points.map(([x, y]) => `${x.toFixed(3)},${(-y).toFixed(3)}`).join(' ');
        return `<button type="button" data-char="${escapeHtml(shape.char)}" title="${escapeHtml(shape.name)}" aria-label="${escapeHtml(shape.name)}">`
            + `<svg viewBox="-1.1 -1.1 2.2 2.2" width="20" height="20" aria-hidden="true"><polygon points="${d}" fill="currentColor"/></svg></button>`;
    }).join('');
    renderValues();
}

function fields(box, keys) {
    $(box).innerHTML = '';
    for (const key of keys) {
        $(box).appendChild(fieldControl(key, state.schema.parameters[key], state.values[key], (v) => {
            state.values[key] = v;
            if (key === 'count') return;            // antallet påvirker ikke modellen
            if (key === 'sides') resizeValues();
            schedule();
        }));
    }
}

/** Ett felt per kant. Egne verdier beholdes når antall kanter endres. */
function resizeValues() {
    const { sides, content, values } = state.values;
    const preset = state.schema.presets[content] ?? state.schema.presets.numbers;
    state.values.values = Array.from({ length: sides }, (_, i) => (content === 'custom' && i < values.length ? values[i] : preset[i]));
    renderValues();
}

function renderValues() {
    state.field = Math.min(state.field, state.values.values.length - 1);
    $('#value-fields').innerHTML = state.values.values.map((v, i) =>
        `<input type="text" class="text-input" data-index="${i}" value="${escapeHtml(v)}" maxlength="${state.schema.max_chars + 1}"`
        + ` autocomplete="off" aria-label="Verdi i felt ${i + 1}">`).join('');
    markField();
}

function markField() {
    document.querySelectorAll('#value-fields input').forEach((el, i) => el.classList.toggle('current', i === state.field));
}

function setContent(content) {
    state.values.content = content;
    document.querySelectorAll('input[name="content"]').forEach((el) => { el.checked = el.value === content; });
}

function setValue(i, value) {
    if (state.values.content !== 'custom') setContent('custom');
    state.values.values[i] = value;
    schedule();
}

function bindEvents() {
    bindHelpDialog();
    bindViewButtons(viewer);
    $('#controls').addEventListener('submit', (e) => e.preventDefault());
    $('#content-options').addEventListener('change', (e) => {
        setContent(e.target.value);
        resizeValues();
        schedule(0);
    });
    const box = $('#value-fields');
    box.addEventListener('focusin', (e) => {
        state.field = Number(e.target.dataset.index);
        markField();
    });
    box.addEventListener('input', (e) => setValue(Number(e.target.dataset.index), e.target.value));
    $('#shape-buttons').addEventListener('click', (e) => {
        const char = e.target.closest('button')?.dataset.char;
        if (!char) return;
        box.children[state.field].value = char;
        setValue(state.field, char);
        state.field = (state.field + 1) % state.values.values.length;     // klart for neste felt
        markField();
    });
    $('#spin').addEventListener('click', spin);
}

async function spin() {
    if (!viewer || !state.current) return;
    const { values } = state.current.model;
    $('#spin-result').textContent = '';
    const sector = await viewer.spin();
    if (sector !== null) showResult(values[sector]);
}

function showResult(value) {
    const shape = state.schema.shapes.find((s) => s.char === value);
    $('#spin-result').textContent = `Verdien er ${shape ? shape.name : value}`;
}

/* ------------------------------------------------------------- Generering */

function schedule(ms = DEBOUNCE_MS) {
    clearTimeout(debounceTimer);
    // Den gamle modellen skal ikke kunne legges på byggeplaten med nye valg.
    state.seq++;
    state.abort?.abort();
    state.current = null;
    $('#spin').disabled = true;
    debounceTimer = setTimeout(generate, ms);
}

async function generate() {
    const seq = ++state.seq;
    state.abort?.abort();
    state.abort = new AbortController();
    const { signal } = state.abort;
    setStatus('Lager modell …', true);
    try {
        const res = await fetch(`${API}?action=generate&model=${MODEL}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...state.values, count: 1 }),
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
        const [plate, pin] = await Promise.all(['plate', 'pin'].map(async (key) => {
            const stl = await fetch(data.parts.find((p) => p.key === key).stl_url, { signal });
            if (!stl.ok) throw new Error('Kunne ikke hente STL-filen.');
            return stl.arrayBuffer();
        }));
        if (seq !== state.seq) return;
        viewer?.setModel(plate, pin, data.model);
        state.current = data;
        hideMessage();
        const m = data.model;
        $('#model-info').innerHTML = `Plate <span class="num">${fmt(m.dimensions.width)} × ${fmt(m.dimensions.depth)} × ${fmt(m.dimensions.height)} mm</span> · `
            + `<span class="valid">${CHECK_ICON}lukket og målriktig modell</span>`;
        $('#color-hint').textContent = `To farger: Legg inn et filamentbytte i sliceren ved det første laget over ${fmt(m.color_change)} mm. Da får symbolene og strekene den nye fargen. Skriv ut pinnen for seg hvis den skal ha bare én farge.`;
        $('#spin').disabled = !viewer;
        if (viewer) showResult(m.values[viewer.sector]);
        setStatus(null);
    } catch (err) {
        if (err.name === 'AbortError') return;
        showMessage('Kontakten med serveren ble brutt. Prøv igjen.');
        setStatus('Feil', false);
    } finally {
        if (seq === state.seq) sheets.refresh();
    }
}

function partLabel(part) {
    const v = state.values;
    return part.key === 'pin'
        ? `Pinne til snurrebass, ${fmt(v.pin_width)} × ${fmt(v.pin_length)} mm`
        : `Snurrebass, ${v.sides} kanter, ${fmt(v.size)} mm, ${state.schema.contents[v.content].toLowerCase()}`;
}
