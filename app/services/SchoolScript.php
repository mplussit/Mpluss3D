<?php
declare(strict_types=1);

/**
 * Skoleskriften fra M+ matematikk, tegnet som baner i PDF-en.
 *
 *   'fr'  skrå sifre til svar, brøker og uttrykk (fontRend.js)
 *   'ss'  sifre i rutepapir, ett i hver rute     (fontSchoolscript.js)
 *
 * Skriften er kjøpt og ligger IKKE i git, fordi repositoriet er åpent. Kopier de to
 * filene fra M+ (www/libs/modules/fonts eller skillen mpluss-ark) til app/fonts/, eller
 * oppgi en annen mappe i miljøvariabelen M3D_FONTS_DIR. Finnes ikke filene, bruker
 * PDF-ene Helvetica i stedet, og alt annet på arket er likt.
 */
final class SchoolScript
{
    private const FILES = ['fr' => 'fontRend.js', 'ss' => 'fontSchoolscript.js'];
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
