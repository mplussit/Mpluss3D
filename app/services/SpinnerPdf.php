<?php
declare(strict_types=1);

/** Snurrebass: veiledning, papirskiver i 1:1 og et ark der elevene undersøker sannsynlighet. */
final class SpinnerPdf extends WorksheetPdf
{
    private array $p = [];

    public function __construct(private SpinnerModel $model)
    {
    }

    protected function kicker(): string
    {
        return 'M+ 3D · Snurrebass';
    }

    protected function pageCount(): int
    {
        return 3;
    }

    protected function footerText(): string
    {
        $f = [ParameterValidator::class, 'fmt'];
        return "{$this->p['sides']} kanter · {$f($this->p['size'])} mm · plate {$f($this->p['thickness'])} mm · pinne "
            . "{$f($this->p['pin_width'])} × {$f($this->p['pin_length'])} mm · klaring {$f($this->p['clearance'])} mm";
    }

    public function render(array $p, bool $fasit = false): string
    {
        $this->p = $p;
        $this->newDocument('Snurrebass', $fasit);
        $this->guide();
        $this->discs();
        $this->explore();
        return $this->pdf->Output('S');
    }

    private function guide(): void
    {
        $p = $this->p;
        $f = [ParameterValidator::class, 'fmt'];
        $y = $this->header(1, 'Snurrebass', 'Fungerer som en terning, men kan ha fra 3 til 12 kanter.', 'L', 'Veiledning', false);
        // To ruter med tekst, og platen sett ovenfra i en tredje.
        $gap = self::COLUMN_GAP;
        $w = 92.0;
        $x3 = self::M + 2 * ($w + $gap);
        $w3 = self::RIGHT - $x3;
        [$end] = $this->flowText([
            ['h', 'Skriv ut'],
            ['li', 'Legg platen med symbolene opp, og pinnen på en av de flate sidene. Ingen av dem trenger støtte.'],
            ['li', "To farger: Legg inn et filamentbytte i sliceren ved det første laget over {$f($p['thickness'])} mm. "
                . 'Da får symbolene og strekene den nye fargen.'],
            ['li', 'Filamentbyttet gjelder alt som ligger på byggeplaten. Skriv ut pinnen for seg hvis den skal ha bare én farge.'],
            ['h', 'Sett sammen'],
            ['li', 'Hold pinnen med stopperne ned. Tre platen på ovenfra, med symbolene opp, til den hviler på stopperne.'],
            ['li', 'Er pinnen for trang eller for løs, endrer du klaringen og skriver ut platen på nytt. En løs pinne kan også festes med litt lim.'],
            ['next'],
            ['h', 'Les av verdien'],
            ['li', 'Snurr pinnen mellom fingrene på et jevnt og hardt underlag.'],
            ['li', 'Når snurrebassen stopper, legger den seg på en av kantene.'],
            ['li', 'Verdien er den som står i feltet med kanten ned mot bordet.'],
            ['h', 'Er den rettferdig?'],
            ['p', 'Kantene er like lange, så hvert felt skal ha like stor sjanse. Skjev pinne, ujevnt bord eller små feil i utskriften '
                . "kan likevel gjøre at noen felt kommer oftere. Det kan elevene undersøke på side\u{A0}3."],
            ['p', 'Står samme verdi i flere felt, får den verdien større sjanse.'],
        ], [[self::M, $y, $w], [self::M + $w + $gap, $y, $w]]);
        $pdf = $this->pdf;
        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(self::TABLE);
        $pdf->RoundedRect($x3, $y, $w3, $end - $y);

        // Platen sett ovenfra, med feltet som er nederst markert
        $r = min($p['size'] / 2, 29.0);
        $cx = $x3 + $w3 / 2;
        $cy = ($y + $end) / 2 - 4;
        $this->disc($cx, $cy, $r / ($p['size'] / 2), true);
        $edge = $cy + $r * cos(M_PI / $p['sides']);
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(self::TABLE);
        $pdf->LineExact($cx - 32, $edge + 0.4, $cx + 32, $edge + 0.4);
        $pdf->SetFont('Helvetica', '', 11);
        $pdf->SetTextColor(...self::INK);
        $pdf->TextCentered($cx, $edge + 7, 'Denne kanten ligger mot bordet.');
        $this->footer();
    }

    private function discs(): void
    {
        $y = $this->header(2, 'Papirskiver', 'Uten 3D-printer: Lim arket på papp, klipp ut skivene og stikk en tannpirker eller en kort blyant gjennom midten.');
        $size = $this->p['size'];
        $gap = 6.0;
        $rulerH = 15.0;
        $cols = max(1, (int) floor(($this->contentW() + $gap) / ($size + $gap)));
        $rows = max(1, (int) floor(($this->bottom() - $rulerH - $y + $gap) / ($size + $gap)));
        $x0 = self::M + $this->contentW() / 2 - ($cols - 1) * ($size + $gap) / 2;
        for ($r = 0; $r < $rows; $r++) {
            for ($c = 0; $c < $cols; $c++) {
                $this->disc($x0 + $c * ($size + $gap), $y + $size / 2 + $r * ($size + $gap));
            }
        }
        $this->pdf->Ruler100(self::M, $this->bottom() - 4, 'Kontrollinje: 100 mm', 'Skriv ut i 100 % (faktisk størrelse).');
        $this->footer();
    }

    private function explore(): void
    {
        $p = $this->p;
        $n = $p['sides'];
        $outcomes = $this->model->outcomes($p);
        $y = $this->header(3, 'Undersøk snurrebassen', 'Snurr 50 ganger. Sett en strek for hvert resultat, og sammenlign med det dere ventet.', 'L', 'Undersøk');
        $pdf = $this->pdf;

        $headH = 9.0;
        $rowH = min(14.0, ($this->bottom() - $y - $headH) / count($outcomes));
        $widths = [['Verdi', 22], ['Sjanse', 24], ['Tellestreker', 62], ['Antall', 22]];
        $W = array_sum(array_column($widths, 1));
        $H = $headH + $rowH * count($outcomes);
        $pdf->SetFillColor(...self::SOFT);
        $pdf->RectExact(self::M, $y, $W, $headH, 'F');
        $x = self::M;
        foreach ($widths as [$title, $w]) {
            $pdf->SetFont('Helvetica', 'B', 12);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextUtf8($x + 2.4, $y + ($headH + $this->capH(12)) / 2, $title);
            foreach ($outcomes as $i => $o) {
                $top = $y + $headH + $i * $rowH;
                if ($title === 'Verdi') {
                    $this->value($o['value'], $x + $w / 2, $top + $rowH / 2, 14);
                } elseif ($title === 'Sjanse') {
                    $this->answerInBox($x, $top, $w, $rowH, "{$o['count']}/$n");
                }
            }
            $x += $w;
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetLineWidth(self::FRAME);
            if ($title !== 'Antall') {
                $pdf->LineExact($x, $y, $x, $y + $H);
            }
        }
        foreach (array_keys($outcomes) as $i) {
            $pdf->LineExact(self::M, $y + $headH + $i * $rowH, self::M + $W, $y + $headH + $i * $rowH);
        }
        $pdf->RectExact(self::M, $y, $W, $H, 'D');

        usort($outcomes, fn($a, $b) => $b['count'] <=> $a['count']);
        $top = $outcomes[0];
        $fair = count(array_unique(array_column($outcomes, 'count'))) === 1;
        $expected = ParameterValidator::fmt(round(50 * $top['count'] / $n, 1));
        $tasks = [
            ['tokens' => [['text', 'Hvor mange ulike verdier kan dere få? '], ['box']], 'answer' => (string) count($outcomes)],
            ['tokens' => [['text', 'Skriv sjansen for hver verdi som en brøk i tabellen.']]],
            ['tokens' => [['text', 'Har alle verdiene like stor sjanse? '], ['line']], 'answer' => $fair ? 'ja' : 'nei'],
            ['tokens' => [['text', 'Omtrent hvor mange ganger venter dere å få '], ['value', $top['value']], ['text', ' på 50 snurr? '], ['line']],
                'answer' => (str_contains($expected, ',') ? 'ca. ' : '') . $expected],
        ];
        $numbers = array_filter($p['values'], fn($v) => preg_match('/^−?\d+$/u', $v));
        if (count($numbers) === $n) {
            $ints = array_map(fn($v) => (int) strtr($v, ['−' => '-']), $p['values']);
            $even = count(array_filter($ints, fn($v) => $v % 2 === 0));
            $minus = fn(int $v): string => strtr((string) $v, ['-' => '−']);
            $tasks[] = ['tokens' => [['text', 'Hva er sjansen for å få et partall? '], ['line']], 'answer' => "$even/$n"];
            $tasks[] = ['tokens' => [['text', 'Snurr to ganger og legg sammen. Hva er den største summen dere kan få? '], ['line']],
                'answer' => $minus(2 * max($ints))];
        }
        $tasks[] = ['tokens' => [['text', 'Hvilken verdi fikk dere oftest? '], ['line']]];
        $tasks[] = ['tokens' => [['text', 'Slå sammen tallene med en annen gruppe. Kommer resultatet nærmere det dere ventet?'], ['br'], ['line'], ['line'], ['line']]];

        $x = self::M + $W + self::COLUMN_GAP;
        $this->drawSections([['title' => '', 'intro' => null, 'tasks' => $tasks]], $y, 1, 1, $x, self::RIGHT - $x);
        $this->footer();
    }

    /* ------------------------------------------------------------ Tegning */

    protected function customTokenWidth(array $t, float $size): ?float
    {
        if ($t[0] !== 'value') {
            return null;
        }
        if (SpinnerShapes::points($t[1])) {
            return 5.0 * $this->k;
        }
        if (SchoolScript::covers($t[1])) {
            return SchoolScript::place($t[1])['w'] * $this->capH($size) + 0.6;
        }
        $this->pdf->SetFont('Helvetica', 'B', $size);
        return $this->pdf->RichWidth($t[1]);
    }

    protected function drawCustomToken(array $t, float $x, float $yMid, float $size): bool
    {
        if ($t[0] !== 'value') {
            return false;
        }
        $this->value($t[1], $x + $this->customTokenWidth($t, $size) / 2, $yMid, $size);
        return true;
    }

    /** En verdi midt i (cx, cy): tekst eller form. */
    private function value(string $v, float $cx, float $cy, float $pt): void
    {
        $pdf = $this->pdf;
        $points = SpinnerShapes::points($v);
        if ($points) {
            $r = $this->capH($pt) * 0.75;
            $pdf->SetFillColor(...self::INK);
            $pdf->Polygon(array_map(fn($q) => [$cx + $r * $q[0], $cy - $r * $q[1]], $points), 'F');
            return;
        }
        if (SchoolScript::covers($v)) {
            $pdf->SchoolCentered($cx, $cy, $v, $this->capH($pt));
            return;
        }
        $pdf->SetFont('Helvetica', 'B', $pt);
        $pdf->SetTextColor(...self::INK);
        $pdf->TextRich($cx, $cy + $this->capH($pt) / 2, $v, 'C');
    }

    /** Platen sett ovenfra med midten i (cx, cy). Med $mark er feltet nederst farget. */
    private function disc(float $cx, float $cy, float $scale = 1.0, bool $mark = false): void
    {
        $p = $this->p;
        $pdf = $this->pdf;
        $at = fn(array $q): array => [$cx + $scale * $q[0], $cy - $scale * $q[1]];
        if ($mark) {
            $half = M_PI / $p['sides'];
            $R = $p['size'] / 2 - 1;
            $pdf->SetFillColor(217, 217, 217);
            $pdf->Polygon(array_map($at, [[0, 0], [-$R * sin($half), -$R * cos($half)], [$R * sin($half), -$R * cos($half)]]), 'F');
        }
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(self::FRAME);
        $pdf->Polygon(array_map($at, $this->model->outline($p)));
        [$from, $to] = $this->model->lineSpan($p);
        for ($i = 0; $i < $p['sides']; $i++) {
            $a = $this->model->angle($p, $i + 0.5);
            [$x1, $y1] = $at([$from * cos($a), $from * sin($a)]);
            [$x2, $y2] = $at([$to * cos($a), $to * sin($a)]);
            $pdf->LineExact($x1, $y1, $x2, $y2);
        }
        $pdf->SetFillColor(...self::INK);
        $pdf->Circle($cx, $cy, 0.6);
        foreach ($this->model->sectors($p) as $s) {
            if ($s['shape']) {
                $pdf->SetFillColor(...self::INK);
                $pdf->Polygon(array_map($at, $this->model->placedShape($s)), 'F');
                continue;
            }
            if ($s['script']) {
                $pdf->Outlines(array_map(fn($path) => array_map($at, $path), $this->model->placedText($s)));
                continue;
            }
            [$x, $y] = $at([$s['x'], $s['y']]);
            $pt = $s['size'] * $scale / (0.3528 * 0.72);
            [$c, $n] = [cos($s['rot']), sin($s['rot'])];
            $pdf->StartTransform([$c, -$n, $n, $c, $x, $y]);
            $pdf->SetFont('Helvetica', 'B', $pt);
            $pdf->SetTextColor(...self::INK);
            $pdf->TextRich(0, $this->capH($pt) / 2, $s['value'], 'C');
            $pdf->EndTransform();
        }
    }
}
