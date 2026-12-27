<?php
/** Regnenøkkel. Tas inn av public/index.php. */
$tasksHref = (require __DIR__ . '/../../app/config/config.php')['mplus_url'] . '/index.html?side=S389C&fag=math';
?>
<main class="layout">
    <section class="viewer-wrap" aria-label="3D-forhåndsvisning">
        <nav id="sheet-tabs" class="sheet-tabs"></nav>
        <div class="viewer-surface">
            <div id="viewer" class="viewer" tabindex="0" aria-label="3D-modell av regnenøkkelen. Dra for å rotere, rull eller knip for å zoome."></div>
            <div class="view-buttons" role="group" aria-label="Velg visning">
                <button type="button" data-view="iso" aria-pressed="true">Standard</button>
                <button type="button" data-view="top" aria-pressed="false">Forside</button>
                <button type="button" data-view="bottom" aria-pressed="false">Bakside</button>
            </div>
            <div id="viewer-status" class="viewer-status" role="status" hidden></div>
        </div>
        <div class="viewer-controls">
            <div class="control-group">
                <label class="check"><input type="checkbox" id="show-paper"> <span>Vis papirstrimmel</span></label>
                <label class="check"><input type="checkbox" id="show-cord"> <span>Vis snor</span></label>
            </div>
        </div>
        <div class="viewer-info">
            <div>
                <p id="model-info" class="model-info"></p>
                <p class="hint">Dra for å rotere · rull eller knip for å zoome · papir og snor er ikke med i 3MF-filen</p>
            </div>
        </div>
    </section>

    <aside class="panel" aria-label="Innstillinger">
        <form id="controls" novalidate>
            <h2 class="panel-heading" id="notch-heading">Hakk</h2>
            <div id="notch-options" class="segmented segmented-compact" role="radiogroup" aria-labelledby="notch-heading"></div>
            <p class="field-error" data-error-for="notch"></p>

            <hr class="rule">

            <h2 class="panel-heading" id="handle-heading">Håndtak</h2>
            <div id="handle-options" class="segmented segmented-compact" role="radiogroup" aria-labelledby="handle-heading"></div>
            <p class="field-error" data-error-for="handle"></p>

            <hr class="rule">

            <div id="param-fields"><p class="muted">Laster …</p></div>

            <div class="field mm-field" data-field="count">
                <label for="f-count" class="field-label">Antall</label>
                <div class="input-row"><input type="number" id="f-count" min="1" step="1" inputmode="numeric"></div>
                <p class="field-help" id="count-help"></p>
                <p class="field-error" data-error-for="count"></p>
            </div>

            <details class="props-more">
                <summary>Avansert</summary>
                <div class="field mm-field" data-field="distance">
                    <label for="f-distance" class="field-label" id="distance-label"></label>
                    <div class="input-row"><input type="number" id="f-distance" inputmode="decimal"> <span class="unit">mm</span></div>
                    <p class="field-help" id="distance-help"></p>
                    <p class="field-error" data-error-for="distance"></p>
                </div>
            </details>
        </form>

        <p class="hint">Oppgavene skriver du ut fra siden Regnenøkkel i M+, i 100 % (faktisk størrelse).</p>
        <p><a class="link-btn" href="<?= $e($tasksHref) ?>" target="_blank" rel="noopener" title="Åpnes i ny fane">Lag oppgavene i M+</a></p>
        <div id="message" class="message" role="alert" hidden></div>
    </aside>
</main>
