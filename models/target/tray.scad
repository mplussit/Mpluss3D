// M+ 3D – blinkspill: bunnen som arket ligger i, med fire fester til katapultene.
// Festene er runde hull som katapultene dreies i. De ligger på diagonalene, så delen får plass på
// en byggeplate som ikke er større enn skåla.

r_in      = 90.5;       // innsiden av kanten
rim       = 2;
floor_t   = 1.6;
rim_h     = 5;
push_hole = 10;
pivot     = 10;         // midten av festet, målt fra utsiden av kanten
dock_h    = 10;
dock_r    = 11.7;       // utsiden av veggen rundt hullet
stop_r    = 16.5;       // ørene som stopper dreiningen
hole_r    = 8.7;        // hullet, med klaring
turn      = 30;         // dreining til hver side (grader)
foot_w    = 12.6;       // bredden på foten, med klaring
slot_w    = 2.2;        // spor til ekene

r_out = r_in + rim;
eps = 0.01;

// Festet sett ovenfra, med midten av hullet i origo og x ut fra blinken.
module dock2d() {
    difference() {
        hull() {
            circle(r = stop_r, $fn = 180);
            translate([-pivot - rim + 0.5, -stop_r]) square([1, 2 * stop_r]);
        }
        // Plass til foten i alle stillingene mellom ytterpunktene
        hull() for (a = [-turn, turn]) rotate(a) translate([0, -foot_w / 2]) square([3 * stop_r, foot_w]);
    }
    circle(r = dock_r, $fn = 180);
}

difference() {
    union() {
        cylinder(r = r_out, h = floor_t + rim_h, $fn = 256);
        for (a = [45 : 90 : 315]) rotate(a) translate([r_out + pivot, 0, 0]) linear_extrude(dock_h) dock2d();
    }
    translate([0, 0, floor_t]) cylinder(r = r_in, h = dock_h, $fn = 256);
    translate([0, 0, -1]) cylinder(d = push_hole, h = floor_t + 2, $fn = 48);
    for (a = [0 : 90 : 270]) rotate(a)
        translate([r_in - 1, -slot_w / 2, floor_t]) cube([rim + 2, slot_w, rim_h + 1]);
    for (a = [45 : 90 : 315]) rotate(a) translate([r_out + pivot, 0, 0]) {
        translate([0, 0, -1]) cylinder(r = hole_r, h = dock_h + 2, $fn = 128);
        // Fas øverst (leder tappen inn) og nederst (mot «elefantfot»)
        translate([0, 0, dock_h - 0.8]) cylinder(r1 = hole_r, r2 = hole_r + 0.8 + eps, h = 0.8 + eps, $fn = 128);
        translate([0, 0, -eps]) cylinder(r1 = hole_r + 0.4, r2 = hole_r, h = 0.4, $fn = 128);
    }
}
