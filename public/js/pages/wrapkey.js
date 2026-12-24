/**
 * M+ 3D – Regnenøkkel. Valgene sendes til serveren, som lager modellen og PDF-en.
 * Antallet begrenses av byggeplaten som er valgt i 3MF-dialogen.
 */
import { WrapKeyViewer } from '../wrapkey-viewer.js';
import {
    API, $, fieldControl, setStatus, setFieldError, clearAllErrors, showMessage, hideMessage,
    bindHelpDialog, bindViewButtons, webglMissing, fmt, escapeHtml, CHECK_ICON,
} from '../ui.js';
import { initSheets } from '../sheets.js';
import { arrange, selectedPlate } from '../plate.js';

const MODEL = 'wrapkey';
const DEBOUNCE_MS = 350;

const state = { schema: null, values: {}, current: null, capacity: 1, seq: 0, abort: null };
let viewer = null;
let debounceTimer;

const sheets = initSheets({
    threeD: { label: 'Regnenøkkelen' },
    docs: [{ key: 'pdf', request: () => ({ url: `${API}?${pdfQuery()}` }) }],
    stl: () => (state.current?.parts ?? []).map((p) => ({ ...p, count: state.values.count, label: partLabel() })),
});

init().catch((err) => showMessage('Kunne ikke starte appen: ' + err.message));

async function init() {
    try {
        viewer = new WrapKeyViewer($('#viewer'));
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
    radios('notch', s.notches);
    radios('handle', s.handles);
    const box = $('#param-fields');
    box.innerHTML = '';
    for (const key of ['thickness', 'cord']) {
        box.appendChild(fieldControl(key, s.parameters[key], state.values[key], (v) => {
            state.values[key] = v;
            schedule();
        }));
    }
    $('#f-count').value = state.values.count;
    const d = s.parameters.distance;
    Object.assign($('#f-distance'), { min: d.min, max: d.max, step: d.step, value: state.values.distance });
    $('#distance-label').textContent = d.label;
    $('#distance-help').textContent = `${d.help} Standard er ${fmt(d.default)} mm.`;
}

function radios(name, options) {
    $(`#${name}-options`).innerHTML = Object.entries(options).map(([k, label]) =>
        `<label><input type="radio" name="${name}" value="${k}"${k === state.values[name] ? ' checked' : ''}> ${escapeHtml(label)}</label>`).join('');
}

function bindEvents() {
    bindHelpDialog();
    bindViewButtons(viewer);
    $('#controls').addEventListener('submit', (e) => e.preventDefault());
    $('#controls').addEventListener('change', (e) => {
        if (e.target.type !== 'radio') return;
        state.values[e.target.name] = e.target.value;
        schedule(0);
    });
    $('#f-distance').addEventListener('input', (e) => {
        state.values.distance = e.target.value;
        schedule();
    });
    $('#f-count').addEventListener('input', (e) => {
        const n = Math.round(Number(e.target.value));
        if (n >= 1) state.values.count = Math.min(n, Math.max(1, state.capacity));
    });
    $('#f-count').addEventListener('change', (e) => { e.target.value = state.values.count; });
    $('#show-paper').addEventListener('change', (e) => viewer?.showPaper(e.target.checked));
    $('#show-cord').addEventListener('change', (e) => viewer?.showCord(e.target.checked));
    window.addEventListener('m3d-plate', checkPlate);
}

/* ------------------------------------------------------------- Generering */

function schedule(ms = DEBOUNCE_MS) {
    clearTimeout(debounceTimer);
    // Den gamle modellen skal ikke kunne legges på byggeplaten med nye valg.
    state.seq++;
    state.abort?.abort();
    state.current = null;
    debounceTimer = setTimeout(generate, ms);
}

async function generate() {
    const seq = ++state.seq;
    state.abort?.abort();
    state.abort = new AbortController();
    setStatus('Lager modell …', true);
    try {
        // Antallet påvirker ikke modellen.
        const res = await fetch(`${API}?action=generate&model=${MODEL}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...state.values, count: 1 }),
            signal: state.abort.signal,
        });
        const data = await res.json().catch(() => ({ ok: false, error: 'Ugyldig svar fra serveren.' }));
        if (seq !== state.seq) return;
        clearAllErrors();
        if (!data.ok) {
            data.errors?.forEach((e) => setFieldError(e.field, e.message));
            if (data.errors?.some((e) => e.field === 'distance')) $('.props-more').open = true;
            showMessage(data.errors ? 'Noen verdier passer ikke. Se feilmeldingen ved feltet.' : data.error || 'Genereringen mislyktes.');
            setStatus('Ingen gyldig modell', false);
            $('#model-info').innerHTML = '<span class="invalid">Visningen viser forrige modell.</span>';
            return;
        }
        const stl = await fetch(data.stl_url, { signal: state.abort.signal });
        if (!stl.ok) throw new Error('Kunne ikke hente STL-filen.');
        const buffer = await stl.arrayBuffer();
        if (seq !== state.seq) return;
        viewer?.setModel(buffer, data.model);
        state.current = data;
        const d = data.model.dimensions;
        $('#model-info').innerHTML = `<span class="num">${fmt(d.length)} × ${fmt(d.width)} × ${fmt(d.thickness)} mm</span> · `
            + `<span class="valid">${CHECK_ICON}lukket og målriktig modell</span>`;
        setStatus(null);
        checkPlate();
    } catch (err) {
        if (err.name === 'AbortError') return;
        showMessage('Kontakten med serveren ble brutt. Prøv igjen.');
        setStatus('Feil', false);
    } finally {
        if (seq === state.seq) sheets.refresh();
    }
}

/** Hvor mange nøkler byggeplaten har plass til, og advarsel når den ikke har plass til noen. */
function checkPlate() {
    if (!state.current) return;
    const d = state.current.model.dimensions;
    const plate = selectedPlate();
    const [W, D, H] = plate.size;
    state.capacity = arrange([{ id: 1, size: [d.length, d.width, d.thickness], rot: 0, count: 99 }], W, D, H, plate.spacing).placed.length;
    state.values.count = Math.min(state.values.count, Math.max(1, state.capacity));
    $('#f-count').max = Math.max(1, state.capacity);
    $('#f-count').value = state.values.count;
    $('#count-help').textContent = state.capacity
        ? `Byggeplaten (${fmt(W)} × ${fmt(D)} mm) har plass til ${state.capacity}. Du velger printer under 3MF øverst.`
        : 'Du velger printer under 3MF øverst.';
    if (state.capacity) hideMessage();
    else {
        showMessage(`Nøkkelen får ikke plass på byggeplaten du har valgt (${fmt(W)} × ${fmt(D)} mm). `
            + 'Velg kortere håndtak eller en større printer. Ikke gjør nøkkelen mindre i sliceren, for da passer den ikke til arkene.', 'warn');
    }
}

function partLabel() {
    const v = state.values;
    return `Regnenøkkel, ${state.schema.notches[v.notch].toLowerCase()} hakk, ${state.schema.handles[v.handle].toLowerCase()} håndtak, ${fmt(v.thickness)} mm`;
}

function pdfQuery() {
    return new URLSearchParams({ action: 'pdf', model: MODEL, download: '1', ...state.values, count: 1 });
}
