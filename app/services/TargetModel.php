<?php
declare(strict_types=1);

/**
 * Blinkspill: validering, geometri, STL-deler og modellbeskrivelse.
 *
 * Spillet har midten i origo. Ring 0 er midten, og de andre ringene er delt i fire felt av
 * ekene på diagonalene. Felt 0 er det fremste (mot −y), og feltene går mot klokka. Foran
 * hvert felt står en katapult. Arkene lages i TargetSheets.
 */
final class TargetModel implements ParametricModel
{
    private const CONTENT_SLUG = ['numbers' => 'tall', 'factors' => 'gange', 'expressions' => 'regnestykker', 'custom' => 'egne-tall'];

    /** @param array<string,mixed> $definition innholdet i app/config/models/target_game.php */
    public function __construct(private array $definition)
    {
    }

    public static function load(string $configDir): self
    {
        return new self(require $configDir . '/models/target_game.php');
    }

    public function key(): string
    {
        return 'target';
    }

    public function definition(): array
    {
        return $this->definition;
    }

    public function schema(): array
    {
        $d = $this->definition;
        return [
            'model'          => $d['id'],
            'version'        => $d['version'],
            'parameters'     => $d['parameters'],
            'contents'       => $d['contents'],
            'operations'     => $d['operations'],
            'expression_max' => $d['expression_max'],
            'custom_max'     => $d['custom_max'],
            'defaults'       => $this->validate([]),
        ];
    }

    public function validate(array $input): array
    {
        $d = $this->definition;
        [$p, $errors] = ParameterValidator::numbers($d['parameters'], $input);
        $err = function (string $field, string $message) use (&$errors) {
            $errors[] = ['field' => $field, 'message' => $message];
        };
        foreach ($d['parameters'] as $key => $spec) {
            if (!isset($p[$key])) {
                continue;
            }
            $n = ($p[$key] - $spec['min']) / $spec['step'];
            if (abs($n - round($n)) > 1e-6) {
                $err($key, "{$spec['label']} må gå opp i trinn på " . ParameterValidator::fmt($spec['step']) . rtrim(" {$spec['unit']}") . '.');
            } elseif ($spec['unit'] === '') {
                $p[$key] = (int) round($p[$key]);
            }
        }
        $p += $d['defaults'];

        if (array_key_exists('content', $input)) {
            is_string($input['content']) && isset($d['contents'][$input['content']])
                ? $p['content'] = $input['content']
                : $err('content', 'Ukjent innhold på arket.');
        }
        foreach (['task_score', 'task_calc', 'task_find'] as $key) {
            if (array_key_exists($key, $input)) {
                $b = ParameterValidator::toBool($input[$key]);
                $b === null ? $err($key, 'Ugyldig valg.') : $p[$key] = $b;
            }
        }
        if (array_key_exists('ops', $input)) {
            $allowed = array_map('strval', array_keys($d['operations']));
            $list = is_string($input['ops']) ? array_filter(explode(',', $input['ops']), 'strlen') : $input['ops'];
            if (!is_array($list) || array_filter($list, fn($op) => !in_array($op, $allowed, true))) {
                $err('ops', 'Ukjent regneart.');
            } else {
                $p['ops'] = array_values(array_intersect($allowed, $list));
            }
        }
        if (array_key_exists('expr_max', $input)) {
            $v = ParameterValidator::toNumber($input['expr_max']);
            $v !== null && in_array($v, array_map('floatval', $d['expression_max']), true)
                ? $p['expr_max'] = (int) $v
                : $err('expr_max', 'Ugyldig tallområde.');
        }
        if (array_key_exists('seed', $input)) {
            $s = $input['seed'];
            (is_int($s) || (is_string($s) && ctype_digit($s))) && (int) $s >= 1 && (int) $s <= 2147483647
                ? $p['seed'] = (int) $s
                : $err('seed', 'Ugyldig frø.');
        }
        if ($errors) {
            throw new ValidationException($errors);
        }

        // Regler som avhenger av flere valg.
        $free = floor($this->freeWidth($p)) - 1;
        if ($p['piece'] > $free) {
            $err('piece', $free >= $d['parameters']['piece']['min']
                ? "Med {$p['rings']} felt på " . ParameterValidator::fmt($p['size']) . " mm kan brikkene være høyst $free mm."
                : 'Feltene blir for smale til brikkene. Velg færre felt eller et større ark.');
        }
        if (in_array($p['content'], ['numbers', 'factors'], true)) {
            if ($p['num_min'] > $p['num_max']) {
                $err('num_max', '«Til» må være minst like stor som «Fra».');
            } elseif ($p['num_max'] - $p['num_min'] + 1 < $p['rings']) {
                $err('num_max', "Feltene får ulike tall, så området må ha minst {$p['rings']} tall (for eksempel {$p['num_min']} til "
                    . ($p['num_min'] + $p['rings'] - 1) . ').');
            }
        }
        if ($p['content'] === 'expressions' && !$p['ops']) {
            $err('ops', 'Velg minst én regneart.');
        }
        if ($p['content'] === 'custom') {
            $p['values'] = $this->customValues($input['values'] ?? null, $p['rings'], $err);
        } else {
            $p['values'] = [];
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        return $p;
    }

    /** Egne tall, fra midten og ut. @return list<int> */
    private function customValues(mixed $raw, int $n, callable $err): array
    {
        $raw = is_string($raw) ? explode(',', $raw) : $raw;
        if (!is_array($raw) || !array_is_list($raw) || count($raw) !== $n) {
            $err('values', "Skriv et tall i hvert av de $n feltene.");
            return [];
        }
        $max = $this->definition['custom_max'];
        $out = [];
        foreach ($raw as $v) {
            $v = ParameterValidator::toNumber($v);
            if ($v === null || floor($v) !== $v || $v < 0 || $v > $max) {
                $err('values', "Skriv hele tall fra 0 til $max i alle feltene.");
                return [];
            }
            $out[] = (int) $v;
        }
        return $out;
    }

    /* ------------------------------------------------------------ Geometri */

    /** Bredden på et felt, fra midten av en vegg til midten av den neste. */
    public function ringWidth(array $p): float
    {
        return $p['size'] / 2 / $p['rings'];
    }

    /** Midten av veggene, fra den innerste og ut. Den ytterste ligger langs kanten på bunnen. @return list<float> */
    public function walls(array $p): array
    {
        $w = $this->ringWidth($p);
        $radii = [];
        for ($i = 1; $i < $p['rings']; $i++) {
            $radii[] = $i * $w;
        }
        $g = $this->definition['grid'];
        $radii[] = $this->trayInner($p) - $g['gap'] - $g['wall'] / 2;
        return $radii;
    }

    /** Ledig bredde mellom veggene i det smaleste feltet utenfor midten. */
    public function freeWidth(array $p): float
    {
        $r = $this->walls($p);
        $n = count($r);
        return min($r[1] - $r[0], $r[$n - 1] - $r[$n - 2]) - $this->definition['grid']['wall'];
    }

    private function trayInner(array $p): float
    {
        return $p['size'] / 2 + $this->definition['tray']['gap'];
    }

    /** Utsiden av kanten på bunnen. Her begynner festene. */
    public function trayOuter(array $p): float
    {
        return $this->trayInner($p) + $this->definition['tray']['rim'];
    }

    /** Hvor langt fjæra bøyes per moment, for en brikke som ligger $a utenfor enden av fjæra. */
    private function compliance(float $a): float
    {
        $l = $this->definition['catapult']['length'];
        return $l ** 3 / 3 + $a * $l ** 2 + $a ** 2 * $l;
    }

    /** Fra enden av fjæra til midten av brikken. */
    private function pieceOffset(array $p): float
    {
        return $p['piece'] / 2 + $this->definition['catapult']['rest'];
    }

    /**
     * Et punkt på katapulten når brikken er trukket $draw mm: $s langs fjæra fra festet, $n ut
     * fra fjæra på den siden brikken ligger. Fjæra regnes som en bjelke som er fast i den ene enden.
     * @return array{float,float}
     */
    public function catapultPoint(array $p, float $s, float $n, float $draw = 0.0): array
    {
        $c = $this->definition['catapult'];
        $a = $this->pieceOffset($p);
        $l = $c['length'];
        $k = $draw / $this->compliance($a);
        $lean = deg2rad(90 - $c['angle']);
        $theta = fn(float $x): float => $k * (($l + $a) * $x - $x * $x / 2);
        [$x, $y] = $c['root'];
        $straight = min($s, $c['taper']);
        $x += $straight * cos($lean);
        $y += $straight * sin($lean);
        $bent = max(0.0, min($s - $c['taper'], $l));
        $steps = 60;
        for ($i = 0; $i < $steps; $i++) {
            $t = $lean - $theta(($i + 0.5) * $bent / $steps);
            $x += cos($t) * $bent / $steps;
            $y += sin($t) * $bent / $steps;
        }
        $t = $lean - $theta($bent);
        $rest = max(0.0, $s - $c['taper'] - $l);
        return [$x + $rest * cos($t) - $n * sin($t), $y + $rest * sin($t) + $n * cos($t)];
    }

    /** Punktene i katapulten sett fra siden (variablene til models/target/catapult.scad). @return array<string,mixed> */
    public function catapult(array $p): array
    {
        $d = $this->definition;
        $c = $d['catapult'];
        $t = $d['tray'];
        $half = $p['spring'] / 2;
        $head = $c['head_t'] / 2;
        $end = $c['taper'] + $c['length'];
        $seat = $end + $this->pieceOffset($p);
        $last = $seat + $p['piece'] / 2 + $c['tab'];
        $r = 1.6;
        $at = fn(float $s, float $n, float $draw = 0.0): array => $this->catapultPoint($p, $s, $n, $draw);
        $flat = fn(array $pts): array => array_merge(...$pts);

        // Foten går forbi midten av fingerplaten når fjæra er trukket helt ned, så katapulten ikke vipper.
        $footEnd = ceil($at($last - $c['tab'] / 2, 0, $c['stop'])[0]) + 2;
        // Foten ligger over festet og går ned til bordet utenfor det.
        $bottom = $t['dock_h'] + 0.3;
        $top = $c['root'][1];
        $front = $t['pivot'] - $c['peg_r'];
        $step = $t['pivot'] + $t['dock_r'] + 0.6;
        $sr = $p['piece'] / 2 + 0.4;
        $stop = $at($seat, -$head, $c['stop']);
        return [
            'foot'   => [$front, $bottom, $front, $top, $step + 3, $top, $step + 13, 4.0, $footEnd, 4.0, $footEnd, 0.0, $step, 0.0, $step, $bottom],
            'peg'    => [$t['pivot'], $c['peg_r'], 0.4, $bottom],
            'arm'    => $flat([$at(-1, 2), $at($c['taper'], $half), $at($end, $half), $at($end + 2, $head), $at($last - 6, $head),
                               $at($last - 6, -$head), $at($end + 2, -$head), $at($end, -$half), $at($c['taper'], -$half), $at(-1, -2)]),
            'tip'    => [...$at($last - $r, $r - $head), $r],
            'tip_in' => [...$at($last - 7, 0), $head],
            'stop'   => [...$stop, 1.5],
            'ledge'  => $flat([$at($seat - $sr - 1.5, 0), $at($seat - $sr - 1.5, $head + $c['ledge']),
                               $at($seat - 2, $head + $c['ledge']), $at($seat - 2, 0)]),
            'seat'   => [...$at($seat, $head), $sr],
            'angle'  => $c['angle'],
            'width'  => $c['width'],
            'chamfer' => 0.4,
        ];
    }

    /**
     * Hvor langt brikken må trekkes for å lande $distance mm fra kanten på bunnen, og hvor mye
     * fjæra tøyes da. Regnet med PLA, uten friksjon og luftmotstand.
     * @return array{draw:float,speed:float,strain:float,force:float}
     */
    public function shot(array $p, float $distance): array
    {
        $c = $this->definition['catapult'];
        $m = $this->definition['material'];
        $a = $this->pieceOffset($p);
        $l = $c['length'];
        $comp = $this->compliance($a);
        $k = $m['e'] * $c['width'] * $p['spring'] ** 3 / 12 / $comp;           // N/mm

        // Bevegelig masse: brikken, og fjæra og hodet vektet med hvor langt de flytter seg.
        $shift = function (float $x) use ($l, $a, $comp): float {
            $bend = fn(float $u): float => $u * $u * (3 * ($l + $a) - $u) / 6;
            return ($x <= $l ? $bend($x) : $bend($l) + ($l * $l / 2 + $a * $l) * ($x - $l)) / $comp;
        };
        $mass = M_PI / 4 * $p['piece'] ** 2 * $this->definition['piece']['height'] * $m['density'] * $m['fill'];
        $head = $a + $p['piece'] / 2 + $c['tab'];
        for ($i = 0; $i < 100; $i++) {
            $x = ($i + 0.5) / 100;
            $mass += $m['density'] * $c['width'] * ($p['spring'] * $l / 100 * $shift($x * $l) ** 2
                + $c['head_t'] * $head / 100 * $shift($l + $x * $head) ** 2);
        }
        $w2 = $k * 1000 / $mass;                                               // 1/s²

        $angle = deg2rad($c['angle']);
        [$x0, $y0] = $this->catapultPoint($p, $c['taper'] + $l + $a, $c['head_t'] / 2);
        $reach = ($x0 + $distance) / 1000;
        $drop = ($y0 - $this->definition['tray']['floor']) / 1000;
        $v2 = 9.81 * $reach ** 2 / (2 * cos($angle) ** 2 * ($reach * tan($angle) + $drop));
        $g = 9.81 * sin($angle);
        $draw = ($g + sqrt($g * $g + $w2 * $v2)) / $w2 * 1000;
        return [
            'draw'   => $draw,
            'speed'  => sqrt($v2),
            'strain' => $draw * ($l + $a) * $p['spring'] / 2 / $comp,
            'force'  => $k * $draw,
        ];
    }

    /**
     * Hvor langt brikken må trekkes (hele mm) for å nå nærmeste kant, midten og kanten lengst unna,
     * og hvor den stoppes. Regnet, ikke målt.
     * @return array{near:float,middle:float,far:float,stop:float}
     */
    public function describeShots(array $p): array
    {
        $R = $p['size'] / 2;
        $edge = $this->trayOuter($p) - $R;
        $shot = fn(float $distance): float => round($this->shot($p, $distance)['draw']);
        return ['near' => $shot($edge), 'middle' => $shot($edge + $R), 'far' => $shot($edge + 2 * $R),
                'stop' => $this->definition['catapult']['stop']];
    }

    /* ------------------------------------------------------------ STL */

    public function parts(array $p): array
    {
        $d = $this->definition;
        $t = $d['tray'];
        $g = $d['grid'];
        $r = $this->trayInner($p);
        $out = $this->trayOuter($p);
        $grid = [
            'radii' => $this->walls($p), 'wall' => $g['wall'], 'height' => $g['height'], 'bevel' => $g['bevel'], 'spoke_to' => $out - $g['gap'],
        ];
        $tray = [
            'r_in' => $r, 'rim' => $t['rim'], 'floor_t' => $t['floor'], 'rim_h' => $t['rim_h'], 'push_hole' => $t['push_hole'],
            'pivot' => $t['pivot'], 'dock_h' => $t['dock_h'], 'dock_r' => $t['dock_r'], 'stop_r' => $t['stop_r'],
            'hole_r' => $d['catapult']['peg_r'] + $p['clearance'], 'turn' => $d['catapult']['turn'],
            'foot_w' => $d['catapult']['width'] + 0.6, 'slot_w' => $g['wall'] + 2 * $g['key'],
        ];
        $catapult = $this->catapult($p);
        $piece = ['d' => $p['piece'], 'h' => $d['piece']['height'], 'chamfer' => $d['piece']['chamfer']];

        $n = fn(float $v): string => str_replace(',', '_', ParameterValidator::fmt($v));
        $size = $n($p['size']);
        $part = function (string $key, array $vars, array $min, array $max, int $euler, string $name, int $count, string $label) use ($d): array {
            $filename = "{$d['filename']}-$name.stl";
            return [
                'key'       => $key,
                'scad'      => "target/$key.scad",
                'variables' => $vars,
                'bounds'    => ['min' => $min, 'max' => $max],
                'euler'     => $euler,
                'filename'  => $filename,
                'count'     => $count,
                'cache_key' => json_encode([$d['id'], $d['version'], $key, $vars, $filename]),
                'info'      => ['label' => $label],
            ];
        };
        // Ørene på festene kan rekke utenfor kanten på de minste blinkene. Hjørnet deres er der foten stopper.
        $ear = $tray['turn'] + rad2deg(asin($tray['foot_w'] / 2 / $t['stop_r']));
        $reach = max($out, ($out + $t['pivot']) * M_SQRT1_2 + $t['stop_r'] * cos(deg2rad(max(0, $ear - 45))));
        $s = $grid['spoke_to'];
        $holes = 1 + 4 * ($p['rings'] - 1);         // ett gjennomgående hull per felt
        $b = $p['piece'] / 2;
        return [
            $part('grid', $grid, [-$s, -$s, 0], [$s, $s, $g['height']], 2 - 2 * $holes, "ringer-{$size}mm-{$p['rings']}-felt", 1, 'Ringer'),
            $part('tray', $tray, [-$reach, -$reach, 0], [$reach, $reach, $t['dock_h']], 2 - 2 * 5, "bunn-{$size}mm", 1, 'Bunn'),
            $part('catapult', $catapult, [$catapult['foot'][0], 0, 0], [$catapult['foot'][8], $catapult['tip'][1] + $catapult['tip'][2], $catapult['width']], 2,
                "katapult-{$n($p['piece'])}mm-fjaer-{$n($p['spring'])}mm", 4, 'Katapult'),
            $part('piece', $piece, [-$b, -$b, 0], [$b, $b, $piece['h']], 2, "brikke-{$n($p['piece'])}mm", 4 * $p['pieces'], 'Brikke'),
        ];
    }

    public function warnings(array $p): array
    {
        return $this->sheets($p)->build()['warnings'];
    }

    public function sheets(array $p): TargetSheets
    {
        return new TargetSheets($this, $p);
    }

    public function describe(array $p): array
    {
        $d = $this->definition;
        $c = $d['catapult'];
        $sheets = $this->sheets($p);
        $variant = $sheets->variants()[0];
        $seat = $this->catapultPoint($p, $c['taper'] + $c['length'] + $this->pieceOffset($p), $c['head_t'] / 2);
        return [
            'model'    => $d['id'],
            'version'  => $d['version'],
            'units'    => 'mm',
            'size'     => $p['size'],
            'rings'    => $p['rings'],
            'walls'    => array_map(fn($r) => round($r, 3), $this->walls($p)),
            'wall'     => $d['grid']['wall'],
            'floor'    => $d['tray']['floor'],
            'height'   => $d['grid']['height'],
            'edge'     => $this->trayOuter($p),
            'span'     => round(2 * ($this->trayOuter($p) + $this->catapult($p)['foot'][8])),
            'piece'    => ['diameter' => $p['piece'], 'height' => $d['piece']['height'], 'per_player' => $p['pieces']],
            'catapult' => [
                'width' => $c['width'], 'angle' => $c['angle'], 'seat' => [round($seat[0], 3), round($seat[1], 3)],
                'pivot' => $d['tray']['pivot'], 'turn' => $c['turn'],
                'draw' => $this->describeShots($p),
            ],
            'content'  => $p['content'],
            'seed'     => $p['seed'],
            // Feltene i første sett: ring 0 er midten.
            'cells'    => $variant['cells'],
            'sheet'    => ['width' => $p['size'], 'items' => SheetPages::outlined($sheets->sheetItems($variant))],
        ];
    }

    public function renderPdf(array $p): string
    {
        return (new MarblePdf())->render($this->sheets($p)->build()['pages'], 'Blinkspill – ark');
    }

    public function pdfFilename(array $p): string
    {
        return 'blinkspill-ark-' . self::CONTENT_SLUG[$p['content']] . '.pdf';
    }

    public function archiveName(array $p): string
    {
        return $this->definition['filename'];
    }

    public function archiveReadme(array $p, array $parts): string
    {
        return "M+ 3D – blinkspill\r\n\r\nSkriv ut:\r\n"
            . implode('', array_map(fn($part) => "  {$part['count']} × {$part['filename']}\r\n", $parts))
            . "\r\nSkriv gjerne ut brikkene i fire farger, {$p['pieces']} i hver.\r\n";
    }

    public function queryKeys(): array
    {
        return array_merge(array_keys($this->definition['parameters']), array_keys($this->definition['defaults']));
    }
}
