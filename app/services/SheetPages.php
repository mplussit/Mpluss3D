<?php
declare(strict_types=1);

/**
 * Felles for arkene til spillene (Kulespill og Blinkspill): sider av enkle
 * tegneelementer i millimeter fra øvre venstre hjørne:
 *
 *   ['k' => 'rect',   'x', 'y', 'w', 'h', 'f' => fyll, 's' => strek, 'lw', 'd' => [på, av], 'r' => hjørneradius]
 *   ['k' => 'line',   'x1', 'y1', 'x2', 'y2', 's', 'lw', 'd']
 *   ['k' => 'circle', 'x', 'y', 'r', 'f', 's', 'lw', 'd']
 *   ['k' => 'poly',   'p' => [[x, y], …], 'f', 's', 'lw', 'open' => true for åpen linje]
 *   ['k' => 'text',   'x', 'y' (grunnlinje), 't', 'sz' (mm), 'b' (fet), 'c' (farge), 'a' (L, C, R),
 *                     'ss' => true, 'mw' => bredde for svar i fasiten, 'h' => true for Helvetica]
 *   ['k' => 'path',   'd' => SVG-bane, 'f'] tekst gjort om til omriss, se outlined()
 *   ['k' => 'margin', 't'] logoen og margteksten til høyre (bare i PDF-en)
 *   ['k' => 'group',  'm' => [a, b, c, d, e, f], 'items' => [...]]
 *       elementer i et eget koordinatsystem: (x, y) → (a·x + c·y + e, b·x + d·y + f),
 *       som SVG-attributtet transform="matrix(a b c d e f)"
 *
 * MarblePdf tegner sidene i PDF-en, og public/js/sheet-svg.js tegner arket på
 * 3D-modellen. Alt elevene leser, står i
 * skoleskrift (LabelPdf::SchoolText()); 'h' er for læreren og utskriften.
 */
abstract class SheetPages
{
    public const PAGE_W = 210.0;
    public const PAGE_H = 297.0;

    // Samme mål, streker og farger som WorksheetPdf (stilen i M+ matematikk)
    protected const M = 10.8;                 // innholdet begynner her …
    protected const RIGHT = 278.3;            // … og slutter her; margen til høyre er til logoen
    protected const TOP = 25.0;
    protected const BOTTOM = 199.2;
    protected const INK = '#000000';
    protected const INK2 = '#444444';
    protected const LINE = '#777777';
    protected const RULE = '#bbbbbb';
    protected const SOFT = '#f2f2f2';
    protected const FRAME = 0.33;             // rammer og svarlinjer
    protected const TABLE = 0.42;             // tabeller og tekstruter
    protected const PAD = 4.2;                // luft inni en rute
    protected const COLUMN_GAP = 5.0;
    protected const PT8 = 2.83;               // 8 pt i mm, den minste skriften på arket
    protected const PT10 = 3.53;
    protected const PT12 = 4.24;
    private const PT = 25.4 / 72;             // mm per punkt

    /** Gjeldende side: alle sidene er liggende (som i M+ matematikk). */
    protected float $pw = self::PAGE_W;
    protected float $ph = self::PAGE_H;

    protected array $pages = [];
    protected array $warnings = [];
    /** Siden som lages nå, har svar. */
    protected bool $pageAnswers = false;
    /** Skoleskrift på teksten som lages nå. */
    protected bool $school = true;
    private LabelPdf $metrics;

    /** @param bool $fasit fasitutgaven: svarene fylles inn */
    public function __construct(protected bool $fasit)
    {
        $this->metrics = new LabelPdf();
    }

    /** Navnet på spillet, først i overskriften på hver side: «Kulespill A». */
    abstract protected function gameName(): string;

    /** Innstillingene i margteksten, samme på alle sider. */
    abstract protected function footerText(): string;

    /** @return list<list<int>> */
    public static function combinations(int $n, int $k, int $start = 0): array
    {
        if ($k === 0) {
            return [[]];
        }
        $out = [];
        for ($i = $start; $i <= $n - $k; $i++) {
            foreach (self::combinations($n, $k - 1, $i + 1) as $rest) {
                $out[] = array_merge([$i], $rest);
            }
        }
        return $out;
    }

    /** Regnetegnet slik det skrives i M+: ekte minustegn, · for gange og : for dele. */
    public static function opSign(string $op): string
    {
        return ['+' => '+', '-' => '−', '*' => '·', '/' => ':'][$op];
    }

    /* ------------------------------------------------------------- Sider */

    /** @param bool $name «Navn:» øverst til høyre. I fasiten står «FASIT» der på sidene som har svar. */
    protected function addPage(string $kind, string $label, ?int $variant, array $items, bool $name = false): void
    {
        if ($this->fasit && $this->pageAnswers) {
            $items[] = $this->plain(fn() => $this->text(self::RIGHT, 10 + 0.359 * 4.94, 'FASIT', 4.94, true, self::INK, 'R'));
        } elseif ($name) {
            $items[] = $this->text(self::RIGHT - 63, 11.5, 'Navn:', self::PT12, false, self::INK2);
            $items[] = ['k' => 'line', 'x1' => self::RIGHT - 50, 'y1' => 12, 'x2' => self::RIGHT, 'y2' => 12, 's' => self::INK, 'lw' => self::FRAME];
        }
        $this->pages[] = [
            'kind' => $kind, 'label' => $label, 'variant' => $variant,
            'o' => $this->pw > $this->ph ? 'L' : 'P', 'w' => $this->pw, 'h' => $this->ph,
            'answers' => $this->pageAnswers,
            'items' => $items,
        ];
        $this->pageAnswers = false;
    }

    /** Logoen og margteksten med «Side n av m» på alle sidene. */
    protected function numberPages(): void
    {
        $total = count($this->pages);
        foreach ($this->pages as $i => &$page) {
            $page['items'][] = ['k' => 'margin', 't' => 'M+ 3D · ' . $this->gameName() . ' · ' . $this->footerText()
                . " · Side\u{A0}" . ($i + 1) . "\u{A0}av\u{A0}$total"];
        }
        unset($page);
    }

    /** Liggende A4 (alle sidene); $landscape = false gir stående mål. */
    protected function orient(bool $landscape): void
    {
        [$this->pw, $this->ph] = $landscape ? [self::PAGE_H, self::PAGE_W] : [self::PAGE_W, self::PAGE_H];
    }

    /** Overskrift og instruksjon som på arkene i M+ matematikk. @return array{0:list<array>,1:float} elementene og y under */
    protected function header(string $title, ?int $num, string $lead): array
    {
        $heading = $this->gameName() . ($title !== '' ? " · $title" : '') . ($num ? " · Sett $num" : '');
        $items = [$this->text(self::M, 10 + 0.359 * 7.06, $heading, 7.06, true, self::INK)];
        if ($lead === '') {
            return [$items, 19.0];
        }
        $lines = $this->wrap($lead, self::PT12, self::RIGHT - self::M);
        foreach ($lines as $i => $line) {
            $items[] = $this->text(self::M, 17.9 + 0.359 * self::PT12 + 5.4 * $i, $line, self::PT12, false, self::INK2);
        }
        return [$items, self::TOP + 5.4 * (count($lines) - 1)];
    }

    /** Kontrollinje på nøyaktig 100 mm med tekst til høyre. (x, y) er venstre ende. */
    protected function ruler(float $x, float $y): array
    {
        $items = [['k' => 'line', 'x1' => $x, 'y1' => $y, 'x2' => $x + 100, 'y2' => $y, 's' => self::INK, 'lw' => 0.2]];
        for ($mm = 0; $mm <= 100; $mm += 5) {
            $items[] = ['k' => 'line', 'x1' => $x + $mm, 'y1' => $y, 'x2' => $x + $mm, 'y2' => $y - ($mm % 10 ? 1.8 : 3.0), 's' => self::INK, 'lw' => 0.2];
        }
        $items[] = $this->plain(fn() => $this->text($x + 104, $y, 'Kontrollinje: skal være nøyaktig 100 mm', self::PT10, false, self::INK2));
        return $items;
    }

    /* --------------------------------------------- Oppgaver i ruter, to spalter */

    /**
     * Legger oppgavene i to spalter: hver del har en grå tittelrad med instruksjonen under,
     * og oppgavene i ruter som deler ramme. En del holdes samlet i én spalte når det ikke
     * gir flere sider.
     * @param list<array{title:string,text:string,rows:list<array{float,callable(float,float,float):array}>}> $sections
     */
    protected function flowTasks(array $sections, ?int $num, string $lead, string $label): void
    {
        [$first, $top] = $this->header('Oppgaver', $num, $lead);
        $cw = (self::RIGHT - self::M - self::COLUMN_GAP) / 2;
        foreach ($sections as $i => &$s) {
            $s['title'] = ($i + 1) . ' · ' . $s['title'];
            $s['lines'] = $this->wrap($s['text'], self::PT12, $cw - 2 * self::PAD);
            $s['head'] = 8 + 3 + 5.4 * count($s['lines']) + 1.5;
        }
        unset($s);
        $loose = $this->arrange($sections, $top, false);
        $tight = $this->arrange($sections, $top, true);
        $pages = max(array_column($tight, 0)) <= max(array_column($loose, 0)) ? $tight : $loose;

        $items = $first;
        $page = 0;
        foreach ($pages as [$col, $y, $si, $ri, $h]) {
            if (intdiv($col, 2) !== $page) {
                $this->addPage('tasks', $label, $num, $items, $page === 0);
                [$items] = $this->header('Oppgaver (fortsatt)', $num, '');
                $page = intdiv($col, 2);
            }
            $x = self::M + ($col % 2) * ($cw + self::COLUMN_GAP);
            $s = $sections[$si];
            if ($ri === null) {
                $items[] = ['k' => 'rect', 'x' => $x, 'y' => $y, 'w' => $cw, 'h' => 8, 'f' => self::SOFT];
                $items[] = $this->text($x + self::PAD, $y + 4 + 0.359 * 4.59, $s['title'], 4.59, true, self::INK);
                foreach ($s['lines'] as $i => $line) {
                    $items[] = $this->text($x + self::PAD, $y + 14.2 + 5.4 * $i, $line, self::PT12, false, self::INK);
                }
            } else {
                array_push($items, ...($s['rows'][$ri][1])($x, $y, $cw));
            }
            $items[] = ['k' => 'rect', 'x' => $x, 'y' => $y, 'w' => $cw, 'h' => $h, 's' => self::INK, 'lw' => self::FRAME];
        }
        $this->addPage('tasks', $label, $num, $items, $page === 0);
    }

    /** @return list<array{int,float,int,?int,float}> [spalte, y, del, rad (null = tittelen), høyde] */
    private function arrange(array $sections, float $top, bool $keep): array
    {
        $out = [];
        $col = 0;
        $start = fn(int $c): float => $c < 2 ? $top : 19.0;
        $y = $top;
        foreach ($sections as $si => $s) {
            $heights = array_column($s['rows'], 0);
            $need = $s['head'] + ($keep ? array_sum($heights) : $heights[0]);
            if ($y > $start($col) && $y + $need > self::BOTTOM + 0.01) {
                $y = $start(++$col);
            }
            $out[] = [$col, $y, $si, null, $s['head']];
            $y += $s['head'];
            foreach ($heights as $ri => $h) {
                if ($y + $h > self::BOTTOM + 0.01) {
                    $y = $start(++$col);
                }
                $out[] = [$col, $y, $si, $ri, $h];
                $y += $h;
            }
            $y += self::COLUMN_GAP;
        }
        // Får alt plass i venstre spalte, står den siste delen øverst i den høyre.
        $last = count($sections) - 1;
        if ($col === 0 && $last > 0) {
            $shift = null;
            foreach ($out as &$o) {
                if ($o[2] === $last) {
                    $shift ??= $o[1] - $top;
                    [$o[0], $o[1]] = [1, $o[1] - $shift];
                }
            }
        }
        return $out;
    }

    /** «Også: …» under en oppgave med flere løsninger (bare i fasiten). Det som ikke får plass, telles. */
    protected function alsoLine(float $x, float $y, float $w, array $solutions): array
    {
        if (!$this->fasit || !$solutions) {
            return [];
        }
        $line = 'Også: ';
        foreach ($solutions as $i => $sol) {
            $try = $line . ($i ? ',  ' : '') . $sol;
            $left = count($solutions) - $i - 1;
            if ($this->tw($try . ($left ? "  og $left til" : ''), self::PT8) > $w) {
                $line .= ($i ? '  og ' : '') . ($left + 1) . ($i ? ' til' : ' andre løsninger');
                break;
            }
            $line = $try;
        }
        return [$this->text($x, $y, $line, self::PT8, false, self::INK)];
    }

    /** Oppgavebokstaven: a), b), … */
    protected function tag(float $x, float $mid, int $i): array
    {
        return $this->text($x, $mid + 0.359 * self::PT12, chr(97 + $i) . ')', self::PT12, true, self::INK);
    }

    protected function box(float $x, float $y, float $w, float $h): array
    {
        return ['k' => 'rect', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 's' => self::INK, 'lw' => self::FRAME];
    }

    /* ------------------------------------------------------------- Tekst */

    /**
     * Et svar sentrert om (cx, midt) – bare i fasiten, men siden merkes alltid.
     * Skriften krympes så svaret får plass i bredden $w.
     */
    protected function answer(float $cx, float $mid, string $s, float $size, float $w): array
    {
        $this->pageAnswers = true;
        if (!$this->fasit) {
            return [];
        }
        $size = min($size, $size * $w / max(0.1, $this->tw($s, $size, true)));
        return [$this->text($cx, $mid + 0.359 * $size, $s, $size, true, self::INK, 'C') + ['ss' => true, 'mw' => $w]];
    }

    protected function text(float $x, float $y, string $t, float $size, bool $bold, string $color, string $align = 'L'): array
    {
        return ['k' => 'text', 'x' => $x, 'y' => $y, 't' => $t, 'sz' => $size, 'b' => $bold, 'c' => $color, 'a' => $align]
            + ($this->school ? [] : ['h' => true]);
    }

    /** Elementer i Helvetica: til læreren og utskriften. */
    protected function plain(callable $make): mixed
    {
        $before = $this->school;
        $this->school = false;
        $out = $make();
        $this->school = $before;
        return $out;
    }

    /**
     * Skoleskriften som baner, til arket på 3D-modellen: nettleseren har ikke skriften.
     * Uten skriftfilene er elementene uendret.
     */
    public static function outlined(array $items): array
    {
        $out = [];
        foreach ($items as $it) {
            if ($it['k'] === 'group') {
                $it['items'] = self::outlined($it['items']);
            } elseif ($it['k'] === 'text' && empty($it['h']) && SchoolScript::covers($it['t'], 'sr')) {
                $font = $it['b'] ? 'sm' : 'sr';
                $glyphs = array_map(fn($c) => SchoolScript::glyph($c, $font), mb_str_split($it['t']));
                $x = $it['x'] - $it['sz'] * array_sum(array_column($glyphs, 'adv')) * ['L' => 0, 'C' => 0.5, 'R' => 1][$it['a']];
                $d = '';
                foreach ($glyphs as $g) {
                    foreach ($g['ops'] as [$op, $p]) {
                        foreach ($p as $i => $v) {
                            $p[$i] = round($i % 2 ? $it['y'] - $it['sz'] * $v : $x + $it['sz'] * $v, 3);
                        }
                        $d .= $op . implode(' ', $p);
                    }
                    $x += $it['sz'] * $g['adv'];
                }
                $it = ['k' => 'path', 'd' => $d, 'f' => $it['c']];
            }
            $out[] = $it;
        }
        return $out;
    }

    /** Tekstbredde i mm (størrelse i mm). */
    public function tw(string $s, float $size, bool $bold = false): float
    {
        $this->metrics->SchoolText($this->school);
        $this->metrics->SetFont('Helvetica', $bold ? 'B' : '', $size / self::PT);
        return $this->metrics->GetStringWidth(LabelPdf::enc($s));
    }

    /** @return list<string> */
    protected function wrap(string $text, float $size, float $width): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split(LabelPdf::WORD_BREAK, trim($text)) as $word) {
            $try = $line === '' ? $word : "$line $word";
            if ($line !== '' && $this->tw($try, $size) > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines;
    }
}
