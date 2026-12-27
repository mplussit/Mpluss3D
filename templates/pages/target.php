<?php /** Blinkspill. Tas inn av public/index.php. */ ?>
<main class="layout">
    <section class="viewer-wrap" aria-label="3D-forhåndsvisning">
        <nav id="sheet-tabs" class="sheet-tabs"></nav>
        <div class="viewer-surface">
            <div id="viewer" class="viewer" tabindex="0" aria-label="3D-modell av blinken med ringer, ark, fire katapulter og brikker. Dra for å rotere, rull eller knip for å zoome."></div>
            <div class="view-buttons" role="group" aria-label="Velg visning">
                <button type="button" data-view="iso" aria-pressed="true">Standard</button>
                <button type="button" data-view="top" aria-pressed="false">Topp</button>
                <button type="button" data-view="front" aria-pressed="false">Front</button>
            </div>
            <div id="viewer-status" class="viewer-status" role="status" hidden></div>
        </div>
        <div class="viewer-controls target-controls">
            <button type="button" id="shoot" class="btn btn-secondary btn-small" disabled>Skyt en runde</button>
            <p id="shot-result" class="target-result" role="status"></p>
            <button type="button" id="show-answer" class="btn btn-secondary btn-small" hidden>Vis svaret</button>
        </div>
        <div class="viewer-info">
            <div>
                <p id="model-info" class="model-info"></p>
                <p class="hint">Dra for å rotere · rull eller knip for å zoome · treffene i 3D er tilfeldige</p>
            </div>
        </div>
    </section>

    <aside class="panel" aria-label="Innstillinger">
        <form id="controls" novalidate>
            <div class="panel-top">
                <h2 class="panel-heading" id="ring-label">1 · Blink</h2>
                <label class="switch"><span>Avansert</span> <input type="checkbox" role="switch" id="advanced"></label>
            </div>
            <div id="ring-options" class="segmented segmented-compact" role="radiogroup" aria-labelledby="ring-label"></div>
            <p class="field-help">Alle ringene passer til samme bunn. Bokstaven står på ringene og på blinkarket.</p>
            <p class="field-error" data-error-for="ring_type"></p>
            <div id="board-fields" data-advanced hidden><p class="muted">Laster …</p></div>

            <hr class="rule">

            <h2 class="panel-heading" id="content-heading">2 · Poeng på arket</h2>
            <div id="content-options" data-advanced hidden class="segmented segmented-compact content-options" role="radiogroup" aria-labelledby="content-heading"></div>
            <p class="field-help" id="content-help"></p>
            <p class="field-error" data-error-for="content"></p>

            <div id="opt-range" class="opt-box">
                <div class="range-row" data-field="num_max">
                    <span class="range-label">Tall fra</span>
                    <input type="number" class="small-number" id="f-num_min" min="0" max="999" step="1" inputmode="numeric" aria-label="Tall fra">
                    <span>til</span>
                    <input type="number" class="small-number" id="f-num_max" min="0" max="999" step="1" inputmode="numeric" aria-label="Tall til">
                </div>
                <p class="field-error" data-error-for="num_min"></p>
                <p class="field-error" data-error-for="num_max"></p>
            </div>
            <div id="opt-factor" class="opt-box">
                <label class="type-count"><span>Ganges med høyst</span>
                    <input type="number" id="f-factor_max" min="4" max="10" step="1" inputmode="numeric"></label>
                <p class="field-error" data-error-for="factor_max"></p>
            </div>
            <div id="opt-custom" class="opt-box">
                <span class="control-label">Poeng fra midten og ut</span>
                <div id="value-fields" class="target-values"></div>
                <p class="field-error" data-error-for="values"></p>
            </div>
            <div id="opt-expressions" class="opt-box">
                <span class="control-label">Regnearter</span>
                <div id="ops-options" class="segmented segmented-compact op-options" role="group" aria-label="Regnearter"></div>
                <p class="field-error" data-error-for="ops"></p>
                <span class="control-label">Svar opptil</span>
                <div id="max-options" class="segmented segmented-compact" role="radiogroup" aria-label="Svar opptil"></div>
            </div>
            <button type="button" class="btn btn-secondary make-btn" id="make-new" data-advanced hidden>
                <span class="btn-title" id="make-title">Nye tall</span><span class="btn-sub" id="make-sub">Nytt blinkark og nye oppgaver</span>
            </button>

            <hr class="rule">

            <h2 class="panel-heading">3 · Brikker<span data-advanced hidden> og katapulter</span></h2>
            <div class="task-block">
                <label class="check"><input type="checkbox" id="f-numbered"> <span><strong>Tall på brikkene</strong> – poeng = brikken · feltet</span></label>
                <div class="sub-fields" id="sub-numbered">
                    <span class="control-label">Hvilke tall?</span>
                    <div id="piece-values" class="segmented segmented-compact op-options" role="group" aria-label="Tall på brikkene"></div>
                    <p class="field-error" data-error-for="piece_values"></p>
                    <div id="each-fields" data-advanced hidden></div>
                    <p class="field-help" id="stock-help"></p>
                </div>
            </div>
            <div id="count-fields"></div>
            <div id="piece-fields" data-advanced hidden></div>
            <p class="field-help" id="draw-help" data-advanced hidden></p>

            <hr class="rule">

            <h2 class="panel-heading">4 · Ark til elevene</h2>
            <div class="task-block">
                <label class="check"><input type="checkbox" id="f-task_score"> <span><strong>Poengskjema</strong> – regnestykkene og summen</span></label>
            </div>
            <div data-advanced hidden>
                <div class="task-block">
                    <label class="check"><input type="checkbox" id="f-task_calc"> <span><strong>Regn ut poengene</strong> – hvor mye ga runden?</span></label>
                    <div class="sub-fields" id="sub-calc">
                        <label class="type-count"><span>Antall oppgaver</span>
                            <input type="number" id="f-calc_count" min="1" max="8" step="1" inputmode="numeric"></label>
                        <p class="field-error" data-error-for="calc_count"></p>
                    </div>
                </div>
                <div class="task-block">
                    <label class="check"><input type="checkbox" id="f-task_find"> <span><strong>Finn treffene</strong> – hvilke felt gir summen?</span></label>
                    <div class="sub-fields" id="sub-find">
                        <label class="type-count"><span>Antall oppgaver</span>
                            <input type="number" id="f-find_count" min="1" max="8" step="1" inputmode="numeric"></label>
                        <span class="control-label">Brikker per oppgave</span>
                        <div id="find-size" class="segmented segmented-compact" role="radiogroup" aria-label="Brikker per oppgave">
                            <label><input type="radio" name="find_size" value="2"> To</label>
                            <label><input type="radio" name="find_size" value="3"> Tre</label>
                        </div>
                        <p class="field-error" data-error-for="find_count"></p>
                    </div>
                </div>
                <label class="type-count"><span>Antall sett med ulike tall</span>
                    <input type="number" id="f-variants" min="1" max="10" step="1" inputmode="numeric"></label>
                <p class="field-error" data-error-for="variants"></p>
            </div>
        </form>

        <div id="message" class="message" role="alert" hidden></div>
    </aside>
</main>
