// M+ 3D – blinkspill: bunnen som arket ligger i, med fire fester til katapultene.
// Festene ligger på diagonalene, så delen får plass på en byggeplate som ikke er større enn skåla.

r_in      = 90.5;       // innsiden av kanten
rim       = 2;
floor_t   = 1.6;
rim_h     = 5;
push_hole = 10;
dock_len  = 16;
dock_w    = 20;
dock_t    = 3;
peg_from  = 4;          // hullet i festet, med klaring, målt fra utsiden av kanten
peg_to    = 12;
peg_w     = 12.4;
slot_w    = 2.2;        // spor til ekene

r_out = r_in + rim;
eps = 0.01;

difference() {
    union() {
        cylinder(r = r_out, h = floor_t + rim_h, $fn = 256);
        for (a = [45 : 90 : 315]) rotate(a)
            translate([r_out - 4, -dock_w / 2, 0]) cube([dock_len + 4, dock_w, dock_t]);
    }
    translate([0, 0, floor_t]) cylinder(r = r_in, h = rim_h + 1, $fn = 256);
    translate([0, 0, -1]) cylinder(d = push_hole, h = floor_t + 2, $fn = 48);
    for (a = [0 : 90 : 270]) rotate(a)
        translate([r_in - 1, -slot_w / 2, floor_t]) cube([rim + 2, slot_w, rim_h + 1]);
    for (a = [45 : 90 : 315]) rotate(a) translate([r_out + peg_from, -peg_w / 2, 0]) {
        l = peg_to - peg_from;
        translate([0, 0, -1]) cube([l, peg_w, dock_t + 2]);
        // Fas øverst (leder tappen inn) og nederst (mot «elefantfot»)
        translate([0, 0, dock_t - 0.6]) hull() {
            cube([l, peg_w, eps]);
            translate([-0.6, -0.6, 0.6]) cube([l + 1.2, peg_w + 1.2, eps]);
        }
        translate([0, 0, -eps]) hull() {
            translate([-0.4, -0.4, 0]) cube([l + 0.8, peg_w + 0.8, eps]);
            translate([0, 0, 0.4]) cube([l, peg_w, eps]);
        }
    }
}
