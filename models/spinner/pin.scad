// M+ 3D – snurrebass: sekskantet pinne med lik, butt spiss i begge ender.
// Den ligger på en av flatene langs x, så lagene går på langs og pinnen blir sterk.

width  = 3;             // fra flate til flate
length = 25;
tip    = 0.8;           // bredden på spissen

taper = (width - tip) / 2;      // 45°, trenger ikke støtte

translate([0, 0, width / 2]) rotate([0, 90, 0]) hull() {
    translate([0, 0, taper - length / 2]) rotate(30) cylinder(r = width / sqrt(3), h = length - 2 * taper, $fn = 6);
    translate([0, 0, -length / 2]) rotate(30) cylinder(r = tip / sqrt(3), h = length, $fn = 6);
}
