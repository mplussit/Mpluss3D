<?php
/**
 * Modelldefinisjon: blinkspill. En rund blink med ringer, et ark med poeng under ringene,
 * og fire katapulter som skyter brikker inn i blinken.
 */

declare(strict_types=1);

return [
    'id'       => 'target_game',
    'version'  => 2,
    'title'    => 'Blinkspill',
    'filename' => 'mplus-blinkspill',

    'parameters' => [
        // Delene
        'size'       => ['label' => 'Diameter på arket', 'unit' => 'mm', 'min' => 140, 'max' => 180, 'default' => 180, 'step' => 10,
                         'help' => 'Bunnen blir 5 mm bredere enn arket.'],
        'piece'      => ['label' => 'Diameter på brikkene', 'unit' => 'mm', 'min' => 12, 'max' => 18, 'default' => 16, 'step' => 1],
        'pieces'     => ['label' => 'Brikker per spiller', 'unit' => '', 'min' => 3, 'max' => 8, 'default' => 5, 'step' => 1],
        'piece_each' => ['label' => 'Brikker av hvert tall til hver spiller', 'unit' => '', 'min' => 1, 'max' => 4, 'default' => 2, 'step' => 1],
        'spring'     => ['label' => 'Tykkelse på fjæra', 'unit' => 'mm', 'min' => 0.8, 'max' => 1.2, 'default' => 0.8, 'step' => 0.2,
                         'help' => 'Tynn fjær gir best kontroll. Tykk fjær skyter hardere.'],
        'clearance'  => ['label' => 'Klaring i festene', 'unit' => 'mm', 'min' => 0.1, 'max' => 0.4, 'default' => 0.2, 'step' => 0.05,
                         'help' => 'Avstand på hver side. Velg mer hvis katapultene er trege å dreie eller ikke går ned i hullene.'],
        // Arkene
        'num_min'    => ['label' => 'Fra', 'unit' => '', 'min' => 0, 'max' => 999, 'default' => 1, 'step' => 1],
        'num_max'    => ['label' => 'Til', 'unit' => '', 'min' => 0, 'max' => 999, 'default' => 10, 'step' => 1],
        'factor_max' => ['label' => 'Største gangetall', 'unit' => '', 'min' => 4, 'max' => 10, 'default' => 5, 'step' => 1],
        'calc_count' => ['label' => 'Antall oppgaver', 'unit' => '', 'min' => 1, 'max' => 8, 'default' => 3, 'step' => 1],
        'find_count' => ['label' => 'Antall oppgaver', 'unit' => '', 'min' => 1, 'max' => 8, 'default' => 4, 'step' => 1],
        'find_size'  => ['label' => 'Brikker per oppgave', 'unit' => '', 'min' => 2, 'max' => 3, 'default' => 3, 'step' => 1],
        'variants'   => ['label' => 'Antall sett', 'unit' => '', 'min' => 1, 'max' => 10, 'default' => 1, 'step' => 1],
    ],

    'contents' => [
        'numbers'     => 'Tall',
        'factors'     => 'Gange',
        'expressions' => 'Regnestykker',
        'custom'      => 'Egne tall',
    ],
    'operations'     => ['+' => 'Addisjon', '*' => 'Multiplikasjon'],
    'expression_max' => [10, 20, 50, 100],
    'custom_max'     => 999,

    // Ringene: antall rom i hver ring, fra midten og ut. Den ytterste har alltid fire, ett foran hver
    // katapult. Alle typene passer til samme bunn, og til de samme brikkene og katapultene.
    'ring_types' => [
        'A' => [1, 4, 4],
        'B' => [1, 4, 4, 4],
        'C' => [1, 4, 8, 4],
    ],
    // Tall på brikkene
    'piece_max'    => 10,           // største tall
    'piece_values' => 6,            // så mange ulike tall kan velges
    'piece_total'  => [3, 12],      // brikker til hver spiller

    // Standardvalgene er også «enkelt oppsett» på siden: valgene som er skjult der, har alltid disse verdiene.
    'defaults' => [
        'ring_type'    => 'B',
        'numbered'     => true,             // tall på brikkene: poengene er brikken ganger feltet
        'piece_values' => [2, 3, 4],
        'content'    => 'numbers',
        'values'     => [],                 // egne tall fra midten og ut (når content er custom)
        'ops'        => ['+', '*'],
        'expr_max'   => 50,
        'task_score' => true,
        'task_calc'  => false,
        'task_find'  => false,
        'seed'       => 1,
    ],

    // Bunnen: en flat skål som arket ligger i, med fire fester til katapultene.
    'tray' => [
        'floor'     => 1.6,
        'gap'       => 0.5,     // fra arket til kanten rundt
        'rim'       => 2.0,     // tykkelsen på kanten
        'rim_h'     => 5.0,     // over gulvet
        'push_hole' => 10.0,    // hullet midt i, til å dytte arket ut
        // Festene: et rundt, dypt hull som katapulten dreies i
        'dock_h'    => 10.0,    // over bordet
        'dock_r'    => 11.7,    // utsiden av veggen rundt hullet
        'stop_r'    => 16.5,    // ørene på hver side, som stopper dreiningen
        'pivot'     => 10.0,    // midten av hullet, målt fra kanten på bunnen
    ],
    // Ringene: ligger oppå arket. Fire eker holder dem sammen og går ned i spor i kanten på bunnen.
    'grid' => [
        'wall'   => 1.6,
        'height' => 8.0,
        'bevel'  => 0.4,        // skrå topp, så brikkene glir av
        'gap'    => 0.4,        // mot kanten på bunnen
        'key'    => 0.3,        // klaring på hver side av ekene i sporene
        // Håndtaket med bokstaven (A, B eller C), i enden av den ene eka utenfor bunnen
        'tag'    => ['gap' => 0.6, 'length' => 12.0, 'width' => 14.0, 'letter' => 7.5, 'depth' => 0.8],
    ],
    // Tallet står på begge sider av brikken, for den kan lande opp ned.
    'piece' => ['height' => 4.0, 'chamfer' => 0.5, 'depth' => 0.6, 'margin' => 1.0],

    // Katapulten: skrives ut liggende på siden, så lagene følger fjæra. Målene er i
    // tegningen sett fra siden: x ut fra kanten på bunnen, y opp fra bordet.
    'catapult' => [
        'width'  => 12.0,
        'angle'  => 50.0,       // utskytingsvinkel over bordet (grader)
        'peg_r'  => 8.5,        // tappen: en sylinder kuttet flatt i bredden, buet foran og bak
        'turn'   => 30.0,       // så langt katapulten kan dreies til hver side (grader)
        'root'   => [4.0, 15.0],
        'taper'  => 2.5,        // fjæra er tykkere nederst
        'length' => 46.0,       // den delen av fjæra som bøyes
        'rest'   => 2.0,        // fra enden av fjæra til brikken
        'head_t' => 1.8,
        'ledge'  => 2.2,        // høyden på kanten som brikken hviler mot
        'tab'    => 10.0,       // fingerplate bak brikken
        'stop'   => 18.0,       // så langt fjæra kan trekkes før den treffer stopperen
    ],
    // Til beregningen av hvor hardt katapulten skyter (PLA). Regnet, ikke målt.
    'material' => ['e' => 2800.0, 'density' => 1.24e-6, 'fill' => 0.9],
];
