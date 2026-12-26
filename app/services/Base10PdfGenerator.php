<?php
declare(strict_types=1);

/**
 * PDF for base 10-materiellet: seks A4-sider.
 *
 *   1  Oversikt til læreren: objektene, mål, antall, plassverdisystemet
 *   2  Bygg tall (med klossene, og fra tallord)
 *   3  Hvilket tall? (tegninger av klosser)
 *   4  Veksling
 *   5  Addisjon og subtraksjon
 *   6  Plassverditabell (liggende A4)
 *
 * Oppgavene lages av Base10Tasks og passer alltid til klossene i settet.
 * Oppgaver som ikke kan løses med klossene, er merket PAPIROPPGAVE.
 * Samme utseende som brøksirkel-PDF-en (WorksheetPdf).
 */
final class Base10PdfGenerator extends WorksheetPdf
{
    private const PAGES = 6;
    private const OBLIQUE = 0.5;     // dybdeforkorting i skråprojeksjonen

    private array $p;
    private Base10Tasks $tasks;
    /** @var list<int> plassverdiene i settet, størst først */
    private array $places;

    public function __construct(private Base10Model $model)
    {
    }

    public function render(array $params): string
    {
        $this->p = $params;
        $this->tasks = new Base10Tasks($this->model->countsByValue($params));
        $this->places = array_values(array_filter(Base10Tasks::PLACES, fn($v) => $this->tasks->has($v)));
        $this->newDocument('Base 10 – ' . Base10Model::fmt($params['unit']) . ' mm', !empty($params['_fasit']));

        $this->pageOverview();
        $this->pageBuild();
        $this->pageRead();
        $this->pageExchange();
        $this->pageArithmetic();
        $this->pageTable();
        return $this->pdf->Output('S');
    }

    protected function kicker(): string
    {
        return 'M+ 3D · Base 10';
    }

    protected function pageCount(): int
    {
        return self::PAGES;
    }

    protected function footerText(): string
    {
        $p = $this->p;
        $set = [];
        foreach ($p['types'] as $t) {
            $set[] = $this->model->countName($t, $p['counts'][$t]);
        }
        return sprintf(
            'enhet %s mm · avrunding %s mm · rutenett %s%s · sett: %s',
            Base10Model::fmt($p['unit']), Base10Model::fmt($p['edge_radius']),
            $p['grid'] ? Base10Model::fmt($p['groove_depth']) . ' × ' . Base10Model::fmt($p['groove_width']) . ' mm' : 'av',
            in_array('tusener', $p['types'], true) ? ' · tusener ' . ($p['hollow'] ? 'hul ' . Base10Model::fmt($p['wall']) . ' mm' : 'massiv') : '',
            implode(', ', $set)
        );
    }

    /* ================================================================ Side 1 */

    private function pageOverview(): void
    {
        $pdf = $this->pdf;
        $p = $this->p;
        $parts = $this->model->parts($p);
        $y = $this->header(1, 'Base 10 – plassverdimateriell', tab: 'Oversikt', school: false, lead: sprintf(
            'Klossene viser titallsystemet. Alle er bygd av samme enhet (%s mm), så ti av en type er like store som én av neste type.',
            Base10Model::fmt($p['unit'])
        ));
        [[$xL, $W], [$xR, $wR]] = $this->twoColumns();
        $top = $y;

        // --- Venstre spalte: alle valgte klosser i riktig innbyrdes størrelse --
        $layout = function (float $s) use ($parts): array {
            $items = [];
            $totalW = 0.0;
            foreach (array_reverse($parts) as $part) {
                [$w, $h] = $this->blockSize($part['info']['type'], $s);
                $items[] = [$part, $w, $h];
                $totalW += max($w, 26);
            }
            return [$items, $totalW];
        };
        $s = 3.0;
        [$items, $totalW] = $layout($s);
        while ($s > 1.5 && ($totalW + 6 * (count($items) - 1) > $W || max(array_column($items, 2)) > 50)) {
            $s -= 0.25;
            [$items, $totalW] = $layout($s);
        }
        $gap = count($items) > 1 ? max(0.0, min(14.0, ($W - $totalW) / (count($items) - 1))) : 0;
        $maxH = max(array_column($items, 2));
        $x = $xL + ($W - $totalW - $gap * (count($items) - 1)) / 2;
        $base = $y + $maxH;
        foreach ($items as [$part, $w, $h]) {
            $i = $part['info'];
            $cell = max($w, 26);
            $this->drawBlock($x + ($cell - $w) / 2, $base, $i['type'], $s);
            $cx = $x + $cell / 2;
            $pdf->SetFont('Helvetica', 'B', 11);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextCentered($cx, $base + 6, ucfirst($i['name']) . '  ·  ' . $i['value']);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetTextColor(...self::INK2);
            $pdf->TextCentered($cx, $base + 10.5, implode(' × ', array_map([Base10Model::class, 'fmt'], $i['size_mm'])) . ' mm');
            $x += $cell + $gap;
        }
        $y = $base + 16;

        // --- Tabell: hva skal skrives ut (fargen som en rute foran navnet) ----
        $y = $this->subheadingAt($xL, $y, 'Dette skal skrives ut');
        $rows = [];
        $pieces = 0;
        $grams = 0.0;
        foreach ($parts as $part) {
            $i = $part['info'];
            $pieces += $part['count'];
            $g = $part['count'] * $i['material']['print_g'];
            $grams += $g;
            $rows[] = [
                function (float $x, float $y, float $w, float $h) use ($i, $pdf): void {
                    $this->swatch($x, $y, $h, $i['color']);
                    $pdf->SetFont('Helvetica', 'B', 9.5);
                    $pdf->SetTextColor(...self::INK);
                    $pdf->TextUtf8($x + 8, $y + ($h + $this->capH(9.5)) / 2, ucfirst($i['name']) . ($i['hollow'] ? ' (hul)' : ''));
                },
                (string) $i['value'], implode(' × ', array_map([Base10Model::class, 'fmt'], $i['size_mm'])),
                $part['filename'], $part['count'] . ' stk', Base10Model::grams($g),
            ];
        }
        $y = $this->table($xL, $y, [['Objekt', 33], ['Verdi', 13], ['Mål (mm)', 26], ['STL-fil', 30], ['Antall', 15.25, 'L', true], ['PLA', 14]],
            $rows, 7.4, 9.5, ['Totalt', '', '', '', "$pieces stk", Base10Model::grams($grams)]) + 1.5;
        $y = $this->paragraph($y, sprintf(
            'PLA-vekten er et overslag med 2 vegger og 15 %% fyll. Med settet kan elevene bygge alle tall opp til %d.',
            $this->tasks->largestCanonical()
        ), 9, $xL, $W, self::INK2) + 3;

        // --- Teksten: høyre spalte (og under tabellen hvis det trengs) ------
        $print = 'Klossene ligger slik de skal skrives ut, og trenger ikke støtte. Anbefalt: PLA, 0,2 mm laghøyde, 2–3 vegger og 15 % fyll.';
        if (in_array('tusener', $p['types'], true)) {
            $print .= $p['hollow']
                ? ' Den hule tusenerkuben skrives ut med den åpne siden opp. Snu den etter utskrift.'
                : ' Den massive tusenerkuben bør skrives ut med lite fyll (10–15 %).';
        }
        $chain = function (float $x, float $y, float $w) use ($pdf): void {
            $cw = $w / 3;
            foreach (['10 enere = 1 tier', '10 tiere = 1 hundrer', '10 hundrere = 1 tusener'] as $k => $txt) {
                $pdf->SetFillColor(...self::SOFT);
                $pdf->SetDrawColor(...self::LINE);
                $pdf->SetLineWidth(0.25);
                $pdf->RectExact($x + $k * $cw, $y + 0.5, $cw, 8, 'FD');
                $size = 10;
                do {
                    $pdf->SetFont('Helvetica', 'B', $size);
                } while ($pdf->GetStringWidth($txt) > $cw - 2 && ($size -= 0.5) >= 8);
                $pdf->SetTextColor(...self::INK);
                $pdf->TextCentered($x + ($k + 0.5) * $cw, $y + 4.5 + $this->capH($size) / 2, $txt);
            }
        };
        $this->flowText([
            ['h', 'Plassverdisystemet'],
            ['p', 'Verdien til et siffer avhenger av plassen det står på: 243 = 200 + 40 + 3. Når vi har ti av en type, kan vi bytte dem mot én av '
                . 'neste type. Det er dette klossene viser:'],
            ['box', 9.5, $chain],
            ['h', 'Slik kan materiellet brukes'],
            ['li', 'Tell og grupper: Legg enere i grupper på ti og bytt hver gruppe mot en tier.'],
            ['li', "Bygg tall: Eleven bygger et tall med færrest mulig klosser og skriver hvor mange av hver type (side\u{A0}2 og\u{A0}3)."],
            ['li', "Veksle: Samme tall kan legges på flere måter. 120 kan være 1 hundrer og 2 tiere, eller 12 tiere (side\u{A0}4)."],
            ['li', "Regn: Legg begge tallene, slå sammen eller ta bort, og veksle når det trengs (side\u{A0}5)."],
            ['li', "Plassverditabell: Legg klossene i riktig kolonne og skriv sifrene under (side\u{A0}6)."],
            ['h', 'Utskrift'],
            ['p', $print],
        ], [[$xR, $top, $wR]]);
        $this->footer();
    }

    /* ================================================================ Side 2 */

    private function pageBuild(): void
    {
        $y = $this->header(2, 'Bygg tall', 'Bygg tallet med klossene. Bruk færrest mulig klosser. Skriv hvor mange du brukte av hver type.');
        $numbers = $this->tasks->buildNumbers(8);
        $build = [];
        foreach ($numbers as $n) {
            $build[] = ['tokens' => [['text', 'Bygg tallet '], ['strong', (string) $n], ['text', '.'], ['br'], ['pv', '', $this->places]],
                'answers' => [Base10Tasks::digits($n)]];
        }
        $words = [];
        foreach ($this->tasks->wordNumbers(4, $numbers) as $n) {
            $words[] = ['tokens' => [['text', 'Bygg: '], ['strong', Base10Tasks::words($n)], ['text', '.   Tallet er '], ['line']],
                'answer' => (string) $n];
        }
        $this->drawSections([
            ['title' => 'Bygg tallet', 'intro' => null, 'tasks' => $build],
            ['title' => 'Tallet er skrevet med ord', 'intro' => 'Bygg tallet med klossene, og skriv det med sifre.', 'tasks' => $words],
        ], $y);
        $this->footer();
    }

    /* ================================================================ Side 3 */

    private function pageRead(): void
    {
        $pdf = $this->pdf;
        $y = $this->header(3, 'Hvilket tall?', 'Se på klossene. Skriv tallet de viser. Bygg gjerne det samme med dine egne klosser.');
        $W = $this->contentW();
        $tasks = $this->tasks->readTasks(7);
        // Oppgavene i ruter over hele bredden. Klossene er så store som høyden tillater.
        $answerW = 62.0;
        $drawW = $W - 13 - $answerW - 8;
        $scaleOf = fn(array $rep, float $s): float => min($s, $s * $drawW / max(1, $this->groupWidth($rep, $s)));
        $height = fn(array $t, float $s): float => max(14.0, $this->groupHeight($t['rep'], $scaleOf($t['rep'], $s)) + 5) + ($t['challenge'] ? 7 : 0);
        $avail = $this->bottom() - $y;
        $s = 2.6;
        while ($s > 1.2 && array_sum(array_map(fn($t) => $height($t, $s), $tasks)) > $avail) {
            $s -= 0.1;
        }
        $sum = array_sum(array_map(fn($t) => $height($t, $s), $tasks));
        $extra = $tasks ? max(0.0, min(12.0, ($avail - $sum) / count($tasks))) : 0;
        foreach ($tasks as $i => $task) {
            $rowH = $height($task, $s) + $extra;
            if ($y + $rowH > $this->bottom() + 0.01) {
                break;
            }
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetLineWidth(self::FRAME);
            $pdf->RectExact(self::M, $y, $W, $rowH, 'D');
            $top = $y;
            if ($task['challenge']) {
                $tag = $this->tokenWidth(['tag', 'UTFORDRING'], 11);
                $this->drawTokens([['tag', 'UTFORDRING']], self::M + 13, $y + 4.6, 11);
                $pdf->SetFont('Helvetica', '', 11);
                $pdf->SetTextColor(...self::INK2);
                $pdf->TextUtf8(self::M + 13 + $tag, $y + 4.6 + $this->capH(11) / 2, 'Her er det flere enn ni av én type. Veksle først, eller tell.');
                $top += 7;
            }
            $mid = ($top + $y + $rowH) / 2;
            $ts = $scaleOf($task['rep'], $s);
            $pdf->SetFont('Helvetica', 'B', 13);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextUtf8(self::M + 3.2, $y + 3.4 + $this->capH(13), ($i + 1) . '.');
            $this->drawGroup(self::M + 13, $mid + $this->groupHeight($task['rep'], $ts) / 2, $task['rep'], $ts);
            // svarlinje
            $ax = self::M + $W - $answerW;
            $pdf->SetFont('Helvetica', '', 13);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextUtf8($ax, $mid + $this->capH(13) / 2, 'Tallet:');
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetLineWidth(self::FRAME);
            $base = $mid + $this->capH(13) / 2;
            $pdf->LineExact($ax + 16, $base + 1.1, $ax + $answerW - self::PAD, $base + 1.1);
            $this->answerOnLine($ax + 18, $base, $answerW - 24, (string) $task['answer'], 14);
            $y += $rowH;
        }
        $this->footer();
    }

    /* ================================================================ Side 4 */

    private function pageExchange(): void
    {
        $tasks = $this->tasks->exchangeTasks($this->model);
        $paper = in_array(true, array_column($tasks, 'paper'), true);
        $lead = 'Ti like klosser kan byttes mot én kloss av neste type, og én kloss kan byttes mot ti av typen under. Tallet blir det samme.';
        if ($paper) {
            $lead .= ' Oppgaver merket PAPIROPPGAVE kan ikke gjøres med klossene i dette settet. Tegn eller tenk i stedet.';
        }
        $y = $this->header(4, 'Veksling', $lead);
        $list = [];
        foreach ($tasks as $t) {
            $tokens = $t['tokens'];
            $task = ['tokens' => $tokens, 'answer' => $t['answer']];
            if (!empty($t['two_ways'])) {
                $places = $this->places ?: [10, 1];
                $task['tokens'][] = ['br'];
                $task['tokens'][] = ['pv', 'Måte 1:', $places];
                $task['tokens'][] = ['br'];
                $task['tokens'][] = ['pv', 'Måte 2:', $places];
                $task['answers'] = $this->twoWays($t['number'], $places);
            }
            $list[] = $task;
        }
        $this->drawSections([['title' => 'Veksle og finn svaret', 'intro' => null, 'tasks' => $list]], $y);
        $this->footer();
    }

    /* ================================================================ Side 5 */

    private function pageArithmetic(): void
    {
        $t = $this->tasks->arithmeticTasks(5);
        $paper = in_array(true, array_column(array_merge($t['add'], $t['sub']), 'paper'), true);
        $lead = 'Legg det første tallet med klossene. Legg til eller ta bort det andre tallet, og skriv svaret. '
            . 'Har du ti eller flere av én type, bytter du ti av dem mot én av neste type. Har du for få, bytter du én kloss mot ti.';
        if ($paper) {
            $lead .= ' Oppgaver merket PAPIROPPGAVE krever flere klosser enn settet har – regn dem på papiret.';
        }
        $y = $this->header(5, 'Addisjon og subtraksjon', $lead);
        // Som regnearkene i M+: én rute per stykke, med rutepapir til oppstilling.
        $tasks = [...$t['add'], ...$t['sub']];
        if (!$tasks) {
            $this->footer();
            return;
        }
        $pdf = $this->pdf;
        $n = count($tasks);
        $cols = $n > 8 ? 5 : ($n > 4 ? 4 : max(2, $n));
        $rows = (int) ceil($n / $cols);
        $cellW = $this->contentW() / $cols;
        $cellH = min(88.0, ($this->bottom() - $y) / $rows);
        foreach ($tasks as $i => $task) {
            $x0 = self::M + ($i % $cols) * $cellW;
            $y0 = $y + intdiv($i, $cols) * $cellH;
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetLineWidth(self::FRAME);
            $pdf->RectExact($x0, $y0, $cellW, $cellH, 'D');
            $pdf->SetFont('Helvetica', 'B', 13);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextUtf8($x0 + 3.2, $y0 + 3.4 + $this->capH(13), ($i + 1) . '.');
            if ($task['paper']) {
                $tag = ['tag', 'PAPIROPPGAVE'];
                $this->drawTokens([$tag], $x0 + $cellW - $this->tokenWidth($tag, 11) - 0.5, $y0 + 5, 11);
            }
            $sign = $task['op'] === '+' ? '+' : '−';
            $size = 17.0;
            $expr = "{$task['a']} $sign {$task['b']} =";
            while ($pdf->ScriptWidth($expr, $size) > $cellW - 10 && $size > 11) {
                $size -= 0.5;
            }
            $pdf->Script($x0 + $cellW / 2, $y0 + 15.5, $expr, $size, 'C');
            $this->columnGrid($x0, $y0 + 21, $cellW, $cellH - 21 - 15, $task, $sign);
            $ly = $y0 + $cellH - 5;
            $pdf->SetFont('Helvetica', '', 12);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextUtf8($x0 + 4.2, $ly - 0.6, 'Svar:');
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetLineWidth(self::FRAME);
            $pdf->LineExact($x0 + 16, $ly, $x0 + $cellW - 4.2, $ly);
            $this->answerOnLine($x0 + 18, $ly - 1.2, $cellW - 24, (string) $task['answer'], 14);
        }
        $this->footer();
    }

    /**
     * Rutepapir til oppstilling (ruter på 6,7 × 10,6 mm, som i M+), midt i feltet. Øverst er
     * raden for mente og lån. Eleven stiller opp selv, så tallene står bare i fasiten.
     */
    private function columnGrid(float $x, float $y, float $w, float $h, array $task, string $sign): void
    {
        $pdf = $this->pdf;
        [$cw, $ch] = [6.7, 10.6];
        $rows = max(3, min(4, (int) floor($h / $ch)));
        $ch = min($ch, $h / $rows);
        $digits = max(strlen((string) $task['a']), strlen((string) $task['b']), strlen((string) $task['answer']));
        $cols = max($digits + 1, (int) floor(($w - 9) / $cw));
        $x0 = $x + ($w - $cols * $cw) / 2;
        $y0 = $y + ($h - $rows * $ch) / 2;
        $pdf->SetDrawColor(...self::GRID);
        $pdf->SetLineWidth(self::TABLE);
        for ($r = 0; $r <= $rows; $r++) {
            $pdf->LineExact($x0, $y0 + $r * $ch, $x0 + $cols * $cw, $y0 + $r * $ch);
        }
        for ($c = 0; $c <= $cols; $c++) {
            $pdf->LineExact($x0 + $c * $cw, $y0, $x0 + $c * $cw, $y0 + $rows * $ch);
        }
        // Tallene står i kolonnene til høyre for midten, så det er plass til tegnet foran.
        $right = $cols - intdiv($cols - $digits - 1, 2);
        $line = function (string $s, int $row) use ($pdf, $x0, $y0, $cw, $ch, $right): void {
            foreach (array_reverse(str_split($s)) as $k => $d) {
                $pdf->Script($x0 + ($right - $k - 0.5) * $cw, $y0 + ($row + 0.5) * $ch, $d, 17, 'C', 'ss');
            }
        };
        $this->markAnswer();
        if (!$this->fasit) {
            return;
        }
        $first = $rows - 3;
        $line((string) $task['a'], $first);
        $line((string) $task['b'], $first + 1);
        $line((string) $task['answer'], $first + 2);
        $pdf->Script($x0 + ($right - $digits - 0.5) * $cw, $y0 + ($first + 1.5) * $ch, $sign, 17, 'C');
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(self::TABLE);
        $pdf->LineExact($x0 + ($right - $digits - 1) * $cw, $y0 + ($first + 2) * $ch, $x0 + $right * $cw, $y0 + ($first + 2) * $ch);
    }

    private function pageTable(): void
    {
        $pdf = $this->pdf;
        $y = $this->header(6, 'Plassverditabell', 'Legg klossene i riktig kolonne, eller tegn dem. Skriv sifrene i rutene under og tallet til høyre.', 'L');
        $W = $this->contentW();
        $numW = 47.5;
        $colW = ($W - $numW) / 4;
        $headH = 15.0;
        $rows = 4;
        $rowH = 14.0;
        $bigH = $this->bottom() - $y - $headH - $rows * $rowH - 7;

        foreach (Base10Tasks::PLACES as $k => $v) {
            $type = $this->model->typeForValue($v);
            $t = $this->model->type($type);
            $x = self::M + $k * $colW;
            $pdf->SetFillHex($t['color']['hex'], 0.75);
            $pdf->RectExact($x, $y, $colW, $headH, 'F');
            // liten tegning av klossen
            $s = $v === 1000 ? 0.75 : 0.9;
            [$bw, $bh] = $this->blockSize($type, $s, $v === 10 || $v === 100);
            $this->drawBlock($x + 4, $y + ($headH + $bh) / 2, $type, $s, $v === 10 || $v === 100);
            $pdf->SetFont('Helvetica', 'B', 15);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextUtf8($x + 8 + $bw, $y + 7, ucfirst($t['names'][1]));
            $value = $this->tasks->has($v) ? "verdi $v" : "verdi $v, ikke i settet";
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->SetFont('Helvetica', '', max(8.0, min(9.5, 9.5 * ($colW - 9 - $bw) / $pdf->GetStringWidth(LabelPdf::enc($value)))));
            $pdf->TextUtf8($x + 8 + $bw, $y + 12, $value);
        }
        $pdf->SetFillColor(...self::SOFT);
        $pdf->RectExact(self::M + 4 * $colW, $y, $numW, $headH, 'F');
        $pdf->SetFont('Helvetica', 'B', 15);
        $pdf->TextUtf8(self::M + 4 * $colW + 4.2, $y + ($headH + $this->capH(15)) / 2, 'Tallet');

        $top = $y + $headH;
        $pdf->SetFont('Helvetica', '', 11);
        $pdf->SetTextColor(...self::INK2);
        $pdf->TextUtf8(self::M + 4.2, $top + 6.5, 'Legg klossene her');
        // rader for sifre
        $rowsTop = $top + $bigH;
        for ($r = 0; $r < $rows; $r++) {
            $ry = $rowsTop + $r * $rowH;
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetLineWidth(self::FRAME);
            foreach (range(0, 3) as $k) {
                $pdf->RectExact(self::M + ($k + 0.5) * $colW - 5, $ry + 2, 10, 10, 'D');
            }
            $pdf->LineExact(self::M + 4 * $colW + 4.2, $ry + 11, self::M + $W - 4.2, $ry + 11);
        }
        // rammer
        $pdf->SetDrawColor(...self::RULE);
        for ($r = 1; $r < $rows; $r++) {
            $pdf->LineExact(self::M, $rowsTop + $r * $rowH, self::M + $W, $rowsTop + $r * $rowH);
        }
        $pdf->SetDrawColor(...self::INK);
        $pdf->RectExact(self::M, $y, $W, $headH + $bigH + $rows * $rowH, 'D');
        for ($k = 1; $k <= 4; $k++) {
            $pdf->LineExact(self::M + $k * $colW, $y, self::M + $k * $colW, $top + $bigH + $rows * $rowH);
        }
        $pdf->LineExact(self::M, $top, self::M + $W, $top);
        $pdf->LineExact(self::M, $rowsTop, self::M + $W, $rowsTop);

        $note = sprintf('Rutene er %s mm brede. Enere og tiere får plass. Hundrere og tusenere er større, så legg dem over kolonnen eller tegn dem.',
            Base10Model::fmt(round($colW)));
        if (10 * $this->p['unit'] <= $colW - 4) {
            $note = sprintf('Rutene er %s mm brede, så alle klossene får plass. Hundrere og tusenere kan legges oppå hverandre.', Base10Model::fmt(round($colW)));
        }
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->SetTextColor(...self::INK2);
        $pdf->TextUtf8(self::M, $this->bottom() - 1, $note);
        $this->footer();
    }

    /* ======================================================= Tegning av klosser */

    /** Mål på arket (bredde, høyde) for en kloss tegnet i skråprojeksjon. */
    private function blockSize(string $type, float $s, bool $flatFront = false): array
    {
        [$w, $d, $h] = $this->drawUnits($type, $flatFront);
        $D = $d * $s * self::OBLIQUE * M_SQRT1_2;
        return [$w * $s + $D, $h * $s + $D];
    }

    /**
     * Enheter [bredde, dybde, høyde] på tegningen. Tieren står oppreist, og
     * hundreren står med den store flaten mot leseren (som i lærebøker).
     */
    private function drawUnits(string $type, bool $flatFront = false): array
    {
        return match ($type) {
            'ener'    => [1, 1, 1],
            'tier'    => [1, 1, 10],
            'hundrer' => [10, 1, 10],
            default   => [10, 10, 10],
        };
    }

    /**
     * Tegner en kloss i skråprojeksjon med (x, yBase) = nedre venstre hjørne av
     * forsiden. Rutenettet viser enhetene.
     */
    private function drawBlock(float $x, float $yBase, string $type, float $s, bool $flatFront = false): void
    {
        $pdf = $this->pdf;
        $hex = $this->model->type($type)['color']['hex'];
        [$w, $d, $h] = $this->drawUnits($type, $flatFront);
        $W = $w * $s;
        $H = $h * $s;
        $D = $d * $s * self::OBLIQUE;
        $dx = $D * M_SQRT1_2;
        $dy = $D * M_SQRT1_2;
        $top = $yBase - $H;

        $pdf->SetLineWidth(max(0.12, min(0.25, $s * 0.08)));
        $pdf->SetDrawHex($hex, 0);
        $pdf->SetFillHex($hex, 0.35);
        $pdf->RectExact($x, $top, $W, $H, 'FD');
        $pdf->SetFillHex($hex, 0.6);
        $pdf->Polygon([[$x, $top], [$x + $W, $top], [$x + $W + $dx, $top - $dy], [$x + $dx, $top - $dy]], 'FD');
        $pdf->SetFillHex($hex, 0.05);
        $pdf->Polygon([[$x + $W, $yBase], [$x + $W + $dx, $yBase - $dy], [$x + $W + $dx, $top - $dy], [$x + $W, $top]], 'FD');

        if ($w * $h * $d === 1) {
            return;
        }
        $pdf->SetLineWidth(max(0.06, min(0.15, $s * 0.04)));
        $pdf->SetDrawHex($hex, 0);
        for ($i = 1; $i < $w; $i++) {           // forside og topp: loddrette
            $pdf->LineExact($x + $i * $s, $yBase, $x + $i * $s, $top);
            $pdf->LineExact($x + $i * $s, $top, $x + $i * $s + $dx, $top - $dy);
        }
        for ($j = 1; $j < $h; $j++) {           // forside og høyre side: vannrette
            $pdf->LineExact($x, $yBase - $j * $s, $x + $W, $yBase - $j * $s);
            $pdf->LineExact($x + $W, $yBase - $j * $s, $x + $W + $dx, $yBase - $j * $s - $dy);
        }
        for ($k = 1; $k < $d; $k++) {           // dybde: topp og høyre side
            $f = $k / $d;
            $pdf->LineExact($x + $f * $dx, $top - $f * $dy, $x + $W + $f * $dx, $top - $f * $dy);
            $pdf->LineExact($x + $W + $f * $dx, $yBase - $f * $dy, $x + $W + $f * $dx, $top - $f * $dy);
        }
    }

    private const GROUP_GAP = 4.0;

    /** Plassering av klossene i en sammensetning: [type, x, antall per rad …]. */
    private function groupLayout(array $rep, float $s): array
    {
        $items = [];
        $x = 0.0;
        foreach (Base10Tasks::PLACES as $v) {
            $n = $rep[$v] ?? 0;
            if ($n <= 0) {
                continue;
            }
            $type = $this->model->typeForValue($v);
            [$bw] = $this->blockSize($type, $s);
            if ($v === 1) {
                // enere i rader på fem
                $cols = min(5, $n);
                $step = $bw + 0.6 * $s;
                $items[] = ['type' => $type, 'x' => $x, 'n' => $n, 'cols' => $cols, 'step' => $step];
                $x += $cols * $step;
            } else {
                $step = $bw + ($v === 10 ? 0.6 : 1.0) * $s;
                $items[] = ['type' => $type, 'x' => $x, 'n' => $n, 'cols' => $n, 'step' => $step];
                $x += $n * $step;
            }
            $x += self::GROUP_GAP;
        }
        return ['items' => $items, 'width' => max(0.0, $x - self::GROUP_GAP)];
    }

    private function groupWidth(array $rep, float $s): float
    {
        return $this->groupLayout($rep, $s)['width'];
    }

    private function groupHeight(array $rep, float $s): float
    {
        $h = 0.0;
        foreach (Base10Tasks::PLACES as $v) {
            $n = $rep[$v] ?? 0;
            if ($n > 0) {
                [, $bh] = $this->blockSize($this->model->typeForValue($v), $s);
                $h = max($h, $v === 1 ? $bh + (int) (ceil($n / 5) - 1) * ($bh + 0.6 * $s) : $bh);
            }
        }
        return $h;
    }

    private function drawGroup(float $x0, float $base, array $rep, float $s): void
    {
        foreach ($this->groupLayout($rep, $s)['items'] as $it) {
            [, $bh] = $this->blockSize($it['type'], $s);
            for ($i = 0; $i < $it['n']; $i++) {
                $col = $i % $it['cols'];
                $row = intdiv($i, $it['cols']);
                $this->drawBlock($x0 + $it['x'] + $col * $it['step'], $base - $row * ($bh + 0.6 * $s), $it['type'], $s);
            }
        }
    }

    /**
     * Fasit for «Vis tallet på to måter»: færrest mulig klosser, og så med én
     * kloss vekslet til ti av typen under (bare plassene som vises på arket).
     * @param list<int> $places
     * @return list<array<int,int>>
     */
    private function twoWays(int $num, array $places): array
    {
        $first = Base10Tasks::digits($num);
        $smallest = min($places);
        foreach (array_reverse(array_values(array_filter($places, fn($v) => $v > $smallest))) as $v) {
            // Veksle fra den minste plassen som har klosser og kan veksles nedover.
            if ($first[$v] > 0 && in_array($v / 10, $places, true)) {
                $second = $first;
                $second[$v]--;
                $second[$v / 10] += 10;
                return [$first, $second];
            }
        }
        return [$first];
    }

    /* ======================================================= Egne tokens */

    // ['strong', tekst]                         uthevet tekst
    // ['pv', etikett, [1000,100,…], svar]       svarruter per plassverdi med navn (svar: [plass => antall])

    protected function answerSlot(string $type): ?int
    {
        return $type === 'pv' ? 3 : parent::answerSlot($type);
    }

    protected function customLineHeight(array $types): ?float
    {
        return in_array('pv', $types, true) ? 10.0 : null;
    }

    protected function customTokenWidth(array $t, float $size): ?float
    {
        $pdf = $this->pdf;
        if ($t[0] === 'strong') {
            $pdf->SetFont('Helvetica', 'B', $size);
            return $pdf->GetStringWidth(LabelPdf::enc($t[1]));
        }
        if ($t[0] === 'pv') {
            [$label, $name, $gap] = $this->pvSizes($t, $size);
            $w = 0.0;
            if ($t[1] !== '') {
                $pdf->SetFont('Helvetica', 'B', $label);
                $w += $pdf->GetStringWidth(LabelPdf::enc($t[1])) + 3;
            }
            $pdf->SetFont('Helvetica', '', $name);
            foreach ($t[2] as $v) {
                $w += $pdf->GetStringWidth(LabelPdf::enc($this->model->name($this->model->typeForValue($v), 1))) + 1.2 + 9 * $this->k + $gap;
            }
            return $w - $gap;
        }
        return null;
    }

    protected function drawCustomToken(array $t, float $x, float $yMid, float $size): bool
    {
        $pdf = $this->pdf;
        if ($t[0] === 'strong') {
            $pdf->SetFont('Helvetica', 'B', $size);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextUtf8($x, $yMid + $this->capH($size) / 2, $t[1]);
            return true;
        }
        if ($t[0] !== 'pv') {
            return false;
        }
        [$label, $nameSize, $gap] = $this->pvSizes($t, $size);
        $k = $this->k;
        if ($t[1] !== '') {
            $pdf->SetFont('Helvetica', 'B', $label);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextUtf8($x, $yMid + $this->capH($label) / 2, $t[1]);
            $x += $pdf->GetStringWidth(LabelPdf::enc($t[1])) + 3;
        }
        foreach ($t[2] as $v) {
            $type = $this->model->typeForValue($v);
            $name = $this->model->name($type, 1);
            $pdf->SetFont('Helvetica', '', $nameSize);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextUtf8($x, $yMid + $this->capH($nameSize) / 2, $name);
            $x += $pdf->GetStringWidth(LabelPdf::enc($name)) + 1.2;
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetFillHex($this->model->type($type)['color']['hex'], 0.85);
            $pdf->SetLineWidth(self::FRAME);
            $pdf->RectExact($x, $yMid - 4 * $k, 9 * $k, 8 * $k, 'FD');
            if (isset($t[3][$v])) {
                $this->answerInBox($x, $yMid - 4 * $k, 9 * $k, 8 * $k, (string) $t[3][$v], $size);
            }
            $x += 9 * $k + $gap;
        }
        return true;
    }

    /** Skrift (etikett, navn) og avstand for 'pv': mindre når alle fire plassene er med. */
    private function pvSizes(array $t, float $size): array
    {
        $many = count($t[2]) > 3;
        return [min($size, $many ? 10 : 12), min($size, $many ? 9 : 11), $many ? 1.8 : 4];
    }
}
