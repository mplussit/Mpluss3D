<?php
declare(strict_types=1);

/**
 * Oppgave-PDF for en romfigur: fem oppgavesider. Fasiten er de samme sidene
 * med svarene fylt inn (api.php?…&fasit=1).
 *
 *   1  Undersøk figuren       (med tegning av figuren)
 *   2  Mål figuren            (tegning med mål og «Opplysninger på arket»)
 *   3  Overflateareal
 *   4  Volum
 *   5  Fra papir til romfigur
 *
 * Oppgavene lages av SolidTasks fra den felles geometrimodellen. Samme
 * utseende som de andre oppgave-PDF-ene (WorksheetPdf). Tekst med π, √ og ≈
 * skrives med Symbol-fonten (standardfontene mangler disse tegnene).
 */
final class SolidTasksPdf extends WorksheetPdf
{
    private const PAGES = 5;
    private const LEVELS = [1 => 'Nivå 1 – Utforsk', 2 => 'Nivå 2 – Mål og sammenlign', 3 => 'Nivå 3 – Beregn'];

    private array $p;
    private Solid $solid;

    public function __construct(private SolidModel $model)
    {
    }

    public function render(array $p): string
    {
        $this->p = $p;
        $this->solid = $this->model->solid($p);
        $this->newDocument($this->solid->name() . ' – oppgaver', !empty($p['_fasit']));
        $pages = (new SolidTasks($this->solid, $p['level']))->pages();
        foreach ($pages as $i => $page) {
            $this->taskPage($i + 1, $page);
        }
        return $this->pdf->Output('S');
    }

    protected function kicker(): string
    {
        return 'M+ 3D · Romfigurer';
    }

    protected function pageCount(): int
    {
        return self::PAGES;
    }

    protected function footerText(): string
    {
        $dims = [];
        foreach ($this->solid->measures() as $k => $m) {
            if (in_array($k, ['side', 'length', 'width', 'height', 'base', 'diameter'], true)) {
                $dims[] = $m['symbol'] . ' = ' . Solid::fmt($m['value']) . ' mm';
            }
        }
        return sprintf('%s (%s) · %s', $this->solid->name(), implode(', ', $dims), self::LEVELS[$this->p['level']]);
    }

    /* -------------------------------------------------------------- Sider */

    private function taskPage(int $no, array $page): void
    {
        $y = $this->header($no, $page['title'], $page['lead']);
        if ($no === 1 || $no === 2) {
            $y = $this->figureBand($y, $no === 2);
        }
        $sections = array_map(fn($s) => [
            'title' => $s['title'],
            'intro' => $s['intro'],
            'tasks' => array_map(fn($t) => ['tokens' => $this->richTokens($t['tokens'])]
                + array_intersect_key($t, ['answer' => 1, 'answers' => 1]), $s['tasks']),
        ], $page['sections']);
        $this->drawSections($sections, $y);
        $this->footer();
    }

    /**
     * Tegning av figuren til venstre. Side 2: med mål på tegningen og en boks
     * med opplysningene eleven skal sammenligne med.
     */
    private function figureBand(float $y, bool $withDims): float
    {
        $pdf = $this->pdf;
        $h = 46.0;
        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(self::TABLE);
        $pdf->RoundedRect(self::M, $y, $this->contentW(), $h);
        (new SolidDrawing($this->solid))->draw($pdf, self::M + 6, $y + 3, 90, $h - 6, $withDims);
        $x = self::M + 112;
        $w = $this->contentW() - 112 - self::PAD;
        if ($withDims) {
            $yy = $this->subheadingAt($x, $y + 6, 'Opplysninger på arket') + 1;
            foreach ($this->solid->measures() as $k => $m) {
                if (!in_array($k, ['side', 'length', 'width', 'height', 'base', 'diameter'], true)) {
                    continue;
                }
                $pdf->SetFont('Helvetica', '', 12);
                $pdf->SetTextColor(...self::INK);
                $pdf->TextUtf8($x, $yy + 3, $m['label']);
                $pdf->SetFont('Helvetica', 'B', 12);
                $pdf->TextUtf8($x + 58, $yy + 3, $m['symbol'] . ' = ' . Solid::fmt($m['value']) . ' mm');
                $yy += 7;
            }
        } else {
            $yy = $this->subheadingAt($x, $y + 6, 'Slik ser figuren ut') + 0.5;
            $this->paragraph($yy, 'Heltrukne linjer er kanter du ser. Stiplede linjer er kanter som er skjult bak figuren.'
                . (in_array($this->solid->shape(), ['cylinder', 'cone'], true) ? ' Sirkelkantene ser ut som ellipser når vi ser dem på skrå.' : ''),
                12, $x, $w, self::INK2);
        }
        return $y + $h + 4;
    }

    /* ------------------------------------------------- π, √ og ≈ i oppgaver */

    /** Tekstord med π, √ eller ≈ blir egne «rich»-tokens (skrives med Symbol-fonten). */
    private function richTokens(array $tokens): array
    {
        $out = [];
        foreach ($tokens as $t) {
            if ($t[0] !== 'text' || !preg_match('/[π√≈≤≥]/u', $t[1])) {
                $out[] = $t;
                continue;
            }
            foreach (preg_split('/(?<= )/u', self::glueMath($t[1])) as $word) {
                if ($word === '') {
                    continue;
                }
                $out[] = preg_match('/[π√≈≤≥]/u', $word) ? ['rich', $word] : ['text', $word];
            }
        }
        return $out;
    }

    protected function customTokenWidth(array $t, float $size): ?float
    {
        if ($t[0] !== 'rich') {
            return null;
        }
        $this->pdf->SetFont('Helvetica', '', $size);
        return $this->pdf->RichWidth($t[1]);
    }

    protected function drawCustomToken(array $t, float $x, float $yMid, float $size): bool
    {
        if ($t[0] !== 'rich') {
            return false;
        }
        $this->pdf->SetFont('Helvetica', '', $size);
        $this->pdf->SetTextColor(...self::INK);
        $this->pdf->TextRich($x, $yMid + $this->capH($size) / 2, $t[1]);
        return true;
    }
}
