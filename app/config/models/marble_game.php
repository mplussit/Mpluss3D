<?php
/**
 * Kulespill: arkene som ligger på papirbrettet under kulespillet.
 *
 * Kulespillet har fem deler, tegnet i SolidCraft (kulespill_v6.sc,
 * kulespill_v6_B.sc og kulespill_v6_C.sc): hoveddel, høyre og venstre sidedel,
 * papirbrett og pinne. De ligger ferdig som STL i public/assets/kulespill/,
 * snudd slik de skal skrives ut. Det finnes tre spillbrett, A, B og C, med ulike
 * lommer og pinner. Under hver lomme er det et gjennomgående hull på Ø20 mm,
 * så arket under syns gjennom hullene. Koordinatene under er hentet fra
 * modellene (mm, X mot høyre, Y mot toppen av spillet, origo i sentrum av
 * den runde toppen).
 *
 * Arket er 154 × 232,5 mm med rund topp, og ligger i lomma i papirbrettet
 * (155 × 233,5 mm). Papirbrettet ligger på en hylle på hver sidedel, og holdes på plass
 * av to stoppere ut til siden som ligger mot den øvre enden av sideveggene.
 */

declare(strict_types=1);

return [
    'id'      => 'marble_game',
    'version' => 3,

    // Spillet (fra SolidCraft-modellen).
    'board' => [
        'width'  => 160.0,          // X: −80 … 80
        'length' => 250.0,          // Y: −170 … 80
        'top_y'  => 80.0,           // Y-verdien til toppen av arket
        'arc_r'  => 80.0,           // radius på den runde toppen, sentrum i origo
        'height' => 15.0,
    ],
    // Arket i lomma på papirbrettet, i spillets koordinater når delene er satt sammen.
    'sheet' => [
        'width'  => 154.0,
        'length' => 232.5,
        'top_y'  => 76.3,
        'arc_r'  => 77.0,           // rund topp, sentrum i (0, top_y − arc_r)
        'z'      => -2.7,           // bunnen av lomma, under spillets underside
    ],
    'hole_diameter' => 20.0,

    // Tre spillbrett med ulik plassering og ulikt antall hull og pinner.
    // Alle er laget fra samme SolidCraft-modell (kulespill_v6.sc, kulespill_v6_B.sc,
    // kulespill_v6_C.sc) og har samme ledekurve oppe til venstre. Hullene og pinnene er
    // plassert med en simulering av kula, så alle hullene kan treffes. Hullene står i
    // lesefølge på arket: rad for rad ovenfra, venstre mot høyre. Hull med under 15 mm
    // forskjell i høyden regnes til samme rad.
    // Brettene bruker de samme sidedelene, papirbrettet og pinnen.
    'layouts' => [
        'A' => [
            'pins'  => 9,
            'holes' => [
                [6, 25],
                [19, -20],
                [-59.5, -68], [-5, -63], [39.5, -71],
                [-27.5, -104.5], [14.5, -101],
                [-61, -130], [-4.5, -136],
            ],
            'file'  => ['path' => 'assets/kulespill/hoveddel-a.stl', 'filename' => 'kulespill-a-hoveddel.stl'],
        ],
        'B' => [
            'pins'  => 12,
            'holes' => [
                [19, -20],
                [-60, -75], [-15, -69], [40.5, -61],
                [-38, -124], [14, -124],
            ],
            'file'  => ['path' => 'assets/kulespill/hoveddel-b.stl', 'filename' => 'kulespill-b-hoveddel.stl'],
        ],
        'C' => [
            'pins'  => 10,
            'holes' => [
                [19, -20],
                [-61, -59], [-12, -62], [44, -60],
                [-37, -98], [18, -106],
                [-12.5, -138], [43.5, -126],
            ],
            'file'  => ['path' => 'assets/kulespill/hoveddel-c.stl', 'filename' => 'kulespill-c-hoveddel.stl'],
        ],
    ],
    // Innholdet holdes innenfor denne diameteren, så det syns gjennom kula.
    'content_diameter' => 17.0,

    'files' => [
        'board' => ['label' => 'Hoveddel', 'size' => '170 × 255 × 15 mm'],
        // Delene som er like for A, B og C. 'place' setter delen fra utskriftsretningen
        // på plass i spillet (3 × 4-matrise, rad for rad). Festene kiler seg fast i hakkene
        // 3,2 mm høyere enn tegnet, så sidedelene og papirbrettet står 3,2 mm lavere her.
        'parts' => [
            'right' => ['path' => 'assets/kulespill/sidedel-hoyre.stl', 'filename' => 'kulespill-sidedel-hoyre.stl',
                'label' => 'Høyre sidedel', 'size' => '56 × 164 × 12,5 mm',
                'place' => [0, 0, -1, 82.5, 0, 1, 0, 0, 1, 0, 0, -3.2]],
            'left'  => ['path' => 'assets/kulespill/sidedel-venstre.stl', 'filename' => 'kulespill-sidedel-venstre.stl',
                'label' => 'Venstre sidedel', 'size' => '56 × 164 × 12,5 mm',
                'place' => [0, 0, 1, -82.5, 0, 1, 0, 0, -1, 0, 0, -3.2]],
            'tray'  => ['path' => 'assets/kulespill/papirbrett.stl', 'filename' => 'kulespill-papirbrett.stl',
                'label' => 'Papirbrett', 'size' => '168 × 238,5 × 2 mm',
                'place' => [1, 0, 0, 0, 0, 1, 0, -0.2, 0, 0, 1, -3.7]],
            'pin'   => ['path' => 'assets/kulespill/pinne.stl', 'filename' => 'kulespill-pinne.stl',
                'label' => 'Pinne', 'size' => '12,5 × 101 × 16 mm',
                'place' => [0, 1, 0, 0, 0, 0, 1, -176, 1, 0, 0, 2.6]],
        ],
    ],
    // Slik står spillet på bordet: sidedelene er skrå under (grader), og laveste punkt er løftet til 0 (mm).
    'stand' => ['angle' => 10.92, 'lift' => 45.41],

    'contents' => [
        'numbers'     => 'Tall',
        'expressions' => 'Regnestykker',
        'letters'     => 'Bokstaver',
        'symbols'     => 'Symboler',
    ],

    // Bokstavene og symbolene i hullene, i lesefølge.
    'letters' => ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'],
    'symbols' => [
        ['key' => 'star',     'name' => 'stjerne',  'color' => '#f2a516'],
        ['key' => 'circle',   'name' => 'sirkel',   'color' => '#2e6db4'],
        ['key' => 'triangle', 'name' => 'trekant',  'color' => '#2f9e5b'],
        ['key' => 'square',   'name' => 'kvadrat',  'color' => '#d43d3d'],
        ['key' => 'heart',    'name' => 'hjerte',   'color' => '#d6457f'],
        ['key' => 'diamond',  'name' => 'rombe',    'color' => '#7b4fc4'],
        ['key' => 'hexagon',  'name' => 'sekskant', 'color' => '#1c8c9a'],
        ['key' => 'cross',    'name' => 'kryss',    'color' => '#f36d21'],
        ['key' => 'moon',     'name' => 'måne',     'color' => '#5d5a55'],
    ],

    'operations' => ['+' => 'Addisjon', '-' => 'Subtraksjon', '*' => 'Multiplikasjon', '/' => 'Divisjon'],
    'expression_max' => [10 => 'Svar opptil 10', 20 => 'Svar opptil 20', 50 => 'Svar opptil 50', 100 => 'Svar opptil 100'],

    // Tall og valg. Grensene gjelder også i API-et.
    'parameters' => [
        'num_min'     => ['label' => 'Fra',  'min' => 0, 'max' => 999, 'default' => 1],
        'num_max'     => ['label' => 'Til',  'min' => 0, 'max' => 999, 'default' => 10],
        'value_min'   => ['label' => 'Fra',  'min' => 0, 'max' => 99, 'default' => 1],
        'value_max'   => ['label' => 'Til',  'min' => 0, 'max' => 99, 'default' => 10],
        'balls'       => ['label' => 'Kuler per runde', 'min' => 2, 'max' => 8, 'default' => 5],
        'calc_count'  => ['label' => 'Antall stykker', 'min' => 1, 'max' => 12, 'default' => 6],
        'calc_terms'  => ['label' => 'Ledd per stykke', 'min' => 2, 'max' => 5, 'default' => 3],
        'find_count'  => ['label' => 'Antall oppgaver', 'min' => 1, 'max' => 8, 'default' => 4],
        'find_size'   => ['label' => 'Hull per svar', 'min' => 2, 'max' => 3, 'default' => 2],
        'variants'    => ['label' => 'Antall sett', 'min' => 1, 'max' => 10, 'default' => 1],
    ],

    'defaults' => [
        'layout'         => 'A',
        'content'        => 'numbers',
        'unique'         => true,
        'ops'            => ['+', '-'],
        'expr_max'       => 20,
        'task_round'     => true,
        'task_calc'      => true,
        'calc_ops'       => ['+', '-'],
        'no_negative'    => true,
        'task_find'      => true,
        'seed'           => 1,
    ],
];
