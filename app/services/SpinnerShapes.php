<?php
declare(strict_types=1);

/**
 * Formene som kan stå på snurrebassen. Hver form er én enkel mangekant innenfor
 * enhetssirkelen (y oppover), så den samme formen brukes i STL, PDF og nettleseren.
 */
final class SpinnerShapes
{
    /** @return list<array{float,float}>|null null når tegnet ikke er en form */
    public static function points(string $ch): ?array
    {
        $polar = fn(array $deg, callable $r): array => array_map(
            fn($a, $i) => [$r($i) * cos(deg2rad($a)), $r($i) * sin(deg2rad($a))], $deg, array_keys($deg));
        $regular = fn(int $n, float $start): array => $polar(
            array_map(fn($i) => $start + 360 * $i / $n, range(0, $n - 1)), fn() => 1.0);
        return match ($ch) {
            '★' => $polar(array_map(fn($i) => 90 + 36 * $i, range(0, 9)), fn($i) => $i % 2 ? 0.45 : 1.0),
            '●' => array_map(fn($p) => [0.9 * $p[0], 0.9 * $p[1]], $regular(40, 0)),
            '▲' => $regular(3, 90),
            '■' => [[0.72, 0.72], [-0.72, 0.72], [-0.72, -0.72], [0.72, -0.72]],
            '◆' => [[0.7, 0], [0, 1], [-0.7, 0], [0, -1]],
            '⬢' => $regular(6, 0),
            '♥' => array_map(function ($i) {
                $t = 2 * M_PI * $i / 40;
                return [16 * sin($t) ** 3 / 17.5, (13 * cos($t) - 5 * cos(2 * $t) - 2 * cos(3 * $t) - cos(4 * $t) + 2) / 17.5];
            }, range(0, 39)),
            '☾' => self::moon(),
            '✚' => self::plus(0.3, 0.95),
            '✖' => array_map(fn($p) => [($p[0] - $p[1]) * M_SQRT1_2, ($p[0] + $p[1]) * M_SQRT1_2], self::plus(0.26, 0.96)),
            '➜' => [[-0.95, -0.28], [0.1, -0.28], [0.1, -0.75], [0.95, 0], [0.1, 0.75], [0.1, 0.28], [-0.95, 0.28]],
            '⚡' => [[0.3, 0.95], [-0.6, -0.15], [-0.08, -0.15], [-0.3, -0.95], [0.6, 0.2], [0.08, 0.2]],
            default => null,
        };
    }

    /** Pluss med halv armbredde $a og armlengde $b, mot klokka. */
    private static function plus(float $a, float $b): array
    {
        return [[$b, -$a], [$b, $a], [$a, $a], [$a, $b], [-$a, $b], [-$a, $a],
            [-$b, $a], [-$b, -$a], [-$a, -$a], [-$a, -$b], [$a, -$b], [$a, -$a]];
    }

    /** Ytre bue fra 50° til 310°, og tilbake langs en mindre sirkel gjennom de samme endepunktene. */
    private static function moon(): array
    {
        $pts = [];
        for ($i = 0; $i <= 24; $i++) {
            $a = deg2rad(50 + 260 * $i / 24);
            $pts[] = [cos($a), sin($a)];
        }
        $cx = 0.5;
        $end = [cos(deg2rad(50)) - $cx, sin(deg2rad(50))];
        $r = hypot(...$end);
        $a0 = atan2($end[1], $end[0]);
        for ($i = 1; $i < 16; $i++) {
            $a = (2 * M_PI - $a0) + (2 * $a0 - 2 * M_PI) * $i / 16;
            $pts[] = [$cx + $r * cos($a), $r * sin($a)];
        }
        return $pts;
    }
}
