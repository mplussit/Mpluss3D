<?php
/**
 * Tester for blinkspillet. Tas inn av tests/run.php og bruker
 * hjelpefunksjonene der (test, ok, eq, near, rejects …).
 */
declare(strict_types=1);

echo "\nBlinkspill\n";

$target = TargetModel::load(__DIR__ . '/../app/config');

/** Ytterpunktene som kan være trange: få og mange felt, små og store brikker, tynn og tykk fjær. */
$tgShapes = [
    [],
    ['size' => 140, 'ring_type' => 'A', 'piece' => 18],
    ['ring_type' => 'C', 'piece' => 12, 'spring' => 1.2],
    ['size' => 160, 'piece' => 12, 'spring' => 1.0, 'clearance' => 0.4],
    ['ring_type' => 'C', 'size' => 140, 'piece' => 12, 'numbered' => true, 'piece_values' => [1, 6, 9, 10]],
];
$tgContents = [
    'numbers'     => ['content' => 'numbers'],
    'factors'     => ['content' => 'factors', 'factor_max' => 10],
    'plus'        => ['content' => 'expressions', 'ops' => ['+'], 'expr_max' => 100],
    'gange'       => ['content' => 'expressions', 'ops' => ['*'], 'expr_max' => 100],
    'begge'       => ['content' => 'expressions'],
    'egne'        => ['content' => 'custom'],
];
/** Validerte valg for et innhold og et sett mål, med oppgaver og uten tall på brikkene. Egne tall fylles ut etter antall felt. */
$tp = function (array $in) use ($target): array {
    if (($in['content'] ?? '') === 'custom') {
        $in += ['values' => array_slice([100, 50, 25, 10], 0, ($in['ring_type'] ?? '') === 'A' ? 3 : 4)];
    }
    return $target->validate($in + ['numbered' => false, 'task_calc' => true, 'task_find' => true]);
};

/** Tegneelementene på en side uten grupper: hvert punkt på A4 i mm. @return list<array{k:string,pts:list<array{float,float}>,t:?string}> */
$tgFlat = function (array $items, array $m = [1, 0, 0, 1, 0, 0]) use (&$tgFlat): array {
    $at = fn(float $x, float $y): array => [$m[0] * $x + $m[2] * $y + $m[4], $m[1] * $x + $m[3] * $y + $m[5]];
    $out = [];
    foreach ($items as $it) {
        if ($it['k'] === 'group') {
            [$a, $b, $c, $d, $e, $f] = $it['m'];
            [$x, $y] = $at($e, $f);
            array_push($out, ...$tgFlat($it['items'], [
                $m[0] * $a + $m[2] * $b, $m[1] * $a + $m[3] * $b, $m[0] * $c + $m[2] * $d, $m[1] * $c + $m[3] * $d, $x, $y,
            ]));
            continue;
        }
        $pts = match ($it['k']) {
            'rect'   => [$at($it['x'], $it['y']), $at($it['x'] + $it['w'], $it['y'] + $it['h'])],
            'line'   => [$at($it['x1'], $it['y1']), $at($it['x2'], $it['y2'])],
            'circle' => [$at($it['x'] - $it['r'], $it['y'] - $it['r']), $at($it['x'] + $it['r'], $it['y'] + $it['r'])],
            'text'   => [$at($it['x'], $it['y'])],
            default  => [],
        };
        $out[] = ['k' => $it['k'], 'pts' => $pts, 't' => $it['t'] ?? null];
    }
    return $out;
};

test('blinkspill: standardverdier og ugyldige valg', function () use ($target) {
    $p = $target->validate([]);
    eq([180.0, 'B', 16.0, 5, 0.8, 'numbers'], [$p['size'], $p['ring_type'], $p['piece'], $p['pieces'], $p['spring'], $p['content']]);
    eq(['+', '*'], $target->validate(['content' => 'expressions', 'ops' => '*,+'])['ops']);
    eq([50, 0, 10], $target->validate(['ring_type' => 'A', 'content' => 'custom', 'values' => '50,0,10'])['values']);
    foreach ([['size', 190], ['size', 145], ['ring_type', 'D'], ['ring_type', ['A']], ['numbered', 'kanskje'], ['piece_each', 5], ['piece', 11], ['spring', 0.9], ['clearance', 0.5], ['pieces', 9],
        ['content', 'cube()'], ['content', ['x']], ['ops', '+,-'], ['expr_max', 30], ['seed', '0'], ['seed', '1; rm'], ['variants', 11],
        ['task_score', 'kanskje']] as [$k, $v]) {
        rejects($target, [$k => $v], $k);
    }
    rejects($target, ['size' => 140, 'piece' => 16], 'piece');                     // for smale felt
    foreach (['', '0,2', '11', '2,x', '2.5', [[2]], [1, 2, 3, 4, 5, 6, 7], 'cube()'] as $values) {
        rejects($target, ['numbered' => true, 'piece_values' => $values], 'piece_values');
    }
    rejects($target, ['numbered' => true, 'piece_values' => '5', 'piece_each' => 2], 'piece_each');           // for få
    rejects($target, ['numbered' => true, 'piece_values' => '1,2,3,4,5', 'piece_each' => 3], 'piece_each');   // for mange
    eq([2, 5, 9], $target->validate(['piece_values' => '9,2,5,2'])['piece_values']);
    rejects($target, ['num_min' => 8, 'num_max' => 3], 'num_max');
    rejects($target, ['num_min' => 1, 'num_max' => 3], 'num_max');                 // fire felt trenger fire tall
    rejects($target, ['content' => 'expressions', 'ops' => ''], 'ops');
    foreach ([null, '1,2,3', '1,2,3,x', '1,2,3,1000', '1,2,3,-1', [1, 2, 3, 1.5], [1, 2, 3, [4]]] as $values) {
        rejects($target, ['content' => 'custom', 'values' => $values], 'values');
    }
});

test('blinkspill: enkelt oppsett – standardvalgene passer til A, B og C, med tall på brikkene og uten oppgaver', function () use ($target) {
    $d = $target->schema();
    eq([3, 12], $d['piece_total']);
    foreach (['A', 'B', 'C'] as $type) {
        // Fra ett til så mange tall som kan velges. Siden øker antallet når det bare er ett tall (enoughEach i target.js).
        foreach ([[5], [2, 3], [2, 3, 4], [1, 2, 3, 4, 5, 6]] as $values) {
            foreach ([true, false] as $score) {
                $each = max($d['defaults']['piece_each'], (int) ceil($d['piece_total'][0] / count($values)));
                $p = $target->validate(['ring_type' => $type, 'piece_values' => $values, 'piece_each' => $each, 'task_score' => $score]);
                ok($p['numbered'] && $p['content'] === 'numbers');
                eq(array_merge(['Veiledning', "Blinkark $type"], $score ? ["Poengskjema $type"] : []), array_column($target->sheets($p)->build()['pages'], 'label'));
            }
        }
        $target->validate(['ring_type' => $type, 'numbered' => false]);
    }
});

test('blinkspill: brikkene får plass i alle feltene som godtas', function () use ($target) {
    $n = 0;
    foreach (range(140, 180, 10) as $size) {
        foreach (['A', 'B', 'C'] as $ring_type) {
            foreach (range(12, 18) as $piece) {
                try {
                    $p = $target->validate(compact('size', 'ring_type', 'piece'));
                } catch (ValidationException) {
                    continue;
                }
                $walls = $target->walls($p);
                $wall = $target->definition()['grid']['wall'];
                $sectors = $target->sectors($p);
                $rings = count($sectors);
                eq($rings, count($walls));
                ok(2 * $walls[0] - $wall >= $piece + 1, "$size/$ring_type/$piece: midten");
                for ($i = 1; $i < $rings; $i++) {
                    ok($walls[$i] - $walls[$i - 1] - $wall >= $piece + 1 - 1e-9, "$size/$ring_type/$piece: ring $i");
                    // Mellom ekene, der brikken ligger midt i feltet
                    $half = ($walls[$i] + $walls[$i - 1]) / 2 * sin(M_PI / $sectors[$i]) - $wall / 2;
                    ok($half >= ($piece + 1) / 2, "$size/$ring_type/$piece: for trangt mellom ekene i ring $i");
                }
                $n++;
            }
        }
    }
    ok($n > 40, "bare $n kombinasjoner godtatt");
});

test('blinkspill: poengene stemmer med det som står i feltene, og midten gir mest', function () use ($target, $tp, $tgContents) {
    foreach ($tgContents as $name => $in) {
        foreach (['A', 'B', 'C'] as $ring_type) {
            foreach ([1, 77, 4242] as $seed) {
                $p = $tp($in + ['ring_type' => $ring_type, 'piece' => 12, 'seed' => $seed, 'variants' => 3]);
                foreach ($target->sheets($p)->variants() as $v) {
                    $cells = $v['cells'];
                    eq(['A' => 9, 'B' => 13, 'C' => 17][$ring_type], count($cells), "$name: antall felt");
                    eq(count($cells), count(array_unique(array_map(fn($c) => "{$c['ring']}/{$c['q']}", $cells))));
                    foreach ($cells as $c) {
                        ok((bool) preg_match('/^(\d+)(?: (\+|·) (\d+))?$/u', $c['label'], $m), "$name: «{$c['label']}»");
                        $value = match ($m[2] ?? '') { '' => (int) $m[1], '+' => $m[1] + $m[3], '·' => $m[1] * $m[3] };
                        eq($value, $c['value'], "$name: {$c['label']}");
                        eq(['' => '', '+' => '+', '·' => '*'][$m[2] ?? ''], $c['op'], "$name: {$c['label']}");
                        ok($c['value'] <= $cells[0]['value'], "$name: {$c['label']} gir mer enn midten");
                        if ($in['content'] === 'expressions') {
                            ok(in_array($c['op'], $p['ops'], true) && $value <= $p['expr_max'], "$name: {$c['label']}");
                        }
                    }
                    if ($in['content'] === 'expressions') {
                        eq(count($cells), count(array_unique(array_column($cells, 'label'))), "$name: ulike stykker");
                    } elseif ($in['content'] !== 'factors') {
                        for ($r = 1; $r < count($target->sectors($p)); $r++) {
                            eq(1, count(array_unique(array_column(array_filter($cells, fn($c) => $c['ring'] === $r), 'value'))), "$name: ring $r");
                        }
                    }
                }
            }
        }
    }
    // Standardvalget i Regnestykker gir begge regneartene
    $ops = array_count_values(array_column($target->sheets($tp(['content' => 'expressions']))->variants()[0]['cells'], 'op'));
    ok(min($ops['+'] ?? 0, $ops['*'] ?? 0) >= 6, 'både pluss og gange: ' . json_encode($ops));
});

test('blinkspill: samme frø gir samme ark, nytt frø og nytt sett gir nye tall', function () use ($target, $tp) {
    foreach (['numbers', 'factors', 'expressions'] as $c) {
        $cells = fn(int $seed) => array_map(fn($v) => array_column($v['cells'], 'label'),
            $target->sheets($tp(['content' => $c, 'variants' => 3, 'seed' => $seed]))->variants());
        eq($cells(7), $cells(7), $c);
        ok($cells(7) !== $cells(8), "$c: nytt frø");
        ok(count(array_unique(array_map('json_encode', $cells(7)))) > 1, "$c: settene er like");
    }
});

test('blinkspill: riktige svar i «Regn ut poengene» og alle løsningene i «Finn treffene»', function () use ($target, $tp, $tgContents) {
    foreach ($tgContents as $name => $in) {
        foreach ([2, 3] as $k) {
            $p = $tp($in + ['calc_count' => 8, 'find_count' => 8, 'find_size' => $k, 'variants' => 3]);
            foreach ($target->sheets($p)->variants() as $v) {
                $cells = $v['cells'];
                eq(8, count($v['calc']), "$name: oppgaver");
                foreach ($v['calc'] as $t) {
                    if (isset($t['hits'])) {
                        eq($p['pieces'], array_sum($t['hits']), "$name: antall brikker");
                        ok(max($t['hits']) >= 2, "$name: ingenting å gange");
                        $byRing = [];
                        foreach ($cells as $c) {
                            $byRing[$c['ring']] = $c['value'];
                        }
                        $sum = array_sum(array_map(fn($h, $x) => $h * $x, $t['hits'], $byRing));
                    } else {
                        eq(count($t['cells']), count(array_unique($t['cells'])), "$name: ulike felt");
                        $sum = array_sum(array_map(fn($i) => $cells[$i]['value'], $t['cells']));
                    }
                    eq($sum, $t['answer'], "$name: svar");
                }
                $values = array_values(array_unique(array_column($cells, 'value')));
                ok(count($v['find']) > 0, "$name: ingen «Finn treffene»");
                eq(count($v['find']), count(array_unique(array_column($v['find'], 'target'))), "$name: ulike summer");
                foreach ($v['find'] as $f) {
                    // Alle måtene, uten hensyn til rekkefølgen
                    $all = [];
                    foreach ($values as $a) {
                        foreach ($values as $b) {
                            foreach ($k === 3 ? $values : [0] as $c) {
                                if ($a + $b + $c === $f['target']) {
                                    $set = $k === 3 ? [$a, $b, $c] : [$a, $b];
                                    rsort($set);
                                    $all[implode('+', $set)] = true;
                                }
                            }
                        }
                    }
                    $got = array_map(function ($s) { rsort($s); return implode('+', $s); }, $f['solutions']);
                    sort($got);
                    $want = array_map('strval', array_keys($all));
                    sort($want);
                    eq($want, $got, "$name: løsningene for {$f['target']}");
                }
            }
        }
    }
});

test('blinkspill: teksten står innenfor feltet sitt på arket', function () use ($target, $tp, $tgContents, $tgShapes) {
    $w = $target->definition()['grid']['wall'];
    foreach ($tgContents as $name => $in) {
        foreach ($tgShapes as $shape) {
            foreach ([1, 9, 300] as $seed) {
                $p = $tp($in + $shape + ['seed' => $seed]);
                $sheets = $target->sheets($p);
                $ring = $target->ringWidth($p);
                $cells = $sheets->variants()[0]['cells'];
                $size = $sheets->labelSize($cells);
                ok($size >= 2.8, "$name " . json_encode($shape) . ": for liten tekst ($size mm)");
                foreach ($cells as $c) {
                    if ($c['q'] === null) {
                        continue;
                    }
                    $r = ($c['ring'] + 0.5) * $ring;
                    $half = $sheets->tw($c['label'], $size, true) / 2;
                    [$in1, $out] = [$r - 0.36 * $size, $r + 0.36 * $size];
                    $a = M_PI / $target->sectors($p)[$c['ring']];
                    ok($in1 >= $c['ring'] * $ring + $w / 2, "$name: {$c['label']} går inn i den innerste veggen");
                    ok(hypot($half, $out) <= ($c['ring'] + 1) * $ring - $w / 2, "$name: {$c['label']} går inn i den ytterste veggen");
                    ok($in1 * sin($a) - $half * cos($a) >= $w / 2, "$name: {$c['label']} går over i nabofeltet");
                    // Merket med A, B eller C står i det ytterste feltet foran (q 0), ved eka til høyre
                    [$mx, $my] = $sheets->markSpot();
                    if ($c['q'] === 0 && $c['ring'] === count($target->sectors($p)) - 1) {
                        $gap = hypot(max(0, $mx - $half), max(0, abs($my - $r) - 0.5 * $size));
                        ok($gap > TargetSheets::MARK_R + 1, "$name: {$c['label']} går inn i merket ($gap mm)");
                        ok(hypot($mx, $my) + TargetSheets::MARK_R < $p['size'] / 2 - 1, "$name: merket er utenfor arket");
                        ok(hypot($mx, $my) - TargetSheets::MARK_R > $c['ring'] * $ring + $w / 2, "$name: merket er under veggen");
                        ok(($my - $mx) * M_SQRT1_2 - TargetSheets::MARK_R > $w / 2, "$name: merket er under eka");
                    }
                }
            }
        }
    }
});

test('blinkspill: tekst som kan leses opp ned, får strek under', function () {
    foreach (['6', '9', '66', '86', '6 · 6', '6 · 8', '9 + 1', '16'] as $s) {
        ok(TargetSheets::flips($s), "$s skal ha strek");
    }
    foreach (['8', '1', '0', '69', '96', '2', '26', '5 · 6', '8 + 1'] as $s) {
        ok(!TargetSheets::flips($s), "$s skal ikke ha strek");
    }
});

test('blinkspill: katapulten når alle feltene før stopperen, uten å tøye fjæra for mye', function () use ($target) {
    foreach (range(140, 180, 10) as $size) {
        foreach (range(12, 18) as $piece) {
            foreach ([0.8, 1.0, 1.2] as $spring) {
                try {
                    $p = $target->validate(['size' => $size, 'ring_type' => 'A', 'piece' => $piece, 'spring' => $spring]);
                } catch (ValidationException) {
                    continue;
                }
                $name = "$size/$piece/$spring";
                $d = $target->describeShots($p);
                ok(0 < $d['near'] && $d['near'] < $d['middle'] && $d['middle'] < $d['far'] && $d['far'] + 4 <= $d['stop'], "$name: " . json_encode($d));
                // PLA tåler ca. 2 % før det gir seg
                $far = $target->shot($p, 2 * $target->trayOuter($p));
                ok($far['strain'] * $d['stop'] / $far['draw'] < 0.015, "$name: tøyning ved stopperen " . $far['strain'] * $d['stop'] / $far['draw']);
                // Foten rekker forbi midten av fingerplaten når fjæra er trukket helt ned
                $c = $target->catapult($p);
                $def = $target->definition()['catapult'];
                $end = $def['taper'] + $def['length'] + $def['rest'] + $piece + $def['tab'] / 2;
                ok($c['foot'][8] > $target->catapultPoint($p, $end, 0, $def['stop'])[0], "$name: foten er for kort");
            }
        }
    }
});

test('blinkspill: katapulten er ca. 70 mm lang, og kan dreies i et dypt feste mot alle feltene', function () use ($target) {
    $def = $target->definition();
    [$t, $c] = [$def['tray'], $def['catapult']];
    foreach (range(140, 180, 10) as $size) {
        foreach (['A', 'B', 'C'] as $ring_type) {
            foreach ([12, 16, 18] as $piece) {
                try {
                    $p = $target->validate(compact('size', 'ring_type', 'piece'));
                } catch (ValidationException) {
                    continue;
                }
                $name = "$size/$ring_type/$piece";
                $parts = array_column($target->parts($p), null, 'key');
                $b = $parts['catapult']['bounds'];
                near(70, $b['max'][0] - $b['min'][0], 3, "$name: lengde");
                $v = $parts['catapult']['variables'];
                [$x, $r, $from, $to] = $v['peg'];
                ok($t['dock_h'] - $from >= 9.5, "$name: tappen er for kort");
                ok($to > $t['dock_h'], "$name: foten går ned i festet");
                near($parts['tray']['variables']['hole_r'], $r + $p['clearance'], 1e-9, "$name: klaring");
                near($t['pivot'], $x, 1e-9, "$name: tappen står ikke midt i hullet");
                // Uten støtte: overhenget på den runde tappen er høyst 45°
                ok($c['width'] / 2 / $r <= M_SQRT1_2 + 1e-9, "$name: for mye overheng");
                // Foten går klar av veggen rundt hullet i alle stillinger
                ok($v['foot'][12] - $x > $t['dock_r'], "$name: foten tar i festet");
                // Midten av hvert felt er innenfor dreiningen for den nærmeste, og for de andre katapultene
                $d = $target->trayOuter($p) + $t['pivot'];
                foreach ($target->sectors($p) as $ring => $n) {
                    $m = $ring ? ($ring + 0.5) * $target->ringWidth($p) : 0;
                    for ($q = 0; $q < $n; $q++) {
                        // Et sted midt i ringen er nok, så langt ut mot ekene som brikken har plass
                        $free = $ring ? 180 / $n - rad2deg(asin(($piece + $def['grid']['wall']) / 2 / $m)) : 0;
                        $best = min(array_map(function ($a) use ($m, $q, $d, $n, $free) {
                            $phi = deg2rad(-90 + 360 / $n * $q + $a * $free);
                            return abs(rad2deg(atan2($m * cos($phi), $d + $m * sin($phi))));
                        }, [-1, -0.5, 0, 0.5, 1]));
                        ok($best < $c['turn'] - 1, "$name: ring $ring felt $q krever {$best}°");
                    }
                }
            }
        }
    }
});

test('blinkspill: antall deler og brikker til fire spillere', function () use ($target, $tp) {
    $parts = $target->parts($tp(['pieces' => 6]));
    eq(['grid' => 1, 'tray' => 1, 'catapult' => 4, 'piece' => 24], array_column($parts, 'count', 'key'));
    eq(4, count(array_unique(array_column($parts, 'filename'))));
    foreach ($parts as $part) {
        eq($part['bounds']['min'][2], 0, "{$part['key']} skal ligge på byggeplaten");
    }
    // Arkene påvirker ikke delene i hurtigbufferen
    $keys = fn(array $in) => array_column($target->parts($tp($in)), 'cache_key');
    eq($keys([]), $keys(['content' => 'factors', 'seed' => 99, 'pieces' => 3, 'variants' => 4]));
});

test('blinkspill: STL-ene er lukkede og målriktige', function () use ($target, $tgShapes, $config, $binary, $tmp) {
    if (!$binary) {
        throw new SkipTest('OpenSCAD mangler');
    }
    $scad = ScadGenerator::fromConfig($config);
    $inspector = new StlInspector();
    foreach ($tgShapes as $case) {
        foreach ($target->parts($target->validate($case)) as $part) {
            $scad->render($part['scad'], $part['variables'], "$tmp/target.stl");
            $r = $inspector->inspect("$tmp/target.stl", $part['bounds'], 0.02, 1, $part['euler']);
            ok($r['ok'], json_encode($case) . " {$part['key']}: " . implode(' ', $r['problems']));
        }
    }
});

test('blinkspill: alt på sidene ligger innenfor A4, og arket er i 1:1', function () use ($target, $tp, $tgContents, $tgShapes, $tgFlat) {
    foreach ($tgContents as $name => $in) {
        foreach ($tgShapes as $shape) {
            foreach ([['calc_count' => 1, 'find_count' => 1], ['calc_count' => 8, 'find_count' => 8, 'pieces' => 8, 'variants' => 2],
                ['numbered' => true, 'calc_count' => 8, 'find_count' => 8, 'piece_values' => [6, 9, 10], 'piece_each' => 4]] as $counts) {
                foreach ([false, true] as $fasit) {
                    foreach ($target->sheets($tp($counts + $in + $shape) + ['_fasit' => $fasit])->build()['pages'] as $page) {
                        foreach ($tgFlat($page['items']) as $it) {
                            foreach ($it['pts'] as [$x, $y]) {
                                ok($x >= 5 && $x <= 292 && $y >= 5 && $y <= 205, "$name: «{$page['label']}» {$it['k']} {$it['t']} i ($x, $y)");
                            }
                        }
                    }
                }
            }
        }
    }
    $items = $target->sheets($tp(['size' => 150, 'piece' => 14]))->build()['pages'][1]['items'];
    $circles = array_filter($tgFlat($items), fn($it) => $it['k'] === 'circle');
    near(150, max(array_map(fn($it) => $it['pts'][1][0] - $it['pts'][0][0], $circles)), 1e-9, 'diameter på arket');
});

test('blinkspill: PDF med faner, sett og fasit', function () use ($target, $tp, $tgContents) {
    foreach ($tgContents as $name => $in) {
        foreach ([false, true] as $fasit) {
            $pdf = $target->renderPdf($tp($in) + ['_fasit' => $fasit]);
            ok(str_starts_with($pdf, '%PDF'));
            eq(['Veiledning', 'Blinkark B', 'Poengskjema B', 'Oppgaver B'], LabelPdf::lastPageTitles(), $name);
            eq([4], LabelPdf::lastAnswerPages(), $name);
            $pages = pdfPages($pdf);
            eq(4, count($pages));
            foreach ($pages as $i => $page) {
                eq([297.0, 210.0], [$page['w'], $page['h']], 'liggende A4');
                eq($fasit && $i === 3, str_contains($page['c'], '(FASIT) Tj'), "$name side " . ($i + 1) . ': FASIT');
            }
        }
    }
    $target->renderPdf($tp(['task_score' => false, 'task_calc' => false, 'task_find' => false, 'variants' => 2]));
    eq(['Veiledning', 'Blinkark B 1', 'Blinkark B 2'], LabelPdf::lastPageTitles());
});

test('blinkspill: ringene A, B og C har ulike antall rom, er merket, og passer til samme bunn', function () use ($target, $tp, $tgFlat) {
    $rooms = $files = $fixed = [];
    foreach (['A', 'B', 'C'] as $type) {
        $p = $tp(['ring_type' => $type]);
        $sectors = $target->sectors($p);
        eq(4, end($sectors), "$type: ett felt foran hver katapult ytterst");
        $rooms[] = array_sum($sectors);
        $parts = array_column($target->parts($p), null, 'key');
        $files[] = $parts['grid']['filename'];
        unset($parts['grid']);
        $fixed[] = array_column($parts, 'cache_key');
        // Bokstaven på arket, i fanene, i overskriften og i margen
        $built = $target->sheets($p)->build()['pages'];
        eq(["Blinkark $type", "Poengskjema $type", "Oppgaver $type"], array_column(array_slice($built, 1), 'label'));
        $on = fn(array $items) => array_filter(array_column($tgFlat($items), 't'));
        ok(in_array($type, $on($target->sheets($p)->sheetItems($target->sheets($p)->variants()[0])), true), "$type mangler på arket");
        ok(in_array("Blinkspill · Blinkark $type", $on($built[1]['items']), true), "$type mangler i overskriften");
        foreach (array_diff(['A', 'B', 'C'], [$type]) as $other) {
            ok(!in_array($other, $on($built[1]['items']), true), "arket til $type er merket $other");
        }
        eq("blinkspill-ark-$type-tall.pdf", $target->pdfFilename($p));
        $lines = array_filter($target->describe($p)['sheet']['items'], fn($it) => $it['k'] === 'line' && $it['s'] !== '#000000');
        eq(array_sum($sectors) - 1, count($lines), "$type: streker på arket");
    }
    eq([9, 13, 17], $rooms);
    eq(['mplus-blinkspill-ringer-A-180mm.stl', 'mplus-blinkspill-ringer-B-180mm.stl', 'mplus-blinkspill-ringer-C-180mm.stl'], $files);
    eq($fixed[0], $fixed[1], 'bunnen, katapulten og brikkene er de samme for alle ringene');
    eq($fixed[0], $fixed[2]);
});

test('blinkspill: brikker med tall – deler, regnestykker og alle løsningene', function () use ($target, $tp, $tgContents) {
    $p = $tp(['numbered' => true, 'piece_values' => '2,3,9', 'piece_each' => 2]);
    eq([2, 2, 3, 3, 9, 9], $target->stock($p));
    $parts = array_column($target->parts($p), null, 'key');
    eq(['grid' => 1, 'tray' => 1, 'catapult' => 4, 'piece-2' => 8, 'piece-3' => 8, 'piece-9' => 8], array_map(fn($x) => $x['count'], $parts));
    ok($parts['piece-9']['variables']['bar'] !== [] && $parts['piece-2']['variables']['bar'] === [], 'bare 9 har strek under');
    eq(6, $target->describe($p)['piece']['per_player']);
    eq([], $target->describe($tp([]))['piece']['values']);
    foreach ($tgContents as $name => $in) {
        foreach (['A', 'C'] as $type) {
            foreach ([['2,3,4', 2], ['5', 3], ['1,6,10', 3]] as [$values, $each]) {
                foreach ([2, 3] as $k) {
                    $p = $tp($in + ['ring_type' => $type, 'numbered' => true, 'piece_values' => $values, 'piece_each' => $each, 'find_size' => $k,
                        'calc_count' => 5, 'find_count' => 5]);
                    $v = $target->sheets($p)->variants()[0];
                    $at = "$name/$type/$values/$k";
                    $stock = array_count_values($target->stock($p));
                    eq(5, count($v['calc']), "$at: oppgaver");
                    foreach ($v['calc'] as $t) {
                        eq($t['answer'], array_sum(array_map(fn($n, $i) => $n * $v['cells'][$i]['value'], $t['pieces'], $t['cells'])), "$at: svar");
                        foreach (array_count_values($t['pieces']) as $n => $count) {
                            ok($count <= ($stock[$n] ?? 0), "$at: flere brikker med $n enn spilleren har");
                        }
                    }
                    ok(count($v['find']) > 0, "$at: ingen «Finn treffene»");
                    eq(count($v['find']), count(array_unique(array_column($v['find'], 'target'))), "$at: ulike summer");
                    $points = array_values(array_unique(array_column($v['cells'], 'value')));
                    foreach ($v['find'] as $f) {
                        eq($k, count($f['pieces']));
                        // Alle måtene, der like brikker kan bytte plass
                        $key = function (array $sol) use ($f): string {
                            $pairs = array_map(fn($n, $x) => sprintf('%02d·%04d', $n, $x), $f['pieces'], $sol);
                            sort($pairs);
                            return implode('+', $pairs);
                        };
                        $all = [];
                        foreach ($points as $a) {
                            foreach ($points as $b) {
                                foreach ($k === 3 ? $points : [null] as $c) {
                                    $sol = $k === 3 ? [$a, $b, $c] : [$a, $b];
                                    if (array_sum(array_map(fn($n, $x) => $n * $x, $f['pieces'], $sol)) === $f['target']) {
                                        $all[$key($sol)] = true;
                                    }
                                }
                            }
                        }
                        $got = array_map($key, $f['solutions']);
                        sort($got);
                        $want = array_keys($all);
                        sort($want);
                        eq($want, $got, "$at: løsningene for {$f['target']}");
                    }
                }
            }
        }
    }
});

test('blinkspill: poengskjema og regler når brikkene har tall', function () use ($target, $tp, $tgFlat) {
    foreach ([['2,3,4', 2, 6], ['1,2,3', 4, 12]] as [$values, $each, $n]) {
        $pages = $target->sheets($tp(['numbered' => true, 'piece_values' => $values, 'piece_each' => $each]))->build()['pages'];
        $texts = fn(int $i) => array_filter(array_column($tgFlat($pages[$i]['items']), 't'));
        // Fire rader ekstra til brikker fra de andre, i tre runder, og høye nok til å skrive i
        eq(3 * ($n + 4), count(array_keys($texts(2), '=', true)));
        $rows = array_filter($pages[2]['items'], fn($it) => $it['k'] === 'rect' && ($it['lw'] ?? 0) === 0.25);
        ok(min(array_column($rows, 'h')) >= 7.5, 'for lave rader');
        $guide = implode(' ', $texts(0));
        foreach (["Alle begynner med $n brikker", 'skifter eier', "$each med hvert tall"] as $rule) {
            ok(str_contains($guide, $rule), "veiledningen mangler «{$rule}»");
        }
    }
    $guide = implode(' ', array_filter(array_column($tgFlat($target->sheets($tp([]))->build()['pages'][0]['items']), 't')));
    ok(!str_contains($guide, 'skifter eier'), 'eierskifte gjelder bare brikker med tall');
});
