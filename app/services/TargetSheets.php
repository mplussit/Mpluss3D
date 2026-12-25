<?php
declare(strict_types=1);

/**
 * Blinkspill: innholdet i feltene og sidene i PDF-en.
 *
 *   Veiledning     utskrift, montering og spilleregler (én gang)
 *   Blinkark       det runde arket i 1:1, som ligger under ringene
 *   Poengskjema    antall treff ganger poeng, og summen av runden
 *   Oppgaver       regn ut poengene, og finn feltene som gir summen
 *
 * De tre siste lages for hvert sett. Alt er deterministisk: samme valg og samme frø gir
 * samme ark. Arket har egne koordinater med øvre venstre hjørne i (0, 0), så 3D-visningen
 * bruker de samme elementene som teksturen.
 */
final class TargetSheets extends SheetPages
{
    /** Fargene i feltene, fra midten og ut. */
    private const TINTS = ['#ffd98a', '#ffe3d3', '#e3f1e6', '#e0ecf7', '#f3efe7'];

    private array $def;

    public function __construct(private TargetModel $model, private array $p)
    {
        parent::__construct(!empty($p['_fasit']));
        $this->def = $model->definition();
    }

    protected function kicker(): string
    {
        return 'M+ 3D  ·  BLINKSPILL';
    }

    protected function footerText(): string
    {
        return "M+ 3D · Blinkspill · {$this->def['contents'][$this->p['content']]} · ark " . ParameterValidator::fmt($this->p['size'])
            . " mm · {$this->p['rings']} felt · frø {$this->p['seed']}";
    }

    /** Alle feltene i en ring gir like mange poeng. */
    private function sameInRing(): bool
    {
        return in_array($this->p['content'], ['numbers', 'custom'], true);
    }

    /* ================================================================ Innhold */

    /**
     * Innholdet for alle settene. Et felt («cell») har ring (0 = midten), q (0–3, eller null i
     * midten), label (det som står på arket), value (poengene) og op ('', '+' eller '*').
     * @return list<array{number:int, cells:list<array>, calc:list<array>, find:list<array>}>
     */
    public function variants(): array
    {
        $out = [];
        for ($v = 1; $v <= $this->p['variants']; $v++) {
            $rng = new MarbleRandom(crc32($this->p['seed'] . ':' . $v));
            $cells = $this->cells($rng);
            $out[] = [
                'number' => $v,
                'cells'  => $cells,
                'calc'   => $this->p['task_calc'] ? $this->calcTasks($rng, $cells) : [],
                'find'   => $this->p['task_find'] ? $this->findTasks($rng, $cells) : [],
            ];
        }
        return $out;
    }

    /** @return list<array{ring:int, q:?int, label:string, value:int, op:string}> */
    private function cells(MarbleRandom $rng): array
    {
        $p = $this->p;
        $n = $p['rings'];
        $slots = [[0, null]];
        for ($ring = 1; $ring < $n; $ring++) {
            for ($q = 0; $q < 4; $q++) {
                $slots[] = [$ring, $q];
            }
        }
        if ($p['content'] === 'expressions') {
            // Størst svar nærmest midten
            $list = $this->expressions($rng, count($slots));
            usort($list, fn($a, $b) => $b['value'] <=> $a['value']);
            return array_map(fn($slot, $e) => ['ring' => $slot[0], 'q' => $slot[1]] + $e, $slots, $list);
        }
        if ($p['content'] === 'custom') {
            $values = $p['values'];
        } else {
            $values = $this->draw($rng, $n, $p['num_min'], $p['num_max']);
            rsort($values);
        }
        $factors = $p['content'] === 'factors' ? $this->draw($rng, 4, 1, $p['factor_max']) : null;
        return array_map(function (array $slot) use ($values, $factors): array {
            [$ring, $q] = $slot;
            $v = $values[$ring];
            $cell = ['ring' => $ring, 'q' => $q, 'label' => (string) $v, 'value' => $v, 'op' => ''];
            if ($factors) {
                $factor = $q === null ? max($factors) : $factors[$q];       // midten gir alltid mest
                $cell = ['label' => "$factor × $v", 'value' => $factor * $v, 'op' => '*'] + $cell;
            }
            return $cell;
        }, $slots);
    }

    /** $n ulike tall fra [min, max] i tilfeldig rekkefølge. @return list<int> */
    private function draw(MarbleRandom $rng, int $n, int $min, int $max): array
    {
        $pool = range($min, $max);
        $rng->shuffle($pool);
        return array_slice($pool, 0, $n);
    }

    /** Ulike regnestykker, helst med ulike svar. @return list<array{label:string, value:int, op:string}> */
    private function expressions(MarbleRandom $rng, int $n): array
    {
        $max = $this->p['expr_max'];
        $low = $max > 10 ? 2 : 1;       // 1 × n bare når det ellers blir for få stykker
        $out = $seen = $answers = [];
        for ($tries = 0; count($out) < $n && $tries < 5000; $tries++) {
            $op = $this->p['ops'][count($out) % count($this->p['ops'])];       // like mange av hver regneart
            if ($op === '+') {
                $a = $rng->int(1, $max - 1);
                $b = $rng->int(1, $max - $a);
                $value = $a + $b;
            } else {
                $a = $rng->int($low, min(10, intdiv($max, $low)));
                $b = $rng->int($low, min(10, intdiv($max, $a)));
                $value = $a * $b;
            }
            $label = "$a " . self::opSign($op) . " $b";
            if (isset($seen[$label]) || (isset($answers[$value]) && $tries < 1000)) {
                continue;
            }
            $seen[$label] = $answers[$value] = true;
            $out[] = ['label' => $label, 'value' => $value, 'op' => $op];
        }
        return $out;
    }

    /**
     * «Regn ut poengene». Tall: antall treff i hver ring. Gange og regnestykker: feltene brikkene
     * ligger i.
     */
    private function calcTasks(MarbleRandom $rng, array $cells): array
    {
        $rings = $this->p['rings'];
        $out = $seen = [];
        for ($tries = 0; count($out) < $this->p['calc_count'] && $tries < 500; $tries++) {
            if ($this->sameInRing()) {
                $hits = array_fill(0, $rings, 0);
                for ($i = 0; $i < $this->p['pieces']; $i++) {
                    $ring = $rng->int(0, $rings - 1);
                    if ($ring === 0 && $hits[0] >= 2) {
                        $ring = $rng->int(1, $rings - 1);       // bare plass til to brikker i midten av tegningen
                    }
                    $hits[$ring]++;
                }
                // Minst to like treff, så det blir noe å gange
                if (max($hits) < 2) {
                    continue;
                }
                $values = $this->ringValues($cells);
                $task = ['hits' => $hits, 'answer' => array_sum(array_map(fn($h, $v) => $h * $v, $hits, $values))];
            } else {
                $idx = range(0, count($cells) - 1);
                $rng->shuffle($idx);
                $idx = array_slice($idx, 0, min(4, $this->p['pieces']));
                $task = ['cells' => $idx, 'answer' => array_sum(array_map(fn($i) => $cells[$i]['value'], $idx))];
            }
            $key = json_encode($task);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $task['slots'] = $rng->int(0, 7);
                $out[] = $task;
            }
        }
        return $out;
    }

    /** Poengene i hver ring, fra midten og ut (når alle feltene i en ring er like). @return list<int> */
    private function ringValues(array $cells): array
    {
        $values = [];
        foreach ($cells as $c) {
            $values[$c['ring']] = $c['value'];
        }
        return $values;
    }

    /** «Brikkene ga t poeng. Hvor landet de?» Flere brikker kan ligge i samme felt. */
    private function findTasks(MarbleRandom $rng, array $cells): array
    {
        $values = array_values(array_unique(array_column($cells, 'value')));
        sort($values);
        $k = $this->p['find_size'];
        // Valg med gjentak: trekk k av n + k − 1 og flytt nummer i tilbake med i.
        $combos = array_map(fn($c) => array_map(fn($i, $x) => $values[$x - $i], array_keys($c), $c),
            self::combinations(count($values) + $k - 1, $k));
        $bySum = [];
        foreach ($combos as $c) {
            $bySum[array_sum($c)][] = array_reverse($c);
        }
        $sums = array_keys($bySum);
        $rng->shuffle($sums);
        // Oppgaver med få løsninger først, så fasiten blir oversiktlig
        usort($sums, fn($a, $b) => intdiv(count($bySum[$a]) - 1, 3) <=> intdiv(count($bySum[$b]) - 1, 3));
        $sums = array_slice($sums, 0, $this->p['find_count']);
        if (count($sums) < $this->p['find_count']) {
            $this->warnings['find'] = 'Tallene gir for få ulike summer til alle «Finn treffene»-oppgavene. Arket har færre oppgaver.';
        }
        return array_map(fn($t) => ['target' => $t, 'solutions' => $bySum[$t]], $sums);
    }

    /* ================================================================== Sider */

    /** @return array{pages:list<array>, variants:list<array>, warnings:list<string>} */
    public function build(): array
    {
        $this->pages = [];
        $this->orient(true);
        $variants = $this->variants();
        $this->guidePage();
        foreach ($variants as $v) {
            $num = count($variants) > 1 ? $v['number'] : null;
            $this->targetPage($v, $num);
            if ($this->p['task_score']) {
                $this->scorePage($v, $num);
            }
            if ($v['calc'] || $v['find']) {
                $this->taskPages($v, $num);
            }
        }
        $this->numberPages();
        return ['pages' => $this->pages, 'variants' => $variants, 'warnings' => array_values($this->warnings)];
    }

    /* ------------------------------------------------------------- Blinkark */

    private function targetPage(array $v, ?int $num): void
    {
        [$items] = $this->header('Blinkark', $num, '');
        $D = $this->p['size'];
        $R = $D / 2;
        $f = ParameterValidator::fmt($D);
        $y = 40.0;
        foreach (["Skriv ut i 100 %", '(faktisk størrelse).', "Klipp langs den ytterste", "sirkelen ($f mm).", '',
                  'Legg arket i bunnen med', 'strekene mot sporene,', 'og ringene oppå.'] as $line) {
            if ($line !== '') {
                $items[] = $this->text(self::M, $y, $line, 2.9, false, self::INK2);
            }
            $y += $line === '' ? 2.5 : 4.3;
        }
        $items[] = ['k' => 'group', 'm' => [1, 0, 0, 1, $this->pw / 2 - $R, $this->ph / 2 - $R], 'items' => $this->sheetItems($v)];

        // Kontrollinje på 100 mm, loddrett til høyre
        $x = $this->pw - self::M - 6;
        $y0 = $this->ph / 2 - 50;
        $items[] = ['k' => 'line', 'x1' => $x, 'y1' => $y0, 'x2' => $x, 'y2' => $y0 + 100, 's' => self::INK, 'lw' => 0.2];
        for ($mm = 0; $mm <= 100; $mm += 5) {
            $items[] = ['k' => 'line', 'x1' => $x, 'y1' => $y0 + $mm, 'x2' => $x + ($mm % 10 ? 1.8 : 3.0), 'y2' => $y0 + $mm, 's' => self::INK, 'lw' => 0.2];
        }
        foreach (['Kontroll: skal være', 'nøyaktig 100 mm'] as $i => $line) {
            $items[] = $this->text($this->pw - self::M, $y0 + 106 + 4 * $i, $line, 2.5, false, self::INK2, 'R');
        }
        $this->addPage('target', 'Blinkark' . ($num ? " $num" : ''), $num, $items);
    }

    /** Selve arket: øvre venstre hjørne i (0, 0), diameter som i innstillingene. */
    public function sheetItems(array $v): array
    {
        $n = $this->p['rings'];
        $R = $this->p['size'] / 2;
        $w = $this->model->ringWidth($this->p);
        $items = [];
        for ($ring = $n - 1; $ring >= 0; $ring--) {
            $items[] = ['k' => 'circle', 'x' => $R, 'y' => $R, 'r' => ($ring + 1) * $w, 'f' => self::TINTS[$ring],
                        's' => $ring === $n - 1 ? self::INK2 : '#b9b2a4', 'lw' => 0.2];
        }
        for ($q = 0; $q < 4; $q++) {
            [$c, $s] = [cos(M_PI / 4 + $q * M_PI / 2), sin(M_PI / 4 + $q * M_PI / 2)];
            $items[] = ['k' => 'line', 'x1' => $R + $w * $c, 'y1' => $R + $w * $s, 'x2' => $R + $R * $c, 'y2' => $R + $R * $s, 's' => '#b9b2a4', 'lw' => 0.2];
        }
        $size = $this->labelSize($v['cells']);
        foreach ($v['cells'] as $cell) {
            if ($cell['q'] === null) {
                array_push($items, ...$this->label($cell['label'], $R, $R, min(1.6 * $size, $this->centerSize($cell['label']))));
                continue;
            }
            // Teksten står med foten ut mot spilleren på den siden.
            $a = $cell['q'] * M_PI / 2;
            $r = ($cell['ring'] + 0.5) * $w;
            $items[] = ['k' => 'group', 'm' => [cos($a), -sin($a), sin($a), cos($a), $R + $r * sin($a), $R + $r * cos($a)],
                        'items' => $this->label($cell['label'], 0, 0, $size)];
        }
        return $items;
    }

    /** Blir teksten til noe annet når den leses opp ned (6, 66, 6 × 6 …)? */
    public static function flips(string $s): bool
    {
        $s = strtr($s, ['×' => '*', ' ' => '']);
        return (bool) preg_match('/^[01689*+]*[69][01689*+]*$/', $s) && strrev(strtr($s, '69', '96')) !== $s;
    }

    /** Tekst midt i (x, y). Arket leses fra fire sider, så tekster som kan leses opp ned, får strek under. */
    private function label(string $s, float $x, float $y, float $size): array
    {
        $items = [$this->text($x, $y + 0.359 * $size, $s, $size, true, self::INK, 'C')];
        if (self::flips($s)) {
            $half = $this->tw($s, $size, true) * 0.42;
            $items[] = ['k' => 'line', 'x1' => $x - $half, 'y1' => $y + 0.49 * $size, 'x2' => $x + $half, 'y2' => $y + 0.49 * $size,
                        's' => self::INK, 'lw' => 0.06 * $size];
        }
        return $items;
    }

    /** Største tekst (mm) som får plass mellom veggene i alle feltene utenfor midten. */
    public function labelSize(array $cells): float
    {
        $w = $this->model->ringWidth($this->p);
        $margin = 2.0;                          // halve veggen (0,8) og litt luft
        for ($size = 11.0; $size > 1.5; $size -= 0.1) {
            $fits = true;
            foreach ($cells as $c) {
                if ($c['q'] === null) {
                    continue;
                }
                $r = ($c['ring'] + 0.5) * $w;
                $half = $this->tw($c['label'], $size, true) / 2;
                [$in, $out] = [$r - 0.36 * $size, $r + 0.5 * $size];        // over og under teksten (med strek)
                $fits = $fits && $in >= $c['ring'] * $w + $margin && hypot($half, $out) <= ($c['ring'] + 1) * $w - $margin
                    && ($in - $half) / M_SQRT2 >= $margin;                  // ekene
            }
            if ($fits) {
                return round($size, 1);
            }
        }
        $this->warnings['small'] = 'Noen av tekstene i feltene blir små.';
        return 1.5;
    }

    private function centerSize(string $label): float
    {
        $r = $this->model->ringWidth($this->p) - 2.0;
        return $r / hypot($this->tw($label, 1.0, true) / 2, 0.5);
    }

    /* ---------------------------------------------------------- Poengskjema */

    private function scorePage(array $v, ?int $num): void
    {
        [$items, $y] = $this->header('Poengskjema', $num, $this->sameInRing()
            ? "Skyt {$this->p['pieces']} brikker i hver runde. Skriv hvor mange brikker som ligger i hvert felt, gang med poengene, og legg sammen."
            : "Skyt {$this->p['pieces']} brikker i hver runde. Skriv regnestykket i feltet hver brikke ligger i, regn ut poengene, og legg sammen.");
        array_push($items, ...$this->nameField());
        $W = $this->pw - 2 * self::M;
        $end = $this->bottom() - 12;            // plass til «Til sammen»
        if ($this->sameInRing()) {
            $values = $this->ringValues($v['cells']);
            $gapY = 7.0;
            $h = ($end - $y - $gapY) / 2;
            $w = ($W - 12) / 2;
            for ($i = 0; $i < 4; $i++) {
                array_push($items, ...$this->hitTable(self::M + ($i % 2) * ($w + 12), $y + intdiv($i, 2) * ($h + $gapY), $w, $h,
                    'Runde ' . ($i + 1), $values, null));
            }
        } else {
            $w = ($W - 16) / 3;
            for ($i = 0; $i < 3; $i++) {
                array_push($items, ...$this->pieceTable(self::M + $i * ($w + 8), $y, $w, $end - $y, 'Runde ' . ($i + 1)));
            }
        }
        $items[] = $this->text(self::M, $this->bottom(), 'Alle rundene til sammen:', 4.2, true, self::INK);
        $items[] = ['k' => 'rect', 'x' => self::M + 56, 'y' => $this->bottom() - 6, 'w' => 34, 'h' => 9, 's' => self::INK, 'lw' => 0.4];
        $this->addPage('score', 'Poengskjema' . ($num ? " $num" : ''), $num, $items);
    }

    /**
     * Én rad per ring fra midten og ut: [ ] × 10 = [ ], og summen nederst.
     * $hits er antall treff i en oppgave. Da fylles svarene inn i fasiten.
     */
    private function hitTable(float $x, float $y, float $w, float $h, ?string $title, array $values, ?array $hits): array
    {
        $items = [];
        if ($title !== null) {
            $items[] = $this->text($x, $y + 3.6, $title, 4.0, true, self::INK);
            $y += 6;
            $h -= 6;
        }
        $rh = $h / (count($values) + 1);
        $bh = min(9.0, $rh - 1.4);
        $fs = min(5.0, $bh * 0.72);
        $bw = min(28.0, $w * 0.24);
        $xTimes = $x + $bh + 3;
        $cx = $xTimes + $bw + 1.5;
        $labelW = max(array_map(fn($v) => $this->tw("× $v", $fs, true), $values));
        $xEq = $cx + $labelW + 2.5;
        $xAns = $xEq + 5.5;
        foreach ($values as $ring => $v) {
            $mid = $y + ($ring + 0.5) * $rh;
            $r = $bh / 2;
            $items[] = ['k' => 'circle', 'x' => $x + $r, 'y' => $mid, 'r' => $r, 'f' => self::TINTS[$ring], 's' => self::INK2, 'lw' => 0.2];
            $s = min(0.62 * $bh, 1.5 * $r / $this->tw((string) $v, 1.0, true));
            $items[] = $this->text($x + $r, $mid + 0.359 * $s, (string) $v, $s, true, self::INK, 'C');
            $items[] = ['k' => 'rect', 'x' => $xTimes, 'y' => $mid - $bh / 2, 'w' => $bw, 'h' => $bh, 's' => self::INK2, 'lw' => 0.25];
            $items[] = $this->text($cx, $mid + 0.359 * $fs, "× $v", $fs, true, self::INK);
            $items[] = $this->text($xEq, $mid + 0.359 * $fs, '=', $fs, true, self::INK);
            $items[] = ['k' => 'rect', 'x' => $xAns, 'y' => $mid - $bh / 2, 'w' => $bw, 'h' => $bh, 's' => self::INK2, 'lw' => 0.25];
            if ($hits !== null) {
                array_push($items, ...$this->answer($xTimes + $bw / 2, $mid, (string) $hits[$ring], $fs, $bw - 2));
                array_push($items, ...$this->answer($xAns + $bw / 2, $mid, (string) ($hits[$ring] * $v), $fs, $bw - 2));
            }
        }
        $mid = $y + (count($values) + 0.5) * $rh;
        $items[] = $this->text($xAns - 2, $mid + 0.359 * $fs, 'Sum', $fs, true, self::INK, 'R');
        $items[] = ['k' => 'rect', 'x' => $xAns, 'y' => $mid - $bh / 2, 'w' => $bw, 'h' => $bh, 's' => self::INK, 'lw' => 0.5];
        if ($hits !== null) {
            $sum = array_sum(array_map(fn($k, $v) => $k * $v, $hits, $values));
            array_push($items, ...$this->answer($xAns + $bw / 2, $mid, (string) $sum, $fs, $bw - 2));
        }
        return $items;
    }

    /** Én rad per brikke: regnestykket i feltet og poengene. */
    private function pieceTable(float $x, float $y, float $w, float $h, string $title): array
    {
        $n = $this->p['pieces'];
        $items = [$this->text($x, $y + 3.6, $title, 4.0, true, self::INK)];
        $y += 6;
        $rh = min(13.0, ($h - 6) / ($n + 2));
        $cols = [['Brikke', 0.0], ['Regnestykke', 0.2], ['Poeng', 0.7]];
        $items[] = ['k' => 'rect', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $rh, 'f' => self::SOFT];
        foreach ($cols as [$name, $at]) {
            $items[] = $this->text($x + $at * $w + 2, $y + $rh / 2 + 1.1, $name, 3.1, true, self::INK);
        }
        $sumY = $y + ($n + 1) * $rh;
        for ($r = 1; $r <= $n + 1; $r++) {
            $last = $r === $n + 1;
            if (!$last) {
                $items[] = $this->text($x + 0.1 * $w, $y + ($r + 0.5) * $rh + 1.2, (string) $r, 3.3, false, self::INK2, 'C');
            }
            $items[] = ['k' => 'line', 'x1' => $x, 'y1' => $y + $r * $rh, 'x2' => $x + $w, 'y2' => $y + $r * $rh,
                        's' => $last ? self::INK : self::RULE, 'lw' => $last ? 0.45 : 0.2];
        }
        $items[] = $this->text($x + 2, $sumY + $rh / 2 + 1.2, 'Sum', 3.5, true, self::INK);
        foreach ([[0.2, $sumY], [0.7, $sumY + $rh]] as [$at, $to]) {
            $items[] = ['k' => 'line', 'x1' => $x + $at * $w, 'y1' => $y, 'x2' => $x + $at * $w, 'y2' => $to, 's' => self::RULE, 'lw' => 0.2];
        }
        $items[] = ['k' => 'rect', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => ($n + 2) * $rh, 's' => self::INK, 'lw' => 0.3];
        return $items;
    }

    private function nameField(): array
    {
        $x = $this->pw - self::M;
        return [
            $this->text($x - 62, 25, 'Navn:', 3.5, false, self::INK2),
            ['k' => 'line', 'x1' => $x - 51, 'y1' => 25.6, 'x2' => $x, 'y2' => 25.6, 's' => self::INK2, 'lw' => 0.25],
        ];
    }

    /* ------------------------------------------------------------- Oppgaver */

    private function taskPages(array $v, ?int $num): void
    {
        $label = 'Oppgaver' . ($num ? " $num" : '');
        [$items, $y] = $this->header('Oppgaver', $num, $this->sameInRing()
            ? 'Tallene er de samme som på blinkarket.'
            : 'Regnestykkene er de samme som på blinkarket.');
        array_push($items, ...$this->nameField());
        $gap = 12.0;
        $cw = ($this->pw - 2 * self::M - $gap) / 2;
        $x = self::M;
        $top = $y;
        // To spalter: venstre, så høyre, så ny side.
        $ensure = function (float $need) use (&$items, &$x, &$y, &$top, $num, $label, $cw, $gap): void {
            if ($y + $need <= $this->bottom() + 2) {
                return;
            }
            if ($x === self::M) {
                $x = self::M + $cw + $gap;
                $y = $top;
                return;
            }
            $this->addPage('tasks', $label, $num, $items);
            [$items, $y] = $this->header('Oppgaver (fortsatt)', $num, '');
            $y += 4;
            $x = self::M;
            $top = $y;
        };
        $heading = function (string $title, string $text) use (&$items, &$x, &$y, $cw): void {
            $items[] = $this->text($x, $y, $title, 4.2, true, self::INK);
            $y += 5.5;
            foreach ($this->wrap($text, 3.5, $cw) as $line) {
                $items[] = $this->text($x, $y, $line, 3.5, false, self::INK);
                $y += 4.8;
            }
            $y += 1.5;
        };
        $section = 0;

        if ($v['calc']) {
            $section++;
            $rings = $this->sameInRing();
            $itemH = $rings ? 49.0 : 23.0;
            $ensure(18 + $itemH);
            $heading("$section · Regn ut poengene", $rings
                ? 'Prikkene viser hvor brikkene ligger. Hvor mange poeng blir det?'
                : 'Brikkene ligger i disse feltene. Regn ut hvert felt, og legg sammen.');
            foreach ($v['calc'] as $i => $task) {
                $ensure($itemH);
                $tag = chr(97 + $i) . ')';
                array_push($items, ...($rings
                    ? $this->hitTask($x, $y, $cw, $itemH - 4, $tag, $task, $this->ringValues($v['cells']))
                    : $this->sumTask($x, $y + 5, $tag, $task, $v['cells'])));
                $y += $itemH;
            }
            $y += 6;
        }
        if ($v['find']) {
            $section++;
            $k = $this->p['find_size'] === 2 ? 'To' : 'Tre';
            $ensure(min(16 + 14 * count($v['find']), $this->bottom() + 2 - $top));      // helst i én spalte
            $heading("$section · Finn treffene", $this->sameInRing()
                ? "$k brikker ga til sammen denne summen. Hvor landet de? Flere brikker kan ligge i samme felt."
                : "$k brikker ga til sammen denne summen. Skriv poengene hver brikke ga. Flere kan ligge i samme felt.");
            $y += 4;
            foreach ($v['find'] as $i => $task) {
                $ensure(14);
                array_push($items, ...$this->findTask($x, $y + 1, chr(97 + $i) . ')', $task, $cw));
                $y += 14;
            }
        }
        $this->addPage('tasks', $label, $num, $items);
    }

    /** En liten blink med prikker, og regnestykkene ved siden av. */
    private function hitTask(float $x, float $y, float $w, float $h, string $tag, array $task, array $values): array
    {
        $n = $this->p['rings'];
        $R = $h / 2;
        $rw = $R / $n;
        [$cx, $cy] = [$x + 7 + $R, $y + $R];
        $items = [$this->text($x, $y + 5, $tag, 3.5, true, self::INK2)];
        for ($ring = $n - 1; $ring >= 0; $ring--) {
            $items[] = ['k' => 'circle', 'x' => $cx, 'y' => $cy, 'r' => ($ring + 1) * $rw, 'f' => self::TINTS[$ring], 's' => self::INK2, 'lw' => 0.2];
        }
        $dot = fn(float $dx, float $dy): array => ['k' => 'circle', 'x' => $cx + $dx, 'y' => $cy + $dy, 'r' => 1.4, 'f' => self::INK];
        foreach ($values as $ring => $v) {
            $s = min(3.0, 0.5 * $rw / 0.718, ($ring ? 9 : 1.1 * $rw) / $this->tw((string) $v, 1.0, true));
            // I midten står tallet nederst og prikkene øverst. Ellers står tallene rett under midten.
            $mid = $ring ? ($ring + 0.5) * $rw : 0.42 * $rw;
            $items[] = $this->text($cx, $cy + $mid + 0.359 * $s, (string) $v, $s, true, self::INK, 'C');
            for ($i = 0; $i < $task['hits'][$ring]; $i++) {
                if ($ring === 0) {
                    $items[] = $dot($task['hits'][0] === 1 ? 0 : ($i ? 1.8 : -1.8), -0.42 * $rw);
                    continue;
                }
                // Åtte plasser rundt, utenom området med tallene (40° til hver side for rett ned)
                $slot = ($task['slots'] + $ring * 3 + $i * 3) % 8;
                $a = deg2rad(130 + $slot * 280 / 7);
                $items[] = $dot(($ring + 0.5) * $rw * cos($a), ($ring + 0.5) * $rw * sin($a));
            }
        }
        $tx = $x + 7 + 2 * $R + 7;
        return [...$items, ...$this->hitTable($tx, $y, $x + $w - $tx, $h, null, $values, $task['hits'])];
    }

    /** a)  3 × 4 + 7 + 5 × 2 = [ ] med en rute under hvert felt. */
    private function sumTask(float $x, float $y, string $tag, array $task, array $cells): array
    {
        $items = [$this->text($x, $y + 1.5, $tag, 3.5, true, self::INK2)];
        $cx = $x + 7;
        $tw = 19.0;
        foreach ($task['cells'] as $i => $c) {
            $cell = $cells[$c];
            $mid = $cx + $tw / 2;
            $s = min(4.6, 4.6 * ($tw - 3) / $this->tw($cell['label'], 4.6, true));
            $items[] = ['k' => 'rect', 'x' => $cx, 'y' => $y - 4.5, 'w' => $tw, 'h' => 9, 'f' => self::TINTS[$cell['ring']]];
            $items[] = $this->text($mid, $y + 0.359 * $s, $cell['label'], $s, true, self::INK, 'C');
            $items[] = ['k' => 'rect', 'x' => $cx, 'y' => $y + 5.5, 'w' => $tw, 'h' => 8.5, 's' => self::INK2, 'lw' => 0.25];
            array_push($items, ...$this->answer($mid, $y + 9.75, (string) $cell['value'], 4.6, $tw - 2));
            $cx += $tw;
            $last = $i === count($task['cells']) - 1;
            $items[] = $this->text($cx + 2.75, $y + 9.75 + 0.359 * 4.6, $last ? '=' : '+', 4.6, true, self::INK, 'C');
            $cx += 5.5;
        }
        $items[] = ['k' => 'rect', 'x' => $cx, 'y' => $y + 5.5, 'w' => 18, 'h' => 8.5, 's' => self::INK, 'lw' => 0.5];
        return [...$items, ...$this->answer($cx + 9, $y + 9.75, (string) $task['answer'], 4.6, 16)];
    }

    /** a)  [ ] + [ ] + [ ] = 17. I fasiten står én løsning i rutene og de andre under. */
    private function findTask(float $x, float $y, string $tag, array $task, float $w): array
    {
        $items = [$this->text($x, $y + 1.5, $tag, 3.5, true, self::INK2)];
        $cx = $x + 7;
        $k = $this->p['find_size'];
        for ($i = 0; $i < $k; $i++) {
            $items[] = ['k' => 'rect', 'x' => $cx, 'y' => $y - 4.5, 'w' => 16, 'h' => 9, 's' => self::INK, 'lw' => 0.35];
            array_push($items, ...$this->answer($cx + 8, $y, (string) $task['solutions'][0][$i], 5, 14));
            $items[] = $this->text($cx + 19.5, $y + 0.359 * 5, $i < $k - 1 ? '+' : '=', 5, true, self::INK, 'C');
            $cx += 23;
        }
        $items[] = $this->text($cx + 1, $y + 0.359 * 5.5, (string) $task['target'], 5.5, true, self::INK);
        $more = array_slice($task['solutions'], 1);
        if ($this->fasit && $more) {
            $line = 'Også: ';
            foreach ($more as $i => $sol) {
                $try = $line . ($i ? ',  ' : '') . implode(' + ', $sol);
                $left = count($more) - $i - 1;
                if ($this->tw($try . ($left ? "  og $left til" : ''), 2.4) > $w - 8) {
                    $line .= '  og ' . ($left + 1) . ' til';
                    break;
                }
                $line = $try;
            }
            $items[] = $this->text($x + 7, $y + 7.6, $line, 2.4, false, self::ANSWER);
        }
        return $items;
    }

    /* ----------------------------------------------------------- Veiledning */

    private function guidePage(): void
    {
        $p = $this->p;
        [$items, $y] = $this->header('Blinkspill', null, 'Skyt brikker inn i blinken med katapultene, og regn ut poengene. For to til fire spillere.');
        $shot = $this->model->describeShots($p);
        $reading = match ($p['content']) {
            'factors', 'expressions' => 'Regn ut stykket i feltet. Svaret er poengene.',
            default                  => 'Tallet i feltet er poengene. Ligger det tre brikker i femmeren, regner dere 3 × 5.',
        };
        $columns = [
            [
                ['h', 'Skriv ut'],
                ['li', '1 bunn, 1 sett ringer, 4 katapulter og ' . 4 * $p['pieces'] . " brikker ({$p['pieces']} til hver spiller). Bruk gjerne fire farger på brikkene."],
                ['li', 'Alle delene ligger riktig vei og trenger ikke støtte. Katapultene skal ligge på siden. Da følger lagene fjæra, og den blir sterk.'],
                ['li', 'Bruk PLA eller PETG. Fjæra er ' . ParameterValidator::fmt($p['spring']) . ' mm tykk og skal skrives ut helt tett.'],
                ['h', 'Sett sammen'],
                ['li', 'Klipp ut blinkarket og legg det i bunnen, med strekene mot sporene i kanten.'],
                ['li', 'Legg ringene oppå, så ekene går ned i sporene.'],
                ['li', 'Sett en katapult ned i hvert av de fire festene.'],
                ['li', 'Bytt ark: Løft av ringene, og dytt arket ut gjennom hullet i bunnen.'],
            ],
            [
                ['h', 'Skyt'],
                ['li', 'Legg brikken på katapulten, inntil den lille kanten.'],
                ['li', 'Hold på foten med én hånd. Trykk ned fingerplaten bak brikken, og slipp.'],
                ['li', "Trykk litt for å treffe nær, og mer for å treffe langt unna. Beregnet: ca. {$shot['middle']} mm ned for å treffe midten og ca. {$shot['far']} mm for å nå feltene på den andre siden."],
                ['li', 'Skyt bare mot blinken, aldri mot ansiktet.'],
                ['h', 'Tell poeng'],
                ['li', $reading],
                ['li', 'Ligger brikken på en vegg, gjelder feltet der den berører arket. Brikker utenfor blinken gir 0 poeng.'],
            ],
            [
                ['h', 'Spill'],
                ['li', "Alle skyter {$p['pieces']} brikker, én om gangen etter tur."],
                ['li', 'Regn ut egne poeng på poengskjemaet. Sidemannen kontrollerer.'],
                ['li', 'Flest poeng etter alle rundene vinner.'],
                ['h', 'Varianter'],
                ['li', 'Nærmest målet: Bli enige om et tall, for eksempel 50. Den som kommer nærmest, vinner.'],
                ['li', 'Samarbeid: Hvor mange runder trenger dere for å nå 500 poeng til sammen?'],
                ['li', 'Dobbelt opp: Alle poengene i den siste runden ganges med 2.'],
                ['li', 'Forklar: Finn to ulike måter å få samme sum på.'],
            ],
        ];
        $gap = 10.0;
        $w = ($this->pw - 2 * self::M - 2 * $gap) / 3;
        foreach ($columns as $i => $blocks) {
            $x = self::M + $i * ($w + $gap);
            $yy = $y + 1;
            foreach ($blocks as $j => [$kind, $text]) {
                if ($kind === 'h') {
                    $yy += $j ? 4 : 0;
                    $items[] = $this->text($x, $yy, $text, 4.2, true, self::INK);
                    $yy += 6;
                    continue;
                }
                $items[] = ['k' => 'circle', 'x' => $x + 0.9, 'y' => $yy - 1.2, 'r' => 0.7, 'f' => self::ORANGE];
                foreach ($this->wrap($text, 3.4, $w - 4) as $line) {
                    $items[] = $this->text($x + 4, $yy, $line, 3.4, false, self::INK);
                    $yy += 4.7;
                }
                $yy += 1.2;
            }
        }
        $this->addPage('guide', 'Veiledning', null, $items);
    }
}
