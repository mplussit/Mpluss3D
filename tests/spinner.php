<?php
/**
 * Tester for snurrebassen. Tas inn av tests/run.php og bruker
 * hjelpefunksjonene der (test, ok, eq, near, rejects …).
 */
declare(strict_types=1);

echo "\nSnurrebass\n";

$sp = SpinnerModel::load(__DIR__ . '/../app/config');
$spShapes = array_keys($sp->definition()['shapes']);

/** Minste avstand fra et punkt til linjene langs kantene (positiv inne i mangekanten). */
$spEdge = function (array $p, float $x, float $y) use ($sp): float {
    $d = INF;
    for ($i = 0; $i < $p['sides']; $i++) {
        $a = $sp->angle($p, $i);
        $d = min($d, $sp->apothem($p) - $x * cos($a) - $y * sin($a));
    }
    return $d;
};

test('snurrebass: standardverdier og innhold', function () use ($sp) {
    $p = $sp->validate([]);
    eq([6, 50.0, 2.0, 3.0, 25.0, 1], [$p['sides'], $p['size'], $p['thickness'], $p['pin_width'], $p['pin_length'], $p['count']]);
    eq(['1', '2', '3', '4', '5', '6'], $p['values']);
    eq(['A', 'B', 'C'], $sp->validate(['sides' => 3, 'content' => 'letters'])['values']);
    eq(12, count(array_unique($sp->validate(['sides' => 12, 'size' => 80, 'content' => 'symbols'])['values'])));
});

test('snurrebass: ugyldige valg avvises', function () use ($sp) {
    foreach ([['sides', 2], ['sides', 13], ['sides', 5.5], ['size', 29], ['size', 52], ['pin_width', 1.5], ['pin_width', 2.2], ['pin_length', 31],
        ['clearance', 0.4], ['count', 0], ['content', 'cube()'], ['content', ['x']]] as [$k, $v]) {
        rejects($sp, [$k => $v], $k);
    }
    $own = fn($values) => ['sides' => 3, 'content' => 'custom', 'values' => $values];
    foreach ([null, ['1', '2'], ['1', '', '3'], ['1', '12345', '3'], ['1', '"', '3'], ['1', '★A', '3'], ['1', ['x'], '3'], 'a|b'] as $values) {
        rejects($sp, $own($values), 'values');
    }
    eq(['1/2', '−3', '★'], $sp->validate($own("1/2|-3|★\u{FE0F}"))['values']);
    rejects($sp, ['sides' => 12, 'size' => 30], 'values');      // for små symboler
    rejects($sp, ['sides' => 3, 'size' => 30], 'values');
});

test('snurrebass: symbolene holder seg i feltet sitt, fra hullet til kanten', function () use ($sp, $spEdge) {
    $n = 0;
    foreach (range(3, 12) as $sides) {
        foreach ([30, 50, 80] as $size) {
            foreach (['numbers', 'letters', 'symbols'] as $content) {
                try {
                    $p = $sp->validate(['sides' => $sides, 'size' => $size, 'content' => $content]);
                } catch (ValidationException) {
                    continue;
                }
                foreach ($sp->sectors($p) as $i => $s) {
                    $w = $s['shape'] ? $s['size'] : LegoText::width($s['value'], $s['size']);
                    foreach ([[-1, -1], [1, -1], [1, 1], [-1, 1]] as [$u, $v]) {
                        [$dx, $dy] = [$u * $w / 2, $v * $s['size'] / 2];
                        $x = $s['x'] + $dx * cos($s['rot']) - $dy * sin($s['rot']);
                        $y = $s['y'] + $dx * sin($s['rot']) + $dy * cos($s['rot']);
                        ok($spEdge($p, $x, $y) >= 1.6 - 1e-6, "$sides $size $content: for nær kanten");
                        ok(hypot($x, $y) >= $sp->holeWidth($p) / sqrt(3) + 1.6 - 1e-6, "$sides $size $content: for nær hullet");
                        $off = abs(atan2(sin(atan2($y, $x) - $sp->angle($p, $i)), cos(atan2($y, $x) - $sp->angle($p, $i))));
                        ok($off < M_PI / $sides, "$sides $size $content: utenfor feltet");
                    }
                    $n++;
                }
            }
        }
    }
    ok($n > 400, "bare $n symboler kontrollert");
});

test('snurrebass: like verdier slås sammen til ett utfall', function () use ($sp) {
    $p = $sp->validate(['sides' => 4, 'content' => 'custom', 'values' => ['1', '1', '2', '♥']]);
    eq([['value' => '1', 'count' => 2], ['value' => '2', 'count' => 1], ['value' => '♥', 'count' => 1]], $sp->outcomes($p));
});

test('snurrebass: tykkelse 1–4 mm, og symbolfargen begynner rett over platen', function () use ($sp) {
    foreach ([1, 1.2, 2, 3.4, 4] as $t) {
        $p = $sp->validate(['thickness' => $t]);
        eq((float) $t, $sp->describe($p)['color_change']);
        near($t + 0.6, $sp->parts($p)[0]['bounds']['max'][2], 1e-9);
    }
    foreach ([0.8, 1.1, 4.2] as $t) {
        rejects($sp, ['thickness' => $t], 'thickness');
    }
});

test('snurrebass: stopperne holder platen og er like for alle klaringer', function () use ($sp) {
    foreach ([2, 2.5, 3] as $w) {
        $pins = [];
        foreach ([0, 0.1, 0.3] as $c) {
            $p = $sp->validate(['pin_width' => $w, 'clearance' => $c]);
            ok($sp->stopReach($p) >= $sp->holeWidth($p) / sqrt(3) + 0.4 + 1 - 1e-9, 'stopperen er bredere enn hullet med fas');
            $pins[] = json_encode($sp->parts($p)[1]['variables']);
        }
        eq(1, count(array_unique($pins)));
    }
});

test('snurrebass: pinnen kan skrives ut liggende uten støtte, og stopperne er der platen skal ligge', function () use ($sp, $config, $binary, $tmp) {
    if (!$binary) {
        throw new SkipTest('OpenSCAD mangler');
    }
    $scad = ScadGenerator::fromConfig($config);
    foreach ([2, 2.5, 3] as $w) {
        foreach ([20, 25, 30] as $length) {
            $p = $sp->validate(['pin_width' => $w, 'pin_length' => $length]);
            $part = $sp->parts($p)[1];
            $scad->render($part['scad'], $part['variables'], "$tmp/pin.stl");
            $r = (new StlInspector())->inspect("$tmp/pin.stl", $part['bounds']);
            ok($r['ok'], "$w $length: " . implode(' ', $r['problems']));
            $data = file_get_contents("$tmp/pin.stl");
            $stop = 0.0;
            for ($i = 0, $n = unpack('V', substr($data, 80, 4))[1]; $i < $n; $i++) {
                $f = array_values(unpack('g12', substr($data, 84 + 50 * $i, 48)));
                [$a, $b, $c] = [array_slice($f, 3, 3), array_slice($f, 6, 3), array_slice($f, 9, 3)];
                [$u, $v] = [[$b[0] - $a[0], $b[1] - $a[1], $b[2] - $a[2]], [$c[0] - $a[0], $c[1] - $a[1], $c[2] - $a[2]]];
                $cross = [$u[1] * $v[2] - $u[2] * $v[1], $u[2] * $v[0] - $u[0] * $v[2], $u[0] * $v[1] - $u[1] * $v[0]];
                $area = sqrt($cross[0] ** 2 + $cross[1] ** 2 + $cross[2] ** 2);
                if (max($a[2], $b[2], $c[2]) > 0.001) {
                    ok($cross[2] / $area > -0.72, "$w $length: overheng brattere enn 45°");
                }
                // Flatene platen hviler på: vendt mot den øverste enden, i høyden plate_height
                if ($cross[0] / $area > 0.999 && abs($a[0] + $length / 2 - $sp->plateHeight($p)) < 0.001) {
                    $stop += $area / 2;
                }
            }
            ok($stop > 2 * $w, "$w $length: for liten flate på stopperne ($stop mm²)");
        }
    }
});

test('snurrebass: STL-ene er lukkede og målriktige for alle kanter og innhold', function () use ($sp, $spShapes, $config, $binary, $tmp) {
    if (!$binary) {
        throw new SkipTest('OpenSCAD mangler');
    }
    $scad = ScadGenerator::fromConfig($config);
    $inspector = new StlInspector();
    $cases = [];
    foreach (range(3, 12) as $n) {
        foreach (['numbers', 'letters', 'symbols'] as $content) {
            $cases[] = ['sides' => $n, 'size' => $n > 8 ? 80 : 50, 'content' => $content];
        }
    }
    $cases[] = ['sides' => 5, 'size' => 80, 'content' => 'custom', 'values' => ['1/2', '−10', 'Å', '★', 'ja']];
    // Bredeste og høyeste tekst sammen
    $cases[] = ['sides' => 4, 'size' => 50, 'content' => 'custom', 'values' => ['−100', 'Åg', '(1)', 'Q,j']];
    $cases[] = ['sides' => 3, 'size' => 80, 'content' => 'custom', 'values' => ['MMMM', 'ÅÅÅÅ', 'gjpq']];
    $cases[] = ['sides' => 4, 'size' => 30, 'content' => 'custom', 'values' => ['+', '−', '×', '÷'], 'pin_width' => 2, 'thickness' => 4];
    $cases[] = ['sides' => 3, 'size' => 40, 'clearance' => 0, 'pin_length' => 20, 'thickness' => 1];
    $cases[] = ['sides' => 6, 'size' => 80, 'clearance' => 0.3, 'pin_width' => 2.5, 'pin_length' => 30];
    foreach ($cases as $case) {
        foreach ($sp->parts($sp->validate($case)) as $part) {
            $scad->render($part['scad'], $part['variables'], "$tmp/spin.stl");
            $r = $inspector->inspect("$tmp/spin.stl", $part['bounds'], 0.02, 1, $part['euler'] ?? null);
            ok($r['ok'], json_encode($case, JSON_UNESCAPED_UNICODE) . " {$part['key']}: " . implode(' ', $r['problems']));
        }
    }
});

test('snurrebass: tall og bokstaver i skoleskrift når skriften finnes', function () use ($sp, $spEdge, $config, $binary, $tmp) {
    eq(false, $sp->usesScript($sp->validate([])), 'uten skriftfilene brukes Liberation Sans');
    $dir = getenv('M3D_FONTS_DIR');
    putenv('M3D_FONTS_DIR');
    try {
        if (!SchoolScript::covers('1')) {
            throw new SkipTest('fontSassonMedium.js mangler i app/fonts/');
        }
        $own = fn(array $values, int $size = 80) => ['sides' => count($values), 'size' => $size, 'content' => 'custom', 'values' => $values];
        $cases = [[], ['sides' => 12, 'size' => 80], ['sides' => 12, 'size' => 80, 'content' => 'letters'], ['sides' => 3, 'size' => 50]];
        // Alle tegnene i skriften, også de med hull og løse deler
        $chars = array_values(array_filter(mb_str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZÆØÅabcdefghijklmnopqrstuvwxyzæøå+−÷=·×:.,()?/'), fn($c) => SchoolScript::covers($c)));
        eq(81, count($chars), 'alle tegnene som kan skrives i et felt');
        foreach (array_chunk($chars, 12) as $chunk) {
            $cases[] = $own(array_pad($chunk, 12, '1'));
        }
        $cases[] = $own(['Åg,j', 'MMMM', '(8)?', '−100']);
        $cases[] = $own(['1/2', '★', '10']);
        foreach ($cases as $case) {
            $name = json_encode($case, JSON_UNESCAPED_UNICODE);
            $p = $sp->validate($case);
            ok($sp->usesScript($p), "$name: skoleskrift");
            foreach ($sp->sectors($p) as $i => $s) {
                if (!$s['script']) {
                    continue;
                }
                foreach (array_merge(...$sp->placedText($s)) as [$x, $y]) {
                    ok($spEdge($p, $x, $y) >= 1.6 - 1e-6, "$name: for nær kanten");
                    ok(hypot($x, $y) >= $sp->holeWidth($p) / sqrt(3) + 1.6 - 1e-6, "$name: for nær hullet");
                    $off = atan2($y, $x) - $sp->angle($p, $i);
                    ok(abs(atan2(sin($off), cos($off))) < M_PI / $p['sides'], "$name: utenfor feltet");
                }
            }
            $part = $sp->parts($p)[0];
            eq([], $part['variables']['text_codes'], 'ikke Liberation Sans');
            if ($binary) {
                ScadGenerator::fromConfig($config)->render($part['scad'], $part['variables'], "$tmp/script.stl");
                $r = (new StlInspector())->inspect("$tmp/script.stl", $part['bounds'], 0.02, 1, $part['euler']);
                ok($r['ok'], "$name: " . implode(' ', $r['problems']));
            }
            ok(str_starts_with($sp->renderPdf($p), '%PDF'));
        }
    } finally {
        putenv($dir === false ? 'M3D_FONTS_DIR' : "M3D_FONTS_DIR=$dir");
    }
});

test('snurrebass: PDF med tre sider, og fasit på oppgavesiden', function () use ($sp) {
    foreach ([[], ['sides' => 12, 'size' => 80, 'content' => 'symbols'], ['sides' => 3, 'content' => 'custom', 'values' => ['−1', '★', '1/2']]] as $case) {
        foreach ([false, true] as $fasit) {
            $pdf = $sp->renderPdf($sp->validate($case) + ['_fasit' => $fasit]);
            ok(str_starts_with($pdf, '%PDF'));
            eq(['Veiledning', 'Papirskiver', 'Undersøk'], LabelPdf::lastPageTitles());
            eq([3], LabelPdf::lastAnswerPages());
        }
    }
});
