<?php
declare(strict_types=1);

/**
 * Felles grunnlag for oppgave-PDF-ene (brøksirkler, base 10, …), i samme stil som
 * arkene i M+ matematikk (skillen mpluss-ark):
 *
 *   - liggende A4 med innhold fra x 10,8 til 278,3 mm og fra y 25 til 199,2 mm
 *   - overskrift 20 pt fet og instruksjon 12 pt øverst, og ikke noe under 8 pt
 *   - oppgavene i ruter med felles ramme, fet nummerering og svarlinje nederst i ruten
 *   - svart strek på hvitt, og farger bare der de betyr noe
 *   - alt elevene leser, i skoleskrift (LabelPdf::SchoolText()); sidene for læreren i Helvetica
 *   - logoen nederst til høyre, og modell, innstillinger og sidetall loddrett i margen
 *
 * Oppgaver består av «tokens» som brytes over flere linjer ved behov:
 *   ['text', 'Bygg tallet 24.']   tekst (brytes mellom ord)
 *   ['box', svar]                 tom svarrute (svaret vises bare i fasiten)
 *   ['line', svar]                svarlinje
 *   ['tag', 'Papiroppgave']       liten merkelapp
 *   ['br']                        linjeskift
 * Underklasser kan legge til egne tokens (f.eks. stablede brøker) ved å
 * overstyre customTokenWidth(), drawCustomToken() og customLineHeight(). Målene i
 * tokens gjelder ved 11 pt og skaleres med $this->k (skriftstørrelsen / 11).
 *
 * Fasit: med $fasit = true tegnes de samme sidene, men med svarene fylt inn i rutene
 * og på linjene (svart, som i M+ matematikk). En oppgave gir svarene med 'answers' (ett
 * per svarfelt, i rekkefølge) eller 'answer' (når den har ett svarfelt, eller ingen:
 * da skrives svaret etter oppgaven). Sider med svar merkes (LabelPdf::MarkAnswerPage())
 * i begge utgavene, og fasitsidene får «FASIT» øverst til høyre.
 */
abstract class WorksheetPdf
{
    protected const M = 10.8;                  // venstre kant av innholdet
    protected const RIGHT = 278.3;             // høyre kant; resten av margen er til logoen
    protected const TOP = 25.0;
    protected const BOTTOM = 199.2;
    protected const INK = [0, 0, 0];
    protected const INK2 = [68, 68, 68];       // instruksjoner og forklaringer
    protected const LINE = [119, 119, 119];    // skrivelinjer, tabeller og tekstruter
    protected const RULE = [187, 187, 187];    // skillelinjer
    protected const GRID = [204, 204, 204];    // rutepapir
    protected const SOFT = [242, 242, 242];    // grå flate
    protected const FRAME = 0.33;              // rammer og svarlinjer (mm)
    protected const TABLE = 0.42;              // tabeller, tekstruter og rutepapir
    protected const PAD = 4.2;                 // luft fra ramme til innhold
    protected const COLUMN_GAP = 5.0;

    protected LabelPdf $pdf;
    /** Fasitutgaven: svarene fylles inn. */
    protected bool $fasit = false;
    /** Skala for tokens: skriftstørrelsen / 11. */
    protected float $k = 1.0;
    /** @var array<int,true> sider som allerede er merket med svar */
    private array $answerMarked = [];
    private int $pageNo = 1;

    /** Modellen, f.eks. «M+ 3D  ·  Brøksirkler». Står i margen. */
    abstract protected function kicker(): string;

    abstract protected function pageCount(): int;

    /** Innstillingene, samme på alle sider. Står i margen. */
    abstract protected function footerText(): string;

    protected function newDocument(string $title, bool $fasit = false): void
    {
        $this->fasit = $fasit;
        $this->answerMarked = [];
        $this->pdf = new LabelPdf('L', 'A4');
        $this->pdf->SetTitle(LabelPdf::enc($title . ($fasit ? ' – fasit' : '')));
        $this->pdf->SetCreator('M+ 3D');
    }

    protected function pageW(): float
    {
        return round($this->pdf->GetPageWidth(), 1);    // FPDF: A4 = 210,0015 mm
    }

    protected function pageH(): float
    {
        return round($this->pdf->GetPageHeight(), 1);
    }

    protected function contentW(): float
    {
        return self::RIGHT - self::M;
    }

    /** Innhold må slutte her. */
    protected function bottom(): float
    {
        return self::BOTTOM;
    }

    /**
     * Ny side med overskrift og instruksjon. Returnerer y der innholdet begynner. Alt elevene
     * leser, står i skoleskrift. $school = false gir Helvetica, til sider for læreren.
     */
    protected function header(int $page, string $title, string $lead, string $orientation = 'L', ?string $tab = null, bool $school = true): float
    {
        $pdf = $this->pdf;
        $pdf->SchoolText($school);
        $this->pageNo = $page;
        $pdf->AddPage($orientation);
        $pdf->SetPageTitle($tab ?? $title);
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->SetTextColor(...self::INK);
        $pdf->TextUtf8(self::M, 10 + $this->capH(20) / 2, $title);
        if ($lead === '') {
            return 19.0;
        }
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->SetTextColor(...self::INK2);
        $lines = $pdf->WrapText($lead, $this->contentW());
        foreach ($lines as $i => $line) {
            $pdf->TextRich(self::M, 17.9 + $this->capH(12) / 2 + 5.4 * $i, $line);
        }
        return self::TOP + 5.4 * (count($lines) - 1);
    }

    /** Logoen og margteksten: modell, innstillinger, dato og sidetall. */
    protected function footer(float $up = 0): void
    {
        $this->pdf->MarginMark($this->kicker() . ' · ' . $this->footerText() . ' · ' . date('d.m.Y')
            . " · Side\u{A0}{$this->pageNo}\u{A0}av\u{A0}{$this->pageCount()}", $up);
    }

    /** Overskrift i innholdet (13 pt), med overkanten i $y. Returnerer y under overskriften. */
    protected function subheadingAt(float $x, float $y, string $text, float $size = 13): float
    {
        $this->pdf->SetFont('Helvetica', 'B', $size);
        $this->pdf->SetTextColor(...self::INK);
        $this->pdf->TextUtf8($x, $y + $this->capH($size), $text);
        return $y + $this->capH($size) + 2.6;
    }

    /** Venstrestilt avsnitt med overkanten i $y. Returnerer y under avsnittet. */
    protected function paragraph(float $y, string $text, float $size, float $x, float $w, array $color = self::INK): float
    {
        $pdf = $this->pdf;
        $pdf->SetFont('Helvetica', '', $size);
        $pdf->SetTextColor(...$color);
        $lh = $this->leading($size);
        foreach ($pdf->WrapText($text, $w) as $line) {
            $pdf->TextRich($x, $y + ($lh + $this->capH($size)) / 2, $line);
            $y += $lh;
        }
        return $y;
    }

    protected function paragraphHeight(string $text, float $size, float $w): float
    {
        $this->pdf->SetFont('Helvetica', '', $size);
        return count($this->pdf->WrapText($text, $w)) * $this->leading($size);
    }

    protected function leading(float $size): float
    {
        return $size * 0.3528 * 1.28;
    }

    /** Viktig beskjed i en svart ramme over hele bredden. Returnerer y under rammen med luft. */
    protected function notice(float $y, string $text, ?float $w = null): float
    {
        $pdf = $this->pdf;
        $w ??= $this->contentW();
        $pdf->SetFont('Helvetica', 'B', 11);
        $lines = $pdf->WrapText($text, $w - 2 * self::PAD);
        $h = 3.4 + 5 * count($lines);
        $pdf->SetFillColor(...self::SOFT);
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(self::FRAME);
        $pdf->RoundedRect(self::M, $y, $w, $h, 2.5, 'FD');
        $pdf->SetTextColor(...self::INK);
        foreach ($lines as $i => $line) {
            $pdf->TextUtf8(self::M + self::PAD, $y + 1.7 + 5 * $i + (5 + $this->capH(11)) / 2, $line);
        }
        return $y + $h + 4;
    }

    /**
     * Tabell med grå tittelrad og ruter. En celle er en tekst, eller fn(x, y, w, h) som
     * tegner selv. Kolonner: [tittel, bredde, justering (L, C, R), fet]. Returnerer y under.
     * @param list<list<string|callable>> $rows
     * @param ?list<string> $total siste rad, i fet skrift
     */
    protected function table(float $x, float $y, array $cols, array $rows, float $rowH = 7.0, float $size = 10, ?array $total = null): float
    {
        $pdf = $this->pdf;
        $W = array_sum(array_column($cols, 1));
        $top = $y;
        $all = [array_column($cols, 0), ...$rows, ...($total ? [$total] : [])];
        $pdf->SetFillColor(...self::SOFT);
        $pdf->RectExact($x, $y, $W, $rowH, 'F');
        foreach ($all as $r => $row) {
            $cx = $x;
            foreach ($cols as $c => $col) {
                $w = $col[1];
                $v = $row[$c] ?? '';
                if (is_callable($v) && !is_string($v)) {
                    $v($cx, $y, $w, $rowH);
                } elseif ($v !== '') {
                    $bold = $r === 0 || ($total && $r === count($all) - 1) || !empty($col[3]);
                    $s = $size;
                    do {
                        $pdf->SetFont('Helvetica', $bold ? 'B' : '', $s);
                    } while ($pdf->RichWidth($v) > $w - 2.4 && ($s -= 0.5) >= 8);
                    $pdf->SetTextColor(...self::INK);
                    $align = $col[2] ?? 'L';
                    $tx = match ($align) { 'C' => $cx + $w / 2, 'R' => $cx + $w - 1.6, default => $cx + 1.6 };
                    $pdf->TextRich($tx, $y + ($rowH + $this->capH($s)) / 2, $v, $align);
                }
                $cx += $w;
            }
            $y += $rowH;
        }
        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(0.2);
        for ($r = 1; $r < count($all); $r++) {
            $pdf->LineExact($x, $top + $r * $rowH, $x + $W, $top + $r * $rowH);
        }
        $cx = $x;
        foreach (array_slice($cols, 0, -1) as $col) {
            $cx += $col[1];
            $pdf->LineExact($cx, $top, $cx, $y);
        }
        $pdf->SetLineWidth(self::TABLE);
        $pdf->RectExact($x, $top, $W, $y - $top, 'D');
        return $y;
    }

    /** Fargerute foran en tekst i en tabell. */
    protected function swatch(float $x, float $y, float $h, string $hex): void
    {
        $this->pdf->SetLineWidth(0.2);
        $this->pdf->SetFillHex($hex, 0.35);
        $this->pdf->SetDrawColor(...self::INK);
        $this->pdf->RectExact($x + 1.6, $y + $h / 2 - 1.8, 5, 3.6, 'FD');
    }

    /* ================================================== Fasit */

    /**
     * Gjeldende side har svar. Første gang på en side: merkes for fasiten, og
     * i fasitutgaven står «FASIT» øverst til høyre.
     */
    protected function markAnswer(): void
    {
        $page = $this->pdf->PageNo();
        if (isset($this->answerMarked[$page])) {
            return;
        }
        $this->answerMarked[$page] = true;
        $this->pdf->MarkAnswerPage();
        if ($this->fasit) {
            $pdf = $this->pdf;
            $school = $pdf->SchoolText(false);
            $pdf->SetFont('Helvetica', 'B', 14);
            $pdf->SetTextColor(...self::INK);
            $pdf->Text(self::RIGHT - $pdf->GetStringWidth('FASIT'), 10 + $this->capH(14) / 2, 'FASIT');
            $pdf->SchoolText($school);
        }
    }

    /** Svar midt i en rute (x, y, bredde, høyde). Tegnes bare i fasiten. */
    protected function answerInBox(float $x, float $y, float $w, float $h, string $s, float $size = 12): void
    {
        if ($s === '') {
            return;
        }
        $this->markAnswer();
        if ($this->fasit) {
            $this->answerText($x + $w / 2, $y + $h / 2, $s, $size, $w - 0.8, 'C');
        }
    }

    /** Svar på en svarlinje: fra x, grunnlinje $base, høyst $w bredt. Tegnes bare i fasiten. */
    protected function answerOnLine(float $x, float $base, float $w, string $s, float $size = 11.5): void
    {
        if ($s === '') {
            return;
        }
        $this->markAnswer();
        if ($this->fasit) {
            $up = LabelPdf::hasFraction($s) ? LabelPdf::fractionReach($size) : $this->capH($size) / 2;
            $this->answerText($x, $base - $up, $s, $size, $w);
        }
    }

    /** Et svar: tall og uttrykk i skoleskrift, ellers fet Helvetica. Krympes til bredden, men ikke under 8 pt. */
    private function answerText(float $x, float $mid, string $s, float $size, float $w, string $align = 'L'): void
    {
        $pdf = $this->pdf;
        $pdf->SetTextColor(...self::INK);
        if (self::isMath($s) && SchoolScript::has($s)) {
            $pt = min($size * 1.15, $size * 1.15 * $w / max(0.1, $pdf->ScriptWidth($s, $size * 1.15)));
            if ($pt >= 8) {
                $pdf->Script($x, $mid, $s, $pt, $align);
                return;
            }
        }
        $pdf->SetFont('Helvetica', 'B', $size);
        $tw = $pdf->RichWidth($s);
        if ($tw > $w) {
            $size = max(8.0, $size * $w / $tw);
            $pdf->SetFont('Helvetica', 'B', $size);
        }
        $pdf->TextRich($x, $mid + $this->capH($size) / 2, $s, $align);
    }

    private static function isMath(string $s): bool
    {
        return (bool) preg_match('~^[\d\s+−·:=,()]+$~u', $s);
    }

    /** «6 (1 krum)» → ['6', '(1 krum)']: selve svaret og forklaringen. @return array{string,string} */
    protected static function splitAnswer(string $s): array
    {
        $i = mb_strpos($s, ' (');
        return $i === false ? [$s, ''] : [mb_substr($s, 0, $i), mb_substr($s, $i + 1)];
    }

    /**
     * Hvilket element i et token som er svaret, eller null hvis tokenet ikke
     * er et svarfelt. Underklasser legger til egne svarfelt.
     */
    protected function answerSlot(string $type): ?int
    {
        return in_array($type, ['box', 'line'], true) ? 1 : null;
    }

    /**
     * Legger svarene inn i svarfeltene. Returnerer [tokens, svar uten svarfelt].
     * @return array{0:list<array>,1:?string}
     */
    protected function fillAnswers(array $task): array
    {
        $tokens = $task['tokens'];
        $blanks = [];
        foreach ($tokens as $i => $t) {
            if ($this->answerSlot($t[0]) !== null) {
                $blanks[] = $i;
            }
        }
        $answer = isset($task['answer']) ? (string) $task['answer'] : '';
        $answers = $task['answers'] ?? ($blanks && $answer !== '' && count($blanks) === 1 ? [$answer] : []);
        foreach ($blanks as $k => $i) {
            if (isset($answers[$k]) && $answers[$k] !== '' && $answers[$k] !== null) {
                $slot = $this->answerSlot($tokens[$i][0]);
                $tokens[$i] = array_pad($tokens[$i], $slot, null);
                $tokens[$i][$slot] = $answers[$k];
            }
        }
        return [$tokens, !$blanks && $answer !== '' ? $answer : null];
    }

    /* ================================================== Tekst i spalter */

    /**
     * De to spaltene på en side: [[x, bredde], [x, bredde]].
     * $leftW gir venstre spalte en egen bredde (resten går til høyre spalte).
     * @return array{array{float,float},array{float,float}}
     */
    protected function twoColumns(?float $leftW = null): array
    {
        $W = $this->contentW();
        $l = $leftW ?? ($W - self::COLUMN_GAP) / 2;
        return [[self::M, $l], [self::M + $l + self::COLUMN_GAP, $W - $l - self::COLUMN_GAP]];
    }

    /**
     * Tekstblokker i ruter med avrundede hjørner (tekstrutene i M+). Blokkene fordeles
     * ovenfra og ned og fortsetter i neste rute når en blokk ikke får plass. En overskrift
     * flyttes alltid sammen med blokken under. Skriften er så stor som det er plass til.
     *
     *   ['h', tekst]                     overskrift
     *   ['p', tekst]                     avsnitt
     *   ['li', tekst]                    kulepunkt
     *   ['box', høyde, fn(x, y, w)]      egen tegning med fast høyde
     *   ['next']                         fortsett i neste rute
     *
     * @param list<array{0:float,1:float,2:float,3?:float}> $cols [x, y, bredde, bunn] for hver rute
     * @return list<float> y under rutene som er brukt
     */
    protected function flowText(array $blocks, array $cols, float $max = 12, bool $frame = true): array
    {
        $size = $max;
        while (($plan = $this->flowPlan($blocks, $cols, $size, $frame)) === null && $size > 8.5) {
            $size -= 0.5;
        }
        $plan ??= $this->flowPlan($blocks, $cols, $size, $frame, true);
        $pdf = $this->pdf;
        $pad = $frame ? self::PAD : 0;
        $ends = [];
        foreach ($plan as [$b, $c, $y]) {
            [$x, , $w] = $cols[$c];
            $x += $pad;
            $w -= 2 * $pad;
            switch ($b[0]) {
                case 'h':
                    $this->subheadingAt($x, $y, $b[1], $size + 1);
                    break;
                case 'p':
                    $this->paragraph($y, $b[1], $size, $x, $w);
                    break;
                case 'li':
                    $pdf->SetFillColor(...self::INK);
                    $pdf->Circle($x + 1.2, $y + $this->leading($size) / 2, 0.65);
                    $this->paragraph($y, $b[1], $size, $x + 4.6, $w - 4.6);
                    break;
                case 'box':
                    ($b[2])($x, $y, $w);
                    break;
            }
            $ends[$c] = $y + $this->flowHeight($b, $w, $size) + $pad;
        }
        // Ruter ved siden av hverandre slutter på samme høyde.
        $tops = array_column($cols, 1);
        foreach ($ends as $c => $end) {
            foreach ($ends as $d => $other) {
                if (abs($tops[$c] - $tops[$d]) < 0.01) {
                    $ends[$c] = max($ends[$c], $other);
                }
            }
        }
        if ($frame) {
            $pdf->SetDrawColor(...self::LINE);
            $pdf->SetLineWidth(self::TABLE);
            foreach ($ends as $c => $end) {
                $pdf->RoundedRect($cols[$c][0], $cols[$c][1], $cols[$c][2], $end - $cols[$c][1]);
            }
        }
        return $ends;
    }

    private function flowHeight(array $b, float $w, float $size): float
    {
        return match ($b[0]) {
            'h'   => $this->capH($size + 1) + 1.8,
            'p'   => $this->paragraphHeight($b[1], $size, $w),
            'li'  => $this->paragraphHeight($b[1], $size, $w - 4.6),
            'box' => $b[1],
            default => 0.0,
        };
    }

    /** @return ?list<array{array,int,float}> [blokk, rute, y], eller null når teksten ikke får plass */
    private function flowPlan(array $blocks, array $cols, float $size, bool $frame, bool $force = false): ?array
    {
        $pad = $frame ? self::PAD : 0;
        $c = 0;
        $y = null;
        $plan = [];
        $prev = '';
        foreach ($blocks as $i => $b) {
            if ($b[0] === 'next') {
                $c++;
                $y = null;
                continue;
            }
            for (;;) {
                if (!isset($cols[$c])) {
                    return $force ? $plan : null;
                }
                $w = $cols[$c][2] - 2 * $pad;
                $bottom = ($cols[$c][3] ?? $this->bottom()) - $pad;
                $start = $y === null ? $cols[$c][1] + $pad
                    : $y + match (true) { $b[0] === 'h' => 3.4, $prev === 'h' => 0.4, $b[0] === 'li' => 0.9, default => 1.8 };
                $h = $this->flowHeight($b, $w, $size);
                $need = $h + ($b[0] === 'h' && isset($blocks[$i + 1]) ? 0.4 + $this->flowHeight($blocks[$i + 1], $w, $size) : 0);
                if ($start + $need <= $bottom + 0.01 || ($force && $y === null)) {
                    break;
                }
                $c++;
                $y = null;
            }
            $plan[] = [$b, $c, $start];
            $y = $start + $h;
            $prev = $b[0];
        }
        return $plan;
    }

    /* ================================================== Oppgaver i ruter */

    private const HEAD_H = 8.0;
    private const NUM_W = 9.0;                 // innrykket til teksten etter oppgavenummeret

    /**
     * Seksjoner med nummererte oppgaver i ruter med felles ramme, i $cols spalter innenfor
     * (x, bredde) og fra $y til $bottom. Overskriften er en grå rad over oppgavene.
     *
     * Skriften er så stor som det er plass til (13–10 pt). Er det god plass, står svarlinjen
     * nederst i ruten, og resten av høyden fordeles som plass til å regne og skrive.
     * Oppgaver som ikke får plass i den minste skriften, utelates (antallet bør begrenses
     * av den som lager dem). Returnerer y under rutene.
     *
     * @param list<array{title:string,intro:?string,tasks:list<array{tokens:list<array>}>}> $sections
     */
    protected function drawSections(array $sections, float $y, int $no = 1, int $cols = 2, ?float $x = null, ?float $w = null, ?float $bottom = null): float
    {
        $x ??= self::M;
        $w ??= $this->contentW();
        $avail = ($bottom ?? $this->bottom()) - $y;
        $colW = ($w - ($cols - 1) * self::COLUMN_GAP) / $cols;
        $best = null;
        foreach ([[13, true], [12.5, true], [12, true], [11.5, true], [12, false], [11.5, false], [11, false], [10.5, false], [10, false]] as [$size, $bottomLine]) {
            $items = $this->sectionItems($sections, $colW, $size, $bottomLine);
            $columns = $this->splitColumns($items, $cols, $avail);
            $fits = max(array_map(fn($c) => array_sum(array_column($c, 'h')), $columns)) <= $avail + 0.01;
            // Den største skriften som får plass, men heller 11,5 pt enn et svarfelt alene på en linje.
            $orphans = array_sum(array_column($items, 'orphans'));
            if (($fits || $size === 10) && ($best === null || ($size >= 11.5 && $orphans < $best[3] && $bottomLine === $best[2]))) {
                $best = [$columns, $size, $bottomLine, $orphans];
            }
        }
        [$columns, $size] = $best;
        $this->k = $size / 11;
        $end = $y;
        foreach ($columns as $c => $column) {
            $cx = $x + $c * ($colW + self::COLUMN_GAP);
            $cy = $y;
            foreach ($this->stretch($column, $avail) as $it) {
                if ($cy + $it['h'] > $y + $avail + 0.01) {
                    break;
                }
                $it['no'] === null ? $this->drawHead($it, $cx, $cy, $colW) : $this->drawTask($it, $no++, $cx, $cy, $colW, $size);
                $cy += $it['h'];
            }
            $end = max($end, $cy);
        }
        $this->k = 1.0;
        return $end;
    }

    /** Overskriftene og oppgavene i rekkefølge, med høyden hver rute trenger. */
    private function sectionItems(array $sections, float $w, float $size, bool $bottomLine): array
    {
        $this->k = $size / 11;
        $inner = $w - self::NUM_W - 2 * self::PAD + 1;
        $items = [];
        foreach ($sections as $sec) {
            if (!$sec['tasks']) {
                continue;
            }
            $intro = [];
            if (!empty($sec['intro'])) {
                $this->pdf->SetFont('Helvetica', '', 11);
                $intro = $this->pdf->WrapText($sec['intro'], $w - 2 * self::PAD);
            }
            if ($sec['title'] !== '') {
                $items[] = ['no' => null, 'title' => $sec['title'], 'intro' => $intro, 'grow' => 0, 'orphans' => 0,
                    'h' => self::HEAD_H + ($intro ? 5 * count($intro) + 0.8 : 0)];
            }
            foreach ($sec['tasks'] as $task) {
                [$tokens, $loose] = $this->fillAnswers($task);
                $tokens = $this->fieldsBelow($tokens);
                $field = $bottomLine ? $this->bottomField($tokens, $inner) : null;
                $lines = $this->wrapTokens($field ? $field['before'] : $tokens, $inner, $size);
                $h = $this->linesHeight($lines) + ($field ? $field['h'] : 0) + 3.2;
                $looseBelow = false;
                if ($loose !== null) {
                    // Svaret står etter oppgaven, eller på en egen linje når det ikke er plass.
                    $this->pdf->SetFont('Helvetica', 'B', $size * 0.95);
                    $looseBelow = $this->tokensWidth(end($lines), $size) + 4 + $this->pdf->RichWidth($loose) > $inner;
                    if ($looseBelow) {
                        $loose = $this->pdf->WrapText($loose, $inner);
                        $h += array_sum(array_map(fn($l) => $this->looseHeight($l), $loose));
                    } else {
                        if (LabelPdf::hasFraction($loose)) {
                            $lines[array_key_last($lines)][] = ['high'];        // brøken er høyere enn teksten foran
                        }
                        $loose = [$loose];
                        $h = $this->linesHeight($lines) + ($field ? $field['h'] : 0) + 3.2;
                    }
                }
                $orphans = count(array_filter(array_slice($lines, 1), fn($l) => $this->answerSlot($l[0][0]) !== null && count($l) === 1));
                $items[] = ['no' => 0, 'orphans' => $orphans, 'lines' => $lines, 'field' => $field, 'loose' => $loose, 'below' => $looseBelow,
                    'h' => max($h, 9.5), 'grow' => $field ? 26 : (count($lines) > 1 ? 7 : 9)];
            }
        }
        return $items;
    }

    /** Fordeler rutene på spaltene så de blir jevnhøye, helst med skille mellom to seksjoner. */
    private function splitColumns(array $items, int $cols, float $avail): array
    {
        if ($cols === 1 || count($items) < 2) {
            return [$items];
        }
        $heights = array_column($items, 'h');
        $total = array_sum($heights);
        $best = null;
        $left = 0.0;
        for ($i = 1; $i < count($items); $i++) {
            $left += $heights[$i - 1];
            if ($items[$i - 1]['no'] === null) {
                continue;                      // en overskrift står aldri alene nederst
            }
            $score = max($left, $total - $left) + ($items[$i]['no'] === null ? 0 : 14)
                + 1000 * max(0, max($left, $total - $left) - $avail);
            if ($best === null || $score < $best[0]) {
                $best = [$score, $i];
            }
        }
        return $best === null ? [$items] : [array_slice($items, 0, $best[1]), array_slice($items, $best[1])];
    }

    /** Fordeler ledig høyde på oppgavene i en spalte (mest til dem med egen svarlinje). */
    private function stretch(array $column, float $avail): array
    {
        $left = $avail - array_sum(array_column($column, 'h'));
        while ($left > 0.1) {
            $open = array_keys(array_filter($column, fn($it) => $it['grow'] > 0.01));
            if (!$open) {
                break;
            }
            $share = $left / count($open);
            foreach ($open as $i) {
                $add = min($share, $column[$i]['grow']);
                $column[$i]['h'] += $add;
                $column[$i]['grow'] -= $add;
                $left -= $add;
            }
        }
        return $column;
    }

    /** «Mål høyden. __ mm = __ cm»: flere svarlinjer etter et ferdig spørsmål begynner på en egen linje. */
    private function fieldsBelow(array $tokens): array
    {
        $lines = array_keys(array_filter($tokens, fn($t) => $t[0] === 'line'));
        $first = $lines[0] ?? 0;
        if (count($lines) < 2 || $first === 0 || $tokens[$first - 1][0] !== 'text' || !preg_match('/[.?!] *$/u', $tokens[$first - 1][1])) {
            return $tokens;
        }
        return [...array_slice($tokens, 0, $first), ['br'], ...array_slice($tokens, $first)];
    }

    /**
     * Svarlinjen nederst i ruten, når oppgaven slutter med én svarlinje (og eventuelt en
     * enhet): ['before' => tokens foran, 'unit', 'w' => lengden, 'answer' => svaret i linjer, 'h'].
     */
    private function bottomField(array $tokens, float $inner): ?array
    {
        $slots = array_keys(array_filter($tokens, fn($t) => $this->answerSlot($t[0]) !== null));
        if (count($slots) !== 1 || $tokens[$slots[0]][0] !== 'line' || $slots[0] === 0) {
            return null;
        }
        $i = $slots[0];
        $unit = '';
        foreach (array_slice($tokens, $i + 1) as $t) {
            if ($t[0] !== 'text') {
                return null;
            }
            $unit .= $t[1];
        }
        $unit = trim($unit);
        if (mb_strlen($unit) > 8 || ($tokens[$i - 1][0] === 'text' && preg_match('/(er|:) *$/u', $tokens[$i - 1][1]))) {
            return null;                       // linja hører til setningen
        }
        $before = array_slice($tokens, 0, $i);
        $answer = (string) ($tokens[$i][1] ?? '');
        if ($unit !== '' && str_ends_with($answer, " $unit")) {
            $answer = mb_substr($answer, 0, -mb_strlen($unit) - 1);     // enheten står etter linja
        }
        $size = 11 * $this->k * 0.95;
        $this->pdf->SetFont('Helvetica', 'B', $size);
        $unitW = $unit === '' ? 0 : $this->pdf->RichWidth($unit) + 3;
        $long = $answer === '' || $this->pdf->RichWidth($answer) > 46;
        $w = $long ? $inner - $unitW : 50.0;
        $lines = $answer === '' ? [] : $this->pdf->WrapText($answer, $w - 3);
        return ['before' => $before, 'unit' => $unit, 'w' => $w, 'answer' => $lines,
            'h' => max(9.0, 3.5 + array_sum(array_map(fn($l) => $this->answerLeading($l, $size), $lines)))];
    }

    private function drawHead(array $it, float $x, float $y, float $w): void
    {
        $pdf = $this->pdf;
        $pdf->SetFillColor(...self::SOFT);
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(self::FRAME);
        $pdf->RectExact($x, $y, $w, $it['h'], 'FD');
        $pdf->SetFont('Helvetica', 'B', 13);
        $pdf->SetTextColor(...self::INK);
        $pdf->TextUtf8($x + self::PAD, $y + (self::HEAD_H + $this->capH(13)) / 2, $it['title']);
        $pdf->SetFont('Helvetica', '', 11);
        $pdf->SetTextColor(...self::INK2);
        foreach ($it['intro'] as $i => $line) {
            $pdf->TextRich($x + self::PAD, $y + self::HEAD_H + 2.4 + 5 * $i, $line);
        }
    }

    private function drawTask(array $it, int $no, float $x, float $y, float $w, float $size): void
    {
        $pdf = $this->pdf;
        $pdf->SetDrawColor(...self::INK);
        $pdf->SetLineWidth(self::FRAME);
        $pdf->RectExact($x, $y, $w, $it['h'], 'D');
        $tx = $x + self::PAD + self::NUM_W - 1;
        $maxX = $x + $w - self::PAD;
        $field = $it['field'];
        $textH = $this->linesHeight($it['lines']) + ($it['below'] ? array_sum(array_map(fn($l) => $this->looseHeight($l), $it['loose'])) : 0);
        // Oppgaver uten egen svarlinje står midt i ruten, de andre øverst med svarlinjen nederst.
        $ty = $field ? $y + min(2.6, 1.6 + ($it['h'] - $textH - $field['h'] - 3.2) / 2) : $y + ($it['h'] - $textH) / 2;
        $pdf->SetFont('Helvetica', 'B', $size);
        $pdf->SetTextColor(...self::INK);
        $pdf->TextUtf8($x + self::PAD - ($no > 9 ? 2.2 : 1), $ty + ($this->lineHeight($it['lines'][0]) + $this->capH($size)) / 2, $no . '.');
        foreach ($it['lines'] as $li => $line) {
            $lh = $this->lineHeight($line);
            $this->drawTokens($line, $tx, $ty + $lh / 2, $size, $maxX);
            $ty += $lh;
            if ($it['loose'] !== null && $li === count($it['lines']) - 1) {
                $end = $it['below'] ? $tx : $tx + $this->tokensWidth($line, $size) + 3;
                foreach ($it['loose'] as $text) {
                    if ($it['below']) {
                        $ty += $this->looseHeight($text);
                        $base = $ty - 1.4;
                    } else {
                        $base = $ty - $lh / 2 + (LabelPdf::hasFraction($text) ? LabelPdf::fractionReach($size * 0.95) : $this->capH($size) / 2);
                    }
                    $this->answerOnLine($end, $base, $maxX - $end, $text, $size * 0.95);
                }
            }
        }
        if ($field) {
            $ly = $y + $it['h'] - 3.4;
            $pdf->SetDrawColor(...self::INK);
            $pdf->SetLineWidth(self::FRAME);
            $pdf->LineExact($tx, $ly, $tx + $field['w'], $ly);
            if ($field['unit'] !== '') {
                $pdf->SetFont('Helvetica', '', $size);
                $pdf->SetTextColor(...self::INK);
                $pdf->TextRich($tx + $field['w'] + 2, $ly - 0.2, $field['unit']);
            }
            $as = $size * 0.95;
            $base = $ly - 1.3;
            foreach (array_reverse($field['answer']) as $line) {
                $this->answerOnLine($tx + 1.5, $base, $field['w'] - 2, $line, $as);
                $base -= $this->answerLeading($line, $as);
            }
        }
    }

    /** Høyden på en linje med svar under oppgaven. */
    private function looseHeight(string $line): float
    {
        return LabelPdf::hasFraction($line) ? 10.0 : 6.0;
    }

    /** Høyden en linje i svaret trenger. */
    private function answerLeading(string $line, float $size): float
    {
        return LabelPdf::hasFraction($line) ? 2 * LabelPdf::fractionReach($size) + 1.0 : $this->leading($size);
    }

    protected function lineHeight(array $line): float
    {
        $types = array_column($line, 0);
        $h = $this->customLineHeight($types) ?? (in_array('box', $types, true) ? 9.0 : 5.9);
        foreach ($line as $t) {
            if ($t[0] === 'high' || (is_string($t[1] ?? null) && LabelPdf::hasFraction($t[1]))) {
                $h = max($h, $t[0] === 'line' ? 14.0 : 11.0);      // brøken er høyere enn teksten
            }
        }
        return $this->k * $h;
    }

    protected function linesHeight(array $lines): float
    {
        return array_sum(array_map(fn($l) => $this->lineHeight($l), $lines));
    }

    protected function capH(float $size): float
    {
        return $size * 0.3528 * 0.718;
    }

    /* ---------------------------------------------- Kroker for egne tokens */

    /** Linjehøyde ved 11 pt. @param list<string> $types tokentypene på linja */
    protected function customLineHeight(array $types): ?float
    {
        return null;
    }

    protected function customTokenWidth(array $t, float $size): ?float
    {
        return null;
    }

    /** Returnerer true hvis tokenet ble tegnet. */
    protected function drawCustomToken(array $t, float $x, float $yMid, float $size): bool
    {
        return false;
    }

    /* ----------------------------------------------------------- Tokens */

    protected function tokenWidth(array $t, float $size): float
    {
        $custom = $this->customTokenWidth($t, $size);
        if ($custom !== null) {
            return $custom;
        }
        $pdf = $this->pdf;
        switch ($t[0]) {
            case 'text':
                $pdf->SetFont('Helvetica', '', $size);
                return $pdf->RichWidth($t[1]);
            case 'tag':
                $pdf->SetFont('Helvetica', 'B', 8);
                return $pdf->GetStringWidth(LabelPdf::enc($t[1])) + 6;
            case 'box':
                return 9.0 * $this->k;
            case 'line':
                return 32.0 * $this->k;
            default:
                return 0.0;
        }
    }

    protected function tokensWidth(array $tokens, float $size): float
    {
        $w = 0.0;
        foreach ($tokens as $t) {
            $w += $this->tokenWidth($t, $size);
        }
        return $w;
    }

    /** Uttrykk og formler brytes ikke: mellomrommene rundt regnetegn blir harde. */
    protected static function glueMath(string $s): string
    {
        $s = preg_replace_callback('/\{[^{}]+\}/u', fn($m) => strtr($m[0], [' ' => "\u{A0}"]), $s);
        $s = preg_replace('/(?<=[^\s]) ([·:+−=≈]) (?=[^\s])/u', "\u{A0}$1\u{A0}", $s);
        return preg_replace('/(?<=\d) (?=(?:mm|cm|dm|m|g|kg|%)(?![\wæøåÆØÅ]))/u', "\u{A0}", $s);   // tall og enhet
    }

    /** Bryter tokens i linjer som får plass i $maxW. Tekst brytes mellom ord, og skilletegn følger det foran. */
    protected function wrapTokens(array $tokens, float $maxW, float $size): array
    {
        $atoms = [];
        foreach ($tokens as $t) {
            if ($t[0] !== 'text') {
                $atoms[] = $t;
                continue;
            }
            foreach (preg_split('/(?<= )/u', self::glueMath($t[1])) as $word) {
                $prev = array_key_last($atoms);
                if ($word === '') {
                    continue;
                }
                if (trim($word) === '' && $prev !== null && $atoms[$prev][0] === 'text') {
                    $atoms[$prev][1] .= $word;     // bare mellomrom
                } else {
                    $atoms[] = ['text', $word];
                }
            }
        }
        $lines = [[]];
        $w = 0.0;
        foreach ($atoms as $a) {
            $cur = count($lines) - 1;
            if ($a[0] === 'br') {            // tvunget linjeskift
                $lines[] = [];
                $w = 0.0;
                continue;
            }
            $aw = $this->tokenWidth($a[0] === 'text' ? ['text', rtrim($a[1])] : $a, $size);
            if ($w + $aw > $maxW && $lines[$cur]) {
                $next = [];
                if ($a[0] === 'text' && preg_match('/^[.,:;?!)]/u', $a[1]) && count($lines[$cur]) > 1) {
                    $next[] = array_pop($lines[$cur]);
                }
                $prev = array_key_last($lines[$cur]);
                if ($a[0] !== 'text' && $prev > 0 && $lines[$cur][$prev][0] === 'text' && str_ends_with($lines[$cur][$prev][1], "\u{A0}")) {
                    $next[] = array_pop($lines[$cur]);      // «2 staver»: tallet følger figuren
                }
                if ($a[0] === 'text' && !$next) {
                    $a[1] = ltrim($a[1]);
                }
                $lines[] = $next;
                $cur++;
                $w = $this->tokensWidth($next, $size);
            }
            $lines[$cur][] = $a;
            $w += $this->tokenWidth($a, $size);
        }
        return $lines;
    }

    /** $maxX: høyre kant av spalten (et svar på en linje sist i raden kan gå helt dit). */
    protected function drawTokens(array $tokens, float $x, float $yMid, float $size, ?float $maxX = null): void
    {
        $pdf = $this->pdf;
        $k = $this->k;
        $last = array_key_last($tokens);
        foreach ($tokens as $ti => $t) {
            if (!$this->drawCustomToken($t, $x, $yMid, $size)) {
                $base = $yMid + $this->capH($size) / 2;
                switch ($t[0]) {
                    case 'text':
                        $pdf->SetFont('Helvetica', '', $size);
                        $pdf->SetTextColor(...self::INK);
                        $pdf->TextRich($x, $base, $t[1]);
                        break;
                    case 'tag':
                        $w = $this->tokenWidth($t, $size) - 2;
                        $pdf->SetFillColor(...self::SOFT);
                        $pdf->SetDrawColor(...self::LINE);
                        $pdf->SetLineWidth(0.25);
                        $pdf->RoundedRect($x, $yMid - 2.5, $w, 5, 1, 'FD');
                        $pdf->SetFont('Helvetica', 'B', 8);
                        $pdf->SetTextColor(...self::INK);
                        $pdf->TextUtf8($x + 2, $yMid + $this->capH(8) / 2, $t[1]);
                        break;
                    case 'box':
                        $pdf->SetDrawColor(...self::INK);
                        $pdf->SetLineWidth(self::FRAME);
                        $pdf->RectExact($x + 0.5 * $k, $yMid - 3.6 * $k, 8 * $k, 7.2 * $k, 'D');
                        [$head, $tail] = self::splitAnswer((string) ($t[1] ?? ''));
                        $this->answerInBox($x + 0.5 * $k, $yMid - 3.6 * $k, 8 * $k, 7.2 * $k, $head, $size);
                        if ($tail !== '' && $ti === $last && $maxX !== null) {
                            // Forklaringen i parentes står etter ruten.
                            $this->answerOnLine($x + 10.5 * $k, $base, $maxX - $x - 11 * $k, $tail, $size * 0.85);
                        }
                        break;
                    case 'line':
                        $pdf->SetDrawColor(...self::INK);
                        $pdf->SetLineWidth(self::FRAME);
                        $pdf->LineExact($x + 1, $base + 1.1, $x + 32 * $k - 1, $base + 1.1);
                        $answer = (string) ($t[1] ?? '');
                        $room = 32 * $k - 2;
                        $fits = self::isMath($answer) && SchoolScript::has($answer) && $pdf->ScriptWidth($answer, 8) <= $room;
                        if ($ti === $last && $maxX !== null) {
                            $room = $fits ? $room : $maxX - $x - 2;
                        } else {
                            $answer = self::splitAnswer($answer)[0];     // tekst etter linja (f.eks. enheten) skal ikke dekkes
                        }
                        $this->answerOnLine($x + 1.5, $base, $room, $answer, $size * 0.95);
                        break;
                }
            }
            $x += $this->tokenWidth($t, $size);
        }
    }
}
