<?php
/**
 * Stilen på arkene: den samme som i M+ matematikk (se «Utseende» i README). Tas inn av tests/run.php.
 */
declare(strict_types=1);

echo "\nStil på arkene\n";

$stRegistry = new ModelRegistry(__DIR__ . '/../app/config');
$stFrame = ['rows' => ['1111', '1111'], 'field' => 'label', 'copies' => 1, 'operator' => '×'];
$stPlain = ['numbered' => false, 'task_calc' => true, 'task_find' => true];       // blinkspill uten tall på brikkene, med oppgaver
$stCases = [
    'dice'      => [[], ['size' => 15, 'decor' => 'blank'], ['size' => 50, 'corner_radius' => 4, 'pip_diameter' => 5, 'decor' => 'numbers'],
                    ['decor' => 'letters', 'points' => 1], ['decor' => 'letters', 'letters' => 'ÆØÅCWQ', 'points' => 1, 'label' => 9], ['decor' => 'letters', 'size' => 15]],
    'fractions' => [[], ['denominators' => range(1, 12)], ['diameter' => 150, 'denominators' => [1]]],
    'base10'    => [[], ['types' => 'ener', 'count_ener' => 12], ['types' => 'ener,tier,hundrer,tusener', 'count_tusener' => 9]],
    'rods'      => [[], ['unit' => 20, 'grid' => 1, 'labels' => 1], ['unit' => 6]],
    'solids'    => array_merge(...array_map(fn($s) => [['shape' => $s], ['shape' => $s, 'document' => 'tasks', 'level' => 1], ['shape' => $s, 'document' => 'tasks', 'level' => 3]],
        ['cube', 'cuboid', 'pyramid', 'triprism', 'cylinder', 'cone'])),
    'lego'      => [['frames' => [$stFrame, ['operator' => ''] + $stFrame]], ['frames' => array_fill(0, 12, $stFrame)]],
    'marble'    => [[], ['content' => 'letters', 'layout' => 'B', 'variants' => 2], ['content' => 'symbols', 'layout' => 'C', 'calc_terms' => 5, 'find_size' => 3],
                    ['content' => 'expressions', 'ops' => ['+', '-', '*', '/'], 'expr_max' => 100]],
    'wrapkey'   => [[]],
    'spinner'   => [[], ['sides' => 3], ['sides' => 12, 'size' => 80]],
    'target'    => [[], $stPlain, ['task_calc' => true, 'task_find' => true, 'ring_type' => 'C'], ['task_calc' => true, 'task_find' => true, 'content' => 'factors', 'factor_max' => 10],
        ['content' => 'factors'] + $stPlain, ['content' => 'expressions', 'expr_max' => 100, 'variants' => 2] + $stPlain],
];

foreach ($stCases as $key => $cases) {
    test("stil: $key – skrift på minst 8 pt, overskrift på 20 pt og logoen i margen", function () use ($stRegistry, $key, $cases) {
        $model = $stRegistry->get($key);
        foreach ($cases as $in) {
            $p = $model->validate($in);
            foreach ([false, true] as $fasit) {
                $pdf = $model->renderPdf($fasit ? $p + ['_fasit' => true] : $p);
                ok(str_contains($pdf, '/ViewerPreferences <</PrintScaling /None>>'), 'PDF-en ber om utskrift i 100 %');
                preg_match_all('/\/BaseFont \/([\w-]+)/', $pdf, $fonts);
                eq([], array_values(array_diff($fonts[1], ['Helvetica', 'Helvetica-Bold', 'Helvetica-Oblique', 'Helvetica-BoldOblique', 'Symbol'])), 'skrifter');
                foreach (pdfPages($pdf) as $i => $page) {
                    $at = json_encode($in) . ' side ' . ($i + 1) . ($fasit ? ' (fasit)' : '');
                    eq([297.0, 210.0], [$page['w'], $page['h']], "$at: liggende A4");
                    preg_match_all('/\/F\d+ ([\d.]+) Tf/', $page['c'], $m);
                    $sizes = array_map('floatval', $m[1]);
                    ok(min($sizes) >= 7.99, "$at: skrift på " . min($sizes) . ' pt');
                    ok((bool) array_filter($sizes, fn($s) => abs($s - 20) < 0.02), "$at: overskriften på 20 pt mangler");
                    ok(str_contains($page['c'], '0.953 0.427 0.129 rg'), "$at: logoen mangler");
                    ok(!str_contains($page['c'], '0.784 0.118 0.118 rg'), "$at: rød tekst");
                }
            }
        }
    });
}

test('stil: ekte minustegn i PDF-en, ikke tankestrek', function () use ($stRegistry) {
    ok(LabelPdf::enc('8 − 3') !== LabelPdf::enc('8 – 3') && LabelPdf::enc('8 − 3') !== LabelPdf::enc('8 - 3'), 'minus er et eget tegn');
    $pdf = $stRegistry->get('rods')->renderPdf($stRegistry->get('rods')->validate([]));
    ok(str_contains($pdf, '/Differences [173 /minus]'), 'minustegnet i skriften');
    foreach (['+' => '+', '-' => '−', '*' => '·', '/' => ':'] as $op => $sign) {
        eq($sign, SheetPages::opSign($op));
    }
});

test('stil: skoleskrift – tallene i fasiten tegnes når skriften finnes', function () use ($stRegistry) {
    $dir = getenv('M3D_FONTS_DIR');
    $model = $stRegistry->get('marble');
    $p = ['_fasit' => true] + $model->validate([]);
    $answers = array_filter(array_merge(...array_column($model->sheets($p)->build()['pages'], 'items')), fn($it) => !empty($it['ss']));
    ok(count($answers) > 0);
    putenv('M3D_FONTS_DIR=' . __DIR__ . '/../app/fonts');
    try {
        if (!is_file(__DIR__ . '/../app/fonts/fontRend.js')) {
            throw new SkipTest('app/fonts/ mangler skoleskriften');
        }
        foreach (['0123456789', '8 − 3', '3 · 4', '2,5', '+', '='] as $s) {
            ok(SchoolScript::has($s), "«{$s}» mangler i skriften");
            ok(SchoolScript::width($s, 5) > 0.3);
        }
        ok(!SchoolScript::has('é'));
        ok(strlen(pdfContent($model->renderPdf($p))) > 5000);
    } finally {
        putenv("M3D_FONTS_DIR=$dir");
    }
});
