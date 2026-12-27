<?php
declare(strict_types=1);

/**
 * Lager et liggende A4-ark med seks etiketter (én per side) til venstre,
 * monteringsveiledning til høyre og en målestokk på 100 mm nederst.
 *
 * PDF-generatoren er uavhengig av OpenSCAD. Den bruker de samme validerte
 * parameterne og samme modellbeskrivelse (DiceModel::describe()) som
 * STL-genereringen. Senere kan M+ sende inn en tilsvarende modellbeskrivelse.
 *
 * Orientering: hver side har et lokalt system (u = høyre, v = opp) slik siden
 * ser ut utenfra. Dette er nøyaktig samme definisjon som i models/dice/cube.scad.
 * I den utbrettede terningen (korset) står derfor alle etiketter rett opp.
 */
final class PdfGenerator
{
    /** Prikkmønstre i enheter av «spread» – identisk med pip_pattern() i cube.scad. */
    public const PIP_PATTERNS = [
        1 => [[0, 0]],
        2 => [[-1, 1], [1, -1]],
        3 => [[-1, 1], [0, 0], [1, -1]],
        4 => [[-1, -1], [-1, 1], [1, -1], [1, 1]],
        5 => [[-1, -1], [-1, 1], [0, 0], [1, -1], [1, 1]],
        6 => [[-1, -1], [-1, 0], [-1, 1], [1, -1], [1, 0], [1, 1]],
    ];

    /** Etikettrekkefølge på arket (sortert etter innhold 1–6). */
    private const FACE_ORDER = ['top', 'front', 'right', 'left', 'back', 'bottom'];

    /** Posisjon i det utbrettede korset [kolonne, rad]. */
    private const NET = [
        'top' => [1, 0], 'left' => [0, 1], 'front' => [1, 1], 'right' => [2, 1], 'back' => [3, 1], 'bottom' => [1, 2],
    ];

    private const BOTTOM = 199.2;       // innholdet slutter her, som på de andre arkene

    private array $tpl;

    public function __construct(private DiceModel $model, ?string $template = null)
    {
        $this->tpl = require $template ?? dirname(__DIR__, 2) . '/templates/dice-labels/a4-landscape.php';
    }

    /**
     * @param array<string,mixed> $params validerte parametere fra DiceModel::validate()
     * @return string PDF-innhold
     */
    public function render(array $params): string
    {
        $desc = $this->model->describe($params);
        $t = $this->tpl['text'];
        $m = $this->tpl['margin'];
        $contentW = $this->tpl['content_width'];
        $L = (float) $params['label_size'];
        $dims = $this->dims($desc);
        $letters = $params['decor'] === 'letters' ? $this->model->letterFaces($params) : [];
        $content = $letters ? array_map(fn($f) => $f['text'], $letters) : $desc['faces'];
        $showPoints = $this->model->showPoints($params);
        // Tallet er antall prikker på siden av terningen. Uten prikker sier det ingenting om hvor bokstaven skal.
        $showNumber = !$letters || $params['pip_depth'] > 0;

        $pdf = new LabelPdf($this->tpl['page']['orientation'], $this->tpl['page']['format']);
        $pdf->SetTitle(LabelPdf::enc(str_replace('{dims}', $dims, $t['title'])));
        $pdf->SetCreator('M+ 3D');
        $pdf->AddPage();
        $pdf->SetPageTitle('Dekor');

        // --- Overskrift og instruksjon ----------------------------------------
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->TextUtf8($m, 12.5, str_replace('{dims}', $dims, $t['title']));
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->SetTextColor(68, 68, 68);
        $pdf->TextUtf8($m, 19.4, $t['print_warning']);

        $y = 25.0;
        foreach ($this->model->warnings($params) as $warning) {
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('Helvetica', 'B', 10);
            foreach ($pdf->WrapText($warning, $contentW) as $line) {
                $pdf->TextUtf8($m, $y + 2, $line);
                $y += 4.8;
            }
        }

        // --- Etiketter (venstre) ----------------------------------------------
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Helvetica', 'B', 13);
        $pdf->TextUtf8($m, $y + 3.3, $t['labels_heading']);
        $top = $y;
        $y += 7;

        $cols = 3;
        $gapX = max(12.0, 34 - $L);              // teksten under etikettene skal ikke gå i hverandre
        $x0 = $m + max(2.0, (33 - $L) / 2);
        $gridW = $x0 - $m + $cols * $L + ($cols - 1) * $gapX + max(4.0, (33 - $L) / 2);
        // På små etiketter står teksten utenfor klippemerkene i stedet for mellom dem.
        $out = $L < 24 ? 3.0 : 0.0;
        $rowPitch = 5 + $L + 13 + 2 * $out;

        foreach (self::FACE_ORDER as $i => $face) {
            $col = $i % $cols;
            $row = intdiv($i, $cols);
            $lx = $x0 + $col * ($L + $gapX);
            $ly = $y + 5 + $out + $row * $rowPitch;
            $this->drawLabel($pdf, $lx, $ly, $L, $content[$face], $params['decor'], true, $showPoints ? $letters[$face]['points'] : null);
            $this->drawUpMarker($pdf, $lx + $L / 2, $ly, $out > 0);

            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->TextCentered($lx + $L / 2, $ly + $L + 5.4 + $out, ($showNumber ? $desc['faces'][$face] . '  ' : '') . $this->tpl['face_names'][$face]);
            $pdf->SetFont('Helvetica', '', 8);
            $pdf->SetTextColor(68, 68, 68);
            $towards = $this->tpl['face_names'][$this->tpl['up_towards'][$face]];
            $pdf->TextCentered($lx + $L / 2, $ly + $L + 9.2 + $out, str_replace('{towards}', $towards, $t['caption_up']));
        }

        // --- Monteringsveiledning (tekstrute til høyre) -----------------------
        $pad = 4.2;
        $xF = $m + max($gridW, 112.0) + 5;
        $xR = $xF + $pad;
        $wR = $m + $contentW - $xR - $pad;
        $y = $top + $pad;
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Helvetica', 'B', 13);
        $pdf->TextUtf8($xR, $y + 3.3, $t['assembly_heading']);
        $y += 8;

        $s = max(13.5, min(17.0, ($wR - 36) / 4));   // rutestørrelse i korset
        $this->drawNet($pdf, $xR, $y, $s, $content, $params['decor']);
        $isoX = min($xR + 4 * $s + 22, $xR + $wR - 13);
        $this->drawIsoCube($pdf, $isoX, $y + 1.5 * $s, 14.5, $showNumber ? $desc['faces'] : $content);
        $y += 3 * $s + 5;
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->SetTextColor(68, 68, 68);
        $pdf->TextCentered($xR + 2 * $s, $y, $t['net_caption']);
        $w = $pdf->GetStringWidth(LabelPdf::enc($t['iso_caption']));
        $pdf->TextUtf8(min($isoX - $w / 2, $xR + $wR - $w), $y, $t['iso_caption']);
        $y += 7;

        $steps = $params['pip_depth'] > 0 ? $t['steps_pips'] : $t['steps_blank_die'];
        if ($params['decor'] === 'blank') {
            $steps[] = $t['step_blank_labels'];
        }
        $rulerY = self::BOTTOM - 4;
        for ($size = 12.0; ; $size -= 0.5) {         // den største skriften som får plass
            $pdf->SetFont('Helvetica', '', $size);
            $lh = $size * 0.3528 * 1.28;
            $lines = array_map(fn($step) => $pdf->WrapText($step, $wR - 6), $steps);
            $h = array_sum(array_map('count', $lines)) * $lh + 1.4 * count($steps);
            if ($y + $h + $pad <= $rulerY - 12 || $size <= 8.5) {
                break;
            }
        }
        foreach ($lines as $n => $step) {
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('Helvetica', 'B', $size);
            $pdf->TextUtf8($xR, $y + 0.75 * $lh, ($n + 1) . '.');
            $pdf->SetFont('Helvetica', '', $size);
            foreach ($step as $line) {
                $pdf->TextUtf8($xR + 6, $y + 0.75 * $lh, $line);
                $y += $lh;
            }
            $y += 1.4;
        }
        $pdf->SetDrawColor(119, 119, 119);
        $pdf->SetLineWidth(0.42);
        $pdf->RoundedRect($xF, $top, $m + $contentW - $xF, $y + $pad - 1.4 - $top);

        // --- Målestokk og marg ---------------------------------------------------
        $pdf->Ruler100($m, $rulerY, $t['ruler_caption'], $t['ruler_help']);
        $pdf->MarginMark(strtr($t['footer'], [
            '{dims}'    => $dims,
            '{radius}'  => DiceModel::fmt($desc['corner_radius']),
            '{label}'   => DiceModel::fmt($L) . ' × ' . DiceModel::fmt($L),
            '{date}'    => date('d.m.Y'),
        ]));

        return $pdf->Output('S');
    }

    /** Tegner én etikett med øvre venstre hjørne i (x, y). */
    private function drawLabel(LabelPdf $pdf, float $x, float $y, float $L, string $content, string $decor, bool $cutMarks, ?int $points = null): void
    {
        // Klippelinje
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.25);
        $pdf->RectExact($x, $y, $L, $L);

        if ($cutMarks) {
            // Hjørnemerker utenfor etiketten, i tilfelle klippelinjen blir borte i dekoren.
            $pdf->SetLineWidth(0.15);
            $o = 1.0;
            $len = 3.0;
            foreach ([[$x, $y, -1, -1], [$x + $L, $y, 1, -1], [$x, $y + $L, -1, 1], [$x + $L, $y + $L, 1, 1]] as [$cx, $cy, $dx, $dy]) {
                $pdf->LineExact($cx + $dx * $o, $cy, $cx + $dx * ($o + $len), $cy);
                $pdf->LineExact($cx, $cy + $dy * $o, $cx, $cy + $dy * ($o + $len));
            }
        }
        if ($points === null) {
            $this->drawContent($pdf, $x + $L / 2, $y + $L / 2, $L, $content, $decor);
            return;
        }
        // Poeng nederst til høyre, som på en Scrabble-brikke. Bokstaven flyttes litt opp.
        $this->drawContent($pdf, $x + $L / 2, $y + 0.45 * $L, $L, $content, $decor);
        $pt = max(8.0, 0.15 * $L / 0.718 * 72 / 25.4);
        $pdf->SchoolText(true);
        $pdf->SetFont('Helvetica', 'B', $pt);
        $pdf->TextUtf8($x + 0.93 * $L - $pdf->GetStringWidth((string) $points), $y + 0.93 * $L, (string) $points);
        $pdf->SchoolText(false);
    }

    /** Tegner innholdet (prikker, tall, bokstav eller ingenting) sentrert i (cx, cy). */
    private function drawContent(LabelPdf $pdf, float $cx, float $cy, float $L, string $content, string $decor): void
    {
        $pdf->SetFillColor(0, 0, 0);
        $pdf->SetTextColor(0, 0, 0);
        if ($decor === 'pips' && isset(self::PIP_PATTERNS[(int) $content])) {
            $a = 0.25 * $L;
            $r = 0.08 * $L;
            foreach (self::PIP_PATTERNS[(int) $content] as [$u, $v]) {
                // v peker opp på siden, men ned på arket (y øker nedover).
                $pdf->Circle($cx + $u * $a, $cy - $v * $a, $r, 'F');
            }
        } elseif ($decor !== 'blank') {
            $capHeight = 0.5 * $L;                                  // mm
            $pt = $capHeight / 0.718 * 72 / 25.4;                   // Helvetica: versalhøyde ≈ 0,718 em
            $pdf->SchoolText(true);
            $pdf->SetFont('Helvetica', 'B', $pt);
            $pdf->TextCentered($cx, $cy + $capHeight / 2, $content);
            $pdf->SchoolText(false);
        }
    }

    /** Liten «OPP»-trekant over etikettens øvre kant. */
    private function drawUpMarker(LabelPdf $pdf, float $cx, float $top, bool $above): void
    {
        $pdf->SetFillColor(0, 0, 0);
        $pdf->Polygon([[$cx - 1.6, $top - 1.6], [$cx + 1.6, $top - 1.6], [$cx, $top - 4.0]], 'F');
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->SetTextColor(0, 0, 0);
        $above ? $pdf->TextCentered($cx, $top - 5.0, 'OPP') : $pdf->TextUtf8($cx + 2.4, $top - 1.8, 'OPP');
    }

    /** Utbrettet terning (kors) med alle sider rett opp. */
    private function drawNet(LabelPdf $pdf, float $x, float $y, float $s, array $faces, string $decor): void
    {
        foreach (self::NET as $face => [$c, $r]) {
            $fx = $x + $c * $s;
            $fy = $y + $r * $s;
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetDrawColor(0, 0, 0);
            $pdf->SetLineWidth(0.33);
            $pdf->RectExact($fx, $fy, $s, $s, 'FD');
            // Innhold i øvre del, navn nederst
            if ($decor !== 'blank') {
                $this->drawContent($pdf, $fx + $s / 2, $fy + $s * 0.37, $s * 0.66, $faces[$face], $decor);
            }
            $pdf->SetFont('Helvetica', 'B', 8);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->TextCentered($fx + $s / 2, $decor === 'blank' ? $fy + $s / 2 + 1 : $fy + $s - 1.1, $this->tpl['face_names'][$face]);
        }
    }

    /** Enkel isometrisk terning sett fra front-høyre-topp, med TOPP, FRONT og HØYRE. */
    private function drawIsoCube(LabelPdf $pdf, float $cx, float $cy, float $e, array $faces): void
    {
        $c30 = cos(M_PI / 6);
        $p = fn(float $x, float $y, float $z) => [$cx + ($x + $y) * $c30 * $e, $cy - ($z + ($y - $x) * 0.5) * $e];
        $h = 0.5;
        $polys = [
            'top'   => [[[-$h, -$h, $h], [$h, -$h, $h], [$h, $h, $h], [-$h, $h, $h]], [255, 255, 255], [0, 0, $h]],
            'front' => [[[-$h, -$h, -$h], [$h, -$h, -$h], [$h, -$h, $h], [-$h, -$h, $h]], [242, 242, 242], [0, -$h, 0]],
            'right' => [[[$h, -$h, -$h], [$h, $h, -$h], [$h, $h, $h], [$h, -$h, $h]], [217, 217, 217], [$h, 0, 0]],
        ];
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.33);
        foreach ($polys as $face => [$pts, $rgb, $center]) {
            $pdf->SetFillColor(...$rgb);
            $pdf->Polygon(array_map(fn($v) => $p(...$v), $pts), 'FD');
            [$tx, $ty] = $p(...$center);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('Helvetica', 'B', 12);
            $pdf->TextCentered($tx, $ty + 0.4, $faces[$face]);
            $pdf->SetFont('Helvetica', '', 8);
            $pdf->TextCentered($tx, $ty + 3.8, $this->tpl['face_names'][$face]);
        }
    }

    private function dims(array $desc): string
    {
        $d = $desc['dimensions'];
        return DiceModel::fmt($d['width']) . ' × ' . DiceModel::fmt($d['depth']) . ' × ' . DiceModel::fmt($d['height']) . ' mm';
    }
}
