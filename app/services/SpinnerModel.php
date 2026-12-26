<?php
declare(strict_types=1);

/**
 * Snurrebass: validering, plassering av symboler, STL-deler og modellbeskrivelse.
 *
 * Platen ligger med midten i origo og symbolene opp. Felt 1 har kanten mot −y,
 * og feltene går med klokka sett ovenfra. Symbolene står med foten mot kanten,
 * så de kan leses når snurrebassen har lagt seg på kanten.
 */
final class SpinnerModel implements ParametricModel
{
    /** @param array<string,mixed> $definition innholdet i app/config/models/spinner_top.php */
    public function __construct(private array $definition)
    {
    }

    public static function load(string $configDir): self
    {
        return new self(require $configDir . '/models/spinner_top.php');
    }

    public function key(): string
    {
        return 'spinner';
    }

    public function definition(): array
    {
        return $this->definition;
    }

    public function schema(): array
    {
        $d = $this->definition;
        $presets = [];
        foreach (['numbers', 'letters', 'symbols'] as $content) {
            $presets[$content] = $this->preset($content, $d['parameters']['sides']['max']);
        }
        return [
            'model'      => $d['id'],
            'version'    => $d['version'],
            'parameters' => $d['parameters'],
            'contents'   => $d['contents'],
            'max_chars'  => $d['max_chars'],
            'presets'    => $presets,
            'shapes'     => array_map(fn($ch, $name) => ['char' => $ch, 'name' => $name, 'points' => SpinnerShapes::points($ch)],
                array_keys($d['shapes']), array_values($d['shapes'])),
            'defaults'   => $this->validate([]),
        ];
    }

    /** Verdiene i et ferdig innhold. @return list<string> */
    public function preset(string $content, int $n): array
    {
        return match ($content) {
            'letters' => array_slice(range('A', 'Z'), 0, $n),
            'symbols' => array_slice(array_keys($this->definition['shapes']), 0, $n),
            default   => array_map('strval', range(1, $n)),
        };
    }

    public function validate(array $input): array
    {
        $d = $this->definition;
        [$p, $errors] = ParameterValidator::numbers($d['parameters'], $input);
        foreach ($d['parameters'] as $key => $spec) {
            if (isset($p[$key])) {
                $n = ($p[$key] - $spec['min']) / $spec['step'];
                if (abs($n - round($n)) > 1e-6) {
                    $errors[] = ['field' => $key, 'message' => "{$spec['label']} må gå opp i trinn på "
                        . ParameterValidator::fmt($spec['step']) . rtrim(" {$spec['unit']}") . '.'];
                }
            }
        }
        $content = $input['content'] ?? $d['default_content'];
        if (!is_string($content) || !isset($d['contents'][$content])) {
            $errors[] = ['field' => 'content', 'message' => 'Ukjent innhold.'];
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        $p['sides'] = (int) $p['sides'];
        $p['count'] = (int) $p['count'];
        $p['content'] = $content;
        $p['values'] = $content === 'custom'
            ? $this->customValues($input['values'] ?? null, $p['sides'])
            : $this->preset($content, $p['sides']);

        $min = $d['plate']['min_symbol'];
        foreach ($this->sectors($p) as $s) {
            if ($s['size'] < $min) {
                throw new ValidationException([['field' => 'values', 'message' => 'Symbolene blir for små til å skrives ut. '
                    . 'Velg større snurrebass, færre kanter eller kortere tekst.']]);
            }
        }
        return $p;
    }

    /** @return list<string> */
    private function customValues(mixed $raw, int $n): array
    {
        if (is_string($raw)) {
            $raw = explode('|', $raw);      // i spørrestrengen
        }
        if (!is_array($raw) || !array_is_list($raw) || count($raw) !== $n) {
            throw new ValidationException([['field' => 'values', 'message' => "Skriv en verdi i hvert av de $n feltene."]]);
        }
        $out = [];
        foreach ($raw as $i => $v) {
            $no = $i + 1;
            $v = is_string($v) || is_int($v) ? (string) $v : '';
            // Nettlesere og mobiltastaturer legger ofte en fargevelger etter symbolet.
            $v = LegoText::normalize(preg_replace('/[\x{FE0E}\x{FE0F}]/u', '', $v) ?? '');
            $error = match (true) {
                $v === '' => "Felt $no er tomt.",
                isset($this->definition['shapes'][$v]) => null,
                mb_strlen($v) > $this->definition['max_chars'] => "Felt $no kan ha høyst {$this->definition['max_chars']} tegn.",
                !preg_match(LegoText::PATTERN, $v) => "Felt $no har et tegn som ikke kan brukes. Et symbol må stå alene i feltet.",
                default => null,
            };
            if ($error) {
                throw new ValidationException([['field' => 'values', 'message' => $error]]);
            }
            $out[] = $v;
        }
        return $out;
    }

    /* ------------------------------------------------------------ Geometri */

    /** Avstanden fra midten til midten av en kant. */
    public function apothem(array $p): float
    {
        return $p['size'] / 2 * cos(M_PI / $p['sides']);
    }

    /** Retningen fra midten til kanten i felt $i (radianer, mot klokka fra +x). */
    public function angle(array $p, float $i): float
    {
        return -M_PI / 2 - 2 * M_PI * $i / $p['sides'];
    }

    /** Omrisset mot klokka, flyttet $inset innover. @return list<array{float,float}> */
    public function outline(array $p, float $inset = 0.0): array
    {
        $r = $this->definition['plate']['corner'];
        $half = M_PI / $p['sides'];
        $center = ($this->apothem($p) - $r) / cos($half);
        $steps = 6;
        $pts = [];
        for ($i = 0; $i < $p['sides']; $i++) {
            $corner = -M_PI / 2 + $half + 2 * $half * $i;
            for ($k = 0; $k <= $steps; $k++) {
                $a = $corner - $half + 2 * $half * $k / $steps;
                $pts[] = [$center * cos($corner) + ($r - $inset) * cos($a), $center * sin($corner) + ($r - $inset) * sin($a)];
            }
        }
        return $pts;
    }

    /** Bredden på hullet, fra flate til flate. */
    public function holeWidth(array $p): float
    {
        return $p['pin_width'] + 2 * $p['clearance'];
    }

    /** Så nær midten kan symboler og streker begynne. */
    private function hubRadius(array $p): float
    {
        return $this->holeWidth($p) / sqrt(3) + $this->definition['plate']['hub'];
    }

    /**
     * Feltene med plassering. All tekst får samme størrelse, og alle former får samme størrelse.
     *
     *   value   teksten eller tegnet
     *   shape   true for en form
     *   script  true for skoleskrift
     *   size    høyden på store bokstaver og tall, eller diameteren på formen
     *   x, y    midten av symbolet
     *   rot     dreining mot klokka (radianer)
     *
     * @return list<array<string,mixed>>
     */
    public function sectors(array $p): array
    {
        $d = $this->definition['plate'];
        $half = M_PI / $p['sides'];
        $t = tan($half);
        $a = $this->apothem($p);
        $outer = $a - $d['edge'];
        $hub = $this->hubRadius($p);
        $margin = ($d['line'] / 2 + $d['line_gap']) / cos($half);
        $cap = $a * $d['max_symbol'];

        // Alle av samme slag deler én boks, $w ganger $h (per størrelse 1), som rommer den bredeste
        // og den høyeste. Boksen står med foten mot kanten.
        $kinds = array_map(fn($v) => isset($this->definition['shapes'][$v]) ? 'shape' : 'text', $p['values']);
        $script = $this->usesScript($p);
        $place = [];
        foreach (array_unique($kinds) as $kind) {
            $w = $h = 1.0;
            if ($kind === 'text') {
                $texts = array_filter($p['values'], fn($i) => $kinds[$i] === 'text', ARRAY_FILTER_USE_KEY);
                if ($script) {
                    $sizes = array_map(fn($v) => SchoolScript::place($v), $texts);
                    $w = max(array_column($sizes, 'w'));
                    $h = max(1.0, ...array_column($sizes, 'h'));
                } else {
                    $w = max(array_map(fn($v) => LegoText::width($v, 1.0), $texts));
                    $h = max(array_map(self::textHeight(...), $texts));
                }
            }
            $size = min($cap, ($outer - $hub) / $h, ($outer * $t - $margin) / ($w / 2 + $h * $t));
            $inner = max($hub, ($w * $size / 2 + $margin) / $t);
            // Litt nærmere kanten enn midt i det ledige rommet
            $place[$kind] = [$size, $inner + $h * $size / 2 + 0.6 * max(0.0, $outer - $h * $size - $inner)];
        }
        $out = [];
        foreach ($p['values'] as $i => $v) {
            [$size, $r] = $place[$kinds[$i]];
            $angle = $this->angle($p, $i);
            $out[] = [
                'value'  => $v,
                'shape'  => $kinds[$i] === 'shape',
                'script' => $script && $kinds[$i] === 'text',
                'size'   => $size,
                'x'      => $r * cos($angle),
                'y'      => $r * sin($angle),
                'rot'    => $angle + M_PI / 2,
            ];
        }
        return $out;
    }

    /**
     * Skoleskrift når skriften finnes og har alle tegnene i teksten. Ellers får hele platen
     * Liberation Sans, så feltene alltid har samme skrift.
     */
    public function usesScript(array $p): bool
    {
        foreach ($p['values'] as $v) {
            if (!isset($this->definition['shapes'][$v]) && !SchoolScript::covers($v)) {
                return false;
            }
        }
        return true;
    }

    /** Omrisset av teksten i et felt med skoleskrift, på plass i platen. @return list<list<array{float,float}>> */
    public function placedText(array $sector): array
    {
        [$c, $s, $k] = [cos($sector['rot']), sin($sector['rot']), $sector['size']];
        $out = [];
        foreach (SchoolScript::place($sector['value'])['at'] as [$char, $dx, $dy]) {
            foreach (SchoolScript::outline($char) as $path) {
                $out[] = array_map(fn($q) => [
                    $sector['x'] + $k * (($q[0] + $dx) * $c - ($q[1] + $dy) * $s),
                    $sector['y'] + $k * (($q[0] + $dx) * $s + ($q[1] + $dy) * $c),
                ], $path);
            }
        }
        return $out;
    }

    /** Høyden på teksten ved størrelse 1, målt i OpenSCAD og rundet opp. */
    private static function textHeight(string $v): float
    {
        return match (true) {
            (bool) preg_match('/^[0-9A-PR-ZÆ+−×÷=·:. ]+$/u', $v) => 1.05,
            (bool) preg_match('/^[0-9A-PR-ZÆ+−×÷=·:. \/]+$/u', $v) => 1.2,
            default => 1.55,        // Å, Ø, små bokstaver, komma og parentes
        };
    }

    /** Omrisset av formen i et felt, på plass i platen. @return list<array{float,float}> */
    public function placedShape(array $sector): array
    {
        [$c, $s, $r] = [cos($sector['rot']), sin($sector['rot']), $sector['size'] / 2];
        return array_map(fn($q) => [
            $sector['x'] + $r * ($q[0] * $c - $q[1] * $s),
            $sector['y'] + $r * ($q[0] * $s + $q[1] * $c),
        ], SpinnerShapes::points($sector['value']));
    }

    /** Strekene mellom feltene: [fra, til] langs linjene mot hjørnene. @return array{float,float} */
    public function lineSpan(array $p): array
    {
        return [$this->hubRadius($p), $p['size'] / 2 - $this->definition['plate']['edge'] / cos(M_PI / $p['sides'])];
    }

    /** Høyden fra bordet til undersiden av platen når snurrebassen står rett. */
    public function plateHeight(array $p): float
    {
        return round($p['pin_length'] * $this->definition['pin']['below']);
    }

    /**
     * Hvor langt stopperne når ut fra midten av pinnen. Regnet med største klaring, så den
     * samme pinnen passer når bare platen skrives ut på nytt.
     */
    public function stopReach(array $p): float
    {
        $d = $this->definition;
        $hole = $this->holeWidth(['clearance' => $d['parameters']['clearance']['max']] + $p);
        return $hole / sqrt(3) + $d['plate']['chamfer'] + $d['pin']['stop_grip'];
    }

    /** Hvor mange grader snurrebassen heller når den har lagt seg på en kant. */
    public function tilt(array $p): float
    {
        $c = $this->definition['plate']['chamfer'];
        $h = $this->plateHeight($p);
        $a = $this->apothem($p);
        return rad2deg(min(atan2($h + $c, $a), atan2($h, $a - $c)));
    }

    /** Ulike verdier og hvor mange felt hver av dem har. @return list<array{value:string,count:int}> */
    public function outcomes(array $p): array
    {
        $out = [];
        foreach (array_count_values($p['values']) as $v => $n) {
            $out[] = ['value' => (string) $v, 'count' => $n];
        }
        return $out;
    }

    /* ------------------------------------------------------------ STL */

    public function parts(array $p): array
    {
        $plate = $this->plateVariables($p);
        $reach = $this->stopReach($p);
        $pin = [
            'width'       => $p['pin_width'],
            'length'      => $p['pin_length'],
            'tip'         => $this->definition['pin']['tip'],
            'stop_at'     => $this->plateHeight($p),
            'stop_reach'  => $reach,
            'stop_length' => $this->definition['pin']['stop_length'],
        ];
        $o = $this->outline($p);
        [$x, $y] = [array_column($o, 0), array_column($o, 1)];
        $key = fn(array $vars, string $name) => json_encode([$this->definition['id'], $this->definition['version'], $vars, $name]);
        $base = $this->filename($p);
        return [[
            'key'       => 'plate',
            'scad'      => 'spinner/plate.scad',
            'variables' => $plate,
            'bounds'    => ['min' => [min($x), min($y), 0.0], 'max' => [max($x), max($y), $p['thickness'] + $this->definition['plate']['symbol']]],
            'euler'     => 0,       // ett legeme med ett gjennomgående hull
            'filename'  => "$base-plate.stl",
            'count'     => $p['count'],
            'cache_key' => $key($plate, $base),
            'info'      => ['label' => 'Snurrebass, plate'],
        ], [
            'key'       => 'pin',
            'scad'      => 'spinner/pin.scad',
            'variables' => $pin,
            'bounds'    => ['min' => [-$p['pin_length'] / 2, -$reach, 0.0], 'max' => [$p['pin_length'] / 2, $reach, $p['pin_width']]],
            'filename'  => $this->pinFilename($p),
            'count'     => $p['count'],
            'cache_key' => $key($pin, $this->pinFilename($p)),
            'info'      => ['label' => 'Snurrebass, pinne'],
        ]];
    }

    /** @return array<string,mixed> */
    private function plateVariables(array $p): array
    {
        $d = $this->definition['plate'];
        $flat = fn(array $pts): array => $pts ? array_merge(...$pts) : [];
        [$from, $to] = $this->lineSpan($p);
        $vars = [
            'outline'    => $flat($this->outline($p)),
            'inner'      => $flat($this->outline($p, $d['chamfer'])),
            'thickness'  => $p['thickness'],
            'chamfer'    => $d['chamfer'],
            'symbol_h'   => $d['symbol'],
            'hole'       => $this->holeWidth($p),
            'sides'      => $p['sides'],
            'line_w'     => $d['line'],
            'line_from'  => $from,
            'line_to'    => $to,
            'text_codes' => [], 'text_len' => [], 'text_pos' => [], 'text_size' => 5,
            'shape_len'  => [], 'shape_pts' => [],
            'glyph_size' => 5.0,
        ];
        $texts = [];
        foreach ($this->sectors($p) as $s) {
            if ($s['shape']) {
                $pts = $this->placedShape($s);
                $vars['shape_len'][] = count($pts);
                array_push($vars['shape_pts'], ...$flat($pts));
            } elseif ($s['script']) {
                $texts[] = [$s['value'], $s['x'], $s['y'], rad2deg($s['rot'])];
                $vars['glyph_size'] = $s['size'];
            } else {
                $codes = LegoText::codes($s['value']);
                $vars['text_len'][] = count($codes);
                array_push($vars['text_codes'], ...$codes);
                array_push($vars['text_pos'], $s['x'], $s['y'], rad2deg($s['rot']));
                $vars['text_size'] = $s['size'];
            }
        }
        return SchoolScript::scad($texts, $vars['glyph_size']) + $vars;
    }

    public function warnings(array $p): array
    {
        return [];
    }

    public function describe(array $p): array
    {
        $o = $this->outline($p);
        $width = fn(int $axis): float => round(max(array_column($o, $axis)) - min(array_column($o, $axis)), 2);
        $d = $this->definition;
        return [
            'model'        => $d['id'],
            'version'      => $d['version'],
            'units'        => 'mm',
            'sides'        => $p['sides'],
            'dimensions'   => ['width' => $width(0), 'depth' => $width(1), 'thickness' => $p['thickness'],
                               'height' => $p['thickness'] + $d['plate']['symbol']],
            'pin'          => ['width' => $p['pin_width'], 'length' => $p['pin_length'], 'clearance' => $p['clearance']],
            'count'        => $p['count'],
            'content'      => $p['content'],
            'values'       => $p['values'],
            'outcomes'     => $this->outcomes($p),
            // Alt over denne høyden er symboler og streker. Her byttes filamentet.
            'color_change' => $p['thickness'],
            'plate_height' => $this->plateHeight($p),
            'tilt'         => round($this->tilt($p), 3),
        ];
    }

    public function renderPdf(array $p): string
    {
        return (new SpinnerPdf($this))->render($p, (bool) ($p['_fasit'] ?? false));
    }

    public function pdfFilename(array $p): string
    {
        return $this->filename($p) . '.pdf';
    }

    public function archiveName(array $p): string
    {
        return $this->filename($p);
    }

    public function archiveReadme(array $p, array $parts): string
    {
        $t = ParameterValidator::fmt($p['thickness']);
        return "M+ 3D – snurrebass\r\n\r\nSkriv ut {$p['count']} av hver fil:\r\n"
            . implode('', array_map(fn($part) => "  {$part['filename']}\r\n", $parts))
            . "\r\nTo farger: legg inn filamentbytte ved det første laget over $t mm.\r\n";
    }

    public function queryKeys(): array
    {
        return array_merge(array_keys($this->definition['parameters']), ['content', 'values']);
    }

    /** F.eks. «mplus-snurrebass-6-kanter-50mm-tall». */
    public function filename(array $p): string
    {
        $d = $this->definition;
        return "{$d['filename']}-{$p['sides']}-kanter-" . ParameterValidator::fmt($p['size']) . 'mm-'
            . mb_strtolower($d['contents'][$p['content']]);
    }

    private function pinFilename(array $p): string
    {
        $n = fn(float $v): string => str_replace(',', '_', ParameterValidator::fmt($v));
        return "{$this->definition['filename']}-pinne-{$n($p['pin_width'])}x{$n($p['pin_length'])}mm.stl";
    }
}
