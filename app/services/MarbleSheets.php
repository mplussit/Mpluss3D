<?php
declare(strict_types=1);

/**
 * Kulespill: innhold og sideoppsett for arkene.
 *
 * Lager innholdet (tall, regnestykker, bokstaver eller symboler i hullene
 * på spillbrett A, B eller C, verdier, oppgaver og fasit) og legger det ut som A4-sider av
 * tegneelementer (se SheetPages).
 *
 * Alle sidene er liggende A4. Hullarket (154 × 232,5 mm) er for høyt til å stå
 * rett på en liggende side, så selve arket ligger i en gruppe som er dreid 90°
 * (toppen mot venstre). Inne i gruppen er koordinatene de samme som før
 * (toSheet(), SHEET_X og SHEET_Y), så 3D-visningen kan bruke dem direkte.
 *
 * Både PDF-en (MarblePdf) og hullarket på 3D-modellen i nettleseren
 * (public/js/sheet-svg.js) tegner nøyaktig disse elementene, så de kan
 * ikke bli forskjellige.
 *
 * Fasit (p['_fasit']): de samme sidene, men med svarene fylt inn på
 * oppgavearket: verdiene og svaret i «Regn med verdiene» og en løsning i
 * «Finn hullene» (flere løsninger står under). Sider med svar har 'answers' => true.
 *
 * Alt er deterministisk: samme parametere og samme frø (seed) gir samme ark.
 */
final class MarbleSheets extends SheetPages
{
    /**
     * Arkets øvre venstre hjørne (154 × 232,5 mm) i hullarkets egne koordinater,
     * som er en stående A4 med arket midt på. På den liggende siden dreies dette
     * 90° (se sheetMatrix()).
     */
    public const SHEET_X = 28.0;
    public const SHEET_Y = 32.25;
    /** Der arket havner på den liggende siden: øvre venstre hjørne av det dreide arket. */
    public const SHEET_LX = 32.25;
    public const SHEET_LY = 30.0;

    private const HOLE_FILL = self::SOFT;

    public function __construct(private array $def, private array $p)
    {
        parent::__construct(!empty($p['_fasit']));
    }

    /* ================================================================ Innhold */

    /**
     * Innholdet for alle settene (ulike verdier på samme spillbrett).
     * @return list<array{holes:list<array>, calc:list<array>, find:list<array>}>
     */
    public function variants(): array
    {
        $out = [];
        for ($v = 1; $v <= $this->p['variants']; $v++) {
            $rng = new MarbleRandom(crc32($this->p['seed'] . ':' . $v));
            $holes = $this->holes($rng);
            $values = array_column($holes, 'value');
            $out[] = [
                'number' => $v,
                'holes'  => $holes,
                'calc'   => $this->p['task_calc'] && $this->usesSymbols() ? $this->calcTasks($rng, $values) : [],
                'find'   => $this->p['task_find'] ? $this->findTasks($rng, $values) : [],
            ];
        }
        return $out;
    }

    /** Bokstaver og symboler står i hullene; verdiene står på et eget ark. */
    public function usesSymbols(): bool
    {
        return in_array($this->p['content'], ['letters', 'symbols'], true);
    }

    /** Er hullarket likt for alle variantene? (Bokstaver og symboler.) */
    public function sharedHoleSheet(): bool
    {
        return $this->usesSymbols();
    }

    private function holes(MarbleRandom $rng): array
    {
        $n = count($this->def['holes']);
        $p = $this->p;
        switch ($p['content']) {
            case 'numbers':
                $vals = $this->draw($rng, $n, $p['num_min'], $p['num_max'], $p['unique']);
                return array_map(fn($v) => ['label' => (string) $v, 'value' => $v], $vals);
            case 'expressions':
                return $this->expressions($rng, $n);
            case 'letters':
                $vals = $this->draw($rng, $n, $p['value_min'], $p['value_max'], $p['unique']);
                return array_map(fn($i) => ['label' => $this->def['letters'][$i], 'value' => $vals[$i]], range(0, $n - 1));
            default:
                $vals = $this->draw($rng, $n, $p['value_min'], $p['value_max'], $p['unique']);
                return array_map(fn($i) => ['symbol' => $i, 'label' => $this->def['symbols'][$i]['name'], 'value' => $vals[$i]], range(0, $n - 1));
        }
    }

    /** n tall fra [min, max], ulike hvis $unique (validert: området har plass). */
    private function draw(MarbleRandom $rng, int $n, int $min, int $max, bool $unique): array
    {
        if (!$unique) {
            return array_map(fn() => $rng->int($min, $max), range(1, $n));
        }
        $pool = range($min, $max);
        $rng->shuffle($pool);
        return array_slice($pool, 0, $n);
    }

    /** Ni ulike regnestykker med hele, ikke-negative svar. Helst ulike svar. */
    private function expressions(MarbleRandom $rng, int $n): array
    {
        $out = [];
        $seen = [];
        $answers = [];
        for ($tries = 0; count($out) < $n && $tries < 2000; $tries++) {
            [$a, $op, $b, $ans] = $this->expression($rng);
            $key = "$a$op$b";
            if (isset($seen[$key]) || (isset($answers[$ans]) && $tries < 600)) {
                continue;
            }
            $seen[$key] = true;
            $answers[$ans] = true;
            $out[] = ['label' => $a . ' ' . self::opSign($op) . ' ' . $b, 'value' => $ans, 'op' => $op];
        }
        return $out;
    }

    /** @return array{int,string,int,int} */
    private function expression(MarbleRandom $rng): array
    {
        $M = $this->p['expr_max'];
        $op = $this->p['ops'][$rng->int(0, count($this->p['ops']) - 1)];
        switch ($op) {
            case '+':
                $a = $rng->int(1, max(1, $M - 1));
                $b = $rng->int(1, max(1, $M - $a));
                return [$a, '+', $b, $a + $b];
            case '-':
                $a = $rng->int(2, $M);
                $b = $rng->int(1, $a - 1);
                return [$a, '-', $b, $a - $b];
            case '*':
                $a = $rng->int(1, min(10, $M));
                $b = $rng->int(1, max(1, min(10, intdiv($M, $a))));
                return [$a, '*', $b, $a * $b];
            default:
                $b = $rng->int(2, 10);
                $q = $rng->int(1, min(10, $M));
                return [$b * $q, '/', $b, $q];
        }
    }

    /** Stykker som A + B – C med bokstavene/symbolene i hullene. */
    private function calcTasks(MarbleRandom $rng, array $values): array
    {
        $out = [];
        $seen = [];
        $n = count($values);
        $terms = min($this->p['calc_terms'], $n);
        for ($tries = 0; count($out) < $this->p['calc_count'] && $tries < 3000; $tries++) {
            $idx = range(0, $n - 1);
            $rng->shuffle($idx);
            $idx = array_slice($idx, 0, $terms);
            $ops = [];
            $total = $values[$idx[0]];
            $ok = true;
            for ($i = 1; $i < $terms; $i++) {
                $op = $this->p['calc_ops'][$rng->int(0, count($this->p['calc_ops']) - 1)];
                $ops[] = $op;
                $total += $op === '+' ? $values[$idx[$i]] : -$values[$idx[$i]];
                if ($this->p['no_negative'] && $total < 0) {
                    $ok = false;
                    break;
                }
            }
            $key = implode(',', $idx) . '|' . implode('', $ops);
            if (!$ok || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = ['terms' => $idx, 'ops' => $ops, 'answer' => $total];
        }
        if (count($out) < $this->p['calc_count']) {
            $this->warnings['calc'] = 'Det var ikke mulig å lage så mange ulike stykker uten negative svar. Arket har færre stykker.';
        }
        return $out;
    }

    /** «Hvilke k hull gir til sammen t?» med alle løsningene til fasiten. */
    private function findTasks(MarbleRandom $rng, array $values): array
    {
        $k = $this->p['find_size'];
        $n = count($values);
        $combos = self::combinations($n, $k);
        $out = [];
        $used = [];
        for ($tries = 0; count($out) < $this->p['find_count'] && $tries < 500; $tries++) {
            $c = $combos[$rng->int(0, count($combos) - 1)];
            $t = array_sum(array_map(fn($i) => $values[$i], $c));
            if (isset($used[$t])) {
                continue;
            }
            $used[$t] = true;
            $sol = array_values(array_filter($combos, fn($cc) => array_sum(array_map(fn($i) => $values[$i], $cc)) === $t));
            $out[] = ['target' => $t, 'solutions' => $sol];
        }
        if (count($out) < $this->p['find_count']) {
            $this->warnings['find'] = 'Verdiene gir for få ulike summer til alle «Finn hullene»-oppgavene. Arket har færre oppgaver.';
        }
        return $out;
    }

    /* ================================================================== Sider */

    /**
     * Alle sidene i rekkefølge.
     * @return array{pages:list<array>, variants:list<array>, warnings:list<string>}
     */
    public function build(): array
    {
        $this->pages = [];
        $variants = $this->variants();
        $shared = $this->sharedHoleSheet();
        if ($shared) {
            $this->holeSheet($variants[0], null);
        }
        foreach ($variants as $v) {
            $num = count($variants) > 1 ? $v['number'] : null;
            if (!$shared) {
                $this->holeSheet($v, $num);
            }
            if ($this->usesSymbols()) {
                $this->valueSheet($v, $num);
            }
            if ($this->p['task_round'] || $v['calc'] || $v['find']) {
                $this->taskSheet($v, $num);
            }
        }
        $this->numberPages();
        return ['pages' => $this->pages, 'variants' => $variants, 'warnings' => array_values($this->warnings)];
    }

    protected function gameName(): string
    {
        return 'Kulespill ' . $this->p['layout'];
    }

    protected function footerText(): string
    {
        $c = $this->def['contents'][$this->p['content']];
        return "$c · frø {$this->p['seed']}";
    }

    /* -------------------------------------------------------------- Hullark */

    /**
     * Transformasjonen fra hullarkets egne koordinater til den liggende siden:
     * arket dreies 90° med toppen mot venstre, og øvre venstre hjørne av det
     * dreide arket havner i (SHEET_LX, SHEET_LY).
     * @return array{float,float,float,float,float,float}
     */
    public function sheetMatrix(): array
    {
        $W = $this->def['sheet']['width'];
        return [0.0, -1.0, 1.0, 0.0, self::SHEET_LX - self::SHEET_Y, self::SHEET_LY + $W + self::SHEET_X];
    }

    /** Arket som legges på papirbrettet: 154 × 232,5 mm med rund topp, med innholdet over hullene, dreid 90° på en liggende side. */
    private function holeSheet(array $v, ?int $num): void
    {
        $this->orient(true);
        $items = [];
        $x0 = self::SHEET_X;
        $y0 = self::SHEET_Y;
        $W = $this->def['sheet']['width'];
        $L = $this->def['sheet']['length'];
        $board = $this->p['layout'];
        // Overskriften på den liggende siden (ikke dreid).
        [$page] = $this->header('Hullark' . (!$num && $this->p['variants'] > 1 ? ' · alle sett' : ''), $num,
            'Skriv ut i 100 % (faktisk størrelse). Klipp langs streken: 154 × 232,5 mm med rund topp. Toppen av spillet er mot venstre.');

        // Skjærelinje: rette sider og rund topp, som lomma i papirbrettet. Merker ved hjørnene nederst.
        $r = $this->def['sheet']['arc_r'];
        $ax = $x0 + $W / 2;
        $ay = $y0 + $r;
        $cut = [[$x0 + $W, $y0 + $L], [$x0, $y0 + $L]];
        for ($i = 0; $i <= 48; $i++) {
            $a = M_PI + M_PI * $i / 48;
            $cut[] = [$ax + $r * cos($a), $ay + $r * sin($a)];
        }
        $items[] = ['k' => 'poly', 'p' => $cut, 's' => self::INK, 'lw' => 0.25];
        foreach ([[$x0, $y0 + $L, -1, 1], [$x0 + $W, $y0 + $L, 1, 1]] as [$cx, $cy, $sx, $sy]) {
            $items[] = ['k' => 'line', 'x1' => $cx + $sx * 2, 'y1' => $cy, 'x2' => $cx + $sx * 9, 'y2' => $cy, 's' => self::INK, 'lw' => 0.25];
            $items[] = ['k' => 'line', 'x1' => $cx, 'y1' => $cy + $sy * 2, 'x2' => $cx, 'y2' => $cy + $sy * 9, 's' => self::INK, 'lw' => 0.25];
        }
        $items[] = $this->text($ax, $y0 + 9, 'TOPP', self::PT8, true, self::LINE, 'C');

        $R = $this->def['hole_diameter'] / 2;
        // Samme tekststørrelse i alle hullene: den største som får plass i alle.
        $size = min(array_map(fn($h) => isset($h['symbol']) ? 99.0 : $this->fitSize($h['label']), $v['holes']));
        if ($size < 3.2) {
            $this->warnings['small'] = 'Noen regnestykker er så lange at teksten i hullene blir liten.';
        }
        foreach ($this->def['holes'] as $i => [$hx, $hy]) {
            [$cx, $cy] = $this->toSheet($hx, $hy);
            $items[] = ['k' => 'circle', 'x' => $cx, 'y' => $cy, 'r' => $R + 1.5, 'f' => self::HOLE_FILL];
            $items[] = ['k' => 'circle', 'x' => $cx, 'y' => $cy, 'r' => $R, 's' => self::LINE, 'lw' => 0.25, 'd' => [0.8, 0.8]];
            array_push($items, ...$this->holeContent($v['holes'][$i], $cx, $cy, $size));
        }

        // Bokstaven til brettet nederst til høyre på arket, under utskytingsbanen,
        // så arket kan kjennes igjen når det er klippet ut.
        $items[] = $this->text($x0 + $W - 10, $y0 + $L - 5, $board, 9.0, true, self::RULE, 'C');

        $note = $num ? "Sett $num" : ($this->sharedHoleSheet() && $this->p['variants'] > 1 ? 'Samme hullark for alle settene' : '');
        if ($note !== '') {
            $items[] = $this->text($x0 + 4, $y0 + $L - 4, $note, self::PT8, false, self::LINE);
        }

        // Selve arket, dreid 90° på siden.
        $page[] = ['k' => 'group', 'm' => $this->sheetMatrix(), 'items' => $items];

        array_push($page, ...$this->ruler(self::M, 197.0));

        $label = 'Hullark' . ($num ? " $num" : '');
        $this->addPage('holes', $label, $num, $page);
    }

    /** Spillkoordinater (mm) → punkt på A4. */
    public function toSheet(float $x, float $y): array
    {
        return [
            self::SHEET_X + $x + $this->def['sheet']['width'] / 2,
            self::SHEET_Y + $this->def['sheet']['top_y'] - $y,
        ];
    }

    /** Største skriftstørrelse (mm) der teksten (bredde × versalhøyde 0,718 em) ligger innenfor content_diameter. */
    public function fitSize(string $s): float
    {
        $Rc = $this->def['content_diameter'] / 2;
        $em = $this->tw($s, 1.0, true);
        return min(12.0, $Rc / sqrt(($em / 2) ** 2 + 0.359 ** 2));
    }

    /** Innholdet i ett hull, innenfor content_diameter. */
    private function holeContent(array $hole, float $cx, float $cy, float $size): array
    {
        if (isset($hole['symbol'])) {
            return $this->symbol($hole['symbol'], $cx, $cy, $this->def['content_diameter'] / 2 * 0.86);
        }
        return [$this->text($cx, $cy + 0.359 * $size, $hole['label'], $size, true, self::INK, 'C')];
    }

    /* ------------------------------------------------------------- Verdiark */

    private function valueSheet(array $v, ?int $num): void
    {
        $this->orient(true);
        $what = $this->p['content'] === 'letters' ? 'Hver bokstav' : 'Hvert symbol';
        [$items, $y] = $this->header('Verdiark', $num,
            "$what i kulespillet har en verdi. Bruk verdiene når du regner ut poengene og løser oppgavene.");
        // Kort i full bredde. Kantene ligger inntil hverandre, så ett klipp skiller to kort.
        $rows = intdiv(count($v['holes']) + 2, 3);
        $cw = (self::RIGHT - self::M) / 3;
        $ch = min(56.0, (self::BOTTOM - 7 - $y) / $rows);
        $size = 0.42 * $ch;
        $vs = min(0.34 * $ch, ...array_map(fn($h) => ($cw - 46) / $this->tw('= ' . $h['value'], 1.0, true), $v['holes']));
        foreach ($v['holes'] as $i => $h) {
            $x = self::M + ($i % 3) * $cw;
            $yy = $y + intdiv($i, 3) * $ch;
            $items[] = $this->box($x, $yy, $cw, $ch);
            $cx = $x + 24;
            $cy = $yy + $ch / 2;
            if (isset($h['symbol'])) {
                array_push($items, ...$this->symbol($h['symbol'], $cx, $cy, min(15.0, 0.32 * $ch)));
            } else {
                $items[] = $this->text($cx, $cy + 0.359 * $size, $h['label'], $size, true, self::INK, 'C');
            }
            $items[] = $this->text($x + 42, $cy + 0.359 * $vs, '= ' . $h['value'], $vs, true, self::INK);
        }
        $items[] = $this->text(self::M, $y + $rows * $ch + 5.5, 'Tips: Heng opp verdiarket, eller legg det ved siden av spillet. Klipp gjerne ut kortene.', self::PT10, false, self::INK2);
        $this->addPage('values', 'Verdiark' . ($num ? " $num" : ''), $num, $items);
    }

    /* ------------------------------------------------------------- Oppgaver */

    private function taskSheet(array $v, ?int $num): void
    {
        $this->orient(true);
        $sections = [];
        if ($this->p['task_round']) {
            $n = $this->p['balls'];
            $sections[] = ['title' => 'Kulerunde', 'text' => $this->roundText(), 'rows' => [[
                8 + ($n + 2) * 8.5 + self::PAD,
                function (float $x, float $y, float $w): array {
                    $tw = ($w - 3 * self::PAD) / 2;
                    return [...$this->roundTable($x + self::PAD, $y + 3, $tw, 'Runde 1'),
                            ...$this->roundTable($x + 2 * self::PAD + $tw, $y + 3, $tw, 'Runde 2')];
                },
            ]]];
        }
        if ($v['calc']) {
            $what = $this->p['content'] === 'letters' ? 'hver bokstav' : 'hvert symbol';
            $sections[] = ['title' => 'Regn med verdiene', 'text' => "Skriv verdien under $what, og regn ut svaret.",
                'rows' => array_map(fn($i, $c) => [23.0, fn(float $x, float $y): array => $this->calcItem($x + self::PAD, $y + 8, $i, $c, $v['holes'])],
                    array_keys($v['calc']), $v['calc'])];
        }
        if ($v['find']) {
            $cols = $this->p['find_size'] === 2 ? 2 : 1;
            $rows = [];
            foreach (array_chunk($v['find'], $cols, true) as $row) {
                $rows[] = [18.0, function (float $x, float $y, float $w) use ($row, $cols, $v): array {
                    $items = $cols === 2 ? [['k' => 'line', 'x1' => $x + $w / 2, 'y1' => $y, 'x2' => $x + $w / 2, 'y2' => $y + 18, 's' => self::INK, 'lw' => self::FRAME]] : [];
                    foreach ($row as $i => $f) {
                        array_push($items, ...$this->findItem($x + ($i % $cols) * $w / $cols + 3, $y + 7.5, $i, $f, $v['holes'], $w / $cols - 4));
                    }
                    return $items;
                }];
            }
            $sections[] = ['title' => 'Finn hullene', 'text' => $this->findText(), 'rows' => $rows];
        }
        $this->flowTasks($sections, $num, $this->taskLead(), 'Oppgaver' . ($num ? " $num" : ''));
    }

    private function taskLead(): string
    {
        return match ($this->p['content']) {
            'numbers'     => 'Legg hullarket i papirbrettet og skyv det inn under kulespillet. Tallet i hullet er poengene kula gir.',
            'expressions' => 'Legg hullarket i papirbrettet og skyv det inn under kulespillet. Regn ut stykket i hullet kula havner i. Svaret er poengene.',
            'letters'     => 'Legg hullarket i papirbrettet og skyv det inn under kulespillet. Finn verdien til bokstaven på verdiarket.',
            default       => 'Legg hullarket i papirbrettet og skyv det inn under kulespillet. Finn verdien til symbolet på verdiarket.',
        };
    }

    private function roundText(): string
    {
        $n = $this->p['balls'];
        return match ($this->p['content']) {
            'numbers'     => "Skyt $n kuler. Skriv tallet i hullet hver kule havner i. Regn ut summen.",
            'expressions' => "Skyt $n kuler. Skriv regnestykket i hullet hver kule havner i, og regn ut svaret. Legg sammen svarene.",
            'letters'     => "Skyt $n kuler. Skriv bokstaven i hullet hver kule havner i, og verdien fra verdiarket. Legg sammen verdiene.",
            default       => "Skyt $n kuler. Tegn symbolet i hullet hver kule havner i, og skriv verdien fra verdiarket. Legg sammen verdiene.",
        };
    }

    private function findText(): string
    {
        $k = $this->p['find_size'] === 2 ? 'to' : 'tre';
        return match ($this->p['content']) {
            'numbers'     => "Hvilke $k tall i kulespillet gir til sammen summen? Skriv tallene i rutene.",
            'expressions' => "Hvilke $k regnestykker har svar som til sammen gir summen? Skriv svarene i rutene.",
            'letters'     => "Hvilke $k bokstaver har verdier som til sammen gir summen? Skriv bokstavene i rutene.",
            default       => "Hvilke $k symboler har verdier som til sammen gir summen? Tegn symbolene i rutene.",
        };
    }

    private function roundTable(float $x, float $y, float $w, string $title): array
    {
        $items = [$this->text($x, $y + 3.2, $title, self::PT12, true, self::INK)];
        $y += 5;
        $rh = 8.5;
        $cols = match ($this->p['content']) {
            'numbers'     => [['Kule', 0.24], ['Tall', 0.76]],
            'expressions' => [['Kule', 0.2], ['Regnestykke', 0.48], ['Svar', 0.32]],
            'letters'     => [['Kule', 0.2], ['Bokstav', 0.4], ['Verdi', 0.4]],
            default       => [['Kule', 0.2], ['Symbol', 0.4], ['Verdi', 0.4]],
        };
        $n = $this->p['balls'];
        $base = $rh / 2 + 0.359 * self::PT10;
        $items[] = ['k' => 'rect', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $rh, 'f' => self::SOFT];
        $cx = $x;
        foreach ($cols as [$name, $frac]) {
            $items[] = $this->text($cx + 1.8, $y + $base, $name, self::PT10, true, self::INK);
            $cx += $w * $frac;
        }
        for ($r = 1; $r <= $n; $r++) {
            $items[] = $this->text($x + $w * $cols[0][1] / 2, $y + $r * $rh + $base, (string) $r, self::PT10, false, self::INK, 'C');
        }
        $sumY = $y + ($n + 1) * $rh;
        $items[] = $this->text($x + 1.8, $sumY + $base, 'Sum', self::PT10, true, self::INK);
        // Rammer og linjer.
        for ($r = 1; $r <= $n + 1; $r++) {
            $items[] = ['k' => 'line', 'x1' => $x, 'y1' => $y + $r * $rh, 'x2' => $x + $w, 'y2' => $y + $r * $rh,
                's' => $r === $n + 1 ? self::INK : self::LINE, 'lw' => $r === $n + 1 ? self::TABLE : 0.25];
        }
        $cx = $x;
        foreach (array_slice($cols, 0, -1) as [, $frac]) {
            $cx += $w * $frac;
            $items[] = ['k' => 'line', 'x1' => $cx, 'y1' => $y, 'x2' => $cx, 'y2' => $sumY, 's' => self::LINE, 'lw' => 0.25];
        }
        $items[] = ['k' => 'rect', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => ($n + 2) * $rh, 's' => self::LINE, 'lw' => self::TABLE];
        return $items;
    }

    private const TERM_W = 13.0;
    private const OP_W = 6.0;

    /** a)  A + B − C = [  ] med en rute under hvert ledd. */
    private function calcItem(float $x, float $y, int $no, array $c, array $holes): array
    {
        $items = [$this->tag($x, $y, $no)];
        $cx = $x + 7;
        $mid = $y;                          // midtlinja til bokstavene/symbolene
        foreach ($c['terms'] as $i => $h) {
            $tc = $cx + self::TERM_W / 2;
            if (isset($holes[$h]['symbol'])) {
                array_push($items, ...$this->symbol($holes[$h]['symbol'], $tc, $mid, 3.6));
            } else {
                $items[] = $this->text($tc, $mid + 0.359 * 6, $holes[$h]['label'], 6, true, self::INK, 'C');
            }
            $items[] = $this->box($tc - 5.5, $mid + 4.5, 11, 8);
            array_push($items, ...$this->answer($tc, $mid + 8.5, (string) $holes[$h]['value'], 4.2, 10));
            $cx += self::TERM_W;
            $sign = $i < count($c['ops']) ? self::opSign($c['ops'][$i]) : '=';
            $items[] = $this->text($cx + self::OP_W / 2, $mid + 0.359 * 5, $sign, 5, true, self::INK, 'C');
            $cx += self::OP_W;
        }
        $items[] = $this->box($cx + 1, $mid - 4.5, 16, 9);
        array_push($items, ...$this->answer($cx + 9, $mid, (string) $c['answer'], 5, 15));
        return $items;
    }

    /** a)  [  ] + [  ] = 13. I fasiten står én løsning i rutene og de andre under. */
    private function findItem(float $x, float $y, int $no, array $f, array $holes, float $w): array
    {
        $target = $f['target'];
        $items = [$this->tag($x, $y, $no)];
        $cx = $x + 7;
        $first = $f['solutions'][0] ?? [];
        for ($i = 0; $i < $this->p['find_size']; $i++) {
            $items[] = $this->box($cx, $y - 4.5, 13, 9);
            if (isset($first[$i])) {
                $hole = $holes[$first[$i]];
                if (isset($hole['symbol'])) {
                    $this->pageAnswers = true;
                    if ($this->fasit) {
                        array_push($items, ...$this->symbol($hole['symbol'], $cx + 6.5, $y, 3.4));
                    }
                } else {
                    array_push($items, ...$this->answer($cx + 6.5, $y, $this->holeName($hole), 5, 12));
                }
            }
            $cx += 13;
            $sign = $i < $this->p['find_size'] - 1 ? '+' : '=';
            $items[] = $this->text($cx + 3.5, $y + 0.359 * 5, $sign, 5, true, self::INK, 'C');
            $cx += 7;
        }
        $items[] = $this->text($cx + 1, $y + 0.359 * 5.5, (string) $target, 5.5, true, self::INK);
        $more = array_map(fn($sol) => implode(' + ', array_map(fn($h) => $this->holeName($holes[$h]), $sol)), array_slice($f['solutions'], 1));
        array_push($items, ...$this->alsoLine($x + 1, $y + 8.4, $w, $more));
        return $items;
    }

    /* ---------------------------------------------------------------- Fasit */

    private function holeName(array $h): string
    {
        return $this->p['content'] === 'expressions' ? (string) $h['value'] : $h['label'];
    }

    /* --------------------------------------------------------------- Symboler */

    /** Symbol nummer $i med sentrum (cx, cy) innenfor radius r. */
    public function symbol(int $i, float $cx, float $cy, float $r): array
    {
        $sym = $this->def['symbols'][$i];
        $fill = $sym['color'];
        $poly = fn(array $pts) => [['k' => 'poly', 'p' => array_map(fn($q) => [$cx + $q[0], $cy + $q[1]], $pts), 'f' => $fill]];
        $ring = function (int $n, float $rad, float $a0) {
            $pts = [];
            for ($k = 0; $k < $n; $k++) {
                $a = $a0 + 2 * M_PI * $k / $n;
                $pts[] = [$rad * cos($a), $rad * sin($a)];
            }
            return $pts;
        };
        switch ($sym['key']) {
            case 'star':
                $pts = [];
                for ($k = 0; $k < 10; $k++) {
                    $a = -M_PI / 2 + M_PI * $k / 5;
                    $rad = $k % 2 ? $r * 0.42 : $r;
                    $pts[] = [$rad * cos($a), $rad * sin($a) + $r * 0.08];
                }
                return $poly($pts);
            case 'circle':
                return [['k' => 'circle', 'x' => $cx, 'y' => $cy, 'r' => $r * 0.82, 'f' => $fill]];
            case 'triangle':
                return $poly(array_map(fn($q) => [$q[0], $q[1] + $r * 0.18], $ring(3, $r, -M_PI / 2)));
            case 'square':
                $h = $r * 0.7;
                return $poly([[-$h, -$h], [$h, -$h], [$h, $h], [-$h, $h]]);
            case 'diamond':
                return $poly([[0, -$r], [$r * 0.68, 0], [0, $r], [-$r * 0.68, 0]]);
            case 'hexagon':
                return $poly($ring(6, $r * 0.88, 0));
            case 'cross':
                $a = $r * 0.3;
                $b = $r * 0.88;
                return $poly([[-$a, -$b], [$a, -$b], [$a, -$a], [$b, -$a], [$b, $a], [$a, $a], [$a, $b], [-$a, $b], [-$a, $a], [-$b, $a], [-$b, -$a], [-$a, -$a]]);
            case 'heart':
                $pts = [];
                $s = $r / 16.5;
                for ($k = 0; $k < 64; $k++) {
                    $t = 2 * M_PI * $k / 64;
                    $x = 16 * sin($t) ** 3;
                    $y = 13 * cos($t) - 5 * cos(2 * $t) - 2 * cos(3 * $t) - cos(4 * $t);
                    $pts[] = [$x * $s, -($y + 2.5) * $s];
                }
                return $poly($pts);
            default:    // måne: ytre sirkel minus en forskjøvet sirkel
                $R1 = $r * 0.9;
                $R2 = $r * 0.74;
                $d = $r * 0.46;
                $ix = ($d * $d + $R1 * $R1 - $R2 * $R2) / (2 * $d);
                $iy = sqrt(max(0, $R1 * $R1 - $ix * $ix));
                $t1 = atan2($iy, $ix);
                $p1 = atan2($iy, $ix - $d);
                $pts = [];
                for ($k = 0; $k <= 40; $k++) {
                    $a = $t1 + (2 * M_PI - 2 * $t1) * $k / 40;
                    $pts[] = [$R1 * cos($a) + $r * 0.12, $R1 * sin($a)];
                }
                for ($k = 0; $k <= 40; $k++) {
                    $a = (2 * M_PI - $p1) - (2 * M_PI - 2 * $p1) * $k / 40;
                    $pts[] = [$d + $R2 * cos($a) + $r * 0.12, $R2 * sin($a)];
                }
                return $poly($pts);
        }
    }
}

/**
 * Liten, deterministisk tallgenerator (xorshift32), så samme frø gir samme ark
 * uansett PHP-versjon.
 */
final class MarbleRandom
{
    private int $s;

    public function __construct(int $seed)
    {
        $this->s = ($seed & 0xFFFFFFFF) ?: 0x9E3779B9;
        for ($i = 0; $i < 4; $i++) {
            $this->next();
        }
    }

    public function next(): int
    {
        $x = $this->s;
        $x ^= ($x << 13) & 0xFFFFFFFF;
        $x ^= $x >> 17;
        $x ^= ($x << 5) & 0xFFFFFFFF;
        return $this->s = $x & 0xFFFFFFFF;
    }

    /** Heltall i [min, max]. */
    public function int(int $min, int $max): int
    {
        if ($max <= $min) {
            return $min;
        }
        return $min + $this->next() % ($max - $min + 1);
    }

    public function shuffle(array &$a): void
    {
        for ($i = count($a) - 1; $i > 0; $i--) {
            $j = $this->int(0, $i);
            [$a[$i], $a[$j]] = [$a[$j], $a[$i]];
        }
    }
}
