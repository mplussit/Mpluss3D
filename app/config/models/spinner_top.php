<?php
/**
 * Modelldefinisjon: snurrebass. En flat mangekant med ett felt per kant, og en sekskantet pinne.
 */

declare(strict_types=1);

return [
    'id'       => 'spinner_top',
    'version'  => 2,
    'title'    => 'Snurrebass',
    'filename' => 'mplus-snurrebass',

    'parameters' => [
        'sides'      => ['label' => 'Antall kanter', 'unit' => '', 'min' => 3, 'max' => 12, 'default' => 6, 'step' => 1],
        'size'       => ['label' => 'Størrelse', 'unit' => 'mm', 'min' => 30, 'max' => 80, 'default' => 50, 'step' => 5,
                         'help' => 'Diameteren på sirkelen gjennom hjørnene.'],
        'thickness'  => ['label' => 'Tykkelse på platen', 'unit' => 'mm', 'min' => 1, 'max' => 4, 'default' => 2, 'step' => 0.2],
        'pin_width'  => ['label' => 'Tykkelse på pinnen', 'unit' => 'mm', 'min' => 2, 'max' => 3, 'default' => 3, 'step' => 0.5],
        'pin_length' => ['label' => 'Lengde på pinnen', 'unit' => 'mm', 'min' => 20, 'max' => 30, 'default' => 25, 'step' => 1],
        'clearance'  => ['label' => 'Klaring rundt pinnen', 'unit' => 'mm', 'min' => 0, 'max' => 0.3, 'default' => 0.1, 'step' => 0.05,
                         'help' => 'Avstand på hver side. Velg mer hvis pinnen ikke går inn, og mindre hvis den er løs.'],
        'count'      => ['label' => 'Antall', 'unit' => '', 'min' => 1, 'max' => 30, 'default' => 1, 'step' => 1],
    ],

    // Ferdige innhold. Verdiene lages i SpinnerModel::preset().
    'contents' => ['numbers' => 'Tall', 'letters' => 'Bokstaver', 'symbols' => 'Symboler', 'custom' => 'Egne'],
    'default_content' => 'numbers',
    'max_chars' => 4,

    'plate' => [
        'corner'      => 1.0,   // avrunding av hjørnene
        'chamfer'     => 0.4,   // fas under platen og i hullet, mot «elefantfot»
        'symbol'      => 0.6,   // høyden på symboler og streker (tre lag på 0,2 mm)
        'line'        => 0.8,   // bredden på strekene mellom feltene
        'line_gap'    => 0.6,   // fra strek til symbol
        'edge'        => 1.6,   // fra kanten til symboler og streker
        'hub'         => 1.6,   // fra hullet til symboler og streker
        'max_symbol'  => 0.45,  // største symbolhøyde, som andel av avstanden fra midten til kanten
        'min_symbol'  => 3.5,   // minste symbolhøyde som blir lesbar med 0,4 mm dyse
    ],
    'pin' => [
        'tip'   => 0.8,         // bredden på den butte spissen
        'below' => 0.32,        // andel av pinnen under platen
        'stop_length' => 1.5,   // stopperne: lengden langs pinnen, før de smalner av nedover
        'stop_grip'   => 1.0,   // hvor langt stopperne når utenfor hullet og fasen i platen
    ],

    // Tegnene kan også skrives i feltene. Formene tegnes i SpinnerShapes.
    'shapes' => [
        '★' => 'stjerne', '●' => 'sirkel', '▲' => 'trekant', '■' => 'kvadrat', '♥' => 'hjerte', '◆' => 'rombe',
        '☾' => 'måne', '✚' => 'pluss', '✖' => 'kryss', '➜' => 'pil', '⚡' => 'lyn', '⬢' => 'sekskant',
    ],
];
