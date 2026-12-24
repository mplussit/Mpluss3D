<?php /** Snurrebass. Tas inn av public/index.php. */ ?>
<main class="layout">
    <section class="viewer-wrap" aria-label="3D-forhåndsvisning">
        <nav id="sheet-tabs" class="sheet-tabs"></nav>
        <div class="viewer-surface">
            <div id="viewer" class="viewer" tabindex="0" aria-label="3D-modell av snurrebassen. Dra for å rotere, rull eller knip for å zoome."></div>
            <div class="view-buttons" role="group" aria-label="Velg visning">
                <button type="button" data-view="iso" aria-pressed="true">Standard</button>
                <button type="button" data-view="top" aria-pressed="false">Topp</button>
                <button type="button" data-view="front" aria-pressed="false">Front</button>
            </div>
            <div id="viewer-status" class="viewer-status" role="status" hidden></div>
        </div>
        <div class="viewer-controls spinner-controls">
            <button type="button" id="spin" class="btn btn-secondary btn-small" disabled>Snurr</button>
            <p id="spin-result" class="spinner-result" role="status"></p>
        </div>
        <div class="viewer-info">
            <div>
                <p id="model-info" class="model-info"></p>
                <p class="hint">Dra for å rotere · rull eller knip for å zoome · verdien står i feltet med kanten ned mot bordet</p>
            </div>
        </div>
    </section>

    <aside class="panel" aria-label="Innstillinger">
        <form id="controls" novalidate>
            <h2 class="panel-heading">Snurrebassen</h2>
            <div id="shape-fields"><p class="muted">Laster …</p></div>

            <hr class="rule">

            <h2 class="panel-heading" id="content-heading">Verdier</h2>
            <div id="content-options" class="segmented segmented-compact" role="radiogroup" aria-labelledby="content-heading"></div>
            <div class="field" data-field="values">
                <div id="value-fields" class="spinner-values"></div>
                <p class="field-help">Skriv opptil fire tegn, eller velg et symbol til feltet du står i:</p>
                <div id="shape-buttons" class="spinner-shapes" role="group" aria-label="Sett inn symbol"></div>
                <p class="field-error" data-error-for="values"></p>
            </div>

            <hr class="rule">

            <h2 class="panel-heading">Pinnen</h2>
            <div id="pin-fields"></div>

            <hr class="rule">

            <div id="count-fields"></div>
        </form>

        <p class="hint" id="color-hint"></p>
        <div id="message" class="message" role="alert" hidden></div>
    </aside>
</main>
