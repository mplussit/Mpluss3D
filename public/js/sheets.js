/**
 * M+ 3D – arkfaner: 3D-faner og PDF-faner over forhåndsvisningen.
 *
 * 3D-fanene er visningsvalgene siden allerede har (en radiogruppe, f.eks.
 * «Samlet | Enkeltobjekt | Tallbygger»). Gruppen skjules, og et klikk på en
 * fane velger det tilsvarende valget, så sidens egen kode gjør resten.
 *
 * PDF-fanene er én fane per side i PDF-en(e). Serveren lager PDF-en med de
 * samme parameterne som nedlastingen, og sidene tegnes med pdf.js. Det er
 * altså nøyaktig den samme fila læreren får. Fanenavnene kommer fra serveren
 * (X-Page-Titles). PDF-ene hentes på nytt når innstillingene endres.
 *
 * Fasit: serveren sier hvilke sider som har svar (X-Answer-Pages). Da hentes
 * også fasiten (samme forespørsel med &fasit=1), og over forhåndsvisningen av
 * disse sidene står «Oppgave | Fasit». Valget gjelder for alle sidene til det endres.
 *
 * Bruk:
 *   const sheets = initSheets({
 *       threeD: { group: '#mode-options', label: 'Klossene' },   // eller bare label
 *       docs: [{ key: 'pdf', request: () => ({ url, body }) }],
 *       stl: () => state.current?.parts ?? [],   // til 3MF-byggeplaten (plate.js)
 *   });
 *   sheets.refresh();   // etter hver endring i innstillingene
 */
import * as pdfjs from 'pdfjs-dist';
import { initCollect } from './collect.js';
import { initPlate } from './plate.js';

pdfjs.GlobalWorkerOptions.workerSrc = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@6.2.108/build/pdf.worker.min.mjs';

const DEBOUNCE_MS = 400;

// Små ikoner foran fanenavnet: en terning for 3D-fanene og et liggende
// ark med «PDF» for PDF-fanene. De er pynt, skjermlesere leser bare navnet.
const ICONS = {
    '3d': '<svg class="sheet-tab-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false">'
        + '<path d="M8 1.5 14 4.75v6.5L8 14.5 2 11.25v-6.5Z M2 4.75 8 8l6-3.25 M8 8v6.5"'
        + ' fill="none" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/></svg>',
    pdf: '<svg class="sheet-tab-icon sheet-tab-icon-pdf" viewBox="0 0 20 14" aria-hidden="true" focusable="false">'
        + '<rect x="0.75" y="0.75" width="18.5" height="12.5" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.3"/>'
        + '<text x="10" y="9.6" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="6.6"'
        + ' font-weight="700" fill="currentColor">PDF</text></svg>',
};

/** Frigjør et pdf.js-dokument (nyere pdf.js har ikke destroy() på selve dokumentet). */
function closeDoc(doc) {
    doc?.loadingTask?.destroy();
}

export function initSheets({ threeD = {}, docs = [], stl = () => [] }) {
    // 3MF-knappen: STL-filene på siden kan legges på byggeplaten.
    initPlate(stl);
    const wrap = document.querySelector('.viewer-wrap');
    const bar = document.getElementById('sheet-tabs');
    // Fanene står i hele bredden rett under toppfeltet.
    document.querySelector('.layout')?.before(bar);
    const pane = document.createElement('div');
    pane.className = 'sheet-pane';
    pane.hidden = true;
    pane.innerHTML = `
        <div class="sheet-variant segmented segmented-compact" role="radiogroup" aria-label="Oppgave eller fasit" hidden>
            <label><input type="radio" name="sheet-variant" value="task" checked> Oppgave</label>
            <label><input type="radio" name="sheet-variant" value="fasit"> Fasit</label>
        </div>
        <div class="sheet-stage"><canvas class="sheet-canvas" role="img"></canvas><p class="sheet-note" role="status" hidden></p></div>
        <p class="hint sheet-hint">Forhåndsvisningen er den samme PDF-en som du får med PDF-knappen øverst.</p>`;
    wrap.querySelector('.viewer-surface').after(pane);
    const stage = pane.querySelector('.sheet-stage');
    const canvas = pane.querySelector('canvas');
    const note = pane.querySelector('.sheet-note');
    const variant = pane.querySelector('.sheet-variant');
    const hint = pane.querySelector('.sheet-hint');
    variant.addEventListener('change', () => {
        state.fasit = variant.querySelector('input:checked')?.value === 'fasit';
        drawPage();
    });

    const group = threeD.group ? document.querySelector(threeD.group) : null;
    if (group) group.closest('.control-group')?.setAttribute('hidden', '');

    const state = {
        active: { kind: '3d', index: 0 },
        loaded: docs.map(() => ({ key: null, doc: null, bytes: null, titles: [], answers: [], fasit: null, error: null })),
        fasit: false,          // vis fasiten på sidene som har en
        seq: 0,
        timer: null,
        renderTask: null,
    };

    /* ------------------------------------------------------------ Faner */

    function threeDOptions() {
        if (!group) return [{ label: threeD.label ?? '3D-modell', input: null }];
        return [...group.querySelectorAll('input[type=radio]')].map((input) => ({
            label: input.closest('label').textContent.trim(),
            input,
        }));
    }

    function pdfPages() {
        const pages = [];
        state.loaded.forEach((d, di) => {
            if (d.error) {
                pages.push({ doc: di, page: 0, label: 'Kan ikke lage arket', error: d.error });
                return;
            }
            const n = d.doc ? d.doc.numPages : 0;
            for (let p = 1; p <= n; p++) {
                pages.push({ doc: di, page: p, label: d.titles[p - 1] || `Side ${p}`, answer: d.answers.includes(p) });
            }
        });
        return pages;
    }

    function renderBar() {
        const three = threeDOptions();
        const pages = pdfPages();
        if (state.active.kind === '3d' && group) {
            const i = three.findIndex((o) => o.input.checked);
            state.active.index = Math.max(0, i);
        }
        if (state.active.kind === 'pdf' && state.active.index >= pages.length) {
            state.active.index = Math.max(0, pages.length - 1);
        }
        const tab = (kind, i, label) => {
            const on = state.active.kind === kind && state.active.index === i;
            return `<button type="button" role="tab" class="sheet-tab sheet-tab-${kind}" data-kind="${kind}" data-index="${i}"`
                + ` aria-selected="${on}" tabindex="${on ? 0 : -1}" title="${esc(label)}">`
                + `${ICONS[kind]}<span class="sheet-tab-label">${esc(label)}</span></button>`;
        };
        const loading = docs.length && !pages.length && !state.loaded.some((d) => d.error);
        bar.innerHTML = `
            ${three.map((o, i) => tab('3d', i, o.label)).join('')}
            ${pages.map((p, i) => tab('pdf', i, p.label)).join('')}
            ${loading ? '<span class="sheet-loading">Lager arkene …</span>' : ''}`;
    }

    bar.setAttribute('role', 'tablist');
    bar.setAttribute('aria-label', 'Faner: 3D-modell og sidene i PDF-en');
    bar.addEventListener('click', (e) => {
        const b = e.target.closest('.sheet-tab');
        if (b) select(b.dataset.kind, Number(b.dataset.index), true);
    });
    bar.addEventListener('keydown', (e) => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;
        const tabs = [...bar.querySelectorAll('.sheet-tab')];
        const cur = tabs.indexOf(document.activeElement);
        if (cur < 0) return;
        e.preventDefault();
        const next = e.key === 'Home' ? 0 : e.key === 'End' ? tabs.length - 1
            : (cur + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
        tabs[next].click();
        bar.querySelectorAll('.sheet-tab')[next]?.focus();
    });
    group?.addEventListener('change', () => { if (state.active.kind === '3d') renderBar(); });

    function select(kind, index, focus = false) {
        state.active = { kind, index };
        if (kind === '3d') {
            const opt = threeDOptions()[index];
            if (opt?.input && !opt.input.checked) {
                opt.input.checked = true;
                opt.input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
        wrap.dataset.tab = kind;
        pane.hidden = kind !== 'pdf';
        renderBar();
        if (focus) bar.querySelector('[aria-selected="true"]')?.focus();
        if (kind === 'pdf') drawPage();
        else window.dispatchEvent(new Event('resize'));   // 3D-visningen får riktig størrelse igjen
    }

    /* ------------------------------------------------------------ PDF */

    // PDF-ene hentes uavhengig av 3D-modellen. Er innstillingene ugyldige,
    // svarer serveren med en feilmelding, og den vises i stedet for arket.
    function refresh() {
        clearTimeout(state.timer);
        state.timer = setTimeout(load, DEBOUNCE_MS);
    }

    /** Henter én PDF. Med fasit: samme forespørsel med &fasit=1. */
    async function fetchPdf(req, fasit) {
        const url = fasit ? req.url + (req.url.includes('?') ? '&' : '?') + 'fasit=1' : req.url;
        const res = req.body
            ? await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(req.body) })
            : await fetch(url);
        const type = res.headers.get('Content-Type') || '';
        if (!res.ok || !type.includes('application/pdf')) {
            const data = await res.json().catch(() => ({}));
            throw new Error(data.error || 'Arket kunne ikke lages.');
        }
        const titles = parseTitles(res.headers.get('X-Page-Titles'));
        const answers = parseList(res.headers.get('X-Answer-Pages'));
        const bytes = new Uint8Array(await res.arrayBuffer());
        // pdf.js tar over bufferen, så den får en kopi. Originalen brukes av PDF-dialogen.
        const doc = await pdfjs.getDocument({ data: bytes.slice(), isEvalSupported: false }).promise;
        return { doc, bytes, titles, answers };
    }

    async function load() {
        const seq = ++state.seq;
        await Promise.all(docs.map(async (d, i) => {
            const req = d.request();
            const key = req.url + '|' + JSON.stringify(req.body ?? null);
            const cur = state.loaded[i];
            if (cur.key === key && (cur.doc || cur.error)) return;
            try {
                const got = await fetchPdf(req, false);
                if (seq !== state.seq) { closeDoc(got.doc); return; }
                closeDoc(cur.doc);
                closeDoc(cur.fasit?.doc);
                Object.assign(cur, { key, doc: got.doc, bytes: got.bytes, titles: got.titles, answers: got.answers, fasit: null, error: null });
            } catch (err) {
                if (seq !== state.seq) return;
                closeDoc(cur.doc);
                closeDoc(cur.fasit?.doc);
                Object.assign(cur, { key, doc: null, bytes: null, titles: [], answers: [], fasit: null, error: err.message || 'Arket kunne ikke lages.' });
            }
        }));
        if (seq !== state.seq) return;
        renderBar();
        collect.refresh();
        if (state.active.kind === 'pdf') drawPage();

        // Fasiten etterpå, for dokumentene som har sider med svar.
        await Promise.all(docs.map(async (d, i) => {
            const cur = state.loaded[i];
            if (!cur.doc || !cur.answers.length || cur.fasit) return;
            try {
                const got = await fetchPdf(d.request(), true);
                if (seq !== state.seq) { closeDoc(got.doc); return; }
                cur.fasit = { doc: got.doc, bytes: got.bytes };
            } catch {
                /* fasiten mangler; oppgaven vises fortsatt */
            }
        }));
        if (seq !== state.seq) return;
        collect.refresh();
        if (state.active.kind === 'pdf' && state.fasit) drawPage();
    }

    async function drawPage() {
        const page = pdfPages()[state.active.index];
        variant.hidden = !page?.answer;
        if (!page) return showNote('Lager arkene …');
        if (page.error) return showNote(page.error);
        const d = state.loaded[page.doc];
        const showFasit = state.fasit && page.answer;
        hint.textContent = showFasit
            ? 'Fasiten er de samme sidene med svarene fylt inn. Last den ned med PDF-knappen øverst.'
            : 'Forhåndsvisningen er den samme PDF-en som du får med PDF-knappen øverst.';
        if (showFasit && !d.fasit) return showNote('Lager fasiten …');
        const pdfPage = await (showFasit ? d.fasit.doc : d.doc).getPage(page.page);
        const zoom = window.m3dScale?.get() ?? 1;
        const box = stage.getBoundingClientRect();
        const unscaled = pdfPage.getViewport({ scale: 1 });
        // Plass i CSS-piksler inne i den (eventuelt forstørrede) flaten.
        const availW = Math.max(100, box.width / zoom - 24);
        const availH = Math.max(100, box.height / zoom - 24);
        const fit = Math.min(availW / unscaled.width, availH / unscaled.height);
        const ratio = (window.devicePixelRatio || 1) * zoom;
        const viewport = pdfPage.getViewport({ scale: fit * ratio });
        state.renderTask?.cancel();
        canvas.width = Math.round(viewport.width);
        canvas.height = Math.round(viewport.height);
        canvas.style.width = `${Math.round(unscaled.width * fit)}px`;
        canvas.style.height = `${Math.round(unscaled.height * fit)}px`;
        canvas.setAttribute('aria-label', `${page.label}${showFasit ? ' (fasit)' : ''}, side ${page.page} i PDF-en`);
        note.hidden = true;
        canvas.hidden = false;
        const task = pdfPage.render({ canvas, canvasContext: canvas.getContext('2d'), viewport });
        state.renderTask = task;
        try {
            await task.promise;
        } catch { /* avbrutt av en nyere tegning */ }
    }

    function showNote(text) {
        canvas.hidden = true;
        note.hidden = false;
        note.textContent = text;
    }

    let resizeTimer;
    const redraw = () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => { if (state.active.kind === 'pdf') drawPage(); }, 120);
    };
    window.addEventListener('m3d-scale', redraw);
    new ResizeObserver(redraw).observe(stage);

    // Valg som bare påvirker PDF-en (f.eks. nivå eller dekor) gir ikke alltid
    // ny 3D-modell. Sjekk derfor PDF-ene etter hver endring i panelet også.
    // load() henter bare PDF-er som faktisk er endret.
    const panel = document.querySelector('.panel');
    for (const type of ['input', 'change', 'click']) {
        panel?.addEventListener(type, () => setTimeout(refresh, 0));
    }

    // PDF-knappen i toppfeltet: lag PDF av valgte sider eller legg dem i oppsamlings-PDF-en.
    const collect = initCollect({
        documents: () => state.loaded.map((d) => ({
            bytes: d.bytes, titles: d.titles, numPages: d.doc ? d.doc.numPages : 0, error: d.error,
            answers: d.answers, fasitBytes: d.fasit?.bytes ?? null,
        })),
        loading: () => docs.length > 0 && state.loaded.some((d) => !d.doc && !d.error),
    });

    wrap.dataset.tab = '3d';
    renderBar();
    return { refresh, select };
}

function parseList(header) {
    try {
        const list = JSON.parse(header || '[]');
        return Array.isArray(list) ? list.map(Number) : [];
    } catch {
        return [];
    }
}

function parseTitles(header) {
    try {
        const list = JSON.parse(decodeURIComponent(header || '[]'));
        return Array.isArray(list) ? list.map(String) : [];
    } catch {
        return [];
    }
}

function esc(s) {
    return String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
}
