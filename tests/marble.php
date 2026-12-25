<?php
/**
 * Tester for «Kulespill med ark». Tas inn av tests/run.php og bruker
 * hjelpefunksjonene der (test, ok, eq, near, rejects, pdfContent).
 */
declare(strict_types=1);

echo "\nKulespill: validering, innhold og ark\n";

$marble = MarbleModel::load(__DIR__ . '/../app/config');
$mdef = $marble->definition();
$mp = fn(array $in = []) => $marble->validate($in + ['seed' => 4242]);

/**
 * Alle tegneelementene på alle sidene, med sidenummer. Elementer i en gruppe
 * (hullarket, dreid 90°) gjøres om til sidekoordinater og merkes med 'rot'.
 */
$allItems = function (array $pages): Generator {
    $flat = function (array $items, ?array $m) use (&$flat): Generator {
        $t = fn(float $x, float $y) => $m === null ? [$x, $y] : [$m[0] * $x + $m[2] * $y + $m[4], $m[1] * $x + $m[3] * $y + $m[5]];
        foreach ($items as $it) {
            if ($it['k'] === 'group') {
                yield from $flat($it['items'], $it['m']);
                continue;
            }
            if ($m !== null) {
                $it['rot'] = true;
                if ($it['k'] === 'rect') {
                    [$x1, $y1] = $t($it['x'], $it['y']);
                    [$x2, $y2] = $t($it['x'] + $it['w'], $it['y'] + $it['h']);
                    $it = ['x' => min($x1, $x2), 'y' => min($y1, $y2), 'w' => abs($x2 - $x1), 'h' => abs($y2 - $y1)] + $it;
                } elseif (isset($it['x'], $it['y'])) {
                    [$it['x'], $it['y']] = $t($it['x'], $it['y']);
                }
            }
            yield $it;
        }
    };
    foreach ($pages as $i => $p) {
        foreach ($flat($p['items'], null) as $it) {
            yield $i => $it;
        }
    }
};

/** Elementene på selve hullarket, i arkets egne (udreide) koordinater. */
$sheetItems = fn(array $page): array => array_merge(...array_map(fn($it) => $it['items'], array_filter($page['items'], fn($it) => $it['k'] === 'group')));

test('kulespill: hullene fra SolidCraft-modellene ligger på arket, med plass til innholdet', function () use ($marble, $mdef, $mp) {
    eq(['A' => 9, 'B' => 6, 'C' => 8], array_map(fn($l) => count($l['holes']), $mdef['layouts']));
    eq(['A' => 9, 'B' => 13, 'C' => 7], array_map(fn($l) => $l['pins'], $mdef['layouts']));
    $sh = $marble->sheets($mp());
    // Lommene i SolidCraft-modellene står i et rutenett på 3 × 4 plasser.
    $cols = [-59.5, -9.5, 40.5];
    $rows = [12.5, -37.5, -87.5, -137.5];
    foreach ($mdef['layouts'] as $key => $layout) {
        $holes = $layout['holes'];
        eq(count($holes), count(array_unique(array_map('json_encode', $holes))), "$key: to like hull");
        // Lesefølge: rad for rad ovenfra, venstre mot høyre.
        $sorted = $holes;
        usort($sorted, fn($a, $b) => [-$a[1], $a[0]] <=> [-$b[1], $b[0]]);
        eq($sorted, $holes, "$key: hullene i lesefølge");
        ok(count($holes) <= count($mdef['letters']) && count($holes) <= count($mdef['symbols']), "$key: for mange hull");
        foreach ($holes as [$x, $y]) {
            ok(in_array($x, $cols, true) && in_array($y, $rows, true), "$key: hull ($x, $y) utenfor rutenettet");
            [$sx, $sy] = $sh->toSheet($x, $y);
            $r = $mdef['hole_diameter'] / 2;
            ok($sx - $r >= MarbleSheets::SHEET_X && $sx + $r <= MarbleSheets::SHEET_X + 154, "$key: hull ($x, $y) utenfor arket i x");
            ok($sy - $r >= MarbleSheets::SHEET_Y && $sy + $r <= MarbleSheets::SHEET_Y + 232.5, "$key: hull ($x, $y) utenfor arket i y");
            ok(hypot($x, $y - ($mdef['sheet']['top_y'] - $mdef['sheet']['arc_r'])) + $r <= $mdef['sheet']['arc_r'] || $y < 0, "$key: hull ($x, $y) utenfor den runde toppen");
        }
    }
    // Arket ligger midt på A4.
    near((210 - 154) / 2, MarbleSheets::SHEET_X, 1e-9);
    near((297 - 232.5) / 2, MarbleSheets::SHEET_Y, 1e-9);
    // Arkets hjørner i spillets koordinater: X = ±77, Y fra 75,8 ned til −156,7.
    foreach ([[-77, 75.8, 28.0, 32.25], [77, -156.7, 182.0, 264.75]] as [$x, $y, $px, $py]) {
        [$sx, $sy] = $sh->toSheet($x, $y);
        near($px, $sx, 1e-9);
        near($py, $sy, 1e-9);
    }
});

test('kulespill: standardverdier og validering', function () use ($marble, $mp) {
    $p = $marble->validate([]);
    eq(['numbers', 1, 10, true, 1], [$p['content'], $p['num_min'], $p['num_max'], $p['unique'], $p['variants']]);
    eq(['+', '-'], $p['ops']);
    eq(['-', '+'], array_reverse($mp(['ops' => '-,+,+'])['ops']), 'regnearter i fast rekkefølge uten duplikater');
    rejects($marble, ['content' => 'bilder'], 'content');
    rejects($marble, ['num_min' => 8, 'num_max' => 3], 'num_max');
    rejects($marble, ['num_min' => 1, 'num_max' => 5], 'num_max');              // ulike verdier krever 9 tall
    ok($marble->validate(['num_min' => 1, 'num_max' => 5, 'unique' => false])['num_max'] === 5);
    rejects($marble, ['content' => 'letters', 'value_min' => 0, 'value_max' => 7], 'value_max');
    rejects($marble, ['content' => 'expressions', 'ops' => ''], 'ops');
    rejects($marble, ['content' => 'expressions', 'ops' => '+,^'], 'ops');
    rejects($marble, ['content' => 'symbols', 'calc_ops' => []], 'calc_ops');
    rejects($marble, ['variants' => 11], 'variants');
    rejects($marble, ['balls' => 2.5], 'balls');
    rejects($marble, ['seed' => '0'], 'seed');
    rejects($marble, ['seed' => '12; rm'], 'seed');
    rejects($marble, ['expr_max' => 30], 'expr_max');
    rejects($marble, ['unique' => 'kanskje'], 'unique');
});

test('kulespill: samme frø gir samme ark, nytt frø gir nye verdier, variantene er ulike', function () use ($marble, $mp) {
    foreach (['numbers', 'expressions', 'letters', 'symbols'] as $c) {
        $a = $marble->describe($mp(['content' => $c, 'variants' => 3]));
        $b = $marble->describe($mp(['content' => $c, 'variants' => 3]));
        eq(json_encode($a), json_encode($b), "$c: samme frø");
        $vals = fn($d, $i) => array_column($d['variants'][$i]['holes'], 'value');
        ok($vals($a, 0) !== $vals($a, 1) || $vals($a, 1) !== $vals($a, 2), "$c: variantene skal ha ulike verdier");
        $other = $marble->describe($marble->validate(['content' => $c, 'variants' => 3, 'seed' => 4243]));
        ok($vals($a, 0) !== $vals($other, 0), "$c: nytt frø skal gi nye verdier");
    }
});

test('kulespill: tall i området, ulike når det er valgt', function () use ($marble, $mp) {
    foreach ([[1, 9, true], [0, 100, true], [5, 6, false], [999, 999, false]] as [$lo, $hi, $u]) {
        foreach ($marble->sheets($mp(['num_min' => $lo, 'num_max' => $hi, 'unique' => $u, 'variants' => 5]))->variants() as $v) {
            $vals = array_column($v['holes'], 'value');
            ok(min($vals) >= $lo && max($vals) <= $hi, "tall utenfor {$lo}–{$hi}");
            if ($u) {
                eq(9, count(array_unique($vals)), 'ulike tall');
            }
            foreach ($v['holes'] as $h) {
                eq((string) $h['value'], $h['label']);
            }
        }
    }
});

test('kulespill: regnestykkene i hullene har riktige, hele og positive svar innenfor området', function () use ($marble, $mp) {
    foreach ([10, 20, 50, 100] as $max) {
        foreach ([['+'], ['-'], ['*'], ['/'], ['+', '-', '*', '/']] as $ops) {
            $p = $mp(['content' => 'expressions', 'ops' => $ops, 'expr_max' => $max, 'variants' => 4]);
            foreach ($marble->sheets($p)->variants() as $v) {
                eq(9, count($v['holes']), 'ni stykker');
                eq(9, count(array_unique(array_column($v['holes'], 'label'))), 'ulike stykker');
                foreach ($v['holes'] as $h) {
                    ok((bool) preg_match('/^(\d+) (\+|–|×|:) (\d+)$/u', $h['label'], $m), "ugyldig stykke {$h['label']}");
                    [$a, $b] = [(int) $m[1], (int) $m[3]];
                    $ans = match ($m[2]) { '+' => $a + $b, '–' => $a - $b, '×' => $a * $b, ':' => intdiv($a, $b) };
                    if ($m[2] === ':') {
                        eq(0, $a % $b, "$a : $b går ikke opp");
                    }
                    eq($ans, $h['value'], $h['label']);
                    ok($ans >= 0 && $ans <= $max, "{$h['label']} = $ans er utenfor 0–$max");
                    ok(in_array(array_search($m[2], ['+' => '+', '-' => '–', '*' => '×', '/' => ':']), $ops, true), 'regneart som ikke er valgt');
                    if ($m[2] === '×' || $m[2] === ':') {
                        ok(min($a, $b) <= 10 && ($m[2] === ':' ? $b <= 10 && $ans <= 10 : max($a, $b) <= 10), "{$h['label']} er utenfor gangetabellen");
                    }
                }
            }
        }
    }
});

test('kulespill: «Regn med verdiene» har riktige svar og aldri under null når det er valgt', function () use ($marble, $mp) {
    foreach ([2, 3, 5] as $terms) {
        foreach ([[['+', '-'], true], [['-'], true], [['+', '-'], false], [['+'], true]] as [$ops, $nonneg]) {
            $p = $mp(['content' => 'letters', 'calc_terms' => $terms, 'calc_ops' => $ops, 'no_negative' => $nonneg,
                'calc_count' => 12, 'value_min' => 0, 'value_max' => 20, 'variants' => 3]);
            foreach ($marble->sheets($p)->variants() as $v) {
                $vals = array_column($v['holes'], 'value');
                $seen = [];
                foreach ($v['calc'] as $c) {
                    eq($terms, count($c['terms']));
                    eq(count($c['terms']), count(array_unique($c['terms'])), 'hvert hull én gang per stykke');
                    $t = $vals[$c['terms'][0]];
                    foreach ($c['ops'] as $i => $op) {
                        ok(in_array($op, $ops, true), 'regnetegn som ikke er valgt');
                        $t += $op === '+' ? $vals[$c['terms'][$i + 1]] : -$vals[$c['terms'][$i + 1]];
                        if ($nonneg) {
                            ok($t >= 0, 'under null underveis');
                        }
                    }
                    eq($t, $c['answer'], 'svar');
                    $key = json_encode($c);
                    ok(!isset($seen[$key]), 'samme stykke to ganger');
                    $seen[$key] = true;
                }
            }
        }
    }
    // Bare for bokstaver og symboler.
    eq([], $marble->sheets($mp(['content' => 'numbers']))->variants()[0]['calc']);
});

test('kulespill: «Finn hullene» har ulike summer og alle løsningene', function () use ($marble, $mp) {
    foreach (['numbers', 'expressions', 'symbols'] as $c) {
        foreach ([2, 3] as $k) {
            foreach ($marble->sheets($mp(['content' => $c, 'find_size' => $k, 'find_count' => 8, 'variants' => 3]))->variants() as $v) {
                $vals = array_column($v['holes'], 'value');
                ok(count($v['find']) > 0, 'ingen oppgaver');
                eq(count($v['find']), count(array_unique(array_column($v['find'], 'target'))), 'ulike summer');
                foreach ($v['find'] as $f) {
                    $all = array_values(array_filter(MarbleSheets::combinations(9, $k),
                        fn($cc) => array_sum(array_map(fn($i) => $vals[$i], $cc)) === $f['target']));
                    ok(count($all) >= 1);
                    eq($all, $f['solutions'], 'alle løsningene');
                }
            }
        }
    }
});

test('kulespill: brett A, B og C – riktige hull på arket, og alle sidene merket med bokstaven', function () use ($marble, $mdef, $mp, $sheetItems) {
    eq('A', $mp()['layout']);
    rejects($marble, ['layout' => 'D'], 'layout');
    rejects($marble, ['layout' => 'a'], 'layout');
    foreach ($mdef['layouts'] as $key => $layout) {
        $n = count($layout['holes']);
        foreach (['numbers', 'expressions', 'letters', 'symbols'] as $c) {
            $p = $mp(['layout' => $key, 'content' => $c, 'variants' => 2]);
            $d = $marble->describe($p);
            eq($key, $d['layout']);
            eq($layout['holes'], $d['holes']);
            foreach ($marble->sheets($p)->variants() as $v) {
                eq($n, count($v['holes']), "$key/$c: antall hull");
                foreach ($v['find'] as $f) {
                    foreach ($f['solutions'] as $sol) {
                        ok(max($sol) < $n, "$key/$c: løsning med hull som ikke finnes");
                    }
                }
                foreach ($v['calc'] as $calc) {
                    ok(max($calc['terms']) < $n, "$key/$c: stykke med hull som ikke finnes");
                }
            }
            foreach ($d['pages'] as $page) {
                $texts = array_column(array_filter([...$page['items'], ...$sheetItems($page)], fn($it) => $it['k'] === 'text'), 't');
                ok(in_array($key, $texts, true), "$key/$c: «{$page['label']}» mangler merket $key");
                ok((bool) array_filter($texts, fn($t) => str_contains($t, "Kulespill $key") || str_contains($t, "KULESPILL $key")),
                    "$key/$c: «{$page['label']}» mangler «Kulespill {$key}»");
            }
            // Hullarket har en sirkel per hull.
            $holePage = $d['pages'][0];
            eq('L', $holePage['o'], "$key/$c: hullarket er liggende");
            $dashed = array_filter($sheetItems($holePage), fn($it) => $it['k'] === 'circle' && isset($it['d']));
            eq($n, count($dashed), "$key/$c: hull på arket");
        }
        // Store tallområder må passe med antall hull.
        rejects($marble, ['layout' => $key, 'num_min' => 1, 'num_max' => $n - 1, 'unique' => true], 'num_max');
        eq($n, $mp(['layout' => $key, 'num_min' => 1, 'num_max' => $n, 'unique' => true])['num_max']);
    }
    eq('kulespill-b-ark-tall.pdf', $marble->pdfFilename($mp(['layout' => 'B'])));
});

test('kulespill: sidene – hullark per variant, eller ett felles med bokstaver og symboler', function () use ($marble, $mp) {
    $kinds = fn(array $in) => array_column($marble->describe($mp($in))['pages'], 'kind');
    eq(['holes', 'tasks'], $kinds([]));
    eq(['holes', 'tasks', 'holes', 'tasks'], $kinds(['variants' => 2]));
    eq(['holes', 'values', 'tasks', 'values', 'tasks'], $kinds(['content' => 'letters', 'variants' => 2]));
    eq(['holes', 'values'], $kinds(['content' => 'symbols', 'task_round' => false, 'task_calc' => false, 'task_find' => false]));
    eq(['holes'], $kinds(['task_round' => false, 'task_find' => false]));
    // Mange oppgaver: oppgavearket fortsetter på en ny side.
    $long = $kinds(['content' => 'letters', 'balls' => 8, 'calc_count' => 12, 'calc_terms' => 5, 'find_count' => 8, 'find_size' => 3]);
    ok(count(array_keys($long, 'tasks')) >= 2, 'lange oppgaver skal gå over flere sider');
});

test('kulespill: alt ligger innenfor A4 og over bunnteksten, og teksten i hullene får plass', function () use ($marble, $mdef, $mp, $allItems, $sheetItems) {
    $cases = [
        ['content' => 'numbers', 'num_min' => 990, 'num_max' => 999, 'unique' => true],
        ['content' => 'expressions', 'ops' => ['+', '-', '*', '/'], 'expr_max' => 100, 'variants' => 4],
        ['content' => 'letters', 'value_min' => 90, 'value_max' => 99, 'balls' => 8, 'calc_count' => 12, 'calc_terms' => 5, 'find_count' => 8, 'find_size' => 3, 'variants' => 3],
        ['content' => 'symbols', 'calc_terms' => 2, 'calc_count' => 1, 'find_count' => 1],
    ];
    foreach (array_merge(...array_map(fn($l) => array_map(fn($c) => $c + ['layout' => $l], $cases), array_keys($mdef['layouts']))) as $in) {
        $sh = $marble->sheets($mp($in));
        $built = $sh->build();
        foreach ($allItems($built['pages']) as $pi => $it) {
            $label = $built['pages'][$pi]['label'];
            $PW = $built['pages'][$pi]['w'];
            $PH = $built['pages'][$pi]['h'];
            if ($it['k'] === 'text' && !empty($it['rot'])) {
                // Dreid tekst (på hullarket): ankerpunktet ligger godt innenfor siden.
                ok($it['x'] >= 15 && $it['x'] <= $PW - 15 && $it['y'] >= 20 && $it['y'] <= $PH - 15, "$label: «{$it['t']}» utenfor arket");
            } elseif ($it['k'] === 'text') {
                $w = $sh->tw($it['t'], $it['sz'], $it['b']);
                $x0 = match ($it['a']) { 'C' => $it['x'] - $w / 2, 'R' => $it['x'] - $w, default => $it['x'] };
                ok($x0 >= 8 && $x0 + $w <= $PW - 8, "$label: «{$it['t']}» går utenfor arket ($x0 + $w)");
                ok($it['y'] <= $PH - 5 && $it['y'] - $it['sz'] >= 5, "$label: «{$it['t']}» utenfor arket i høyden");
                ok($it['y'] < $PH - 12 || $it['sz'] <= 2.6, "$label: «{$it['t']}» i bunnteksten");
            } elseif ($it['k'] === 'rect') {
                ok($it['x'] >= 8 && $it['x'] + $it['w'] <= $PW - 8 && $it['y'] >= 5 && $it['y'] + $it['h'] <= $PH - 19, "$label: rute utenfor");
            }
        }
        // Teksten i hullene ligger innenfor content_diameter.
        $holes = $built['pages'][0];
        $Rc = $mdef['content_diameter'] / 2;
        foreach ($mdef['layouts'][$in['layout']]['holes'] as [$x, $y]) {
            [$cx, $cy] = $sh->toSheet($x, $y);
            foreach ($sheetItems($holes) as $it) {
                if ($it['k'] === 'text' && abs($it['x'] - $cx) < 1e-6 && abs($it['y'] - $cy) < 9) {
                    $w = $sh->tw($it['t'], $it['sz'], true);
                    ok(hypot($w / 2, 0.359 * $it['sz']) <= $Rc + 1e-6, "«{$it['t']}» får ikke plass i hullet");
                    ok($it['sz'] >= 3.2, "«{$it['t']}» er for liten ({$it['sz']} mm)");
                }
            }
        }
    }
});

test('kulespill: symbolene ligger innenfor hullet', function () use ($marble, $mdef, $mp) {
    $sh = $marble->sheets($mp(['content' => 'symbols']));
    $Rc = $mdef['content_diameter'] / 2;
    foreach (array_keys($mdef['symbols']) as $i) {
        foreach ($sh->symbol($i, 0, 0, $Rc * 0.86) as $it) {
            $pts = $it['k'] === 'circle' ? [[$it['r'], 0]] : $it['p'];
            foreach ($pts as [$x, $y]) {
                ok(hypot($x, $y) <= $Rc + 1e-6, "symbol {$mdef['symbols'][$i]['name']} går utenfor hullet");
            }
        }
    }
});

test('kulespill: PDF-en har de samme sidene og tekstene som forhåndsvisningen', function () use ($marble, $mp, $allItems) {
    foreach (['numbers', 'letters'] as $c) {
        $p = $mp(['content' => $c, 'variants' => 2]);
        $pdf = $marble->renderPdf($p);
        $pages = $marble->describe($p)['pages'];
        eq(count($pages), preg_match_all('/\/Type \/Page\b/', $pdf), 'antall sider');
        ok(str_contains($pdf, '/MediaBox [0 0 841.89 595.28]'), 'A4 liggende');
        $content = pdfContent($pdf);
        foreach ($allItems($pages) as $it) {
            if ($it['k'] === 'text') {
                $s = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], LabelPdf::enc($it['t']));
                ok(str_contains($content, "($s) Tj"), "teksten «{$it['t']}» mangler i PDF-en");
            }
        }
    }
    eq('kulespill-a-ark-symboler.pdf', $marble->pdfFilename($mp(['content' => 'symbols'])));
});

test('kulespill: fasiten har de samme sidene, med svarene på oppgavearket', function () use ($marble, $mp, $allItems) {
    foreach (['numbers', 'expressions', 'letters', 'symbols'] as $c) {
        $p = $mp(['content' => $c, 'variants' => 2]);
        $plain = $marble->sheets($p)->build()['pages'];
        $fasit = $marble->sheets(['_fasit' => true] + $p)->build()['pages'];
        eq(array_column($plain, 'label'), array_column($fasit, 'label'), "$c: samme sider");
        eq(array_column($plain, 'answers'), array_column($fasit, 'answers'), "$c: samme sider med svar");
        foreach ($plain as $i => $page) {
            eq($page['kind'] === 'tasks', $page['answers'] ?? false, "$c: «{$page['label']}» har svar bare på oppgavearket");
        }
        $red = fn(array $pages) => count(array_filter(iterator_to_array($allItems($pages), false), fn($it) => ($it['c'] ?? '') === '#c81e1e'));
        eq(0, $red($plain), "$c: ingen svar uten fasit");
        ok($red($fasit) > 0, "$c: svarene står i fasiten");
        // Svaret på hvert regnestykke står i fasiten.
        $texts = array_column(array_filter(iterator_to_array($allItems($fasit), false), fn($it) => $it['k'] === 'text'), 't');
        foreach ($marble->sheets($p)->variants() as $v) {
            foreach ($v['calc'] as $calc) {
                ok(in_array((string) $calc['answer'], $texts, true), "$c: svaret {$calc['answer']} mangler");
            }
        }
    }
    $pdf = $marble->renderPdf(['_fasit' => true] + $mp());
    eq([2], LabelPdf::lastAnswerPages());
    ok(str_contains(pdfContent($pdf), '(FASIT) Tj'), 'FASIT øverst på siden');
});

test('kulespill: STL-filene og forhåndsbildet finnes, og ingen OpenSCAD-deler', function () use ($marble, $mdef, $mp) {
    $files = [...array_values($mdef['files']['parts']), ...array_column($mdef['layouts'], 'file')];
    eq(7, count(array_unique(array_column($files, 'path'))), 'tre hoveddeler og fire felles deler');
    foreach ($files as $f) {
        $path = __DIR__ . '/../public/' . $f['path'];
        ok(is_file($path), "{$f['path']} mangler");
        $bin = file_get_contents($path);
        $n = unpack('V', substr($bin, 80, 4))[1];
        eq(84 + 50 * $n, strlen($bin), "{$f['filename']}: binær STL med $n trekanter");
        $z = INF;
        for ($i = 0; $i < $n; $i++) {
            $v = unpack('g9', substr($bin, 84 + 50 * $i + 12, 36));
            $z = min($z, $v[3], $v[6], $v[9]);
        }
        near(0.0, $z, 0.001, "{$f['filename']}: ligger på byggeplaten");
    }
    // Det avlange hullet (til å dytte arket ut nedenfra) er bare i papirbrettet, ikke i hoveddelene.
    $covered = function (array $f, float $px, float $py): bool {
        $bin = file_get_contents(__DIR__ . '/../public/' . $f['path']);
        for ($i = 0, $n = unpack('V', substr($bin, 80, 4))[1]; $i < $n; $i++) {
            $v = unpack('g9', substr($bin, 84 + 50 * $i + 12, 36));
            $s = [];
            foreach ([[1, 4], [4, 7], [7, 1]] as [$a, $b]) {
                $s[] = ($v[$b] - $v[$a]) * ($py - $v[$a + 1]) - ($v[$b + 1] - $v[$a + 1]) * ($px - $v[$a]);
            }
            if ((min($s) > 0 || max($s) < 0)) {
                return true;
            }
        }
        return false;
    };
    ok(!$covered($mdef['files']['parts']['tray'], 0.13, 55.07), 'papirbrettet mangler hullet');
    foreach ($mdef['layouts'] as $key => $layout) {
        ok($covered($layout['file'], 0.13, 55.07), "hoveddel $key har hull i gulvet øverst");
        ok(!$covered($layout['file'], $layout['holes'][0][0] + 0.13, $layout['holes'][0][1] + 0.07), "hoveddel $key: lommene er åpne");
        // Kantpinnen som slår kula ut fra kanten før det øverste hullet til venstre.
        $bin = file_get_contents(__DIR__ . '/../public/' . $layout['file']['path']);
        $top = 0;
        for ($i = 0, $n = unpack('V', substr($bin, 80, 4))[1]; $i < $n; $i++) {
            [$x, $y, $z] = array_values(unpack('g3', substr($bin, 84 + 50 * $i + 12, 12)));
            $top += (int) (hypot($x + 65.7, $y - 20.5) < 1.8 && abs($z - 15) < 0.01);
        }
        ok($top > 0, "hoveddel $key mangler kantpinnen");
    }
    // Pinnen ligger på den største flaten, med lengden i y-retning, så den får plass ved siden av de andre delene.
    $bin = file_get_contents(__DIR__ . '/../public/' . $mdef['files']['parts']['pin']['path']);
    $pts = [[], [], []];
    for ($i = 0, $n = unpack('V', substr($bin, 80, 4))[1]; $i < $n; $i++) {
        foreach (array_values(unpack('g9', substr($bin, 84 + 50 * $i + 12, 36))) as $k => $c) {
            $pts[$k % 3][] = $c;
        }
    }
    eq([12.5, 101.0, 16.0], array_map(fn($p) => round(max($p) - min($p), 1), $pts));
    ok(abs(min($pts[2])) < 0.01, 'pinnen ligger ikke på platen');
    // Støteren er flat i tuppen og når opp til midten av en klinkekule på 17 mm (2 mm gulv + 8,5 mm). x er høyden i spillet minus 2.
    $tip = array_filter(array_keys($pts[2]), fn($i) => abs($pts[2][$i] - 15) < 0.01 && $pts[1][$i] > 60);
    ok($tip !== [], 'støteren mangler');
    $heights = array_map(fn($i) => $pts[0][$i] + 2, $tip);
    ok(min($heights) < 7 && max($heights) > 10.5 && max($heights) < 12, 'støteren treffer ikke midt på kula');

    // Festene på hoveddelen er bredere enn bunnen av hakkene i sidedelene, så de aldri går helt til bunns.
    $width = function (string $path, callable $match): float {
        $bin = file_get_contents(__DIR__ . '/../public/' . $path);
        $ys = [];
        for ($i = 0, $n = unpack('V', substr($bin, 80, 4))[1]; $i < $n; $i++) {
            foreach (array_chunk(array_values(unpack('g9', substr($bin, 84 + 50 * $i + 12, 36))), 3) as [$x, $y, $z]) {
                if ($y > -86 && $y < -78 && $match($x, $z)) {
                    $ys[] = $y;
                }
            }
        }
        ok($ys !== [], "fant ikke festet eller hakket i $path");
        return max($ys) - min($ys);
    };
    foreach (['right' => 1, 'left' => -1] as $side => $sign) {
        // I utskriftsretning er bunnen av hakket ved x = 0, og innsiden av veggen ved z = 2,5.
        $notch = $width($mdef['files']['parts'][$side]['path'], fn($x, $z) => abs($x) < 0.01 && abs($z - 2.5) < 0.01);
        foreach ($mdef['layouts'] as $key => $layout) {
            $tab = $width($layout['file']['path'], fn($x, $z) => abs($x - $sign * 80) < 0.01 && abs($z) < 0.01);
            ok($tab - $notch > 0.25 && $tab - $notch < 0.35, "hoveddel $key, $side: feste $tab mm, hakk $notch mm");
        }
    }
    eq([], $marble->parts($mp()));
});
