<?php
declare(strict_types=1);

/**
 * Blinkspill: innholdet i feltene og sidene i PDF-en.
 *
 *   Veiledning     utskrift, montering og spilleregler (én gang)
 *   Blinkark       det runde arket i 1:1, som ligger under ringene
 *   Poengskjema    antall treff ganger poeng, og summen av runden. Med tall på brikkene:
 *                  tallet på hver brikke ganger tallet i feltet
 *   Oppgaver       regn ut poengene, og finn feltene som gir summen
 *
 * De tre siste lages for hvert sett, og er merket med ringtypen (A, B eller C). Alt er deterministisk: samme valg og samme frø gir
 * samme ark. Arket har egne koordinater med øvre venstre hjørne i (0, 0), så 3D-visningen
 * bruker de samme elementene som teksturen.
 */
final class TargetSheets extends SheetPages
{
    /** Fargene i feltene, fra midten og ut. */
    private const EXTRA_ROWS = 4;           // på poengskjemaet, til brikker fra de andre
    private const TINTS = ['#ffd98a', '#ffe3d3', '#e3f1e6', '#e0ecf7', '#f2f2f2'];

    /** Radien på merket med bokstaven (A, B eller C) på blinkarket. */
    public const MARK_R = 3.6;
    private const PIECE_W = 11.5;           // brikken og gangetegnet i oppgavene

    private array $def;

    public function __construct(private TargetModel $model, private array $p)
    {
        parent::__construct(!empty($p['_fasit']));
        $this->def = $model->definition();
    }

    protected function gameName(): string
    {
        return 'Blinkspill';
    }

    protected function footerText(): string
    {
        return "Ringer {$this->p['ring_type']} · {$this->def['contents'][$this->p['content']]} · ark " . ParameterValidator::fmt($this->p['size'])
            . " mm · frø {$this->p['seed']}";
    }

    /** Navnet på siden i fanene: «Blinkark B», eller «Blinkark B 2» når det er flere sett. */
    private function pageName(string $name, ?int $num): string
    {
        return "$name {$this->p['ring_type']}" . ($num ? " $num" : '');
    }

    /** Antall ringer, med midten. */
    private function rings(): int
    {
        return count($this->model->sectors($this->p));
    }

    /** Alle feltene i en ring gir like mange poeng. */
    private function sameInRing(): bool
    {
        return in_array($this->p['content'], ['numbers', 'custom'], true);
    }

    /** Elevene teller treffene i hver ring og ganger. Med tall på brikkene regnes hver brikke for seg. */
    private function countsHits(): bool
    {
        return $this->sameInRing() && !$this->p['numbered'];
    }

    /* ================================================================ Innhold */

    /**
     * Innholdet for alle settene. Et felt («cell») har ring (0 = midten), q (nummeret i
     * ringen, eller null i midten), label (det som står på arket), value (poengene) og op ('', '+' eller '*').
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
        $n = $this->rings();
        $slots = [];
        foreach ($this->model->sectors($p) as $ring => $count) {
            for ($q = 0; $q < $count; $q++) {
                $slots[] = [$ring, $ring ? $q : null];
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
                $factor = $q === null ? max($factors) : $factors[$q % 4];       // midten gir alltid mest
                $cell = ['label' => "$factor " . self::opSign('*') . " $v", 'value' => $factor * $v, 'op' => '*'] + $cell;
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
        $low = $max > 10 ? 2 : 1;       // 1 · n bare når det ellers blir for få stykker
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
        $rings = $this->rings();
        $stock = $this->model->stock($this->p);
        $out = $seen = [];
        for ($tries = 0; count($out) < $this->p['calc_count'] && $tries < 500; $tries++) {
            if ($this->countsHits()) {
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
            } elseif ($stock) {
                $idx = range(0, count($cells) - 1);
                $rng->shuffle($idx);
                $rng->shuffle($stock);
                $idx = array_slice($idx, 0, 3);
                $pieces = array_slice($stock, 0, 3);
                $task = ['pieces' => $pieces, 'cells' => $idx,
                         'answer' => array_sum(array_map(fn($n, $i) => $n * $cells[$i]['value'], $pieces, $idx))];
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
        if ($this->p['numbered']) {
            return $this->factorTasks($rng, $values);
        }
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
        $this->checkFind(count($sums));
        return array_map(fn($t) => ['target' => $t, 'solutions' => $bySum[$t]], $sums);
    }

    private function checkFind(int $n): void
    {
        if ($n < $this->p['find_count']) {
            $this->warnings['find'] = 'Tallene gir for få ulike summer til alle «Finn treffene»-oppgavene. Arket har færre oppgaver.';
        }
    }

    /**
     * «Finn treffene» med tall på brikkene: 2 · [ ] + 3 · [ ] = 34. En løsning er poengene i feltet til
     * hver brikke. Like brikker kan bytte felt uten at det blir en ny løsning.
     * @param list<int> $values de ulike poengene på arket, sortert
     */
    private function factorTasks(MarbleRandom $rng, array $values): array
    {
        $k = $this->p['find_size'];
        // Helst ulike tall på brikkene
        $stock = count($this->p['piece_values']) >= $k ? $this->p['piece_values'] : $this->model->stock($this->p);
        $sums = $out = $used = [];
        for ($tries = 0; count($out) < $this->p['find_count'] && $tries < 200; $tries++) {
            $rng->shuffle($stock);
            $pieces = array_slice($stock, 0, $k);
            sort($pieces);
            $id = implode(',', $pieces);
            $sums[$id] ??= $this->solutions($pieces, $values);
            $list = array_values(array_diff(array_keys($sums[$id]), $used));
            $rng->shuffle($list);
            // Oppgaver med få løsninger først, så fasiten blir oversiktlig
            usort($list, fn($a, $b) => intdiv(count($sums[$id][$a]) - 1, 2) <=> intdiv(count($sums[$id][$b]) - 1, 2));
            if ($list) {
                $used[] = $list[0];
                $out[] = ['pieces' => $pieces, 'target' => $list[0], 'solutions' => $sums[$id][$list[0]]];
            }
        }
        $this->checkFind(count($out));
        return $out;
    }

    /** Alle måtene å gi hver brikke et felt på, etter summen. @return array<int,list<list<int>>> */
    private function solutions(array $pieces, array $values): array
    {
        $all = [[]];
        foreach ($pieces as $i => $n) {
            $next = [];
            foreach ($all as $list) {
                foreach ($values as $v) {
                    if ($i && $pieces[$i - 1] === $n && $v > $list[$i - 1]) {
                        break;                      // like brikker: største felt først
                    }
                    $next[] = [...$list, $v];
                }
            }
            $all = $next;
        }
        $bySum = [];
        foreach ($all as $list) {
            $bySum[array_sum(array_map(fn($n, $v) => $n * $v, $pieces, $list))][] = $list;
        }
        return $bySum;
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
        [$items] = $this->header($this->pageName('Blinkark', null), $num, '');
        $D = $this->p['size'];
        $R = $D / 2;
        $f = ParameterValidator::fmt($D);
        $y = 24.0;
        foreach (['Skriv ut i 100 % (faktisk størrelse).', "Klipp langs den ytterste sirkelen ($f mm).",
                  'Legg arket i bunnen med strekene mot sporene.',
                  "Legg ringene {$this->p['ring_type']} oppå, med håndtaket ved bokstaven på arket."] as $text) {
            foreach ($this->wrap($text, self::PT10, 46) as $line) {
                $items[] = $this->text(self::M, $y, $line, self::PT10, false, self::INK2);
                $y += 4.7;
            }
            $y += 2;
        }
        $items[] = ['k' => 'group', 'm' => [1, 0, 0, 1, $this->pw / 2 - $R, $this->ph / 2 - $R], 'items' => $this->sheetItems($v)];

        // Kontrollinje på 100 mm, loddrett til høyre
        $x = self::RIGHT - 3;
        $y0 = $this->ph / 2 - 50;
        $items[] = ['k' => 'line', 'x1' => $x, 'y1' => $y0, 'x2' => $x, 'y2' => $y0 + 100, 's' => self::INK, 'lw' => 0.2];
        for ($mm = 0; $mm <= 100; $mm += 5) {
            $items[] = ['k' => 'line', 'x1' => $x, 'y1' => $y0 + $mm, 'x2' => $x + ($mm % 10 ? 1.8 : 3.0), 'y2' => $y0 + $mm, 's' => self::INK, 'lw' => 0.2];
        }
        foreach (['Kontrollinje: skal', 'være nøyaktig', '100 mm'] as $i => $line) {
            $items[] = $this->plain(fn() => $this->text(self::RIGHT, $y0 + 106 + 4.7 * $i, $line, self::PT10, false, self::INK2, 'R'));
        }
        $this->addPage('target', $this->pageName('Blinkark', $num), $num, $items);
    }

    /** Selve arket: øvre venstre hjørne i (0, 0), diameter som i innstillingene. */
    public function sheetItems(array $v): array
    {
        $sectors = $this->model->sectors($this->p);
        $n = count($sectors);
        $R = $this->p['size'] / 2;
        $w = $this->model->ringWidth($this->p);
        $items = [];
        for ($ring = $n - 1; $ring >= 0; $ring--) {
            $items[] = ['k' => 'circle', 'x' => $R, 'y' => $R, 'r' => ($ring + 1) * $w, 'f' => self::TINTS[$ring],
                        's' => $ring === $n - 1 ? self::INK : self::LINE, 'lw' => 0.2];
        }
        for ($ring = 1; $ring < $n; $ring++) {
            for ($q = 0; $q < $sectors[$ring]; $q++) {
                $a = ($q + 0.5) * 2 * M_PI / $sectors[$ring];
                [$s, $c] = [$w * sin($a), $w * cos($a)];
                $items[] = ['k' => 'line', 'x1' => $R + $ring * $s, 'y1' => $R + $ring * $c, 'x2' => $R + ($ring + 1) * $s, 'y2' => $R + ($ring + 1) * $c,
                            's' => self::LINE, 'lw' => 0.2];
            }
        }
        $size = $this->labelSize($v['cells']);
        foreach ($v['cells'] as $cell) {
            if ($cell['q'] === null) {
                array_push($items, ...$this->label($cell['label'], $R, $R, min(1.6 * $size, $this->centerSize($cell['label']))));
                continue;
            }
            // Teksten står med foten ut mot spilleren på den siden.
            $a = $cell['q'] * 2 * M_PI / $sectors[$cell['ring']];
            $r = ($cell['ring'] + 0.5) * $w;
            $items[] = ['k' => 'group', 'm' => [cos($a), -sin($a), sin($a), cos($a), $R + $r * sin($a), $R + $r * cos($a)],
                        'items' => $this->label($cell['label'], 0, 0, $size)];
        }
        // Bokstaven til ringene, ved eka med håndtaket (mellom spilleren foran og den til høyre)
        [$x, $y] = $this->markSpot();
        $h = M_SQRT1_2;
        $items[] = ['k' => 'group', 'm' => [$h, -$h, $h, $h, $R + $x, $R + $y], 'items' => [
            ['k' => 'circle', 'x' => 0, 'y' => 0, 'r' => self::MARK_R, 'f' => '#ffffff', 's' => self::INK, 'lw' => 0.3],
            $this->text(0, 0.359 * 4.6, $this->p['ring_type'], 4.6, true, self::INK, 'C'),
        ]];
        return $items;
    }

    /** Midten av merket med bokstaven, fra midten av arket (y nedover). @return array{float,float} */
    public function markSpot(): array
    {
        $r = $this->p['size'] / 2 - self::MARK_R - 2.5;     // langs eka
        $side = self::MARK_R + 2.0;                         // fra midten av eka
        return [($r - $side) * M_SQRT1_2, ($r + $side) * M_SQRT1_2];
    }

    /** Blir teksten til noe annet når den leses opp ned (6, 66, 6 · 6 …)? */
    public static function flips(string $s): bool
    {
        $s = strtr($s, ['·' => '*', ' ' => '']);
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
        $sectors = $this->model->sectors($this->p);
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
                    && $in * sin(M_PI / $sectors[$c['ring']]) - $half * cos(M_PI / $sectors[$c['ring']]) >= $margin;      // ekene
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
        [$items, $y] = $this->header($this->pageName('Poengskjema', null), $num, match (true) {
            $this->p['numbered'] => 'Skriv ett stykke for hver brikke du får poeng for: tallet på brikken ganger poengene i feltet. Legg sammen til slutt.',
            $this->countsHits() => "Skyt {$this->p['pieces']} brikker i hver runde. Skriv hvor mange brikker som ligger i hvert felt, gang med poengene, og legg sammen.",
            default => "Skyt {$this->p['pieces']} brikker i hver runde. Skriv regnestykket i feltet hver brikke ligger i, regn ut poengene, og legg sammen.",
        });
        $W = self::RIGHT - self::M;
        $end = self::BOTTOM - 14;            // plass til «Til sammen»
        [$cols, $rows] = $this->countsHits() ? [2, 2] : [3, 1];
        [$w, $h] = [$W / $cols, ($end - $y) / $rows];
        for ($i = 0; $i < $cols * $rows; $i++) {
            [$x, $yy] = [self::M + ($i % $cols) * $w, $y + intdiv($i, $cols) * $h];
            $items[] = $this->box($x, $yy, $w, $h);
            $at = [$x + self::PAD, $yy + self::PAD, $w - 2 * self::PAD, $h - 2 * self::PAD, 'Runde ' . ($i + 1)];
            array_push($items, ...match (true) {
                $this->p['numbered'] => $this->productTable(...$at),
                $this->countsHits() => $this->hitTable(...[...$at, $this->ringValues($v['cells']), null]),
                default => $this->pieceTable(...$at),
            });
        }
        $mid = self::BOTTOM - 5;
        $items[] = $this->text(self::M, $mid + 0.359 * 4.59, 'Alle rundene til sammen:', 4.59, true, self::INK);
        $items[] = $this->box(self::M + max(60, $this->tw('Alle rundene til sammen:', 4.59, true) + 4), $mid - 5, 40, 10);
        $this->addPage('score', $this->pageName('Poengskjema', $num), $num, $items, true);
    }

    /**
     * Én rad per ring fra midten og ut: [ ] · 10 = [ ], og summen nederst.
     * $hits er antall treff i en oppgave. Da fylles svarene inn i fasiten.
     */
    private function hitTable(float $x, float $y, float $w, float $h, ?string $title, array $values, ?array $hits): array
    {
        $items = [];
        if ($title !== null) {
            $items[] = $this->text($x, $y + 3.3, $title, 4.59, true, self::INK);
            $y += 5.5;
            $h -= 5.5;
        }
        $rh = $h / (count($values) + 1);
        $bh = min(9.0, $rh - 1.4);
        $fs = min(5.0, $bh * 0.72);
        $bw = min(28.0, $w * 0.24);
        $xTimes = $x + $bh + 3;
        $cx = $xTimes + $bw + 1.5;
        $labelW = max(array_map(fn($v) => $this->tw("· $v", $fs, true), $values));
        $xEq = $cx + $labelW + 2.5;
        $xAns = $xEq + 5.5;
        foreach ($values as $ring => $v) {
            $mid = $y + ($ring + 0.5) * $rh;
            $r = $bh / 2;
            $items[] = ['k' => 'circle', 'x' => $x + $r, 'y' => $mid, 'r' => $r, 'f' => self::TINTS[$ring], 's' => self::LINE, 'lw' => 0.2];
            $s = min(0.62 * $bh, 1.68 * $r / $this->tw((string) $v, 1.0, true));
            $items[] = $this->text($x + $r, $mid + 0.359 * $s, (string) $v, $s, true, self::INK, 'C');
            $items[] = $this->box($xTimes, $mid - $bh / 2, $bw, $bh);
            $items[] = $this->text($cx, $mid + 0.359 * $fs, "· $v", $fs, true, self::INK);
            $items[] = $this->text($xEq, $mid + 0.359 * $fs, '=', $fs, true, self::INK);
            $items[] = $this->box($xAns, $mid - $bh / 2, $bw, $bh);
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
        $items = [$this->text($x, $y + 3.3, $title, 4.59, true, self::INK)];
        $y += 5.5;
        $rh = min(20.0, ($h - 5.5) / ($n + 2));
        $base = $rh / 2 + 0.359 * self::PT10;
        $cols = [['Brikke', 0.0], ['Regnestykke', 0.2], ['Poeng', 0.7]];
        $items[] = ['k' => 'rect', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $rh, 'f' => self::SOFT];
        foreach ($cols as [$name, $at]) {
            $items[] = $this->text($x + $at * $w + 2, $y + $base, $name, self::PT10, true, self::INK);
        }
        $sumY = $y + ($n + 1) * $rh;
        for ($r = 1; $r <= $n + 1; $r++) {
            $last = $r === $n + 1;
            if (!$last) {
                $items[] = $this->text($x + 0.1 * $w, $y + $r * $rh + $base, (string) $r, self::PT10, false, self::INK, 'C');
            }
            $items[] = ['k' => 'line', 'x1' => $x, 'y1' => $y + $r * $rh, 'x2' => $x + $w, 'y2' => $y + $r * $rh,
                        's' => $last ? self::INK : self::LINE, 'lw' => $last ? self::TABLE : 0.25];
        }
        $items[] = $this->text($x + 2, $sumY + $base, 'Sum', self::PT10, true, self::INK);
        foreach ([[0.2, $sumY], [0.7, $sumY + $rh]] as [$at, $to]) {
            $items[] = ['k' => 'line', 'x1' => $x + $at * $w, 'y1' => $y, 'x2' => $x + $at * $w, 'y2' => $to, 's' => self::LINE, 'lw' => 0.25];
        }
        $items[] = ['k' => 'rect', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => ($n + 2) * $rh, 's' => self::LINE, 'lw' => self::TABLE];
        return $items;
    }

    /**
     * Én rad per brikke med tall: [ ] · [ ] = [ ], og summen nederst. Noen rader ekstra, for en spiller
     * kan få brikker av de andre.
     */
    private function productTable(float $x, float $y, float $w, float $h, string $title): array
    {
        $n = $this->model->perPlayer($this->p) + self::EXTRA_ROWS;
        $items = [$this->text($x, $y + 3.3, $title, 4.59, true, self::INK)];
        $y += 5.5;
        $rh = min(14.0, ($h - 5.5) / ($n + 2));
        // Ruter til tallene, med tegnene mellom
        [$a, $sign] = [0.25 * $w, 0.09 * $w];
        $c = $w - 2 * $a - 2 * $sign;
        $cols = [['Brikke', $x, $a], ['Felt', $x + $a + $sign, $a], ['Poeng', $x + 2 * ($a + $sign), $c]];
        foreach ($cols as [$name, $cx, $cw]) {
            $items[] = $this->text($cx + $cw / 2, $y + $rh / 2 + 0.359 * self::PT10, $name, self::PT10, true, self::INK, 'C');
        }
        for ($r = 1; $r <= $n; $r++) {
            $mid = $y + ($r + 0.5) * $rh;
            foreach ($cols as [, $cx, $cw]) {
                $items[] = ['k' => 'rect', 'x' => $cx, 'y' => $mid - $rh / 2, 'w' => $cw, 'h' => $rh, 's' => self::LINE, 'lw' => 0.25];
            }
            $items[] = $this->text($x + $a + $sign / 2, $mid + 0.359 * 4.6, self::opSign('*'), 4.6, true, self::INK, 'C');
            $items[] = $this->text($x + 2 * $a + 1.5 * $sign, $mid + 0.359 * 4.6, '=', 4.6, true, self::INK, 'C');
        }
        $mid = $y + ($n + 1.5) * $rh;
        $items[] = $this->text($cols[2][1] - 3, $mid + 0.359 * self::PT12, 'Sum', self::PT12, true, self::INK, 'R');
        $items[] = ['k' => 'rect', 'x' => $cols[2][1], 'y' => $mid - $rh / 2 + 0.6, 'w' => $c, 'h' => $rh - 0.6, 's' => self::INK, 'lw' => 0.5];
        return $items;
    }

    /* ------------------------------------------------------------- Oppgaver */

    private function taskPages(array $v, ?int $num): void
    {
        $rings = $this->countsHits();
        $numbered = $this->p['numbered'];
        $sections = [];
        if ($v['calc']) {
            $rows = [];
            foreach ($v['calc'] as $i => $task) {
                $rows[] = $rings
                    ? [50.0, fn(float $x, float $y, float $w): array => $this->hitTask($x + self::PAD, $y + 3.5, $w - 2 * self::PAD, 43.0, $i, $task, $this->ringValues($v['cells']))]
                    : [26.0, fn(float $x, float $y): array => $this->sumTask($x + self::PAD, $y + 8.3, $i, $task, $v['cells'])];
            }
            $sections[] = ['title' => 'Regn ut poengene', 'rows' => $rows, 'text' => match (true) {
                $numbered => 'Sirkelen er brikken, og ruta er feltet den ligger i. Gang tallene, og legg sammen.',
                $rings => 'Prikkene viser hvor brikkene ligger. Hvor mange poeng blir det?',
                default => 'Brikkene ligger i disse feltene. Regn ut hvert felt, og legg sammen.',
            }];
        }
        if ($v['find']) {
            $k = $this->p['find_size'] === 2 ? 'To' : 'Tre';
            $rows = [];
            foreach ($v['find'] as $i => $task) {
                $rows[] = [18.0, fn(float $x, float $y, float $w): array => $this->findTask($x + self::PAD, $y + 7.5, $i, $task, $w - 2 * self::PAD)];
            }
            $sections[] = ['title' => 'Finn treffene', 'rows' => $rows, 'text' => $numbered
                ? "$k brikker ga til sammen denne summen. Hvor mange poeng er det i feltet til hver brikke? Flere kan ligge i samme felt."
                : ($rings ? "$k brikker ga til sammen denne summen. Hvor landet de? Flere brikker kan ligge i samme felt."
                : "$k brikker ga til sammen denne summen. Skriv poengene hver brikke ga. Flere kan ligge i samme felt.")];
        }
        $this->flowTasks($sections, $num, ($this->sameInRing() ? 'Tallene' : 'Regnestykkene') . " er de samme som på blinkark {$this->p['ring_type']}.",
            $this->pageName('Oppgaver', $num));
    }

    /** En liten blink med prikker, og regnestykkene ved siden av. */
    private function hitTask(float $x, float $y, float $w, float $h, int $no, array $task, array $values): array
    {
        $n = $this->rings();
        $R = $h / 2;
        $rw = $R / $n;
        [$cx, $cy] = [$x + 7 + $R, $y + $R];
        $items = [$this->tag($x, $y + 2, $no)];
        for ($ring = $n - 1; $ring >= 0; $ring--) {
            $items[] = ['k' => 'circle', 'x' => $cx, 'y' => $cy, 'r' => ($ring + 1) * $rw, 'f' => self::TINTS[$ring], 's' => self::LINE, 'lw' => 0.2];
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

    /** a)  3 · 4 + 7 + 5 · 2 = [ ] med en rute under hvert felt. */
    private function sumTask(float $x, float $y, int $no, array $task, array $cells): array
    {
        $items = [$this->tag($x, $y, $no)];
        $cx = $x + 7;
        // Med tall på brikkene står brikken og gangetegnet foran feltet
        $pieces = $task['pieces'] ?? null;
        $before = $pieces ? self::PIECE_W : 0.0;
        $fw = $pieces ? 15.0 : 19.0;
        $tw = $before + $fw;
        foreach ($task['cells'] as $i => $c) {
            $cell = $cells[$c];
            $mid = $cx + $before + $fw / 2;
            $s = min(4.6, 4.6 * ($fw - 2) / $this->tw($cell['label'], 4.6, true));
            if ($pieces) {
                array_push($items, ...$this->pieceSign($cx, $y, $pieces[$i]));
            }
            $items[] = ['k' => 'rect', 'x' => $cx + $before, 'y' => $y - 4.5, 'w' => $fw, 'h' => 9, 'f' => self::TINTS[$cell['ring']], 's' => self::LINE, 'lw' => 0.2];
            $items[] = $this->text($mid, $y + 0.359 * $s, $cell['label'], $s, true, self::INK, 'C');
            $items[] = $this->box($cx, $y + 5.5, $tw, 8.5);
            array_push($items, ...$this->answer($cx + $tw / 2, $y + 9.75, (string) ($cell['value'] * ($pieces[$i] ?? 1)), 4.6, $tw - 2));
            $cx += $tw;
            $last = $i === count($task['cells']) - 1;
            $items[] = $this->text($cx + 2.75, $y + 9.75 + 0.359 * 4.6, $last ? '=' : '+', 4.6, true, self::INK, 'C');
            $cx += 5.5;
        }
        $items[] = ['k' => 'rect', 'x' => $cx, 'y' => $y + 5.5, 'w' => 18, 'h' => 8.5, 's' => self::INK, 'lw' => 0.5];
        return [...$items, ...$this->answer($cx + 9, $y + 9.75, (string) $task['answer'], 4.6, 16)];
    }

    /** Brikken med tallet sitt og et gangetegn, midt på $y. */
    private function pieceSign(float $x, float $y, int $value): array
    {
        return [
            ['k' => 'circle', 'x' => $x + 4, 'y' => $y, 'r' => 4, 'f' => '#ffffff', 's' => self::INK, 'lw' => self::FRAME],
            $this->text($x + 4, $y + 0.359 * 4.2, (string) $value, 4.2, true, self::INK, 'C'),
            $this->text($x + 9.75, $y + 0.359 * 4.6, self::opSign('*'), 4.6, true, self::INK, 'C'),
        ];
    }

    /** a)  [ ] + [ ] + [ ] = 17, eller 2 · [ ] + 3 · [ ] = 34 med tall på brikkene. I fasiten står én løsning i rutene og de andre under. */
    private function findTask(float $x, float $y, int $no, array $task, float $w): array
    {
        $items = [$this->tag($x, $y, $no)];
        $cx = $x + 7;
        $k = $this->p['find_size'];
        $pieces = $task['pieces'] ?? null;
        $bw = $pieces ? 14.0 : 16.0;
        $gap = $pieces ? 6.0 : 7.0;
        for ($i = 0; $i < $k; $i++) {
            if ($pieces) {
                array_push($items, ...$this->pieceSign($cx, $y, $pieces[$i]));
                $cx += self::PIECE_W;
            }
            $items[] = $this->box($cx, $y - 4.5, $bw, 9);
            array_push($items, ...$this->answer($cx + $bw / 2, $y, (string) $task['solutions'][0][$i], 5, $bw - 2));
            $items[] = $this->text($cx + $bw + $gap / 2, $y + 0.359 * 5, $i < $k - 1 ? '+' : '=', 5, true, self::INK, 'C');
            $cx += $bw + $gap;
        }
        $items[] = $this->text($cx + 1, $y + 0.359 * 5.5, (string) $task['target'], 5.5, true, self::INK);
        $term = fn(int $v, int $i): string => ($pieces ? "{$pieces[$i]} " . self::opSign('*') . ' ' : '') . $v;
        $more = array_map(fn($sol) => implode(' + ', array_map($term, $sol, array_keys($sol))), array_slice($task['solutions'], 1));
        array_push($items, ...$this->alsoLine($x + 7, $y + 8.4, $w - 7, $more));
        return $items;
    }

    /* ----------------------------------------------------------- Veiledning */

    private function guidePage(): void
    {
        $p = $this->p;
        [$items, $y] = $this->header('', null, 'Skyt brikker inn i blinken med katapultene, og regn ut poengene. For to til fire spillere.');
        $shot = $this->model->describeShots($p);
        $reading = match ($p['content']) {
            'factors', 'expressions' => 'Regn ut stykket i feltet. Svaret er poengene.',
            default                  => 'Tallet i feltet er poengene.' . ($p['numbered'] ? '' : ' Ligger det tre brikker i femmeren, regner dere 3 · 5.'),
        };
        $type = $p['ring_type'];
        $total = 4 * $this->model->perPlayer($p);
        $values = preg_replace('/, (\d+)$/', ' og $1', implode(', ', $p['piece_values']));
        $pieces = $p['numbered']
            ? "$total brikker: " . 4 * $p['piece_each'] . " med hvert tall ($values). Fargene betyr ikke noe, for brikkene kan skifte eier."
            : "$total brikker ({$p['pieces']} til hver spiller). Bruk gjerne fire farger på brikkene.";
        $play = $p['numbered'] ? [
            ['h', 'Spill'],
            ['li', "Alle begynner med {$this->model->perPlayer($p)} brikker: {$p['piece_each']} med hvert tall ($values)."],
            ['li', 'Skyt én brikke hver etter tur, til alle er brukt.'],
            ['li', 'Skriv stykket på poengskjemaet etter hvert skudd. Det gjelder selv om brikken flytter seg senere. Sidemannen kontrollerer.'],
            ['li', 'Brikken skifter eier når den havner i det ytterste feltet foran katapulten til en annen. Den spilleren skriver stykket hos seg og får poengene.'],
            ['li', 'Etter runden tar du brikkene som står på skjemaet ditt, og dine egne som havnet utenfor. De bruker du i neste runde.'],
            ['li', 'Flest poeng etter alle rundene vinner.'],
            ['h', 'Varianter'],
            ['li', 'Er dere to eller tre, skifter brikken eier bare foran katapulter som er i bruk.'],
            ['li', 'Nærmest målet: Bli enige om et tall, for eksempel 100. Den som kommer nærmest, vinner.'],
        ] : [
            ['h', 'Spill'],
            ['li', "Alle skyter {$p['pieces']} brikker, én om gangen etter tur."],
            ['li', 'Regn ut egne poeng på poengskjemaet. Sidemannen kontrollerer.'],
            ['li', 'Flest poeng etter alle rundene vinner.'],
            ['h', 'Varianter'],
            ['li', 'Nærmest målet: Bli enige om et tall, for eksempel 50. Den som kommer nærmest, vinner.'],
            ['li', 'Samarbeid: Hvor mange runder trenger dere for å nå 500 poeng til sammen?'],
            ['li', 'Dobbelt opp: Alle poengene i den siste runden ganges med 2.'],
            ['li', 'Forklar: Finn to ulike måter å få samme sum på.'],
        ];
        $columns = [
            [
                ['h', 'Skriv ut'],
                ['li', "1 bunn, ringene $type, 4 katapulter og $pieces"],
                ['li', 'Alle delene ligger riktig vei og trenger ikke støtte. Katapultene skal ligge på siden. Da følger lagene fjæra, og den blir sterk.'],
                ['li', 'Bruk PLA eller PETG. Fjæra er ' . ParameterValidator::fmt($p['spring']) . ' mm tykk og skal skrives ut helt tett.'],
                ['h', 'Sett sammen'],
                ['li', "Klipp ut blinkark $type og legg det i bunnen, med strekene mot sporene i kanten."],
                ['li', "Legg ringene $type oppå, med håndtaket ved bokstaven på arket. Ekene går ned i sporene."],
                ['li', 'Sett en katapult helt ned i hvert av de fire festene. Den skal kunne dreies til begge sider.'],
                ['li', 'Bytt ark: Løft ringene av med håndtaket, og dytt arket ut gjennom hullet i bunnen. Ringene A, B og C passer til hver sine ark.'],
            ],
            [
                ['h', 'Skyt'],
                ['li', 'Legg brikken på katapulten, inntil den lille kanten.'],
                ['li', 'Sikt: Drei katapulten i festet, til den peker mot feltet du vil treffe.'],
                ['li', 'Hold på foten med én hånd. Trykk ned fingerplaten bak brikken, og slipp.'],
                ['li', "Trykk litt for å treffe nær, og mer for å treffe langt unna. Beregnet: ca. {$shot['middle']} mm ned for å treffe midten og ca. {$shot['far']} mm for å nå feltene på den andre siden."],
                ['li', 'Skyt bare mot blinken, aldri mot ansiktet.'],
                ['h', 'Tell poeng'],
                ['li', $reading],
                ...($p['numbered'] ? [['li', 'Gang poengene med tallet på brikken. Brikke 3 i feltet 8 gir 3 · 8 = 24 poeng.']] : []),
                ['li', 'Ligger brikken på en vegg, gjelder feltet der den berører arket. Brikker utenfor blinken gir 0 poeng.'],
            ],
            $play,
        ];
        // Tre tekstruter med den største skriften (høyst 12 pt) som får plass
        $w = (self::RIGHT - self::M - 2 * self::COLUMN_GAP) / 3;
        for ($size = self::PT12; ; $size -= 0.1) {
            $ends = array_map(fn($blocks) => $this->guideColumn($blocks, 0, $y, $w, $size)[1], $columns);
            if (max($ends) <= self::BOTTOM || $size <= self::PT8) {
                break;
            }
        }
        foreach ($columns as $i => $blocks) {
            $x = self::M + $i * ($w + self::COLUMN_GAP);
            array_push($items, ...$this->guideColumn($blocks, $x, $y, $w, $size)[0]);
            $items[] = ['k' => 'rect', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => max($ends) - $y, 's' => self::LINE, 'lw' => self::TABLE, 'r' => 2.5];
        }
        $this->addPage('guide', 'Veiledning', null, $items);
    }

    /** Teksten i én rute i veiledningen. @return array{list<array>, float} elementene og bunnen av ruta */
    private function guideColumn(array $blocks, float $x, float $y, float $w, float $size): array
    {
        $items = [];
        $x += self::PAD;
        $y += self::PAD;
        $lh = 1.28 * $size;
        foreach ($blocks as $j => [$kind, $text]) {
            if ($kind === 'h') {
                $y += $j ? 3 : 0;
                $items[] = $this->text($x, $y + 0.718 * 4.59, $text, 4.59, true, self::INK);
                $y += 5.6;
                continue;
            }
            $items[] = ['k' => 'circle', 'x' => $x + 1.2, 'y' => $y + $lh / 2, 'r' => 0.65, 'f' => self::INK];
            foreach ($this->wrap($text, $size, $w - 2 * self::PAD - 4.6) as $line) {
                $items[] = $this->text($x + 4.6, $y + $lh / 2 + 0.359 * $size, $line, $size, false, self::INK);
                $y += $lh;
            }
            $y += 0.9;
        }
        return [$items, $y + self::PAD - 0.9];
    }
}
