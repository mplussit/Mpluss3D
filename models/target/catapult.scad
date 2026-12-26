// M+ 3D – blinkspill: katapulten, liggende på siden (x ut fra blinken, y opp fra bordet, z bredden).
// Punktene regnes ut i PHP (TargetModel::catapult()).

foot    = [1.5, 10.3, 1.5, 15, 25.3, 15, 35.3, 4, 70, 4, 70, 0, 22.3, 0, 22.3, 10.3];   // [x, y, …]
peg     = [10, 8.5, 0.4, 10.3];         // midten x, radius, y fra, y til
arm     = [6.4, 6.6, 9, 3.5, 40, 33, 39, 34];
tip     = [80, 66, 1.6];                // fingerkanten: x, y, radius
tip_in  = [70, 58, 0.9];                // hodet innenfor fingerkanten: x, y, radius
stop    = [79, 27, 1.5];                // toppen av stopperen: x, y, radius
ledge   = [55, 45, 58, 47, 57, 49, 53, 47];
seat    = [66, 57, 8.4];                // midten av brikken: x, y, radius
angle   = 50;                           // retningen brikken skytes i, over bordet
width   = 12;
chamfer = 0.4;

function pairs(v) = [for (i = [0 : 2 : len(v) - 1]) [v[i], v[i + 1]]];

module foot2d() {
    polygon(pairs(foot));
    hull() {
        translate([stop[0], stop[1] - stop[2]]) circle(r = stop[2], $fn = 48);
        translate([stop[0] - 5, 2]) square([10, 1.5]);
    }
}

// Tappen er en loddrett sylinder som er kuttet flatt i bredden på katapulten. Den er buet foran og bak,
// så den kan dreies i festet, og ligger likevel flatt på byggeplaten uten overheng over 45°.
module peg3d() {
    h = peg[3] - peg[2] + 0.5;
    flat = sqrt(pow(peg[1], 2) - pow(width / 2, 2));    // halve bredden på den flate siden
    intersection() {
        translate([peg[0], peg[2], width / 2]) rotate([-90, 0, 0]) union() {
            cylinder(r1 = peg[1] - 1, r2 = peg[1], h = 1, $fn = 128);
            translate([0, 0, 1 - 0.01]) cylinder(r = peg[1], h = h - 1 + 0.01, $fn = 128);
        }
        translate([0, 0, chamfer]) cube([200, 50, width - chamfer]);
    }
    // Smalere mot byggeplaten, så «elefantfot» ikke gjør tappen for bred
    translate([peg[0] - flat + 0.3, peg[2] + 1, 0]) cube([2 * flat - 0.6, h - 1, chamfer + 0.01]);
}

union() {
    peg3d();
    // Foten har fas mot byggeplaten. Fjæra er for tynn til det.
    translate([0, 0, chamfer]) linear_extrude(width - chamfer) foot2d();
    linear_extrude(chamfer + 0.01) offset(delta = -0.3) foot2d();
    linear_extrude(width) {
        polygon(pairs(arm));
        hull() {
            translate([tip[0], tip[1]]) circle(r = tip[2], $fn = 48);
            translate([tip_in[0], tip_in[1]]) circle(r = tip_in[2], $fn = 48);
        }
    }
    // Kanten som brikken hviler mot, rund som brikken
    difference() {
        linear_extrude(width) polygon(pairs(ledge));
        translate([seat[0], seat[1], width / 2]) rotate([0, 0, 180 - angle]) rotate([0, 90, 0])
            cylinder(r = seat[2], h = 40, center = true, $fn = 128);
    }
}
