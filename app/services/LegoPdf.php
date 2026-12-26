<?php
declare(strict_types=1);

/**
 * PDF for «Regn med Lego»: oversikt over rammene og papiretiketter i
 * faktisk størrelse.
 *
 *   Oversikt    regnestykket, og for hver ramme formen, mengden, målene,
 *               merkefeltet, STL-fila og hvilke etiketter som hører til
 *   Etiketter   én etikett per eksemplar, nøyaktig så stor som etikettfeltet
 *               minus 1 mm marg på hver side, med klippemerker, og eventuelt
 *               regnetegn som papirkort. Kontrollinje på 100 mm nederst.
 *
 * Alle sidene er liggende A4. Oversikten har rammene i to spalter.
 * Samme utseende som de andre PDF-ene (WorksheetPdf). Mål og innhold kommer
 * fra LegoModel, så etikettene alltid passer til feltene i STL-filene.
 */
final class LegoPdf extends WorksheetPdf
{
    private const EQ_H = 21.0;       // høyden på en rad i regnestykket
    private const LABEL_TOP = 39.0;  // etikettene begynner under varselet
    private const GAP = 7.0;         // mm mellom etikettene
    private const CAPTION = 6.2;     // plass til teksten under en etikett
    private const ROW_H = 36.0;      // høyden på én ramme i oversikten

    private array $p;
    private int $pages = 1;

    public function __construct(private LegoModel $model)
    {
    }

    public function render(array $params): string
    {
        $this->p = $params;
        $this->newDocument('Regn med Lego – etiketter og oversikt');
        $items = $this->items();
        $overview = $this->overviewChunks();
        $labelPages = $this->pack($items);
        $this->pages = count($overview) + count($labelPages);

        $page = 1;
        foreach ($overview as $i => $chunk) {
            $this->overviewPage($page++, $chunk, $i === 0);
        }
        foreach ($labelPages as $placed) {
            $this->labelPage($page++, $placed);
        }
        return $this->pdf->Output('S');
    }

    protected function kicker(): string
    {
        return 'M+ 3D · Regn med Lego';
    }

    protected function pageCount(): int
    {
        return $this->pages;
    }

    protected function footerText(): string
    {
        $n = count($this->p['frames']);
        return sprintf('%d %s · LEGO® er et varemerke for LEGO-gruppen, som ikke står bak M+ 3D', $n, $n === 1 ? 'ramme' : 'rammer');
    }

    /* ------------------------------------------------------------ Oversikt */

    /**
     * Rammene fordelt på oversiktssider, i to spalter. Første side har også
     * regnestykket, så der er det plass til færre rammer.
     */
    private function overviewChunks(): array
    {
        $frames = array_keys($this->p['frames']);
        $top = self::TOP;
        $firstTop = $top + 8 + self::EQ_H * $this->equationRows();
        $perCol = fn(float $y, float $reserve) => max(1, (int) floor((self::BOTTOM - $reserve - $y) / self::ROW_H));
        $first = array_slice($frames, 0, 2 * $perCol($firstTop, 12));
        $rest = array_chunk(array_slice($frames, count($first)), 2 * $perCol($top, 0));
        return [$first, ...$rest];
    }

    private function overviewPage(int $no, array $frames, bool $first): void
    {
        $lead = $first
            ? 'Rammene i prosjektet, med mål og etiketter. Etikettene på de neste sidene er i faktisk størrelse: skriv ut i 100 %.'
            : 'Flere rammer i prosjektet.';
        $y = $this->header($no, $first ? 'Regn med Lego' : 'Rammene (forts.)', $lead, 'L', $first ? 'Oversikt' : 'Rammene (forts.)', false);
        $pdf = $this->pdf;
        if ($first) {
            $y = $this->equation($y);
        }
        // Venstre spalte først, så høyre.
        $cols = $this->twoColumns();
        $perCol = (int) ceil(count($frames) / 2);
        $end = $y;
        foreach (array_values($frames) as $k => $i) {
            [$x, $w] = $cols[intdiv($k, $perCol)];
            $end = max($end, $this->frameRow($x, $y + ($k % $perCol) * self::ROW_H, $w, $i));
        }
        if ($first) {
            $this->paragraph($end + 2, 'Passformen er ikke testet med ekte klosser. Skriv ut én ramme først, og juster '
                . 'klaringen hvis klossene sitter for stramt eller for løst. En form kan kreve smale klosser eller 1 × 1-klosser.',
                10, self::M, $this->contentW(), self::INK2);
        }
        $this->footer();
    }

    /** Antall rader regnestykket trenger (samme bryting som i equation()). */
    private function equationRows(): int
    {
        $measure = new LabelPdf('L', 'A4');
        $measure->AddPage();
        $measure->SchoolText(true);
        $measure->SetFont('Helvetica', 'B', 20);
        $x = self::M;
        $rows = 1;
        $frames = $this->p['frames'];
        foreach ($frames as $i => $f) {
            $w = max(17.0, $measure->GetStringWidth((string) $this->model->shape($f)->count()) + 9);
            if ($x + $w + ($f['operator'] !== '' ? 11 : 0) > self::RIGHT) {
                $x = self::M;
                $rows++;
            }
            $x += $w + 3 + ($f['operator'] !== '' && $i < count($frames) - 1 ? 11 : 4);
        }
        return $rows;
    }

    /** Regnestykket med rammer og regnetegn, f.eks. [8] + [4] = [12]. */
    private function equation(float $y): float
    {
        $pdf = $this->pdf;
        $frames = $this->p['frames'];
        $y = $this->subheadingAt(self::M, $y, 'Regnestykket') + 1;
        $x = self::M;
        foreach ($frames as $i => $f) {
            $n = (string) $this->model->shape($f)->count();
            $pdf->SchoolText(true);         // det elevene regner med
            $pdf->SetFont('Helvetica', 'B', 20);
            $w = max(17.0, $pdf->GetStringWidth($n) + 9);
            if ($x + $w + ($f['operator'] !== '' ? 11 : 0) > self::RIGHT) {
                $x = self::M;
                $y += self::EQ_H;
            }
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetLineWidth(self::FRAME);
            $pdf->RectExact($x, $y, $w, 13, 'D');
            $pdf->SetTextColor(...self::INK);
            $pdf->TextCentered($x + $w / 2, $y + 6.5 + $this->capH(20) / 2, $n);
            $pdf->SchoolText(false);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetTextColor(...self::INK2);
            $pdf->TextCentered($x + $w / 2, $y + 17, 'Ramme ' . ($i + 1));
            $x += $w + 3;
            if ($f['operator'] !== '' && $i < count($frames) - 1) {
                $pdf->SchoolText(true);
                $pdf->SetFont('Helvetica', 'B', 20);
                $pdf->SetTextColor(...self::INK);
                $pdf->TextCentered($x + 4, $y + 6.5 + $this->capH(20) / 2, $this->model->sign($f['operator']));
                $pdf->SchoolText(false);
                $x += 11;
            } else {
                $x += 4;
            }
        }
        return $y + self::EQ_H;
    }

    /** Én ramme i oversikten (i en spalte): form, mengde, mål, merkefelt og STL. Returnerer y under. */
    private function frameRow(float $x0, float $y, float $W, int $i): float
    {
        $pdf = $this->pdf;
        $f = $this->p['frames'][$i];
        $g = $this->model->geometry($f);
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(self::FRAME);
        $pdf->RectExact($x0, $y, $W, self::ROW_H, 'D');

        // Formen i liten skala
        $s = min(26 / max($g['cols'], $g['rows']), 4.0);
        $sx = $x0 + 4 + (26 - $g['cols'] * $s) / 2;
        $sy = $y + (self::ROW_H - $g['rows'] * $s) / 2;
        $pdf->SetFillColor(217, 217, 217);
        $pdf->SetLineWidth(0.2);
        foreach ($this->model->shape($f)->cells() as [$c, $r]) {
            $pdf->RectExact($sx + $c * $s, $sy + $r * $s, $s, $s, 'FD');
        }

        $x = $x0 + 35;
        $tw = $W - 35 - 3;
        $this->fitText($x, $y + 7.2, sprintf('Ramme %d  ·  plass til %d knotter', $i + 1, $g['count']), 'B', 13, $tw, self::INK);
        $lines = [
            sprintf('Innvendig %s × %s mm%s', self::fmt($g['inner'][0]), self::fmt($g['inner'][1]), $g['rectangle'] ? '' : ' (største mål)'),
            sprintf('Utvendig %s × %s mm · høyde %s mm (%s)', self::fmt($g['outer'][0]), self::fmt($g['outer'][1]), self::fmt($g['height']),
                $f['bottom'] ? 'bunn ' . self::fmt($g['bottom']) . ' mm' : 'uten bunn'),
            sprintf('Vegg %s mm · klaring %s mm per side%s', self::fmt($g['wall']), self::fmt($g['clearance']),
                $g['holes'] ? ' · ' . $g['holes'] . ($g['holes'] === 1 ? ' utsparing' : ' utsparinger') : ''),
            $this->fieldText($f, $g),
            'STL: ' . $this->model->filename($f, $i),
        ];
        foreach ($lines as $k => $line) {
            $this->fitText($x, $y + 13.2 + $k * 4.8, $line, '', 10, $tw, self::INK2);
        }
        return $y + self::ROW_H;
    }

    /** Tekst på én linje som krympes (ned til 8 pt) hvis den er bredere enn $w. */
    private function fitText(float $x, float $y, string $text, string $style, float $size, float $w, array $color): void
    {
        $pdf = $this->pdf;
        $pdf->SetFont('Helvetica', $style, $size);
        $tw = $pdf->GetStringWidth(LabelPdf::enc($text));
        if ($tw > $w) {
            $pdf->SetFont('Helvetica', $style, max(8.0, $size * $w / $tw));
        }
        $pdf->SetTextColor(...$color);
        $pdf->TextUtf8($x, $y, $text);
    }

    private function fieldText(array $f, array $g): string
    {
        $side = $this->model->definition()['choices']['field_side']['options'][$f['field_side']] ?? '';
        $content = $this->model->content($f);
        return match ($f['field']) {
            'none'  => 'Ingen merkefelt',
            'text'  => sprintf('Merkefelt %s: %s tekst «%s» (%s × %s mm)', mb_strtolower($side),
                $f['text_style'] === 'raised' ? 'opphøyd' : 'innfelt', $content, self::fmt($g['field']['length']), self::fmt($g['field']['depth'])),
            default => sprintf('Etikettfelt %s %s × %s mm · %d %s %s', mb_strtolower($side),
                self::fmt($g['field']['length']), self::fmt($g['field']['depth']), $f['copies'], $f['copies'] === 1 ? 'etikett' : 'etiketter',
                $content === '' ? '(tomme, til håndskrift)' : "«{$content}»"),
        };
    }

    /* ------------------------------------------------------------ Etiketter */

    /**
     * Alt som skal klippes ut: etiketter (én per eksemplar) og regnetegn-kort.
     * @return list<array{w:float,h:float,text:string,caption:string,kind:string}>
     */
    private function items(): array
    {
        $out = [];
        foreach ($this->p['frames'] as $i => $f) {
            if ($f['field'] !== 'label') {
                continue;
            }
            $g = $this->model->geometry($f);
            for ($k = 1; $k <= $f['copies']; $k++) {
                $out[] = [
                    'w' => $g['label']['width'], 'h' => $g['label']['height'],
                    'text' => $this->model->content($f), 'kind' => 'label',
                    'caption' => sprintf('Ramme %d%s', $i + 1, $f['copies'] > 1 ? " · $k av {$f['copies']}" : ''),
                ];
            }
        }
        if ($this->p['operator_cards']) {
            $card = (float) $this->model->definition()['labels']['card'];
            $last = count($this->p['frames']) - 1;
            foreach ($this->p['frames'] as $i => $f) {
                if ($f['operator'] !== '' && $i < $last) {
                    $out[] = ['w' => $card, 'h' => $card, 'text' => $f['operator'], 'kind' => 'card',
                              'caption' => sprintf('Mellom ramme %d og %d', $i + 1, $i + 2)];
                }
            }
        }
        return $out;
    }

    /**
     * Fordeler etiketter og kort i rader på A4-sider.
     * @return list<list<array>> sider med plasserte elementer (x, y lagt til)
     */
    private function pack(array $items): array
    {
        $left = self::M;
        $right = self::RIGHT;
        $top = self::LABEL_TOP;
        $bottom = self::BOTTOM - 14;      // over linjalen
        $pages = [];
        $page = [];
        $x = $left;
        $y = $top;
        $rowH = 0.0;
        foreach ($items as $it) {
            $w = max($it['w'], $this->captionWidth($it));     // teksten under skal ikke gå inn i naboen
            $h = $it['h'] + self::CAPTION;
            if ($x + $w > $right && $page) {
                $x = $left;
                $y += $rowH + self::GAP;
                $rowH = 0.0;
            }
            if ($y + $h > $bottom && $page) {
                $pages[] = $page;
                $page = [];
                $x = $left;
                $y = $top;
                $rowH = 0.0;
            }
            $page[] = $it + ['x' => $x, 'y' => $y];
            $x += $w + self::GAP;
            $rowH = max($rowH, $h);
        }
        if ($page) {
            $pages[] = $page;
        }
        return $pages;
    }

    private function labelPage(int $no, array $placed): void
    {
        $y = $this->header($no, 'Etiketter', 'Klipp langs linjene og lim eller tape etiketten på det flate etikettfeltet på rammen.', 'L', null, false);
        $pdf = $this->pdf;
        $this->notice($y - 1, 'Skriv ut i 100 % («Faktisk størrelse»), ikke «Tilpass til siden». Kontroller linjalen nederst.');

        foreach ($placed as $it) {
            $this->drawItem($it);
        }
        $pdf->Ruler100(self::M, $this->bottom() - 4, 'Kontrollinje 100 mm',
            'Mål linjalen etter utskrift. Er den ikke 100 mm, passer ikke etikettene på rammene.');
        $this->footer();
    }

    private function drawItem(array $it): void
    {
        $pdf = $this->pdf;
        ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h] = $it;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(0.25);
        $pdf->RectExact($x, $y, $w, $h, $it['kind'] === 'card' ? 'FD' : 'D');
        // Klippemerker utenfor hjørnene
        $pdf->SetLineWidth(0.15);
        foreach ([[$x, $y, -1, -1], [$x + $w, $y, 1, -1], [$x, $y + $h, -1, 1], [$x + $w, $y + $h, 1, 1]] as [$cx, $cy, $dx, $dy]) {
            $pdf->LineExact($cx + $dx * 0.8, $cy, $cx + $dx * 2.8, $cy);
            $pdf->LineExact($cx, $cy + $dy * 0.8, $cx, $cy + $dy * 2.8);
        }
        $text = $it['kind'] === 'card' ? self::op($it['text']) : $it['text'];
        if (SchoolScript::covers($text)) {
            $pdf->SetFillColor(...self::INK);
            $pdf->SchoolCentered($x + $w / 2, $y + $h / 2, $text, min($h * 0.65, 15.2, ($w - 3) / SchoolScript::place($text)['w']));
        } elseif ($text !== '') {
            // Største skrift som får plass: versalhøyde ≤ 65 % av høyden, bredde ≤ bredden − 3 mm.
            $pt = min($h * 0.65 / (0.3528 * 0.72), 60);
            $pdf->SetFont('Helvetica', 'B', $pt);
            $tw = $pdf->GetStringWidth(LabelPdf::enc($text));
            if ($tw > $w - 3) {
                $pt *= ($w - 3) / $tw;
                $pdf->SetFont('Helvetica', 'B', $pt);
            }
            $pdf->SetTextColor(...self::INK);
            $pdf->TextCentered($x + $w / 2, $y + $h / 2 + $pt * 0.3528 * 0.72 / 2, $text);
        }
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->SetTextColor(...self::INK2);
        $pdf->TextUtf8($x, $y + $h + 5.5, $this->caption($it));
    }

    private function caption(array $it): string
    {
        return $it['caption'] . ($it['kind'] === 'label' ? sprintf(' · %s × %s mm', self::fmt($it['w']), self::fmt($it['h'])) : '');
    }

    private function captionWidth(array $it): float
    {
        $this->pdf->SetFont('Helvetica', '', 8);
        return $this->pdf->GetStringWidth(LabelPdf::enc($this->caption($it)));
    }

    /* ------------------------------------------------------------ Hjelpere */

    /** Regnetegnet slik det skrives i M+: · for gange og : for dele. */
    private static function op(string $s): string
    {
        return strtr($s, ['×' => '·', '÷' => ':']);
    }

    private static function fmt(float|int $v): string
    {
        return ParameterValidator::fmt(round((float) $v, 2));
    }
}
