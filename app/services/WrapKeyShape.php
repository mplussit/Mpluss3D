<?php
declare(strict_types=1);

/**
 * Omrisset av regnenøkkelen, sett forfra (mm).
 *
 * x = 0 er brettekanten, håndtaket ligger mot +x. Svarsiden er +y, og
 * startsiden med snorhullet er −y. Avstandene på papiret regnes fra
 * brettelinjen midt på tykkelsen, derfor trekkes T/2 fra alle x-verdier.
 */
final class WrapKeyShape
{
    /** @param array<string,mixed> $def wrap_key.php  @param array<string,mixed> $p validerte parametere */
    public function __construct(private array $def, private array $p)
    {
    }

    /** Forholdet mellom lærerens strimmel og standardstrimmelen. */
    public function scale(): float
    {
        return $this->p['distance'] / (($this->def['blade']['notches'] - 1) * $this->def['sheet']['pitch']);
    }

    public function first(): float
    {
        return $this->def['sheet']['first'] * $this->scale();
    }

    public function pitch(): float
    {
        return $this->def['sheet']['pitch'] * $this->scale();
    }

    /** Midten av hakkene på platen. @return list<float> */
    public function notchX(): array
    {
        $x0 = $this->first() - $this->p['thickness'] / 2;
        return array_map(fn(int $i): float => $x0 + $i * $this->pitch(), range(0, $this->def['blade']['notches'] - 1));
    }

    /** Der uttrykkene står på papiret, fra brettelinjen. @return list<float> */
    public function paperX(): array
    {
        return array_map(fn(float $x): float => $x + $this->p['thickness'] / 2, $this->notchX());
    }

    public function notchWidth(): float
    {
        return $this->p['cord'] + $this->def['blade']['slack'];
    }

    public function strapX(): float
    {
        return $this->def['blade']['strap'] * $this->scale() - $this->p['thickness'] / 2;
    }

    /** Der håndtaket starter. */
    public function handleX(): float
    {
        return $this->def['blade']['end'] * $this->scale() - $this->p['thickness'] / 2;
    }

    /** @return array{x:float,y:float,d:float} */
    public function cordHole(): array
    {
        $lug = $this->def['lug'];
        return [
            'x' => $this->notchX()[0] - $lug['before_first'],
            'y' => -$lug['y'],
            'd' => max($lug['min_hole'], $this->p['cord'] + $lug['hole_slack']),
        ];
    }

    /** @return array{x:float,y:float,d:float} */
    public function fingerHole(): array
    {
        return ['x' => $this->handleX() + $this->def['handles'][$this->p['handle']]['hole'], 'y' => 0.0, 'd' => $this->def['finger_hole']];
    }

    /** Hele omrisset, mot klokka. @return list<array{float,float}> */
    public function outline(): array
    {
        $top = $this->side();
        $points = array_map(fn($q) => [$q[0], -$q[1]], $this->withLug($top));   // startsiden, mot høyre
        $points = array_merge($points, array_reverse($this->handle()));         // håndtaket, nedenfra og opp
        $points = array_merge($points, array_reverse($top));                    // svarsiden, mot venstre
        $out = [];
        foreach ($points as [$x, $y]) {
            $q = [round($x, 4), round($y, 4)];
            $last = end($out);
            if ($last === false || hypot($q[0] - $last[0], $q[1] - $last[1]) > 0.005) {
                $out[] = $q;
            }
        }
        return $out;
    }

    /** Én langside: punkter [x, avstand fra midten] fra brettekanten til håndtaket. */
    private function side(): array
    {
        $b = $this->def['blade'];
        $xs = $this->notchX();
        $w = $this->notchWidth();
        $last = count($xs) - 1;
        $pts = self::arc($b['end_corner'], $b['edge'] - $b['end_corner'], $b['end_corner'], 180, 90, 6);
        foreach (array_reverse($this->outerFlank()) as [$dx, $h]) {
            $pts[] = [$xs[0] - $dx, $h];
        }
        foreach ($xs as $i => $x) {
            $pts[] = [$x - $w / 2, $b['bottom']];
            $pts[] = [$x + $w / 2, $b['bottom']];
            if ($i < $last) {
                array_push($pts, ...$this->tooth($x, $xs[$i + 1]));
            }
        }
        foreach ($this->outerFlank() as [$dx, $h]) {
            $pts[] = [$xs[$last] + $dx, $h];
        }
        // Spor til strikk
        $r = $b['corner'];
        $x1 = $this->strapX() - $b['strap_width'] / 2;
        $x2 = $this->strapX() + $b['strap_width'] / 2;
        array_push($pts, ...self::arc($x1 - $r, $b['edge'] - $r, $r, 90, 0, 4));
        $pts[] = [$x1, $b['edge'] - $b['strap_depth']];
        $pts[] = [$x2, $b['edge'] - $b['strap_depth']];
        array_push($pts, ...self::arc($x2 + $r, $b['edge'] - $r, $r, 180, 90, 4));
        return $pts;
    }

    /** Tannen mellom to hakk (uten punktene i hakkbunnen). */
    private function tooth(float $left, float $right): array
    {
        $b = $this->def['blade'];
        $mid = ($left + $right) / 2;
        $a = ($right - $left - $this->notchWidth()) / 2;
        if ($this->p['notch'] === 'sawtooth') {
            $deg = rad2deg($this->flankAngle()) + 90;
            return self::arc($mid, $b['tip'] - $b['tip_radius'], $b['tip_radius'], $deg, 180 - $deg, 8);
        }
        if ($this->p['notch'] === 'round') {
            $h = $b['tip'] - $b['bottom'] - 2.0;     // 2 mm loddrett slisse, så en halv ellipse
            $out = [];
            for ($i = 0; $i <= 16; $i++) {
                $t = M_PI * (1 - $i / 16);
                $out[] = [$mid + $a * cos($t), $b['tip'] - $h + $h * sin($t)];
            }
            return $out;
        }
        $r = $b['corner'];
        return array_merge(
            self::arc($mid - $a + $r, $b['edge'] - $r, $r, 180, 90, 4),
            self::arc($mid + $a - $r, $b['edge'] - $r, $r, 90, 0, 4)
        );
    }

    /** Fra hakkbunnen og utover til kanten, utenfor hakk 1 og 10: [avstand fra hakkets midte, høyde]. */
    private function outerFlank(): array
    {
        $b = $this->def['blade'];
        $w = $this->notchWidth();
        if ($this->p['notch'] === 'sawtooth') {
            return [[$w / 2 + ($b['edge'] - $b['bottom']) / tan($this->flankAngle()), $b['edge']]];
        }
        $r = $b['corner'];
        return self::arc($w / 2 + $r, $b['edge'] - $r, $r, 180, 90, 4);
    }

    /** Vinkelen på flanken i en sagtann: linjen fra hakkbunnen som tangerer den runde spissen. */
    private function flankAngle(): float
    {
        $b = $this->def['blade'];
        $dx = ($this->pitch() - $this->notchWidth()) / 2;
        $dy = $b['tip'] - $b['tip_radius'] - $b['bottom'];
        return atan2($dy, $dx) + asin($b['tip_radius'] / hypot($dx, $dy));
    }

    /** Legger utstikkeren med snorhullet på en langside. */
    private function withLug(array $side): array
    {
        $r = $this->def['lug']['radius'];
        $cx = $this->cordHole()['x'];
        $cy = $this->def['lug']['y'];
        $hits = [];
        for ($i = 0; $i + 1 < count($side); $i++) {
            [$ax, $ay] = $side[$i];
            [$dx, $dy] = [$side[$i + 1][0] - $ax, $side[$i + 1][1] - $ay];
            [$fx, $fy] = [$ax - $cx, $ay - $cy];
            $A = $dx * $dx + $dy * $dy;
            $B = 2 * ($fx * $dx + $fy * $dy);
            $D = $B * $B - 4 * $A * ($fx * $fx + $fy * $fy - $r * $r);
            if ($A < 1e-12 || $D < 0) {
                continue;
            }
            foreach ([-1, 1] as $sign) {
                $t = (-$B + $sign * sqrt($D)) / (2 * $A);
                if ($t >= 0 && $t < 1) {
                    $hits[] = [$i, $ax + $t * $dx, $ay + $t * $dy];
                }
            }
        }
        $in = $hits[0];
        $out = $hits[count($hits) - 1];
        $a0 = fmod(rad2deg(atan2($in[2] - $cy, $in[1] - $cx)) + 360, 360);
        $a1 = rad2deg(atan2($out[2] - $cy, $out[1] - $cx));
        return array_merge(
            array_slice($side, 0, $in[0] + 1),
            self::arc($cx, $cy, $r, $a0, 90, 12),
            array_slice(self::arc($cx, $cy, $r, 90, $a1, 12), 1),
            array_slice($side, $out[0] + 1)
        );
    }

    /** Håndtaket, fra svarsiden (+y) rundt til startsiden (−y). */
    private function handle(): array
    {
        $h = $this->def['handles'][$this->p['handle']];
        $edge = $this->def['blade']['edge'];
        $x = $this->handleX();
        if (isset($h['radius'])) {
            // Sirkel, med en liten innvendig avrunding mot bladet
            $cx = $x + $h['center'];
            $fy = $edge + $h['fillet'];
            $fx = $cx - sqrt(($h['radius'] + $h['fillet']) ** 2 - $fy ** 2);
            $deg = rad2deg(atan2($fy, $cx - $fx));
            return array_merge(
                self::arc($fx, $fy, $h['fillet'], -90, -$deg, 6),
                array_slice(self::arc($cx, 0, $h['radius'], 180 - $deg, $deg - 180, 96), 1, -1),
                self::arc($fx, -$fy, $h['fillet'], $deg, 90, 6)
            );
        }
        $r = $h['corner'];
        $end = $x + $h['length'];
        return array_merge(
            self::arc($end - $r, $edge - $r, $r, 90, 0, 16),
            self::arc($end - $r, -$edge + $r, $r, 0, -90, 16)
        );
    }

    /** Punkter på en bue, fra og med $from til og med $to (grader). */
    private static function arc(float $cx, float $cy, float $r, float $from, float $to, int $segments): array
    {
        $out = [];
        for ($i = 0; $i <= $segments; $i++) {
            $a = deg2rad($from + ($to - $from) * $i / $segments);
            $out[] = [$cx + $r * cos($a), $cy + $r * sin($a)];
        }
        return $out;
    }
}
