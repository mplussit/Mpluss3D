<?php
declare(strict_types=1);

/**
 * PDF for brøksirklene: fire A4-sider med undervisningsmateriale.
 *
 *   1  Oversikt: brøksettene, antall brikker per STL-fil, råd til læreren
 *   2  Sammenlign brøker (oppgaver laget fra de valgte nevnerne)
 *   3  Likeverdige brøker, eller flere sammenligninger hvis settet ikke har
 *      brøker som kan være like
 *   4  Arbeidsflate med sirkler i full størrelse og 100 mm-linjal
 *
 * Bygger på LabelPdf (FPDF), som terning-PDF-en. Alle mål i mm.
 */
final class FractionPdfGenerator extends WorksheetPdf
{
    private const PAGES = 4;

    private array $p;

    public function __construct(private FractionModel $model)
    {
    }

    public function render(array $params): string
    {
        $this->p = $params;
        $this->newDocument('Brøksirkler – ' . FractionModel::fmt($params['diameter']) . ' mm', !empty($params['_fasit']));

        $tasks = new FractionTasks($this->model, $params['denominators']);
        $this->pageOverview();
        $this->pageCompare($tasks);
        $this->pageEquivalent($tasks);
        $this->pageWorksheet();
        return $this->pdf->Output('S');
    }

    /* ================================================================ Side 1 */

    private function pageOverview(): void
    {
        $pdf = $this->pdf;
        $parts = $this->model->parts($this->p);
        $W = $this->contentW();
        $y = $this->header(1, 'Brøksirkler', tab: 'Oversikt', school: false, lead: sprintf(
            'Et sett med brøkbrikker til 3D-printing. Alle brikkene har samme diameter (%s mm), '
            . 'så brøker fra ulike sett kan sammenlignes direkte.',
            FractionModel::fmt($this->p['diameter'])
        ));

        // --- Illustrasjon av settene, på én rad over hele bredden -------------
        $n = count($parts);
        $cellW = min(50.0, $W / $n);
        $d = min(34.0, $cellW - 4);
        $x0 = self::M + ($W - $n * $cellW) / 2;
        foreach ($parts as $i => $part) {
            $den = $part['info']['denominator'];
            $cx = $x0 + ($i + 0.5) * $cellW;
            $cy = $y + $d / 2;
            $this->drawCircle($cx, $cy, $d / 2, $den, $den, $part['info']['color']);
            $this->drawFraction($cx - $this->fracWidth(1, $den, 12) / 2, $cy + $d / 2 + 7, 1, $den, 12, false, $den === 1);
            $size = 10;
            $name = LabelPdf::enc($this->model->name($den, $den === 1 ? 0 : 1));
            do {
                $pdf->SetFont('Helvetica', '', $size);
            } while ($pdf->GetStringWidth($name) > $cellW - 1 && ($size -= 0.5) >= 8);
            $pdf->SetTextColor(...self::INK2);
            $pdf->Text($cx - $pdf->GetStringWidth($name) / 2, $cy + $d / 2 + 17, $name);
        }
        $y += $d + 22;

        [[$xL, $wL], [$xR, $wR]] = $this->twoColumns();

        // --- Venstre spalte: hva skal skrives ut -----------------------------
        $top = $y;
        $y = $this->subheadingAt($xL, $y, 'Dette skal skrives ut');
        $rowH = min(9.0, ($this->bottom() - $y) / ($n + 2));
        $rows = [];
        $total = 0;
        foreach ($parts as $part) {
            $info = $part['info'];
            $total += $part['count'];
            $rows[] = [
                function (float $x, float $y, float $w, float $h) use ($info, $pdf): void {
                    $this->swatch($x, $y, $h, $info['color']);
                    $pdf->SetFont('Helvetica', '', 9.5);
                    $pdf->SetTextColor(...self::INK);
                    $pdf->TextUtf8($x + 8.2, $y + ($h + $this->capH(9.5)) / 2, $info['color_name']);
                },
                $info['fraction'], $info['name'], $part['filename'],
                $part['count'] . ' ' . ($part['count'] === 1 ? 'eksemplar' : 'eksemplarer'),
            ];
        }
        $this->table($xL, $y, [['Farge', 27], ['Brøk', 13, 'C', true], ['Brikke', 26], ['STL-fil', 37], ['Antall', $wL - 103, 'L', true]],
            $rows, $rowH, 10, ['Totalt', '', '', '', "$total brikker"]);

        // --- Til læreren og innstillingene: høyre spalte ----------------------
        $blocks = [
            ['h', 'Til læreren'],
            ['li', 'Hver STL-fil er én brikke. Skriv ut fila så mange ganger som det står under «Antall».'],
            ['li', 'Bruk gjerne én farge for hvert brøksett. Da er det lett å skille settene fra hverandre.'],
            ['li', sprintf('Brikkene ligger flatt og trenger ikke støtte. Klaringen på %s mm gir en liten spalte mellom dem, '
                . 'men sirkelen er fortsatt %s mm i diameter.',
                FractionModel::fmt($this->p['clearance']), FractionModel::fmt($this->p['diameter']))],
            ['li', 'Side 2 og 3 har oppgaver til brikkene i settet. Side 4 har sirkler i full størrelse som brikkene kan legges på.'],
            ['li', $this->p['labels']
                ? sprintf('Brøken er senket ned %s mm i hver brikke.', FractionModel::fmt($this->p['label_depth']))
                : 'Brikkene har ikke brøk skrevet på seg. Elevene kan skrive den på med tusj.'],
        ];
        foreach ($this->model->warnings($this->p) as $w) {
            $blocks[] = ['li', $w];
        }
        $blocks[] = ['h', 'Innstillinger'];
        $blocks[] = ['p', sprintf(
            'Diameter %s mm, tykkelse %s mm, klaring %s mm, kantavrunding %s mm, merking: %s.',
            FractionModel::fmt($this->p['diameter']), FractionModel::fmt($this->p['thickness']),
            FractionModel::fmt($this->p['clearance']), FractionModel::fmt($this->p['edge_radius']),
            $this->p['labels'] ? 'nedsenket' : 'ingen'
        )];
        $this->flowText($blocks, [[$xR, $top, $wR]], 11.5);
        $this->footer();
    }

    /* ================================================================ Side 2 */

    private function pageCompare(FractionTasks $tasks): void
    {
        $y = $this->header(2, 'Sammenlign brøker', 'Bruk brøkbrikkene. Skriv svaret på linja eller i ruta.');
        $y = $this->drawSections($tasks->compareSections(), $y);
        $this->footer();
    }

    /* ================================================================ Side 3 */

    private function pageEquivalent(FractionTasks $tasks): void
    {
        $eq = $tasks->equivalences();
        if (!$eq) {
            $y = $this->header(3, 'Flere sammenligninger',
                'Settet har ingen brøker som kan være like store, så denne siden har flere sammenligninger i stedet.');
            $this->drawSections([['title' => 'Sammenlign og finn det som mangler', 'intro' => 'Legg brikkene ved siden av hverandre.',
                'tasks' => $tasks->extraComparisons()]], $y);
            $this->footer();
            return;
        }

        $pdf = $this->pdf;
        $y = $this->header(3, 'Likeverdige brøker',
            'To brøker er likeverdige når de dekker like mye av sirkelen. Legg brikkene oppå hverandre og finn tallet som mangler. '
            . 'Fargelegg like mye av sirkelen til høyre.');
        // Tre ruter i bredden og høyst tre i høyden, med felles ramme.
        $cols = min(3, count($eq));
        $rows = min(3, (int) ceil(count($eq) / $cols));
        $cellW = $this->contentW() / $cols;
        $cellH = min(80.0, ($this->bottom() - $y) / $rows);
        $r = min(18.0, ($cellH - 28) / 2, $cellW / 4 - 6);
        $this->k = 15 / 11;
        foreach (array_slice($eq, 0, $cols * $rows) as $i => $e) {
            $x0 = self::M + ($i % $cols) * $cellW;
            $y0 = $y + intdiv($i, $cols) * $cellH;
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetLineWidth(self::FRAME);
            $pdf->RectExact($x0, $y0, $cellW, $cellH, 'D');
            $pdf->SetFont('Helvetica', 'B', 13);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextUtf8($x0 + 3.2, $y0 + 3.4 + $this->capH(13), ($i + 1) . '.');
            $cy = $y0 + ($cellH - 20) / 2 + 2;
            $mid = $x0 + $cellW / 2 + 3;
            $this->drawCircle($mid - $r - 6, $cy, $r, $e['a'], $e['k'], $this->model->color($e['a'])['hex']);
            // Fasit: like mye av sirkelen til høyre er fargelagt.
            $this->drawCircle($mid + $r + 6, $cy, $r, $e['b'], $this->fasit ? $e['answer'] : 0, $this->model->color($e['b'])['hex']);
            $pdf->SetFont('Helvetica', '', 18);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextCentered($mid, $cy + $this->capH(18) / 2, '=');
            [$tokens] = $this->fillAnswers($e);
            $tw = $this->tokensWidth($tokens, 15);
            $this->drawTokens($tokens, $mid - $tw / 2, $y0 + $cellH - 10.5, 15);
        }
        $this->k = 1.0;
        $this->footer();
    }

    /* ================================================================ Side 4 */

    private function pageWorksheet(): void
    {
        $pdf = $this->pdf;
        $lead = 'Legg brikkene på sirklene. Skriv brøkuttrykket du har laget på linjene, for eksempel 1/4 + 1/4 = 1/2.';
        $help = 'Linjalen skal være nøyaktig 100 mm. Er den ikke det, skriver du ut på nytt med «Faktisk størrelse» / 100 %, ikke «Tilpass til side».';
        $W = $this->contentW();
        $D = (float) $this->p['diameter'];
        $rulerY = $this->bottom() - 4;

        // Sirkler i full størrelse ved siden av hverandre, med skrivelinjer under.
        $lineGap = 11.0;
        $cellH = $D + 2 * $lineGap + 1;
        $top = self::TOP + 1;
        $avail = $rulerY - 13 - $top;
        if ($cellH <= $avail) {
            $this->header(4, 'Arbeidsflate', $lead);
            $n = max(1, (int) floor(($W + 10) / ($D + 10)));
            $rows = max(1, (int) floor(($avail + 6) / ($cellH + 6)));
            $gapX = $n > 1 ? min(30.0, ($W - $n * $D) / ($n - 1)) : 0;
            $x0 = self::M + ($W - $n * $D - ($n - 1) * $gapX) / 2;
            $lines = $rows > 1 ? 2 : 2 + min(2, (int) floor(($avail - $cellH) / $lineGap));
            $gapY = $rows > 1 ? ($avail - $rows * $cellH) / ($rows - 1) : 0;
            for ($r = 0; $r < $rows; $r++) {
                for ($c = 0; $c < $n; $c++) {
                    $cx = $x0 + $c * ($D + $gapX) + $D / 2;
                    $cy = $top + $r * ($cellH + $gapY) + $D / 2;
                    $this->worksheetCircle($cx, $cy, $D);
                    $pdf->SetDrawColor(...self::LINE);
                    $pdf->SetLineWidth(self::FRAME);
                    for ($l = 1; $l <= $lines; $l++) {
                        $ly = $cy + $D / 2 + $l * $lineGap;
                        $pdf->LineExact($cx - $D / 2, $ly, $cx + $D / 2, $ly);
                    }
                }
            }
            $pdf->Ruler100(self::M, $rulerY, 'Kontroller utskriften', $help);
            $this->footer();
            return;
        }

        // Store sirkler: én sirkel helt til venstre (fra like under tittelen),
        // og teksten, skrivelinjene og linjalen i et felt til høyre.
        $top = $this->header(4, 'Arbeidsflate', '');
        $scale = min(1.0, ($this->pageH() - 8 - $top) / $D, ($W - 110) / $D);
        $Ds = $D * $scale;
        $this->worksheetCircle(self::M + $Ds / 2, $top + $Ds / 2, $Ds);
        $px = self::M + $Ds + 10;
        $pw = $W - $Ds - 10;
        $y = $this->paragraph($top, $lead, 12, $px, $pw, self::INK2) + 2;
        if ($scale < 1.0) {
            $y = $this->paragraph($y, sprintf('Merk: Sirkelen er skalert til %d %% fordi diameteren (%s mm) er for stor for A4.',
                (int) floor($scale * 100), FractionModel::fmt($D)), 11, $px, $pw) + 2;
        }
        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(self::FRAME);
        for ($ly = $y + 11; $ly <= $rulerY - 27; $ly += 11) {
            $pdf->LineExact($px, $ly, $px + $pw, $ly);
        }
        $pdf->Ruler100($px, $rulerY, 'Kontroller utskriften', $help, true);
        $this->footer();
    }

    /** Sirkelen på arbeidsflaten, med et lite kryss i sentrum. */
    private function worksheetCircle(float $cx, float $cy, float $d): void
    {
        $pdf = $this->pdf;
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(self::FRAME);
        $pdf->Circle($cx, $cy, $d / 2, 'D');
        $pdf->SetLineWidth(0.2);
        $pdf->LineExact($cx - 2, $cy, $cx + 2, $cy);
        $pdf->LineExact($cx, $cy - 2, $cx, $cy + 2);
    }

    /* ======================================================= Felles tegning */

    protected function kicker(): string
    {
        return 'M+ 3D · Brøksirkler';
    }

    protected function pageCount(): int
    {
        return self::PAGES;
    }

    protected function footerText(): string
    {
        return sprintf(
            'diameter %s mm · tykkelse %s mm · klaring %s mm · brøker: %s',
            FractionModel::fmt($this->p['diameter']), FractionModel::fmt($this->p['thickness']),
            FractionModel::fmt($this->p['clearance']),
            implode(', ', array_map(fn($n) => $n === 1 ? '1' : "1/$n", $this->p['denominators']))
        );
    }

    /**
     * Sirkel delt i n like sektorer der de «filled» første er fargelagt.
     * Første sektor står øverst (som brikka med halveringslinja langs +Y).
     */
    private function drawCircle(float $cx, float $cy, float $r, int $n, int $filled, string $hex): void
    {
        $pdf = $this->pdf;
        $pdf->SetLineWidth(self::FRAME);
        $pdf->SetDrawColor(...self::INK);
        if ($n === 1) {
            $pdf->SetFillHex($hex, $filled ? 0.45 : 1.0);
            $pdf->Circle($cx, $cy, $r, 'FD');
            return;
        }
        $step = 360 / $n;
        for ($i = 0; $i < $n; $i++) {
            $a0 = 90 - $step / 2 + $i * $step;
            $pdf->SetFillHex($hex, $i < $filled ? 0.45 : 1.0);
            $pdf->Sector($cx, $cy, $r, $a0, $a0 + $step, 'FD');
        }
    }

    /* ------------------------------------------- Tekst med stablede brøker */

    private function fracWidth(int $num, int $den, float $size): float
    {
        return max($this->pdf->ScriptWidth((string) $num, $size), $this->pdf->ScriptWidth((string) $den, $size)) + 2.0;
    }

    /**
     * Stablet brøk i skoleskrift. (x, yMid) = venstre kant og høyden til brøkstreken.
     * $boxNum gir tom rute i telleren. $whole viser bare «1» (hel).
     */
    private function drawFraction(float $x, float $yMid, int $num, int $den, float $size, bool $boxNum = false, bool $whole = false): float
    {
        $pdf = $this->pdf;
        $cap = $this->capH($size);
        if ($whole) {
            return $pdf->Script($x, $yMid, '1', $size);
        }
        $w = $boxNum ? $this->fracBoxWidth($den, $size) : $this->fracWidth($num, $den, $size);
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(self::FRAME);
        $pdf->LineExact($x, $yMid, $x + $w, $yMid);
        if ($boxNum) {
            $pdf->RectExact($x + 0.3, $yMid - $cap - 3.2, $w - 0.6, $cap + 2.2, 'D');
        } else {
            $pdf->Script($x + $w / 2, $yMid - 1.1 - $cap / 2, (string) $num, $size, 'C');
        }
        $pdf->Script($x + $w / 2, $yMid + 1.1 + $cap / 2, (string) $den, $size, 'C');
        return $w;
    }

    private function fracBoxWidth(int $den, float $size): float
    {
        return max(7.0 * $this->k, $this->pdf->ScriptWidth((string) $den, $size) + 2.4);
    }

    /* Brøk-tokens i oppgavene: ['frac', teller, nevner] og ['fracbox', nevner, svar] (tom teller; svaret er «teller/nevner»). */

    protected function answerSlot(string $type): ?int
    {
        return $type === 'fracbox' ? 2 : parent::answerSlot($type);
    }

    protected function customLineHeight(array $types): ?float
    {
        // Stablede brøker trenger mer plass enn ruter og vanlig tekst.
        return array_intersect($types, ['frac', 'fracbox']) ? 12.4 : null;
    }

    protected function customTokenWidth(array $t, float $size): ?float
    {
        return match ($t[0]) {
            'frac'    => $this->fracWidth($t[1], $t[2], $size),
            'fracbox' => $this->fracBoxWidth($t[1], $size),
            default   => null,
        };
    }

    protected function drawCustomToken(array $t, float $x, float $yMid, float $size): bool
    {
        if ($t[0] === 'frac') {
            $this->drawFraction($x, $yMid, $t[1], $t[2], $size);
            return true;
        }
        if ($t[0] === 'fracbox') {
            $w = $this->drawFraction($x, $yMid, 0, $t[1], $size, true);
            if (isset($t[2])) {
                $cap = $this->capH($size);
                $this->answerInBox($x + 0.3, $yMid - $cap - 3.2, $w - 0.6, $cap + 2.2, explode('/', (string) $t[2])[0], $size * 0.9);
            }
            return true;
        }
        return false;
    }
}
