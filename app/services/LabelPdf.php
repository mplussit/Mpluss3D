<?php
declare(strict_types=1);

/**
 * FPDF med noen ekstra tegnefunksjoner (sirkel, polygon, stiplet linje)
 * og UTF-8 → Windows-1252 for norske tegn i standardfontene.
 *
 * Alle koordinater er i millimeter fra øvre venstre hjørne.
 */
final class LabelPdf extends FPDF
{
    /** Teksten ved kontrollinjen på 100 mm, lik på alle arkene. */
    public const RULER_TEXT = 'Kontrollinje skal være omtrent 100 mm';

    public function __construct(string $orientation = 'P', string $format = 'A4')
    {
        parent::__construct($orientation, 'mm', $format);
        $this->SetAutoPageBreak(false);
        $this->SetMargins(0, 0, 0);
        $this->SetCompression(true);
        $this->PDFVersion = '1.6';     // PrintScaling kom i PDF 1.6
    }

    /** @var array<int,string> Kort navn per side (fanene i forhåndsvisningen). */
    private array $pageTitles = [];
    /** @var list<string> Sidenavnene i den sist lagde PDF-en. */
    private static array $lastPageTitles = [];
    /** @var array<int,true> Sider som har svar (fasit finnes). */
    private array $answerPages = [];
    /** @var list<int> Sidene med svar i den sist lagde PDF-en (1, 2, …). */
    private static array $lastAnswerPages = [];

    /**
     * Merker gjeldende side som en oppgaveside med svar. Fasit-PDF-en har svarene
     * fylt inn på akkurat disse sidene; forhåndsvisningen viser «Oppgave | Fasit» for dem.
     */
    public function MarkAnswerPage(): void
    {
        $this->answerPages[$this->PageNo()] = true;
    }

    /** Sidene med svar i den sist lagde PDF-en. @return list<int> */
    public static function lastAnswerPages(): array
    {
        return self::$lastAnswerPages;
    }

    /** Kort navn på gjeldende side, vises som fane i forhåndsvisningen. */
    public function SetPageTitle(string $title): void
    {
        $this->pageTitles[$this->PageNo()] = $title;
    }

    /** Sidenavnene i den sist lagde PDF-en (tom streng når siden ikke har navn). @return list<string> */
    public static function lastPageTitles(): array
    {
        return self::$lastPageTitles;
    }

    public function Output($dest = '', $name = '', $isUTF8 = false)
    {
        $titles = [];
        for ($i = 1; $i <= $this->PageNo(); $i++) {
            $titles[] = $this->pageTitles[$i] ?? '';
        }
        self::$lastPageTitles = $titles;
        $answers = array_keys($this->answerPages);
        sort($answers);
        self::$lastAnswerPages = $answers;
        return parent::Output($dest, $name, $isUTF8);
    }

    /** Ber utskriftsdialogen om 100 % i stedet for «Tilpass til siden». Ikke alle programmer følger det. */
    protected function _putcatalog()
    {
        parent::_putcatalog();
        $this->_put('/ViewerPreferences <</PrintScaling /None>>');
    }

    /* ------------------------------------------------------- Ekte minustegn */

    // Standardfontene i PDF har minustegnet (U+2212), men ikke tegnsettet Windows-1252.
    // Plassen til den myke bindestreken (0xAD) brukes derfor til minus i Helvetica.
    private const MINUS = "\u{AD}";

    protected function _loadfont($path)
    {
        $font = parent::_loadfont($path);
        if (str_starts_with($font['name'], 'Helvetica')) {
            $font['cw']["\xAD"] = $font['cw']['+'];
            $font['uv'][173] = 0x2212;     // riktig tegn når teksten kopieres ut av PDF-en
        }
        return $font;
    }

    protected function _put($s)
    {
        if ($s === '/Encoding /WinAnsiEncoding') {
            $s = '/Encoding <</Type /Encoding /BaseEncoding /WinAnsiEncoding /Differences [173 /minus]>>';
        }
        parent::_put($s);
    }

    /* ------------------------------------- Skoleskrift på det elevene leser */

    private bool $schoolText = false;
    /** @var array<string,array<int,true>> tegnene som er brukt, per skrift */
    private array $schoolUsed = [];

    /**
     * Slår skoleskriften på eller av. Når den er på, gir SetFont('Helvetica') skoleskrift
     * (fet: middels tykk), med samme størrelse og grunnlinje. Mangler skriftfilene (se
     * SchoolScript), brukes Helvetica. Returnerer hvordan det var.
     */
    public function SchoolText(bool $on): bool
    {
        $before = $this->schoolText;
        $this->schoolText = $on;
        return $before;
    }

    public function SetFont($family, $style = '', $size = 0)
    {
        $family = strtolower($family);
        if ($this->schoolText && $family === 'helvetica' && SchoolScript::glyph('a', 'sr')) {
            $family = 'skole';
        }
        if ($family === 'skole') {
            $style = str_contains(strtoupper($style), 'B') ? 'B' : '';
            if (!isset($this->fonts[$family . $style])) {
                $this->fonts[$family . $style] = $this->schoolFont($style === 'B' ? 'sm' : 'sr');
            }
        }
        parent::SetFont($family, $style, $size);
    }

    /** Skriften i FPDFs format, som en Type 3-skrift (tegnene er baner i PDF-en). */
    private function schoolFont(string $font): array
    {
        $size = $this->FontSizePt;
        [$family, $style] = [$this->FontFamily, $this->FontStyle];
        parent::SetFont('Helvetica', $font === 'sm' ? 'B' : '', 10);
        $cw = $this->CurrentFont['cw'];             // tegn skriften mangler, tegnes med Helvetica
        $this->FontFamily = '';
        $uv = $glyphs = [];
        for ($i = 32; $i < 256; $i++) {
            $char = $i === 0xAD ? '−' : (string) @iconv('windows-1252', 'UTF-8', chr($i));
            $g = $char === '' ? null : SchoolScript::glyph($char, $font);
            if ($g) {
                $cw[chr($i)] = (int) round(1000 * $g['adv']);
                $uv[$i] = mb_ord($char);
                $glyphs[$i] = $g['ops'];
            }
        }
        [$this->FontFamily, $this->FontStyle, $this->FontSizePt] = [$family, $style, $size];
        return ['i' => count($this->fonts) + 1, 'type' => 'Type3', 'name' => "Skoleskrift-$font", 'up' => -100, 'ut' => 50,
            'cw' => $cw, 'uv' => $uv, 'subsetted' => false, 'glyphs' => $glyphs];
    }

    /** Kort tekst i skoleskrift midt i (cx, cy), målt på selve strekene. $cap er høyden på en stor bokstav i mm. */
    public function SchoolCentered(float $cx, float $cy, string $text, float $cap): void
    {
        foreach (SchoolScript::place($text)['at'] as [$char, $dx, $dy]) {
            $this->Outlines(array_map(fn($path) => array_map(fn($q) => [$cx + $cap * ($q[0] + $dx), $cy - $cap * ($q[1] + $dy)], $path),
                SchoolScript::outline($char)));
        }
    }

    public function Text($x, $y, $txt)
    {
        $txt = (string) $txt;
        $glyphs = $this->CurrentFont['glyphs'] ?? null;
        if ($glyphs === null || $txt === '') {
            parent::Text($x, $y, $txt);
            return;
        }
        foreach ($this->schoolRuns($txt) as [$run, $school]) {
            if ($school) {
                parent::Text($x, $y, $run);
                $x += $this->GetStringWidth($run);
                continue;
            }
            [$family, $style, $size, $on] = [$this->FontFamily, $this->FontStyle, $this->FontSizePt, $this->SchoolText(false)];
            $this->SetFont('Helvetica', $style, $size);
            parent::Text($x, $y, $run);
            $x += $this->GetStringWidth($run);
            $this->SchoolText($on);
            $this->SetFont($family, $style, $size);
        }
    }

    /** Deler (kodet) tekst i det skriften har, og det den mangler. @return list<array{string,bool}> */
    private function schoolRuns(string $txt): array
    {
        $runs = [];
        foreach (str_split($txt) as $c) {
            $has = isset($this->CurrentFont['glyphs'][ord($c)]);
            if ($has) {
                $this->schoolUsed[$this->CurrentFont['name']][ord($c)] = true;
            }
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last][1] === $has) {
                $runs[$last][0] .= $c;
            } else {
                $runs[] = [$c, $has];
            }
        }
        return $runs;
    }

    /** Skriver skriften i PDF-filen, bare med tegnene som er brukt. Kalles av FPDF. */
    protected function _puttype3(array $font): void
    {
        $used = array_keys($this->schoolUsed[$font['name']] ?? []);
        sort($used);
        $procs = '';
        $n = $this->n + 1;                      // skriftobjektet; tegnene kommer etter
        $diff = $widths = [];
        foreach ($used as $k => $i) {
            $diff[] = "$i /g$i";
            $procs .= "/g$i " . ($n + 1 + $k) . ' 0 R ';
        }
        for ($i = 32; $i < 256; $i++) {
            $widths[] = in_array($i, $used, true) ? $font['cw'][chr($i)] : 0;
        }
        $this->_newobj();
        $this->_put("<</Type /Font /Subtype /Type3 /Name /{$font['name']}");
        $this->_put('/FontBBox [-200 -400 1300 1100] /FontMatrix [0.001 0 0 0.001 0 0] /Resources <<>>');
        $this->_put("/CharProcs <<$procs>>");
        $this->_put('/Encoding <</Type /Encoding /Differences [' . implode(' ', $diff) . ']>>');
        $this->_put('/FirstChar 32 /LastChar 255 /Widths [' . implode(' ', $widths) . ']');
        $this->_put('/ToUnicode ' . $this->cmaps[$font['name']] . ' 0 R>>');
        $this->_put('endobj');
        foreach ($used as $i) {
            $out = $font['cw'][chr($i)] . " 0 -200 -400 1300 1100 d1\n";
            $last = [0, 0];
            foreach ($font['glyphs'][$i] as [$op, $p]) {
                if ($op === 'Q') {              // PDF har bare kubiske kurver
                    $op = 'C';
                    $p = [$last[0] + 2 / 3 * ($p[0] - $last[0]), $last[1] + 2 / 3 * ($p[1] - $last[1]),
                        $p[2] + 2 / 3 * ($p[0] - $p[2]), $p[3] + 2 / 3 * ($p[1] - $p[3]), $p[2], $p[3]];
                }
                if ($p) {
                    $last = array_slice($p, -2);
                }
                $out .= implode(' ', array_map(fn($v) => (string) round(1000 * $v, 1), $p)) . ['M' => ' m ', 'L' => ' l ', 'C' => ' c ', 'Z' => 'h '][$op];
            }
            $this->_putstreamobject($out . 'f');
        }
    }

    /** Konverterer UTF-8 til tegnsettet som FPDFs standardfonter bruker. */
    public static function enc(string $s): string
    {
        $s = str_replace('−', self::MINUS, $s);
        $out = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
        return $out === false ? $s : $out;
    }

    public function TextUtf8(float $x, float $y, string $s): void
    {
        $this->Text($x, $y, self::enc($s));
    }

    /** Skriver tekst sentrert om x. */
    public function TextCentered(float $cx, float $y, string $s): void
    {
        $enc = self::enc($s);
        $this->Text($cx - $this->GetStringWidth($enc) / 2, $y, $enc);
    }

    public function Circle(float $x, float $y, float $r, string $style = 'F'): void
    {
        $op = match ($style) { 'F' => 'f', 'FD', 'DF' => 'B', default => 'S' };
        $k = $this->k;
        $h = $this->h;
        $c = 4 / 3 * (M_SQRT2 - 1) * $r;   // Bézier-tilnærming av kvartsirkel
        $p = fn(float $px, float $py) => sprintf('%.3F %.3F', $px * $k, ($h - $py) * $k);
        $this->_out($p($x + $r, $y) . ' m');
        $this->_out($p($x + $r, $y - $c) . ' ' . $p($x + $c, $y - $r) . ' ' . $p($x, $y - $r) . ' c');
        $this->_out($p($x - $c, $y - $r) . ' ' . $p($x - $r, $y - $c) . ' ' . $p($x - $r, $y) . ' c');
        $this->_out($p($x - $r, $y + $c) . ' ' . $p($x - $c, $y + $r) . ' ' . $p($x, $y + $r) . ' c');
        $this->_out($p($x + $c, $y + $r) . ' ' . $p($x + $r, $y + $c) . ' ' . $p($x + $r, $y) . ' c');
        $this->_out($op);
    }

    /** @param list<array{float,float}> $points */
    public function Polygon(array $points, string $style = 'D'): void
    {
        $op = match ($style) { 'F' => 'f', 'FD', 'DF' => 'b', default => 's' };
        $k = $this->k;
        $h = $this->h;
        $s = '';
        foreach ($points as $i => [$x, $y]) {
            $s .= sprintf('%.3F %.3F %s ', $x * $k, ($h - $y) * $k, $i === 0 ? 'm' : 'l');
        }
        $this->_out($s . $op);
    }

    /** Presis rektangel (FPDF bruker bare 2 desimaler i punkter). */
    public function RectExact(float $x, float $y, float $w, float $h, string $style = 'D'): void
    {
        $op = match ($style) { 'F' => 'f', 'FD', 'DF' => 'B', default => 'S' };
        $this->_out(sprintf('%.3F %.3F %.3F %.3F re %s', $x * $this->k, ($this->h - $y) * $this->k, $w * $this->k, -$h * $this->k, $op));
    }

    public function LineExact(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->_out(sprintf('%.3F %.3F m %.3F %.3F l S', $x1 * $this->k, ($this->h - $y1) * $this->k, $x2 * $this->k, ($this->h - $y2) * $this->k));
    }

    public function SetDash(float $on = 0, float $off = 0): void
    {
        $this->_out($on > 0 ? sprintf('[%.3F %.3F] 0 d', $on * $this->k, $off * $this->k) : '[] 0 d');
    }

    /**
     * Sirkelsektor med sentrum (cx, cy). Vinkler i grader, 0° = høyre, 90° = opp
     * på arket, økende mot klokka.
     */
    public function Sector(float $cx, float $cy, float $r, float $a0, float $a1, string $style = 'D'): void
    {
        $steps = max(2, (int) ceil(abs($a1 - $a0) / 3));
        $pts = [[$cx, $cy]];
        for ($i = 0; $i <= $steps; $i++) {
            $a = deg2rad($a0 + ($a1 - $a0) * $i / $steps);
            $pts[] = [$cx + $r * cos($a), $cy - $r * sin($a)];
        }
        $this->Polygon($pts, $style);
    }

    /** Fyllfarge fra #rrggbb, eventuelt lysnet mot hvitt (0 = uendret, 1 = hvit). */
    public function SetFillHex(string $hex, float $tint = 0): void
    {
        [$r, $g, $b] = self::hexRgb($hex, $tint);
        $this->SetFillColor($r, $g, $b);
    }

    public function SetDrawHex(string $hex, float $tint = 0): void
    {
        [$r, $g, $b] = self::hexRgb($hex, $tint);
        $this->SetDrawColor($r, $g, $b);
    }

    /** @return array{int,int,int} */
    public static function hexRgb(string $hex, float $tint = 0): array
    {
        $c = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        return array_map(fn($v) => (int) round($v + (255 - $v) * $tint), $c);
    }

    /** Rektangel med avrundede hjørner (tekstrutene i M+ har radius 2,5 mm). */
    public function RoundedRect(float $x, float $y, float $w, float $h, float $r = 2.5, string $style = 'D'): void
    {
        $r = min($r, $w / 2, $h / 2);
        [$x2, $y2] = [$x + $w, $y + $h];
        $this->PathPrims([
            ['L', [$x + $r, $y], [$x2 - $r, $y]], ['A', [$x2 - $r, $y + $r], $r, -M_PI / 2, 0],
            ['L', [$x2, $y + $r], [$x2, $y2 - $r]], ['A', [$x2 - $r, $y2 - $r], $r, 0, M_PI / 2],
            ['L', [$x2 - $r, $y2], [$x + $r, $y2]], ['A', [$x + $r, $y2 - $r], $r, M_PI / 2, M_PI],
            ['L', [$x, $y2 - $r], [$x, $y + $r]], ['A', [$x + $r, $y + $r], $r, M_PI, 3 * M_PI / 2],
        ], $style);
    }

    /* ------------------------------------------------------ Margen til høyre */

    // Som på arkene fra M+ matematikk: logoen nederst til høyre og en loddrett linje med
    // opplysninger over den. Der M+ har lisensen, står modellen og innstillingene.
    private const MARGIN_X = 289.1;       // grunnlinja på en liggende A4
    private const MARGIN_Y = 189.0;       // teksten begynner her og leses oppover
    private const LOGO = [283.2, 191.5, 7.0];

    /**
     * Logoen og margteksten (8 pt, høyst to linjer). Bare på liggende A4. $up flytter alt
     * oppover (mm) når det ligger noe i full bredde nederst på arket.
     */
    public function MarginMark(string $text, float $up = 0): void
    {
        [$lx, $ly, $w] = self::LOGO;
        $ly -= $up;
        $s = $w / 839.3;                  // public/assets/mplus-logo.svg
        $at = fn(array $pts): array => array_map(fn($p) => [$lx + $p[0] * $s, $ly + $p[1] * $s], $pts);
        $this->SetFillColor(243, 109, 33);
        $this->PathPrims([['A', [$lx + 289.7 * $s, $ly + 150.2 * $s], 124.5 * $s, 0, 2 * M_PI]], 'F');
        $this->SetFillColor(255, 255, 255);
        $this->SetDrawColor(0, 0, 0);
        $this->SetLineWidth(0.1);
        $this->Polygon($at([[718.2, 348.9], [798.5, 348.9], [798.5, 293.6], [718.2, 293.6], [718.2, 214.9], [664.8, 214.9],
            [664.8, 293.6], [584.5, 293.6], [584.5, 348.9], [664.8, 348.9], [664.8, 429.2], [718.2, 429.2]]), 'FD');
        $this->Polygon($at([[536.5, 215.3], [436.2, 215.3], [291, 427], [146.2, 215.3], [45.6, 215.3], [45.6, 596.7], [145.5, 596.7],
            [145.5, 372.4], [291.1, 590.2], [436.3, 372.4], [436.3, 596.7], [536.6, 596.7]]), 'FD');

        $school = $this->SchoolText(false);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(68, 68, 68);
        $lines = $this->WrapText($text, self::MARGIN_Y - $up - 15);
        foreach (array_reverse(array_slice($lines, 0, 2)) as $i => $line) {
            $this->TextRotated(self::MARGIN_X - 3.5 * $i, self::MARGIN_Y - $up, self::enc($line), 90);
        }
        $this->SchoolText($school);
    }

    /** Mellomrom der en linje kan brytes: ikke mellom tall og enhet. */
    public const WORD_BREAK = '/(?<!\d) +| +(?!(?:mm|cm|dm|m|g|kg|%)(?![\wæøåÆØÅ]))/u';

    /** Deler teksten i linjer som får plass i bredden $w (mm) med gjeldende skrift. @return list<string> */
    public function WrapText(string $text, float $w): array
    {
        $lines = [];
        foreach (explode("\n", $text) as $para) {
            $line = '';
            foreach (preg_split(self::WORD_BREAK, trim($para)) as $word) {
                $try = $line === '' ? $word : "$line $word";
                if ($line !== '' && $this->RichWidth($try) > $w) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    /**
     * Linjal på nøyaktig 100 mm med mm-inndeling. (x, y) er venstre ende av grunnlinja.
     * Teksten står til høyre for linjalen (til $right), eller over den med $above (100 mm bred).
     */
    public function Ruler100(float $x, float $y, string $caption, string $help, bool $above = false, float $right = 278.3): void
    {
        $this->SetDrawColor(0, 0, 0);
        $this->SetLineWidth(0.2);
        $this->LineExact($x, $y, $x + 100, $y);
        for ($mm = 0; $mm <= 100; $mm++) {
            $len = $mm % 10 === 0 ? 4.0 : ($mm % 5 === 0 ? 2.5 : 1.5);
            $this->SetLineWidth($mm % 10 === 0 ? 0.25 : 0.12);
            $this->LineExact($x + $mm, $y, $x + $mm, $y - $len);
        }
        $school = $this->SchoolText(false);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(0, 0, 0);
        foreach ([0, 50, 100] as $mm) {
            $this->TextCentered($x + $mm, $y + 3.4, (string) $mm);
        }
        $this->SetFont('Helvetica', '', 9);
        $lines = $this->WrapText($help, $above ? 100 : $right - $x - 106);
        [$tx, $ty] = $above ? [$x, $y - 7 - 4 * (count($lines) - 1)] : [$x + 106, $y - 0.2 - (count($lines) > 2 ? 2 : 0)];
        $this->SetFont('Helvetica', 'B', 11);
        $this->TextUtf8($tx, $ty - 4.4, $caption);
        $this->SetFont('Helvetica', '', 9);
        $this->SetTextColor(68, 68, 68);
        foreach ($lines as $i => $line) {
            $this->TextUtf8($tx, $ty + 4 * $i, $line);
        }
        $this->SchoolText($school);
    }

    /* ------------------------------------------- Stier med buer (utbrettingsnett) */

    /**
     * Tegner en sti av primitiver i mm (se SolidNet): ['L', [x1,y1], [x2,y2]] og
     * ['A', [cx,cy], r, a0, a1]. Med $closed lukkes stien (fylling).
     * Transformasjonen $t = [skala, dx, dy] gjør nettkoordinater om til arkkoordinater.
     */
    public function PathPrims(array $prims, string $style = 'D', array $t = [1.0, 0.0, 0.0], bool $closed = true): void
    {
        [$sc, $dx, $dy] = $t;
        $k = $this->k;
        $h = $this->h;
        $P = fn(float $x, float $y) => sprintf('%.3F %.3F', ($x * $sc + $dx) * $k, ($h - ($y * $sc + $dy)) * $k);
        $out = '';
        $cur = null;
        foreach ($prims as $e) {
            if ($e[0] === 'L') {
                [$a, $b] = [$e[1], $e[2]];
                if ($cur === null || abs($cur[0] - $a[0]) > 1e-6 || abs($cur[1] - $a[1]) > 1e-6) {
                    $out .= $P($a[0], $a[1]) . ' m ';
                }
                $out .= $P($b[0], $b[1]) . ' l ';
                $cur = $b;
            } else {
                [, $c, $r, $a0, $a1] = $e;
                $start = [$c[0] + $r * cos($a0), $c[1] + $r * sin($a0)];
                if ($cur === null || abs($cur[0] - $start[0]) > 1e-6 || abs($cur[1] - $start[1]) > 1e-6) {
                    $out .= $P($start[0], $start[1]) . ' m ';
                }
                $n = max(1, (int) ceil(abs($a1 - $a0) / (M_PI / 2)));
                $step = ($a1 - $a0) / $n;
                $kk = 4 / 3 * tan($step / 4);
                for ($i = 0; $i < $n; $i++) {
                    $s0 = $a0 + $i * $step;
                    $s1 = $s0 + $step;
                    $p0 = [$c[0] + $r * cos($s0), $c[1] + $r * sin($s0)];
                    $p1 = [$c[0] + $r * cos($s1), $c[1] + $r * sin($s1)];
                    $c1 = [$p0[0] - $kk * $r * sin($s0), $p0[1] + $kk * $r * cos($s0)];
                    $c2 = [$p1[0] + $kk * $r * sin($s1), $p1[1] - $kk * $r * cos($s1)];
                    $out .= $P($c1[0], $c1[1]) . ' ' . $P($c2[0], $c2[1]) . ' ' . $P($p1[0], $p1[1]) . ' c ';
                }
                $cur = [$c[0] + $r * cos($a1), $c[1] + $r * sin($a1)];
            }
        }
        $op = match ($style) { 'F' => $closed ? 'h f' : 'f', 'FD', 'DF' => $closed ? 'b' : 'B', default => $closed ? 's' : 'S' };
        $this->_out($out . $op);
    }

    /** Klipper alt som tegnes til rektangelet, til ClipEnd(). */
    /**
     * Tegner i et eget koordinatsystem til EndTransform(): et punkt (x, y) i mm
     * havner i (a·x + c·y + e, b·x + d·y + f) på siden, som SVG-ens
     * transform="matrix(a b c d e f)" (y nedover).
     * @param array{float,float,float,float,float,float} $m
     */
    public function StartTransform(array $m): void
    {
        [$a, $b, $c, $d, $e, $f] = $m;
        $k = $this->k;
        $H = $this->h;
        // Fra mm med y nedover til punkter med y oppover på begge sider av avbildningen.
        $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.5F %.5F cm',
            $a, -$b, -$c, $d, $k * ($e + $c * $H), $k * ($H - $f - $d * $H)));
    }

    public function EndTransform(): void
    {
        $this->_out('Q');
        // Q setter skrift og farger tilbake i PDF-en; FPDF må sette skriften på nytt neste gang.
        $this->FontFamily = '';
        $this->FontStyle = '';
        $this->FontSizePt = 0;
    }

    public function ClipRect(float $x, float $y, float $w, float $h): void
    {
        $this->_out(sprintf('q %.3F %.3F %.3F %.3F re W n', $x * $this->k, ($this->h - $y) * $this->k, $w * $this->k, -$h * $this->k));
    }

    public function ClipEnd(): void
    {
        $this->_out('Q');
        // Q tilbakestiller fonten i PDF-en; tving FPDF til å sette den på nytt.
        $this->FontFamily = '';
    }

    /* ------------------------------------- Tekst med π, √ og ≈ (Symbol-fonten) */

    private const SYMBOLS = ['π' => 'p', '√' => "\xD6", '≈' => "\xBB", '≤' => "\xA3", '≥' => "\xB3"];

    /** Deler teksten i biter: [font, tekst] der font er null (vanlig) eller 'Symbol', eller ['frac', [teller, nevner]]. */
    public static function richSegments(string $s): array
    {
        $out = [];
        foreach (preg_split('~(' . self::FRACTION . ')~u', $s, -1, PREG_SPLIT_OFFSET_CAPTURE) as $k => [$text, $at]) {
            foreach (preg_split('/(π|√|≈|≤|≥)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $p) {
                $out[] = isset(self::SYMBOLS[$p]) ? ['Symbol', self::SYMBOLS[$p]] : [null, self::enc($p)];
            }
            // Brøken som skilte denne biten fra den neste
            if (preg_match('~\G(?:' . self::FRACTION . ')~u', $s, $m, 0, $at + strlen($text))) {
                $out[] = ['frac', explode(str_contains($m[0], '|') ? '|' : '/', trim($m[0], '{}'), 2)];
            }
        }
        return $out;
    }

    /** Brøk i tekst: «3/4», eller «{G · h|3}» når teller eller nevner er et uttrykk. Tegnes alltid med vannrett strek. */
    private const FRACTION = '\{[^{}|]+\|[^{}|]+\}|(?<![\d/,.])\d+/\d+(?![\d/])';

    public static function hasFraction(string $s): bool
    {
        return (bool) preg_match('~' . self::FRACTION . '~u', $s);
    }

    /** Fra brøkstreken til over- eller underkanten av brøken (mm). */
    public static function fractionReach(float $pt): float
    {
        return $pt * (0.1 + 0.3528 * 0.718);
    }

    public function FractionWidth(string $num, string $den, float $pt): float
    {
        $digits = ctype_digit($num . $den);
        return max($this->fractionPart($num, $pt, $digits), $this->fractionPart($den, $pt, $digits)) + 2.0;
    }

    /** Brøk med vannrett strek. (x, yMid) = venstre kant og høyden til brøkstreken. Returnerer bredden. */
    public function Fraction(float $x, float $yMid, string $num, string $den, float $pt): float
    {
        $w = $this->FractionWidth($num, $den, $pt);
        $up = $pt * (0.1 + 0.3528 * 0.359);         // fra streken til midten av tallet
        $digits = ctype_digit($num . $den);
        $this->fractionPart($num, $pt, $digits, $x + $w / 2, $yMid - $up);
        $this->fractionPart($den, $pt, $digits, $x + $w / 2, $yMid + $up);
        $this->_out(sprintf('q %s %.3F %.3F %.3F %.3F re f Q', $this->TextColor,
            $x * $this->k, ($this->h - $yMid - 0.165) * $this->k, $w * $this->k, 0.33 * $this->k));
        return $w;
    }

    /** Teller eller nevner med midten i (cx, yMid), eller bare bredden. Brøker med bare tall har skrå sifre, uttrykk har skriften som er valgt. */
    private function fractionPart(string $s, float $pt, bool $digits, ?float $cx = null, float $yMid = 0): float
    {
        [$family, $style, $size] = [$this->FontFamily, $this->FontStyle, $this->FontSizePt];
        if ($digits) {
            $w = $cx === null ? $this->ScriptWidth($s, $pt) : $this->Script($cx, $yMid, $s, $pt, 'C');
        } else {
            $this->SetFont($family, $style, $pt);
            $w = $cx === null ? $this->RichWidth($s) : $this->TextRich($cx, $yMid + 0.3528 * 0.359 * $pt, $s, 'C');
        }
        if ($family !== '') {
            $this->SetFont($family, $style, $size);
        }
        return $w;
    }

    /** Bredde av rik tekst med gjeldende font og størrelse. */
    public function RichWidth(string $s): float
    {
        $family = $this->FontFamily;
        $style = $this->FontStyle;
        $size = $this->FontSizePt;
        $w = 0.0;
        foreach (self::richSegments($s) as [$font, $txt]) {
            if ($font === 'frac') {
                $w += $this->FractionWidth($txt[0], $txt[1], $size) + 1.2;
            } elseif ($font) {
                $this->SetFont('Symbol', '', $size);
                $w += $this->GetStringWidth($txt);
                $this->SetFont($family, $style, $size);
            } else {
                $w += $this->GetStringWidth($txt);
            }
        }
        return $w;
    }

    /** Skriver rik tekst fra (x, y). $align: L, C eller R. Returnerer bredden. */
    public function TextRich(float $x, float $y, string $s, string $align = 'L'): float
    {
        $family = $this->FontFamily;
        $style = $this->FontStyle;
        $size = $this->FontSizePt;
        $w = $this->RichWidth($s);
        if ($align === 'C') {
            $x -= $w / 2;
        } elseif ($align === 'R') {
            $x -= $w;
        }
        foreach (self::richSegments($s) as [$font, $txt]) {
            if ($font === 'frac') {
                $x += 1.2 + $this->Fraction($x + 0.6, $y - 0.3528 * 0.359 * $size, $txt[0], $txt[1], $size);
            } elseif ($font) {
                $this->SetFont('Symbol', '', $size);
                $this->Text($x, $y, $txt);
                $x += $this->GetStringWidth($txt);
                $this->SetFont($family, $style, $size);
            } else {
                $this->Text($x, $y, $txt);
                $x += $this->GetStringWidth($txt);
            }
        }
        return $w;
    }

    /* --------------------------------------------------- Skoleskrift (som i M+) */

    /**
     * Et tall eller uttrykk med skoleskrift, med midten av sifrene på $yMid. $pt er
     * størrelsen Helvetica ville hatt med like høye sifre. Mangler skriften (se
     * SchoolScript), brukes Helvetica. Returnerer bredden.
     */
    public function Script(float $x, float $yMid, string $s, float $pt, string $align = 'L', string $font = 'fr'): float
    {
        $w = $this->ScriptWidth($s, $pt, $font);
        $x -= ['L' => 0, 'C' => $w / 2, 'R' => $w][$align];
        if (!SchoolScript::has($s, $font)) {
            $this->TextRich($x, $yMid + 0.359 * $pt * 0.3528, $s);
            return $w;
        }
        $out = '';
        foreach (SchoolScript::paths($s, $x, $yMid, $pt * self::SCRIPT_SIZE, $font) as [$op, $p]) {
            foreach ($p as $i => $v) {
                $out .= sprintf('%.3F ', ($i % 2 ? $this->h - $v : $v) * $this->k);
            }
            $out .= ['M' => 'm ', 'L' => 'l ', 'C' => 'c ', 'Z' => 'h '][$op];
        }
        $this->SetFillColor(0, 0, 0);
        $this->_out($out . 'f');
        return $w;
    }

    /** Bredden av Script(). Setter Helvetica i samme størrelse når skriften mangler. */
    public function ScriptWidth(string $s, float $pt, string $font = 'fr'): float
    {
        if (SchoolScript::has($s, $font)) {
            return SchoolScript::width($s, $pt * self::SCRIPT_SIZE, $font);
        }
        $this->SetFont('Helvetica', '', $pt);
        $this->SetTextColor(0, 0, 0);
        return $this->RichWidth($s);
    }

    /** Fyller lukkede mangekanter i svart. En mangekant inne i en annen blir et hull. @param list<list<array{float,float}>> $paths */
    public function Outlines(array $paths): void
    {
        $out = '';
        foreach ($paths as $path) {
            foreach ($path as $i => [$x, $y]) {
                $out .= sprintf('%.3F %.3F %s ', $x * $this->k, ($this->h - $y) * $this->k, $i ? 'l' : 'm');
            }
            $out .= 'h ';
        }
        $this->SetFillColor(0, 0, 0);
        $this->_out($out . 'f*');
    }

    /** Linjehøyden i skoleskriften (mm) per punkt Helvetica, så sifrene blir like høye. */
    private const SCRIPT_SIZE = 0.3528 * 1.1;

    /** Tekst (allerede kodet) rotert $deg grader mot klokka, startpunkt (x, y). */
    public function TextRotated(float $x, float $y, string $txt, float $deg): void
    {
        if (isset($this->CurrentFont['glyphs'])) {
            $this->schoolRuns($txt);                // merker tegnene som brukt
        }
        $a = deg2rad($deg);
        $c = cos($a);
        $s = sin($a);
        $op = sprintf('BT %.5F %.5F %.5F %.5F %.3F %.3F Tm (%s) Tj ET', $c, $s, -$s, $c, $x * $this->k, ($this->h - $y) * $this->k, $this->_escape($txt));
        if ($this->ColorFlag) {
            $op = 'q ' . $this->TextColor . ' ' . $op . ' Q';
        }
        $this->_out($op);
    }
}
