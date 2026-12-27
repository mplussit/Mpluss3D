<?php
/**
 * Skoleskrift på det elevene leser: arkene og 3D-delene. Tas inn av tests/run.php.
 * Skriftfilene ligger ikke i git (se SchoolScript). Uten dem hoppes testene over.
 */
declare(strict_types=1);

echo "\nSkoleskrift\n";

$scRegistry = new ModelRegistry(__DIR__ . '/../app/config');

/** Kjører $fn med de ekte skriftfilene. */
$withSchool = function (callable $fn): void {
    $dir = getenv('M3D_FONTS_DIR');
    putenv('M3D_FONTS_DIR');
    try {
        if (!SchoolScript::covers('1') || !SchoolScript::covers('1', 'sr')) {
            throw new SkipTest('fontSassonRegular.js og fontSassonMedium.js mangler i app/fonts/');
        }
        $fn();
    } finally {
        putenv($dir === false ? 'M3D_FONTS_DIR' : "M3D_FONTS_DIR=$dir");
    }
};

/** Teksten på hver side som ikke er i skoleskrift. @return list<array{school:int, other:list<string>, title:bool}> */
$scText = function (string $pdf): array {
    $type3 = [];
    preg_match_all('/\/F(\d+) (\d+) 0 R/', $pdf, $m, PREG_SET_ORDER);
    foreach ($m as [, $n, $obj]) {
        $type3[$n] = (bool) preg_match("/\n$obj 0 obj\n<<\/Type \/Font \/Subtype \/Type3/", $pdf);
    }
    $pages = [];
    foreach (pdfPages($pdf) as $page) {
        $out = ['school' => 0, 'other' => [], 'title' => false];
        $font = $size = null;
        preg_match_all('/\/F(\d+) ([\d.]+) Tf|\(((?:\\\\.|[^\\\\)])*)\) Tj/s', $page['c'], $ops, PREG_SET_ORDER);
        foreach ($ops as $op) {
            if (!isset($op[3])) {
                [$font, $size] = [$op[1], (float) $op[2]];
                $out['title'] = $out['title'] || ($type3[$font] && abs($size - 20) < 0.02);
            } elseif ($type3[$font]) {
                $out['school']++;
            } else {
                $out['other'][] = iconv('windows-1252', 'UTF-8//IGNORE', stripslashes($op[3]));
            }
        }
        $pages[] = $out;
    }
    return $pages;
};

test('skoleskrift: all tekst på elevsidene, og Helvetica på sidene for læreren', function () use ($scRegistry, $withSchool, $scText) {
    $withSchool(function () use ($scRegistry, $scText) {
        $plain = ['numbered' => false, 'task_calc' => true, 'task_find' => true];      // blinkspill uten tall på brikkene, med oppgaver
        // modell => [innstillinger, sidene som er for læreren]
        $cases = [
            ['fractions', [], [1]], ['fractions', ['denominators' => range(1, 12)], [1]], ['base10', [], [1]], ['rods', [], [1]],
            ['solids', ['document' => 'tasks', 'level' => 3, 'shape' => 'cylinder'], []], ['solids', ['document' => 'net', 'shape' => 'pyramid'], []],
            ['marble', [], []], ['marble', ['content' => 'expressions', 'expr_max' => 100, 'variants' => 2], []],
            ['spinner', [], [1]], ['target', [], []], ['target', $plain, []],
            ['target', ['task_calc' => true, 'task_find' => true, 'ring_type' => 'C'], []], ['target', ['content' => 'expressions', 'expr_max' => 100] + $plain, []], ['wrapkey', [], []],
        ];
        // Margen, FASIT og det som gjelder utskriften. π og √ finnes ikke i skriften.
        $allowed = '/^(FASIT|0|50|100|[pÖ»£³]|M\+ 3D .*|.*Side \d+ av \d+|.*Ark \d+ av \d+|.*\d\d\.\d\d\.\d{4}.*|Målestokk.*|Kontroll.*|være omtrent|100 mm|Er den ikke.*|Banene.*|Mål linjen.*|Skriv ut i 100.*|«Tilpass.*)$/u';
        foreach ($cases as [$key, $in, $teacher]) {
            $model = $scRegistry->get($key);
            $pdf = $model->renderPdf($model->validate($in) + ['_fasit' => true]);
            foreach ($scText($pdf) as $i => $page) {
                $at = "$key " . json_encode($in) . ' side ' . ($i + 1);
                if (in_array($i + 1, $teacher, true)) {
                    ok(!$page['title'], "$at: siden er for læreren");
                    continue;
                }
                ok($page['title'], "$at: overskriften er ikke i skoleskrift");
                ok($page['school'] > 1, "$at: skoleskrift mangler");
                $strange = array_filter($page['other'], fn($t) => !preg_match($allowed, str_replace("\u{A0}", ' ', trim($t))));
                eq([], array_values($strange), "$at: ikke i skoleskrift");
            }
        }
    });
});

test('skoleskrift: arkene på 3D-modellene har teksten som baner, for nettleseren har ikke skriften', function () use ($scRegistry, $withSchool) {
    $texts = function (array $items) use (&$texts): array {
        $out = [];
        foreach ($items as $it) {
            $out = array_merge($out, $it['k'] === 'group' ? $texts($it['items']) : [$it]);
        }
        return $out;
    };
    $sheets = function () use ($scRegistry): array {
        $marble = $scRegistry->get('marble');
        $target = $scRegistry->get('target');
        return ['kulespill' => $marble->describe($marble->validate([]))['pages'][0]['items'],
            'blinkspill' => $target->describe($target->validate([]))['sheet']['items']];
    };
    foreach ($sheets() as $name => $items) {
        ok(!in_array('path', array_column($texts($items), 'k'), true), "$name uten skriftfilene");
    }
    $withSchool(function () use ($sheets, $texts) {
        foreach ($sheets() as $name => $items) {
            $all = $texts($items);
            ok(count(array_filter($all, fn($it) => $it['k'] === 'path')) >= 9, "$name: tallene som baner");
            eq([], array_values(array_filter($all, fn($it) => $it['k'] === 'text' && empty($it['h']))), "$name: tekst uten skoleskrift");
        }
    });
});

test('skoleskrift: brøkene, tallene på stavene og teksten på legorammene', function () use ($scRegistry, $withSchool, $config, $binary, $tmp) {
    $frame = ['rows' => ['1111', '1111'], 'field' => 'text', 'copies' => 1, 'operator' => '+'];
    $cases = [
        ['fractions', ['denominators' => range(1, 12)]], ['fractions', ['diameter' => 60, 'denominators' => [2, 5, 8, 12]]],
        ['rods', ['labels' => 1]], ['rods', ['labels' => 1, 'unit' => 6]],
        ['target', ['numbered' => true, 'piece_values' => [6, 9, 10]]], ['target', ['numbered' => true, 'piece' => 12, 'ring_type' => 'C']],
        ['target', ['numbered' => true, 'ring_type' => 'A', 'piece_values' => [8, 10, 6]]],
        ['lego', ['frames' => [$frame, ['text_mode' => 'custom', 'text' => '8 + 8'] + $frame, ['operator' => ''] + $frame]]],
    ];
    $build = function (string $key, array $in) use ($scRegistry): array {
        $model = $scRegistry->get($key);
        return $model->parts($model->validate($in));
    };
    foreach ($cases as [$key, $in]) {
        foreach ($build($key, $in) as $part) {
            ok(!isset($part['variables']['glyph_pos']), "$key: uten skriftfilene brukes Liberation Sans");
        }
    }
    $withSchool(function () use ($cases, $build, $config, $binary, $tmp) {
        foreach ($cases as [$key, $in]) {
            $n = 0;
            foreach ($build($key, $in) as $i => $part) {
                $at = "$key {$part['key']} " . json_encode($in);
                if (empty($part['variables']['glyph_pos'])) {
                    continue;                       // for liten plass til tekst
                }
                $n++;
                ok(count($part['variables']['glyph_pts']) > 3, "$at: omriss");
                if ($binary && $i % 3 === 1) {
                    ScadGenerator::fromConfig($config)->render($part['scad'], $part['variables'], "$tmp/school.stl");
                    $r = (new StlInspector())->inspect("$tmp/school.stl", $part['bounds'], 0.03, 1, $part['euler'] ?? null);
                    ok($r['ok'], "$at: " . implode(' ', $r['problems']));
                }
            }
            ok($n > 0, "$key: ingen deler med skoleskrift");
        }
    });
});

test('brøker: vannrett strek i PDF-ene, i merkene og i tekst', function () use ($scRegistry, $withSchool) {
    // Tekst: brøker kjennes igjen, men ikke datoer, desimaltall og annen skråstrek
    foreach (['1/2', 'for eksempel 3/4.', 'V = {G · h|3}', '1/8 < 1/6'] as $s) {
        ok(LabelPdf::hasFraction($s), $s);
    }
    foreach (['Ja / Nei', '26.12.2026', 'mm/s', '3 · 4', '1/2/3'] as $s) {
        ok(!LabelPdf::hasFraction($s), $s);
    }
    eq(['frac', ['12', '5']], LabelPdf::richSegments('= 12/5')[1]);
    $check = function (string $when) use ($scRegistry) {
        foreach ([['fractions', ['denominators' => range(1, 12)]], ['fractions', []], ['rods', []], ['spinner', ['sides' => 12, 'size' => 80]],
            ['solids', ['document' => 'tasks', 'level' => 3, 'shape' => 'cone']], ['solids', ['document' => 'tasks', 'level' => 3, 'shape' => 'triprism']],
            ['solids', ['document' => 'tasks', 'level' => 3, 'shape' => 'pyramid']]] as [$key, $in]) {
            $model = $scRegistry->get($key);
            foreach (pdfPages($model->renderPdf($model->validate($in) + ['_fasit' => true])) as $i => $page) {
                preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\) Tj/s', $page['c'], $m);
                $slash = array_filter($m[1], fn($t) => preg_match('~\w/\w|[\w\xB2\xB3] / \w~', $t) && !str_contains($t, ' / Nei') && !str_contains($t, 'oddetall'));
                eq([], array_values($slash), "$key side " . ($i + 1) . " $when: brøk med skråstrek");
            }
        }
    };
    $check('uten skriftfilene');
    $withSchool(function () use ($scRegistry, $check) {
        $check('med skoleskrift');
        // Merket: strek, teller over og nevner under
        $at = SchoolScript::place('3/10')['at'];
        eq(4, count($at));
        ok(str_starts_with($at[0][0], 'strek:') && $at[1][0] === '3' && $at[2][0] === '1' && $at[3][0] === '0');
        ok($at[1][2] > $at[0][2] && $at[2][2] < $at[0][2] - 1.0 && $at[2][2] === $at[3][2], 'teller over, nevner under');
        $model = $scRegistry->get('fractions');
        foreach ([50, 100, 150] as $d) {
            $p = $model->validate(['diameter' => $d, 'denominators' => range(1, 12)]);
            foreach (range(2, 12) as $n) {
                $l = $model->labelLayout($n, $p);
                eq(0, $l['rotate'], "1/$n ved $d mm: streken skal ligge på tvers av brikka");
                ok(!$l['shown'] || $l['cap'] >= 3.29, "1/$n ved $d mm: for små sifre");
            }
        }
    });
});
