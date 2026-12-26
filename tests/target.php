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
    ['size' => 140, 'rings' => 3, 'piece' => 18],
    ['rings' => 5, 'piece' => 12, 'spring' => 1.2],
    ['size' => 160, 'piece' => 12, 'spring' => 1.0, 'clearance' => 0.4],
];
$tgContents = [
    'numbers'     => ['content' => 'numbers'],
    'factors'     => ['content' => 'factors', 'factor_max' => 10],
    'plus'        => ['content' => 'expressions', 'ops' => ['+'], 'expr_max' => 100],
    'gange'       => ['content' => 'expressions', 'ops' => ['*'], 'expr_max' => 100],
    'begge'       => ['content' => 'expressions'],
    'egne'        => ['content' => 'custom'],
];
/** Validerte valg for et innhold og et sett mål. Egne tall fylles ut etter antall felt. */
$tp = function (array $in) use ($target): array {
    if (($in['content'] ?? '') === 'custom') {
        $in += ['values' => array_slice([100, 50, 25, 10, 5], 0, $in['rings'] ?? 4)];
    }
    return $target->validate($in);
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
    eq([180.0, 4, 16.0, 5, 0.8, 'numbers'], [$p['size'], $p['rings'], $p['piece'], $p['pieces'], $p['spring'], $p['content']]);
    eq(['+', '*'], $target->validate(['content' => 'expressions', 'ops' => '*,+'])['ops']);
    eq([50, 0, 10], $target->validate(['rings' => 3, 'content' => 'custom', 'values' => '50,0,10'])['values']);
    foreach ([['size', 190], ['size', 145], ['rings', 2], ['rings', 3.5], ['piece', 11], ['spring', 0.9], ['clearance', 0.5], ['pieces', 9],
        ['content', 'cube()'], ['content', ['x']], ['ops', '+,-'], ['expr_max', 30], ['seed', '0'], ['seed', '1; rm'], ['variants', 11],
        ['task_score', 'kanskje']] as [$k, $v]) {
        rejects($target, [$k => $v], $k);
    }
    rejects($target, ['rings' => 5, 'piece' => 16], 'piece');                      // for smale felt
    rejects($target, ['num_min' => 8, 'num_max' => 3], 'num_max');
    rejects($target, ['num_min' => 1, 'num_max' => 3], 'num_max');                 // fire felt trenger fire tall
    rejects($target, ['content' => 'expressions', 'ops' => ''], 'ops');
    foreach ([null, '1,2,3', '1,2,3,x', '1,2,3,1000', '1,2,3,-1', [1, 2, 3, 1.5], [1, 2, 3, [4]]] as $values) {
        rejects($target, ['content' => 'custom', 'values' => $values], 'values');
    }
});

test('blinkspill: brikkene får plass i alle feltene som godtas', function () use ($target) {
    $n = 0;
    foreach (range(140, 180, 10) as $size) {
        foreach ([3, 4, 5] as $rings) {
            foreach (range(12, 18) as $piece) {
                try {
                    $p = $target->validate(compact('size', 'rings', 'piece'));
                } catch (ValidationException) {
                    continue;
                }
                $walls = $target->walls($p);
                $wall = $target->definition()['grid']['wall'];
                eq($rings, count($walls));
                ok(2 * $walls[0] - $wall >= $piece + 1, "$size/$rings/$piece: midten");
                for ($i = 1; $i < $rings; $i++) {
                    ok($walls[$i] - $walls[$i - 1] - $wall >= $piece + 1 - 1e-9, "$size/$rings/$piece: ring $i");
                }
                $n++;
            }
        }
    }
    ok($n > 40, "bare $n kombinasjoner godtatt");
});

test('blinkspill: poengene stemmer med det som står i feltene, og midten gir mest', function () use ($target, $tp, $tgContents) {
    foreach ($tgContents as $name => $in) {
        foreach ([3, 4, 5] as $rings) {
            foreach ([1, 77, 4242] as $seed) {
                $p = $tp($in + ['rings' => $rings, 'piece' => 12, 'seed' => $seed, 'variants' => 3]);
                foreach ($target->sheets($p)->variants() as $v) {
                    $cells = $v['cells'];
                    eq(1 + 4 * ($rings - 1), count($cells), "$name: antall felt");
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
                        for ($r = 1; $r < $rings; $r++) {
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
                    ok($in1 >= $c['ring'] * $ring + $w / 2, "$name: {$c['label']} går inn i den innerste veggen");
                    ok(hypot($half, $out) <= ($c['ring'] + 1) * $ring - $w / 2, "$name: {$c['label']} går inn i den ytterste veggen");
                    ok($half <= $in1, "$name: {$c['label']} går over i nabofeltet");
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
                    $p = $target->validate(['size' => $size, 'rings' => 3, 'piece' => $piece, 'spring' => $spring]);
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
        foreach ([3, 4, 5] as $rings) {
            foreach ([12, 16, 18] as $piece) {
                try {
                    $p = $target->validate(compact('size', 'rings', 'piece'));
                } catch (ValidationException) {
                    continue;
                }
                $name = "$size/$rings/$piece";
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
                for ($ring = 1; $ring < $rings; $ring++) {
                    $m = ($ring + 0.5) * $target->ringWidth($p);
                    for ($q = 0; $q < 4; $q++) {
                        // Et sted i feltet er nok; ekene står 45° fra midten av feltet
                        $best = min(array_map(function ($a) use ($m, $q, $d) {
                            $phi = deg2rad(-90 + 90 * $q + $a);
                            return abs(rad2deg(atan2($m * cos($phi), $d + $m * sin($phi))));
                        }, range(-30, 30, 5)));
                        ok($best < $c['turn'] - 3, "$name: ring $ring felt $q krever {$best}°");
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
            foreach ([['calc_count' => 1, 'find_count' => 1], ['calc_count' => 8, 'find_count' => 8, 'pieces' => 8, 'variants' => 2]] as $counts) {
                foreach ([false, true] as $fasit) {
                    foreach ($target->sheets($tp($in + $shape + $counts) + ['_fasit' => $fasit])->build()['pages'] as $page) {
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
            eq(['Veiledning', 'Blinkark', 'Poengskjema', 'Oppgaver'], LabelPdf::lastPageTitles(), $name);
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
    eq(['Veiledning', 'Blinkark 1', 'Blinkark 2'], LabelPdf::lastPageTitles());
});
