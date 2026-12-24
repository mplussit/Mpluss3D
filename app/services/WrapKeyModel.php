<?php
declare(strict_types=1);

/**
 * Regnenøkkel: validering, STL-del og modellbeskrivelse.
 * Oppgavene skrives ut fra M+ (S389 og S389C). PDF-en er en veiledning med teststrimmel.
 */
final class WrapKeyModel implements ParametricModel
{
    /** @param array<string,mixed> $definition innholdet i app/config/models/wrap_key.php */
    public function __construct(private array $definition)
    {
    }

    public static function load(string $configDir): self
    {
        return new self(require $configDir . '/models/wrap_key.php');
    }

    public function key(): string
    {
        return 'wrapkey';
    }

    public function definition(): array
    {
        return $this->definition;
    }

    public function schema(): array
    {
        $d = $this->definition;
        return [
            'model'      => $d['id'],
            'version'    => $d['version'],
            'parameters' => $d['parameters'],
            'notches'    => $d['notches'],
            'handles'    => array_map(fn($h) => $h['label'], $d['handles']),
            'defaults'   => $this->validate([]),
        ];
    }

    public function validate(array $input): array
    {
        $specs = $this->definition['parameters'];
        [$p, $errors] = ParameterValidator::numbers($specs, $input);
        $steps = ['thickness' => 'et helt antall millimeter', 'cord' => 'delelig med 0,5 mm', 'count' => 'et helt tall'];
        foreach ($steps as $key => $what) {
            if (isset($p[$key])) {
                $n = $p[$key] / $specs[$key]['step'];
                if (abs($n - round($n)) > 1e-9) {
                    $errors[] = ['field' => $key, 'message' => "{$specs[$key]['label']} må være $what."];
                }
            }
        }
        $choices = [
            'notch'  => [$this->definition['notches'], $this->definition['default_notch'], 'Ukjent hakkform.'],
            'handle' => [$this->definition['handles'], $this->definition['default_handle'], 'Ukjent håndtak.'],
        ];
        foreach ($choices as $key => [$options, $default, $message]) {
            $v = $input[$key] ?? $default;
            if (!is_string($v) || !isset($options[$v])) {
                $errors[] = ['field' => $key, 'message' => $message];
                continue;
            }
            $p[$key] = $v;
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        $p['count'] = (int) $p['count'];
        return $p;
    }

    public function shape(array $p): WrapKeyShape
    {
        return new WrapKeyShape($this->definition, $p);
    }

    public function parts(array $p): array
    {
        $vars = $this->scadVariables($p);
        return [[
            'key'       => 'key',
            'scad'      => $this->definition['scad'],
            'variables' => $vars,
            'bounds'    => $this->bounds($p),
            'euler'     => -2,      // ett legeme med to gjennomgående hull
            'filename'  => $this->filename($p) . '.stl',
            'count'     => $p['count'],
            'cache_key' => json_encode([$this->definition['id'], $this->definition['version'], $vars, $this->filename($p)]),
            'info'      => [],
        ]];
    }

    /** @return array<string,mixed> */
    public function scadVariables(array $p): array
    {
        $shape = $this->shape($p);
        $cord = $shape->cordHole();
        $finger = $shape->fingerHole();
        return [
            'outline'   => array_merge(...$shape->outline()),
            'thickness' => $p['thickness'],
            'chamfer'   => $this->definition['blade']['chamfer'],
            'cord_x'    => $cord['x'],
            'cord_y'    => $cord['y'],
            'cord_d'    => $cord['d'],
            'finger_x'  => $finger['x'],
            'finger_y'  => $finger['y'],
            'finger_d'  => $finger['d'],
        ];
    }

    public function bounds(array $p): array
    {
        $o = $this->shape($p)->outline();
        $x = array_column($o, 0);
        $y = array_column($o, 1);
        return ['min' => [min($x), min($y), 0.0], 'max' => [max($x), max($y), $p['thickness']]];
    }

    /** Om nøkkelen får plass, avhenger av byggeplaten læreren har valgt. Det sjekkes i nettleseren. */
    public function warnings(array $p): array
    {
        return [];
    }

    public function describe(array $p): array
    {
        $shape = $this->shape($p);
        $b = $this->bounds($p);
        return [
            'model'      => $this->definition['id'],
            'version'    => $this->definition['version'],
            'units'      => 'mm',
            'dimensions' => [
                'length'    => round($b['max'][0] - $b['min'][0], 2),
                'width'     => round($b['max'][1] - $b['min'][1], 2),
                'thickness' => $p['thickness'],
            ],
            'notch'       => $p['notch'],
            'handle'      => $p['handle'],
            'cord'        => $p['cord'],
            'count'       => $p['count'],
            'notch_x'     => array_map(fn($x) => round($x, 4), $shape->notchX()),
            'notch_y'     => $this->definition['blade']['bottom'],
            'strap_x'     => round($shape->strapX(), 4),
            'cord_hole'   => $shape->cordHole(),
            'finger_hole' => $shape->fingerHole(),
            'paper'       => [
                'first' => round($shape->first(), 4),
                'pitch' => round($shape->pitch(), 4),
                'width' => $this->definition['sheet']['width'],
                'half'  => $this->definition['sheet']['half'],
            ],
        ];
    }

    public function renderPdf(array $p): string
    {
        return (new WrapKeyPdf($this))->render($p);
    }

    public function pdfFilename(array $p): string
    {
        return $this->definition['filename'] . '-veiledning.pdf';
    }

    public function archiveName(array $p): string
    {
        return $this->filename($p);
    }

    public function archiveReadme(array $p, array $parts): string
    {
        return "M+ 3D – regnenøkkel\r\n\r\nSkriv ut {$p['count']} eksemplar av {$parts[0]['filename']}.\r\n";
    }

    public function queryKeys(): array
    {
        return array_merge(array_keys($this->definition['parameters']), ['notch', 'handle']);
    }

    /** F.eks. «mplus-regnenokkel-runde-kort-4mm-snor1_5». */
    public function filename(array $p): string
    {
        $d = $this->definition;
        $n = fn(float $v): string => str_replace(',', '_', ParameterValidator::fmt($v));
        $name = $d['filename'] . '-' . mb_strtolower($d['notches'][$p['notch']] . '-' . $d['handles'][$p['handle']]['label'])
            . '-' . $n($p['thickness']) . 'mm-snor' . $n($p['cord']);
        return $p['distance'] === (float) $d['parameters']['distance']['default'] ? $name : $name . '-avstand' . $n($p['distance']);
    }
}
