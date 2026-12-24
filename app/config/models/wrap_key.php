<?php
/**
 * Modelldefinisjon: regnenøkkel.
 *
 * Målene under 'sheet' og 'blade' må passe til arkene fra M+ (S389 og S389C).
 * De er regnet ut fra M+-koden og skal ikke endres uten at arkene er målt på nytt.
 */

declare(strict_types=1);

return [
    'id'       => 'wrap_key',
    'version'  => 1,
    'title'    => 'Regnenøkkel',
    'scad'     => 'wrapkey/key.scad',
    'filename' => 'mplus-regnenokkel',

    'parameters' => [
        'thickness' => ['label' => 'Tykkelse', 'unit' => 'mm', 'min' => 3, 'max' => 6, 'default' => 4, 'step' => 1],
        'cord'      => ['label' => 'Snor', 'unit' => 'mm', 'min' => 1, 'max' => 2.5, 'default' => 1.5, 'step' => 0.5,
                        'help' => 'Hvor tykk snoren er. Hakkene og snorhullet lages etter den.'],
        'count'     => ['label' => 'Antall', 'unit' => '', 'min' => 1, 'max' => 99, 'default' => 1, 'step' => 1],
        'distance'  => ['label' => 'Fra første til siste uttrykk', 'unit' => 'mm', 'min' => 105, 'max' => 115, 'default' => 111.15, 'step' => 0.05,
                        'help' => 'Krymper skriveren arket? Mål fra midten av det første til midten av det siste uttrykket på strimmelen, og skriv tallet her.'],
    ],

    'notches' => ['sawtooth' => 'Sagtann', 'round' => 'Runde', 'square' => 'Firkantede'],
    'default_notch' => 'round',

    // length: målt fra der håndtaket starter. hole: midten av fingerhullet, målt derfra.
    'handles' => [
        'short'    => ['label' => 'Kort', 'length' => 32.0, 'hole' => 16.0, 'corner' => 12.0],
        'round'    => ['label' => 'Rund', 'radius' => 40.0, 'center' => 28.5, 'hole' => 28.5, 'fillet' => 3.0],
        'straight' => ['label' => 'Rett', 'length' => 65.0, 'hole' => 45.0, 'corner' => 12.0],
    ],
    'default_handle' => 'short',

    // Papirstrimmelen fra M+ (mm)
    'sheet' => [
        'first' => 19.9,    // F: fra brettelinjen til uttrykk 1
        'pitch' => 12.35,   // P: mellom to uttrykk
        'width' => 49.0,    // teststrimmelen
        'half'  => 141.0,   // teststrimmelens lengde på hver side av brettelinjen
    ],

    'blade' => [
        'notches'      => 10,
        'bottom'       => 26.0,   // hakkbunnen, ±y
        'edge'         => 28.5,   // kanten uten hakk, ±y
        'tip'          => 31.0,   // tannspissene, ±y
        'slack'        => 0.4,    // hakkbunnen er snoren + dette
        'strap'        => 138.0,  // midten av strikksporet, fra brettelinjen
        'strap_width'  => 2.5,
        'strap_depth'  => 1.5,
        'end'          => 142.5,  // der håndtaket starter, fra brettelinjen
        'chamfer'      => 0.4,
        'tip_radius'   => 0.8,    // avrunding av sagtenner
        'corner'       => 0.6,    // avrunding av andre utvendige hjørner
        'end_corner'   => 1.0,    // hjørnene ved brettekanten
    ],

    'lug' => ['radius' => 3.5, 'before_first' => 7.0, 'y' => 29.0, 'min_hole' => 3.0, 'hole_slack' => 1.0],
    'finger_hole' => 20.0,
];
