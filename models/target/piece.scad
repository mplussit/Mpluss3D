// M+ 3D – blinkspill: en rund brikke.

d       = 16;
h       = 4;
chamfer = 0.5;

hull() {
    cylinder(d = d - 2 * chamfer, h = h, $fn = 96);
    translate([0, 0, chamfer]) cylinder(d = d, h = h - 2 * chamfer, $fn = 96);
}
