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
    eq([6, 50.0, 3.0, 3.0, 25.0, 1], [$p['sides'], $p['size'], $p['thickness'], $p['pin_width'], $p['pin_length'], $p['count']]);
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

test('snurrebass: symbolfargen begynner over platen og over pinnen', function () use ($sp) {
    foreach ([3, 4, 5] as $t) {
        foreach ([2, 2.5, 3] as $w) {
            $p = $sp->validate(['thickness' => $t, 'pin_width' => $w]);
            $d = $sp->describe($p);
            [$plate, $pin] = $sp->parts($p);
            eq((float) $t, $d['color_change']);
            near($d['color_change'] + 0.6, $plate['bounds']['max'][2], 1e-9);
            ok($pin['bounds']['max'][2] <= $d['color_change'], 'pinnen får ikke symbolfargen');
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
    $cases[] = ['sides' => 4, 'size' => 30, 'content' => 'custom', 'values' => ['+', '−', '×', '÷'], 'pin_width' => 2, 'thickness' => 5];
    $cases[] = ['sides' => 3, 'size' => 40, 'clearance' => 0, 'pin_length' => 20];
    $cases[] = ['sides' => 6, 'size' => 80, 'clearance' => 0.3, 'pin_width' => 2.5, 'pin_length' => 30];
    foreach ($cases as $case) {
        foreach ($sp->parts($sp->validate($case)) as $part) {
            $scad->render($part['scad'], $part['variables'], "$tmp/spin.stl");
            $r = $inspector->inspect("$tmp/spin.stl", $part['bounds'], 0.02, 1, $part['euler'] ?? null);
            ok($r['ok'], json_encode($case, JSON_UNESCAPED_UNICODE) . " {$part['key']}: " . implode(' ', $r['problems']));
        }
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
