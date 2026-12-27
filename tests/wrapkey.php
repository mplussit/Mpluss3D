<?php
/**
 * Tester for regnenøkkelen. Tas inn av tests/run.php og bruker
 * hjelpefunksjonene der (test, ok, eq, near, rejects, pdfPages …).
 */
declare(strict_types=1);

echo "\nRegnenøkkel\n";

$wk = WrapKeyModel::load(__DIR__ . '/../app/config');
$wkNotches = array_keys($wk->definition()['notches']);
$wkHandles = array_keys($wk->definition()['handles']);

/**
 * Hakkene på én side (+1 svarsiden, −1 startsiden), funnet i selve omrisset:
 * vannrette stykker på hakkbunnen. @return list<array{float,float}> [midten, bredden]
 */
$wkBottoms = function (array $outline, int $sign): array {
    $out = [];
    foreach ($outline as $i => $a) {
        $b = $outline[($i + 1) % count($outline)];
        if (abs($a[1] - $sign * 26.0) < 1e-6 && abs($b[1] - $sign * 26.0) < 1e-6) {
            $out[] = [($a[0] + $b[0]) / 2, abs($a[0] - $b[0])];
        }
    }
    sort($out);
    return $out;
};

/** Om punktet ligger inne i mangekanten. */
$wkInside = function (array $poly, float $x, float $y): bool {
    $in = false;
    for ($i = 0, $j = count($poly) - 1; $i < count($poly); $j = $i++) {
        if (($poly[$i][1] > $y) !== ($poly[$j][1] > $y)
            && $x < ($poly[$j][0] - $poly[$i][0]) * ($y - $poly[$i][1]) / ($poly[$j][1] - $poly[$i][1]) + $poly[$i][0]) {
            $in = !$in;
        }
    }
    return $in;
};

test('regnenøkkel: standardverdier', function () use ($wk) {
    $p = $wk->validate([]);
    eq(['round', 'short', 4.0, 1.5, 1, 111.15], [$p['notch'], $p['handle'], $p['thickness'], $p['cord'], $p['count'], $p['distance']]);
});

test('regnenøkkel: ugyldige valg avvises', function () use ($wk) {
    foreach ([['thickness', 2], ['thickness', 3.5], ['thickness', 7], ['cord', 0.5], ['cord', 1.2], ['cord', 3], ['count', 0], ['count', 1.5],
        ['distance', 104.9], ['distance', 115.1], ['distance', 'x'], ['notch', 'cube()'], ['handle', '../x'], ['handle', ['short']]] as [$k, $v]) {
        rejects($wk, [$k => $v], $k);
    }
});

test('regnenøkkel: ti hakk på hver side, på F − T/2 + (n − 1) · P, for alle tykkelser', function () use ($wk, $wkBottoms, $wkNotches) {
    foreach ([3, 4, 5, 6] as $t) {
        foreach ($wkNotches as $notch) {
            foreach ([1, 1.5, 2, 2.5] as $cord) {
                $o = $wk->shape($wk->validate(['thickness' => $t, 'notch' => $notch, 'cord' => $cord]))->outline();
                foreach ([1, -1] as $sign) {
                    $found = $wkBottoms($o, $sign);
                    eq(10, count($found), "$notch $t mm");
                    foreach ($found as $i => [$x, $w]) {
                        near(19.9 - $t / 2 + $i * 12.35, $x, 1e-3, "$notch $t mm, hakk " . ($i + 1));
                        near($cord + 0.4, $w, 1e-3, 'bredden på hakkbunnen');
                    }
                }
            }
        }
    }
});

test('regnenøkkel: 111,15 mm fra hakk 1 til hakk 10, og egen avstand skalerer', function () use ($wk, $wkBottoms) {
    foreach ([105, 111.15, 115] as $d) {
        $p = $wk->validate(['distance' => $d]);
        $f = $wkBottoms($wk->shape($p)->outline(), 1);
        near($d, $f[9][0] - $f[0][0], 1e-3);
        $k = $d / 111.15;
        near(138 * $k - 2, $wk->shape($p)->strapX(), 1e-9);
        near(142.5 * $k - 2, $wk->shape($p)->handleX(), 1e-9);
        near(19.9 * $k - 2, $f[0][0], 1e-3);
    }
});

test('regnenøkkel: 52 mm mellom hakkbunnene, og riktige tenner og spor', function () use ($wk, $wkNotches, $wkInside) {
    foreach ($wkNotches as $notch) {
        $p = $wk->validate(['notch' => $notch]);
        $o = $wk->shape($p)->outline();
        foreach ($wk->shape($p)->notchX() as $x) {
            foreach ([1, -1] as $s) {
                ok($wkInside($o, $x, $s * 25.99), "$notch: plast under hakkbunnen");
                ok(!$wkInside($o, $x, $s * 26.01), "$notch: åpent over hakkbunnen");
            }
        }
        $tip = $notch === 'square' ? 28.5 : 31.0;
        $mid = ($wk->shape($p)->notchX()[4] + $wk->shape($p)->notchX()[5]) / 2;
        ok($wkInside($o, $mid, $tip - 0.02) && !$wkInside($o, $mid, $tip + 0.02), "$notch: tannspissen");
        ok($wkInside($o, 136, 26.98) && !$wkInside($o, 136, 27.02), 'sporet til strikken');
    }
});

test('regnenøkkel: enden flyttes 1 mm nærmere hakk 1 når tykkelsen øker med 2 mm', function () use ($wk, $wkBottoms) {
    foreach ([[3, 5], [4, 6]] as [$a, $b]) {
        $first = function (int $t) use ($wk, $wkBottoms): float {
            $o = $wk->shape($wk->validate(['thickness' => $t]))->outline();
            near(0.0, min(array_column($o, 0)), 1e-9, 'enden ligger på x = 0');
            return $wkBottoms($o, 1)[0][0];
        };
        near(1.0, $first($a) - $first($b), 1e-3);
    }
});

test('regnenøkkel: kort går inn på 180 × 180 mm, de andre på 220 × 220 mm', function () use ($wk, $wkNotches) {
    foreach ($wkNotches as $notch) {
        foreach (['short' => [180, 172.5], 'round' => [220, 209.0], 'straight' => [220, 205.5]] as $handle => [$plate, $length]) {
            $d = $wk->describe($wk->validate(['notch' => $notch, 'handle' => $handle]))['dimensions'];
            near($length, $d['length'], 0.05, $handle);
            foreach ([3, 6] as $t) {
                foreach ([105, 115] as $dist) {
                    $d = $wk->describe($wk->validate(['notch' => $notch, 'handle' => $handle, 'thickness' => $t, 'distance' => $dist]))['dimensions'];
                    ok($d['length'] <= $plate && $d['width'] <= $plate, "$handle $t mm $dist");
                }
            }
        }
    }
});

test('regnenøkkel: snorhullet ligger på −y, og begge hullene har gods rundt', function () use ($wk, $wkHandles, $wkInside) {
    foreach ($wkHandles as $handle) {
        foreach ([1, 1.5, 2, 2.5] as $cord) {
            $p = $wk->validate(['handle' => $handle, 'cord' => $cord]);
            $shape = $wk->shape($p);
            $o = $shape->outline();
            $h = $shape->cordHole();
            eq([-29.0, max(3.0, $cord + 1)], [$h['y'], $h['d']]);
            near($shape->notchX()[0] - 7, $h['x'], 1e-9);
            // Kort håndtak: midten er 16 mm inn, som bestilt. Det gir 6 mm gods ytterst.
            $f = $shape->fingerHole();
            foreach ([[$h, 1.7], [$f, $handle === 'short' ? 5.99 : 7.99]] as [$hole, $wall]) {
                for ($a = 0; $a < 360; $a += 5) {
                    $r = $hole['d'] / 2 + $wall;
                    ok($wkInside($o, $hole['x'] + $r * cos(deg2rad($a)), $hole['y'] + $r * sin(deg2rad($a))), "$handle: gods rundt hullet, $a grader");
                }
            }
        }
    }
});

test('regnenøkkel: lenken til S389C åpnes i ny fane, i M+ som hører til miljøet', function () {
    $old = $_SERVER['HTTP_HOST'] ?? null;
    $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');   // som i public/index.php
    try {
        foreach (['3d.mpluss.no' => 'app', '3dtest.mpluss.no' => 'apptest', 'localhost:8000' => 'apptest', '127.0.0.1:8095' => 'apptest'] as $host => $mplus) {
            $_SERVER['HTTP_HOST'] = $host;
            ob_start();
            require __DIR__ . '/../templates/pages/wrapkey.php';
            ok(preg_match('~<a [^>]*href="([^"]*)" target="_blank" rel="noopener"[^>]*>Lag oppgavene i M\+</a>~', (string) ob_get_clean(), $m) === 1, "$host: lenken mangler");
            eq("https://$mplus.mpluss.no/index.html?side=S389C&fag=math", html_entity_decode($m[1]), $host);
        }
    } finally {
        if ($old === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $old;
        }
    }
});

test('regnenøkkel: PDF på én liggende A4 med meldingen og tekst innenfor siden', function () use ($wk) {
    $pages = pdfPages($wk->renderPdf($wk->validate([])));
    eq(1, count($pages));
    eq([297.0, 210.0], [$pages[0]['w'], $pages[0]['h']]);
    eq([], textOutside($pages[0]));
    ok(str_contains($pages[0]['c'], LabelPdf::enc('Regnenøkkel i M+.')), 'meldingen mangler');
    ok(str_contains($pages[0]['c'], LabelPdf::enc(LabelPdf::RULER_TEXT)), 'kontrollinjen mangler');
    ok(str_contains($pages[0]['c'], LabelPdf::enc('svarene riktige.')), 'teksten er kuttet');
});

test('regnenøkkel: teststrimmelen har samme avstander som modellen', function () use ($wk) {
    foreach ([[], ['thickness' => 6], ['distance' => 105], ['distance' => 115]] as $in) {
        $p = $wk->validate($in);
        $c = pdfPages($wk->renderPdf($p))[0]['c'];
        $k = 72 / 25.4;
        // Korte streker ved kanten av strimmelen, i mm
        preg_match_all('/([\d.]+) ([\d.]+) m ([\d.]+) ([\d.]+) l S/', $c, $m, PREG_SET_ORDER);
        $ticks = [];
        foreach ($m as [, $x1, $y1, $x2, $y2]) {
            if (abs($x1 - $x2) < 1e-3 && abs(abs($y1 - $y2) / $k - 2.5) < 0.01 && abs(210 - max($y1, $y2) / $k - WrapKeyPdf::STRIP_Y) < 0.05) {
                $ticks[] = $x1 / $k - 148.5;
            }
        }
        sort($ticks);
        eq(10, count($ticks));
        foreach ($wk->shape($p)->notchX() as $i => $x) {
            near($x + $p['thickness'] / 2, $ticks[$i], 0.02, 'uttrykk ' . ($i + 1));
        }
    }
});

test('regnenøkkel: alle valg gir én tett kropp med åpne hull (OpenSCAD)', function () use ($wk, $wkNotches, $wkHandles, $config, $binary, $tmp) {
    if (!$binary) {
        throw new SkipTest('OpenSCAD mangler');
    }
    $scad = ScadGenerator::fromConfig($config);
    $inspector = new StlInspector();
    foreach ($wkNotches as $notch) {
        foreach ($wkHandles as $handle) {
            foreach ([3, 4, 5, 6] as $t) {
                foreach ([1, 1.5, 2, 2.5] as $cord) {
                    // Egne avstander prøves på de tynneste og tykkeste.
                    foreach ($t === 3 ? [111.15, 105] : ($t === 6 ? [111.15, 115] : [111.15]) as $dist) {
                        $p = $wk->validate(['notch' => $notch, 'handle' => $handle, 'thickness' => $t, 'cord' => $cord, 'distance' => $dist]);
                        $part = $wk->parts($p)[0];
                        $scad->render($part['scad'], $part['variables'], "$tmp/key.stl");
                        // Euler −2: ett sammenhengende legeme med nøyaktig to gjennomgående hull
                        $r = $inspector->inspect("$tmp/key.stl", $part['bounds'], 0.02, 1, $part['euler']);
                        ok($r['ok'], "$notch $handle $t $cord $dist: " . implode(' ', $r['problems']));
                    }
                }
            }
        }
    }
});

test('regnenøkkel: snorhullet er åpent på riktig side i STL-en (ikke speilvendt)', function () use ($wk, $config, $binary, $tmp) {
    if (!$binary) {
        throw new SkipTest('OpenSCAD mangler');
    }
    $p = $wk->validate([]);
    $part = $wk->parts($p)[0];
    ScadGenerator::fromConfig($config)->render($part['scad'], $part['variables'], "$tmp/key.stl");
    $data = file_get_contents("$tmp/key.stl");
    $n = unpack('V', substr($data, 80, 4))[1];
    // Antall ganger en loddrett linje i (x, y) går gjennom overflaten
    $crossings = function (float $x, float $y) use ($data, $n): int {
        $hits = 0;
        for ($i = 0; $i < $n; $i++) {
            $f = array_values(unpack('g12', substr($data, 84 + 50 * $i, 48)));
            $s = [];
            for ($e = 0; $e < 3; $e++) {
                [$ax, $ay] = [$f[3 + 3 * $e], $f[4 + 3 * $e]];
                [$bx, $by] = [$f[3 + 3 * (($e + 1) % 3)], $f[4 + 3 * (($e + 1) % 3)]];
                $s[] = ($bx - $ax) * ($y - $ay) - ($by - $ay) * ($x - $ax);
            }
            $hits += (min($s) > 0 || max($s) < 0) ? 1 : 0;
        }
        return $hits;
    };
    $shape = $wk->shape($p);
    foreach ([$shape->cordHole(), $shape->fingerHole()] as $h) {
        eq(0, $crossings($h['x'] + 0.013, $h['y'] + 0.017), 'hullet er åpent');
    }
    eq(2, $crossings(80.013, 0.017), 'plast midt i bladet');
    eq(2, $crossings(10.913, -31.517), 'utstikkeren ligger på −y');
    eq(0, $crossings(10.913, 31.517), 'ingen utstikker på +y');
});
