<?php
declare(strict_types=1);

/**
 * Skoleskriften fra M+ matematikk, tegnet som baner i PDF-en og som omriss i STL-filene.
 *
 *   'fr'  skrå sifre til svar, brøker og uttrykk (fontRend.js)
 *   'ss'  sifre i rutepapir, ett i hver rute     (fontSchoolscript.js)
 *   'sr'  tekst elevene leser                    (fontSassonRegular.js)
 *   'sm'  middels tykk: overskrifter og 3D-print (fontSassonMedium.js)
 *
 * Skriften er kjøpt og ligger IKKE i git, fordi repositoriet er åpent. Kopier de fire
 * filene fra M+ (www/libs/modules/fonts eller skillen mpluss-ark) til app/fonts/, eller
 * oppgi en annen mappe i miljøvariabelen M3D_FONTS_DIR. Finnes ikke filene, bruker
 * PDF-ene Helvetica og STL-filene Liberation Sans i stedet, og alt annet er likt.
 */
final class SchoolScript
{
    private const BAR = 'strek:';           // brøkstreken i place(), fulgt av bredden
    private const BAR_T = 0.14;             // tykkelsen, som strekene i tallene
    private const BAR_GAP = 0.3;            // luft mellom streken og tallene

    private const FILES = ['fr' => 'fontRend.js', 'ss' => 'fontSchoolscript.js', 'sr' => 'fontSassonRegular.js', 'sm' => 'fontSassonMedium.js'];
    private const BASE64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
    private const UNITS = 200;        // høyden av en linje i skriftens egne enheter
    private const MIDDLE = 112;       // midten av de store bokstavene
    private const SPACE = 34;

    /** @var array<string,array<int,array{x0:float,x1:float,y:float,s:string}>> */
    private static array $fonts = [];

    private static function dir(): string
    {
        return getenv('M3D_FONTS_DIR') ?: __DIR__ . '/../fonts';
    }

    /** @return array<int,array{x0:float,x1:float,y:float,s:string}> tegnkode → tegn */
    private static function font(string $name): array
    {
        $key = self::dir() . '|' . $name;
        if (!isset(self::$fonts[$key])) {
            $file = self::dir() . '/' . self::FILES[$name];
            $js = is_file($file) ? (string) file_get_contents($file) : '';
            $js = (string) preg_replace('~(?<=[,{])[ \t]*//[^\n"]*$~m', '', $js);      // «x0: 83,//87»
            preg_match_all('/^\s*c(\d+):\s*\{(?:[ \t]*\/\/[^\n]*)?\s*x0:\s*([\d.\-]+),\s*x1:\s*([\d.\-]+),\s*y:\s*([\d.\-]+),\s*s:\s*"([A-Za-z0-9+\/]*)"/m', $js, $m, PREG_SET_ORDER);
            $out = [];
            foreach ($m as [, $code, $x0, $x1, $y, $s]) {
                $out[(int) $code] = ['x0' => (float) $x0, 'x1' => (float) $x1, 'y' => (float) $y, 's' => $s];
            }
            self::$fonts[$key] = $out;
        }
        return self::$fonts[$key];
    }

    /** Kan hele teksten skrives med skriften? */
    public static function has(string $text, string $font = 'fr'): bool
    {
        $glyphs = self::font($font);
        foreach (mb_str_split($text) as $c) {
            if ($c !== ' ' && ($glyphs[self::code($c)]['s'] ?? '') === '') {
                return false;
            }
        }
        return $text !== '' && $glyphs !== [];
    }

    private static function code(string $c): int
    {
        return $c === '·' ? 0x22C5 : mb_ord($c);
    }

    /**
     * Tegnene med plass i linja. Bruk has() først.
     * @return array{0:list<array{float,array}>,1:float} [[x, tegn] …, bredde] i samme enhet som $size
     */
    private static function layout(string $text, float $size, string $font): array
    {
        $scale = $size / self::UNITS;
        $x = 0.0;
        $list = [];
        foreach (mb_str_split($text) as $c) {
            if ($c === ' ') {
                $x += $size * 0.35;
                continue;
            }
            $g = self::font($font)[self::code($c)];
            $left = ($g['x0'] * 1.08 - self::SPACE / 2) * $scale;
            $list[] = [$x + $left, $g];
            $x += $left + ($g['x1'] * 1.08 - self::SPACE / 2) * $scale;
        }
        return [$list, $x];
    }

    public static function width(string $text, float $size, string $font = 'fr'): float
    {
        return self::layout($text, $size, $font)[1];
    }

    /**
     * Banene til teksten fra x, med midten av sifrene på $yMid: [['M'|'L'|'C'|'Z', [x, y, …]], …].
     * @return list<array{string,list<float>}>
     */
    public static function paths(string $text, float $x, float $yMid, float $size, string $font = 'fr'): array
    {
        $scale = $size / self::UNITS;
        $out = [];
        foreach (self::layout($text, $size, $font)[0] as [$gx, $g]) {
            $ty = $yMid + ($g['y'] - self::MIDDLE) * $scale;
            $last = [0.0, 0.0];
            foreach (self::decode($g['s']) as [$op, $p]) {
                $q = [];
                foreach ($p as $i => $n) {
                    $q[] = $n * $scale + ($i % 2 ? $ty : $x + $gx);
                }
                if ($op === 'Q') {          // PDF har bare kubiske kurver
                    $op = 'C';
                    $q = [$last[0] + 2 / 3 * ($q[0] - $last[0]), $last[1] + 2 / 3 * ($q[1] - $last[1]),
                        $q[2] + 2 / 3 * ($q[0] - $q[2]), $q[3] + 2 / 3 * ($q[1] - $q[3]), $q[2], $q[3]];
                }
                if ($q) {
                    $last = array_slice($q, -2);
                }
                $out[] = [$op, $q];
            }
        }
        return $out;
    }

    /* ------------------------------------- Tegn og omriss (sr og sm) */

    /** @var array<string,?array{adv:float,ops:list<array{string,list<float>}>}> */
    private static array $glyphs = [];
    /** @var array<string,list<list<array{float,float}>>> */
    private static array $outlines = [];
    /** Tegn som skriften mangler, men som kan skrives med et annet. */
    private const SAME = ['·' => '⋅', "\u{AD}" => '−', '“' => '"', '”' => '"', '’' => "'", '‘' => "'"];

    /**
     * Ett tegn med baner ([M|L|Q|C|Z, [x, y, …]]). Målene er i andeler av skriftstørrelsen,
     * y går oppover og grunnlinja er y = 0. Tegn som skriften mangler (× ² « – …), settes
     * sammen av skriftens egne former. null når tegnet ikke kan skrives.
     * @return ?array{adv:float,ops:list<array{string,list<float>}>}
     */
    public static function glyph(string $char, string $font): ?array
    {
        $key = self::dir() . "|$font|$char";
        if (!array_key_exists($key, self::$glyphs)) {
            self::$glyphs[$key] = null;             // stopper gjentatte forsøk
            self::$glyphs[$key] = self::font($font) === [] ? null
                : self::rawGlyph($char, $font) ?? self::composite($char, $font)
                ?? (isset(self::SAME[$char]) ? self::glyph(self::SAME[$char], $font) : null);
        }
        return self::$glyphs[$key];
    }

    private static function rawGlyph(string $char, string $font): ?array
    {
        if ($char === ' ' || $char === "\u{A0}") {
            return ['adv' => 0.35, 'ops' => []];
        }
        $g = self::font($font)[mb_ord($char)] ?? null;
        if (!$g || $g['s'] === '' || $char === '-') {       // bindestreken i skriften er så lang som en tankestrek
            return null;
        }
        if ($font === 'sm' && ($sr = self::font('sr')[mb_ord($char)] ?? null)) {
            [$g['x0'], $g['x1']] = [$sr['x0'], $sr['x1']];  // avstandene er tilpasset i den vanlige varianten
        }
        $base = self::baseline($font);
        $left = $g['x0'] * 1.08 - self::SPACE / 2;
        $ops = [];
        foreach (self::decode($g['s']) as [$op, $p]) {
            $q = [];
            foreach ($p as $i => $v) {
                $q[] = ($i % 2 ? $base - $g['y'] - $v : $v + $left) / self::UNITS;
            }
            $ops[] = [$op, $q];
        }
        return ['adv' => ($left + $g['x1'] * 1.08 - self::SPACE / 2) / self::UNITS, 'ops' => $ops];
    }

    /** Grunnlinja i skriftens egne enheter (y nedover): underkanten av «H». */
    private static function baseline(string $font): float
    {
        $g = self::font($font)[ord('H')];
        $ys = [];
        foreach (self::decode($g['s']) as [, $p]) {
            foreach ($p as $i => $v) {
                if ($i % 2) {
                    $ys[] = $v;
                }
            }
        }
        return max($ys) + $g['y'];
    }

    /** Høyden på en stor bokstav, som andel av skriftstørrelsen. */
    public static function capHeight(string $font): float
    {
        return self::box(self::glyph('H', $font)['ops'])[3];
    }

    /** @return array{float,float,float,float} [x0, y0, x1, y1] */
    private static function box(array $ops): array
    {
        $xs = $ys = [];
        foreach ($ops as [, $p]) {
            foreach ($p as $i => $v) {
                $i % 2 ? $ys[] = $v : $xs[] = $v;
            }
        }
        return [min($xs), min($ys), max($xs), max($ys)];
    }

    /** Tegn skriften ikke har, bygd av tegn den har. */
    private static function composite(string $char, string $font): ?array
    {
        $cap = self::capHeight($font);
        [, $my0, , $my1] = self::box(self::rawGlyph('−', $font)['ops']);
        $t = $my1 - $my0;                           // strektykkelsen
        $mid = ($my0 + $my1) / 2;
        $side = 0.09;
        // En del: tegnet $c skalert med $s, dreid $deg og flyttet så midten er i (x, y)
        $put = function (string $c, float $s, float $deg, float $x, float $y) use ($font): array {
            $ops = self::rawGlyph($c, $font)['ops'];
            [$x0, $y0, $x1, $y1] = self::box($ops);
            [$cos, $sin] = [$s * cos(deg2rad($deg)), $s * sin(deg2rad($deg))];
            foreach ($ops as &$op) {
                for ($i = 0; $i < count($op[1]); $i += 2) {
                    [$u, $v] = [$op[1][$i] - ($x0 + $x1) / 2, $op[1][$i + 1] - ($y0 + $y1) / 2];
                    [$op[1][$i], $op[1][$i + 1]] = [$x + $u * $cos - $v * $sin, $y + $u * $sin + $v * $cos];
                }
            }
            return $ops;
        };
        $bar = fn(float $x0, float $y0, float $w, float $h): array =>
            [['M', [$x0, $y0]], ['L', [$x0 + $w, $y0]], ['L', [$x0 + $w, $y0 + $h]], ['L', [$x0, $y0 + $h]], ['Z', []]];
        // En rett strek omtrent like tykk som bokstavene
        $stroke = function (array $a, array $b) use ($t): array {
            $n = $t * 0.4 / hypot($b[0] - $a[0], $b[1] - $a[1]);
            [$u, $v] = [($a[1] - $b[1]) * $n, ($b[0] - $a[0]) * $n];
            return [['M', [$a[0] - $u, $a[1] - $v]], ['L', [$b[0] - $u, $b[1] - $v]], ['L', [$b[0] + $u, $b[1] + $v]], ['L', [$a[0] + $u, $a[1] + $v]], ['Z', []]];
        };
        $r = $t * 0.7;
        $dot = function (float $x, float $y) use ($r): array {
            $k = 0.5523 * $r;
            return [['M', [$x + $r, $y]], ['C', [$x + $r, $y + $k, $x + $k, $y + $r, $x, $y + $r]],
                ['C', [$x - $k, $y + $r, $x - $r, $y + $k, $x - $r, $y]], ['C', [$x - $r, $y - $k, $x - $k, $y - $r, $x, $y - $r]],
                ['C', [$x + $k, $y - $r, $x + $r, $y - $k, $x + $r, $y]], ['Z', []]];
        };
        $small = ['²' => '2', '³' => '3', '¹' => '1'];
        $accent = ['é' => 'e', 'É' => 'E', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'Ä' => 'A', 'Ö' => 'O', 'Ü' => 'U'];
        if (isset($small[$char])) {
            $g = self::rawGlyph($small[$char], $font);
            [$x0, $y0, $x1, $y1] = self::box($g['ops']);
            $w = 0.58 * ($x1 - $x0);
            return ['adv' => $w + 0.09, 'ops' => $put($small[$char], 0.58, 0, 0.04 + $w / 2, $cap + 0.04 - 0.29 * ($y1 - $y0))];
        }
        if (isset($accent[$char])) {
            $g = self::rawGlyph($accent[$char], $font);
            [$x0, , $x1, $y1] = self::box($g['ops']);
            $c = ($x0 + $x1) / 2;
            $g['ops'] = array_merge($g['ops'], in_array($char, ['é', 'É'], true) ? $stroke([$c - 0.03, $y1 + 0.06], [$c + 0.08, $y1 + 0.2])
                : array_merge($dot($c - 0.1, $y1 + 0.1), $dot($c + 0.1, $y1 + 0.1)));
            return $g;
        }
        switch ($char) {
            case '.':
                return ['adv' => 2 * $r + 2 * $side, 'ops' => $dot($side + $r, $r)];
            case '…':
                return ['adv' => 0.8, 'ops' => array_merge($dot(0.15, $r), $dot(0.4, $r), $dot(0.65, $r))];
            case '-':
                return ['adv' => 0.28 + 2 * $side, 'ops' => $bar($side, $mid - $t / 2, 0.28, $t)];
            case '–':
                return ['adv' => 0.5 + 2 * $side, 'ops' => $bar($side, $mid - $t / 2, 0.5, $t)];
            case '×':
                $g = self::rawGlyph('+', $font);
                [$x0, $y0, $x1, $y1] = self::box($g['ops']);
                return ['adv' => $g['adv'], 'ops' => $put('+', 0.95, 45, ($x0 + $x1) / 2, ($y0 + $y1) / 2)];
            case '°':
                [$x0, $y0, $x1, $y1] = self::box(self::rawGlyph('o', $font)['ops']);
                $w = 0.5 * ($x1 - $x0);
                return ['adv' => $w + 0.12, 'ops' => $put('o', 0.5, 0, 0.06 + $w / 2, $cap - 0.25 * ($y1 - $y0))];
            case '«':
            case '»':
                $ops = [];
                foreach ([0.1, 0.24] as $x) {
                    [$tip, $end] = $char === '«' ? [$x, $x + 0.12] : [$x + 0.12, $x];
                    $h = 0.15 + $t * 0.25;              // én lukket vinkel, så strekene ikke overlapper
                    $d = ($end - $tip) * $t * 6.5;
                    $ops = array_merge($ops, [['M', [$tip, 0.24]], ['L', [$end, 0.24 + $h]], ['L', [$end + $d, 0.24 + $h]],
                        ['L', [$tip + $d, 0.24]], ['L', [$end + $d, 0.24 - $h]], ['L', [$end, 0.24 - $h]], ['Z', []]]);
                }
                return ['adv' => 0.5, 'ops' => $ops];
            case "'":
                return ['adv' => $t + 0.14, 'ops' => $bar(0.07, $cap - 0.24, $t, 0.24)];
            case '"':
                return ['adv' => 2 * $t + 0.24, 'ops' => array_merge($bar(0.07, $cap - 0.24, $t, 0.24), $bar(0.17 + $t, $cap - 0.24, $t, 0.24))];
        }
        return null;
    }

    /** Kan hele teksten skrives med sr eller sm (også med sammensatte tegn)? */
    public static function covers(string $text, string $font = 'sm'): bool
    {
        foreach (mb_str_split($text) as $c) {
            if (self::glyph($c, $font) === null) {
                return false;
            }
        }
        return trim($text) !== '';
    }

    /**
     * Omrisset av ett tegn som lukkede mangekanter (hull er egne mangekanter). y går oppover,
     * grunnlinja er y = 0, og de store bokstavene er 1 høye. Avviket fra kurvene er høyst ca. 0,2 %.
     * @return list<list<array{float,float}>>
     */
    public static function outline(string $char, string $font = 'sm'): array
    {
        if (str_starts_with($char, self::BAR)) {
            $w = (float) substr($char, strlen(self::BAR));
            return [[[0.0, -self::BAR_T / 2], [$w, -self::BAR_T / 2], [$w, self::BAR_T / 2], [0.0, self::BAR_T / 2]]];
        }
        $key = self::dir() . "|$font|$char";
        return self::$outlines[$key] ??= self::flatten(self::glyph($char, $font)['ops'], 1 / self::capHeight($font));
    }

    private static function flatten(array $ops, float $scale): array
    {
        $tolerance = 0.002;
        $out = [];
        $path = [];
        $end = function () use (&$out, &$path): void {
            $n = count($path);
            if ($n > 1 && hypot($path[0][0] - $path[$n - 1][0], $path[0][1] - $path[$n - 1][1]) < 1e-3) {
                array_pop($path);
            }
            if (count($path) > 2) {
                $out[] = $path;
            }
            $path = [];
        };
        foreach ($ops as [$op, $p]) {
            $q = array_map(fn($a) => [$a[0] * $scale, $a[1] * $scale], array_chunk($p, 2));
            if ($op === 'M' || $op === 'Z') {
                $end();
            }
            if ($op === 'M' || $op === 'L') {
                $path[] = $q[0];
            } elseif ($op === 'Q' || $op === 'C') {
                $c = [$path[count($path) - 1], ...$q];
                $bend = 0.0;
                for ($i = 0; $i + 2 < count($c); $i++) {
                    $bend = max($bend, hypot($c[$i][0] - 2 * $c[$i + 1][0] + $c[$i + 2][0], $c[$i][1] - 2 * $c[$i + 1][1] + $c[$i + 2][1]));
                }
                $n = max(1, (int) ceil(sqrt($bend * ($op === 'Q' ? 0.25 : 0.75) / $tolerance)));
                for ($k = 1; $k <= $n; $k++) {
                    $t = $k / $n;
                    $r = $c;
                    while (count($r) > 1) {     // de Casteljau
                        for ($i = 0; $i + 1 < count($r); $i++) {
                            $r[$i] = [$r[$i][0] + $t * ($r[$i + 1][0] - $r[$i][0]), $r[$i][1] + $t * ($r[$i + 1][1] - $r[$i][1])];
                        }
                        array_pop($r);
                    }
                    $path[] = $r[0];
                }
            }
        }
        $end();
        return $out;
    }

    /**
     * Teksten satt med outline() og midten av blekket i origo. Bruk covers() først.
     * Brøker («3/4») får vannrett strek: BAR + bredden er et eget «tegn».
     * @return array{w:float,h:float,at:list<array{string,float,float}>} bredde og høyde på blekket,
     *         og [tegn, x, y] for hvert tegn. De store bokstavene er 1 høye.
     */
    public static function place(string $text, string $font = 'sm'): array
    {
        $at = [];
        $x = 0.0;
        foreach (preg_split('~(?<![\d/])(\d+/\d+)(?![\d/])~', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            if (!preg_match('~^(\d+)/(\d+)$~', $part, $m)) {
                [$glyphs, , , $adv] = self::line($part, $font);
                $at = array_merge($at, array_map(fn($g) => [$g[0], $x + $g[1], 0.0], $glyphs));
                $x += $adv;
                continue;
            }
            // Brøk: teller og nevner midt over og under en vannrett strek
            [$num, $den] = [self::line($m[1], $font), self::line($m[2], $font)];
            $w = max($num[2] - $num[1], $den[2] - $den[1]) + 0.36;
            $x += $x > 0 ? 0.2 : 0;
            $at[] = [self::BAR . round($w, 3), $x, 0.5];
            foreach ([[$num, 0.5 + self::BAR_T / 2 + self::BAR_GAP], [$den, -0.5 - self::BAR_T / 2 - self::BAR_GAP]] as [$line, $y]) {
                foreach ($line[0] as [$c, $dx]) {
                    $at[] = [$c, $x + $w / 2 - ($line[1] + $line[2]) / 2 + $dx, $y];
                }
            }
            $x += $w + 0.2;
        }
        $xs = $ys = [];
        foreach ($at as [$c, $dx, $dy]) {
            foreach (self::outline($c, $font) as $path) {
                foreach ($path as $q) {
                    $xs[] = $dx + $q[0];
                    $ys[] = $dy + $q[1];
                }
            }
        }
        [$cx, $cy] = [(min($xs) + max($xs)) / 2, (min($ys) + max($ys)) / 2];
        return ['w' => max($xs) - min($xs), 'h' => max($ys) - min($ys),
            'at' => array_map(fn($a) => [$a[0], $a[1] - $cx, $a[2] - $cy], $at)];
    }

    /** Tegnene etter hverandre fra x = 0: [[tegn, x], …], blekket fra og til, og hvor neste tegn begynner. */
    private static function line(string $text, string $font): array
    {
        $at = $xs = [];
        $x = 0.0;
        foreach (mb_str_split($text) as $c) {
            foreach ($paths = self::outline($c, $font) as $path) {
                foreach ($path as $q) {
                    $xs[] = $x + $q[0];
                }
            }
            if ($paths) {
                $at[] = [$c, $x];
            }
            $x += self::glyph($c, $font)['adv'] / self::capHeight($font);
        }
        return [$at, $xs ? min($xs) : 0.0, $xs ? max($xs) : 0.0, $x];
    }

    /**
     * Tekstene som variabler til models/school.scad. Hvert ulikt tegn sendes én gang, i
     * tusendeler av høyden på en stor bokstav.
     * @param list<array{string,float,float,float}> $texts [tekst, x, y, dreining i grader] (midten av blekket)
     * @param float $size høyden på en stor bokstav (mm)
     * @return array<string,mixed>
     */
    public static function scad(array $texts, float $size): array
    {
        $vars = ['glyph_paths' => [], 'glyph_len' => [], 'glyph_pts' => [], 'glyph_pos' => [], 'glyph_size' => $size];
        $index = [];
        foreach ($texts as [$text, $x, $y, $deg]) {
            [$cos, $sin] = [cos(deg2rad($deg)), sin(deg2rad($deg))];
            foreach (self::place($text)['at'] as [$char, $dx, $dy]) {
                if (!isset($index[$char])) {
                    $index[$char] = count($index);
                    $paths = self::outline($char);
                    $vars['glyph_paths'][] = count($paths);
                    foreach ($paths as $path) {
                        $vars['glyph_len'][] = count($path);
                        foreach ($path as $q) {
                            array_push($vars['glyph_pts'], (int) round(1000 * $q[0]), (int) round(1000 * $q[1]));
                        }
                    }
                }
                array_push($vars['glyph_pos'], $index[$char], $x + $size * ($dx * $cos - $dy * $sin),
                    $y + $size * ($dx * $sin + $dy * $cos), (float) $deg);
            }
        }
        return $vars;
    }

    /** Det komprimerte baneformatet til CreateJS (Graphics.decodePath). */
    private static function decode(string $s): array
    {
        $value = array_flip(str_split(self::BASE64));
        $ops = [];
        $x = $y = 0.0;
        for ($i = 0, $len = strlen($s); $i < $len;) {
            $n = $value[$s[$i++]];
            $op = $n >> 3;
            $chars = ($n >> 2 & 1) + 2;
            if ($op === 0) {
                $x = $y = 0.0;
            }
            $p = [];
            for ($k = 0; $k < [2, 2, 4, 6, 0][$op]; $k++) {
                $num = $value[$s[$i]];
                $sign = $num >> 5 ? -1 : 1;
                $num = ($num & 31) << 6 | $value[$s[$i + 1]];
                if ($chars === 3) {
                    $num = $num << 6 | $value[$s[$i + 2]];
                }
                $i += $chars;
                $p[] = $k % 2 ? $y += $sign * $num / 10 : $x += $sign * $num / 10;
            }
            $ops[] = [['M', 'L', 'Q', 'C', 'Z'][$op], $p];
        }
        return $ops;
    }
}
