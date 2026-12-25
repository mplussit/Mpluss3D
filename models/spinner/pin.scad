// M+ 3D – snurrebass: sekskantet pinne med to stoppere som platen hviler på.
// Den ligger på en av flatene langs x, med den nederste spissen mot −x, så lagene går på langs.
// Stopperne stikker bare ut til siden (±y) og går fra byggeplaten til toppen av pinnen.
// Alle veggene deres er loddrette, så de trenger ikke støtte.

width  = 3;             // fra flate til flate
length = 25;
tip    = 0.8;           // bredden på spissen
stop_at     = 8;        // fra den nederste spissen til platen
stop_reach  = 3.5;      // fra midten av pinnen til enden av stopperen
stop_length = 1.5;

taper = (width - tip) / 2;      // 45°, trenger ikke støtte

module stops() {
    x = stop_at - length / 2;
    root = width / 5;           // godt inne i pinnen
    back = x - stop_length - (stop_reach - root);       // 45° inn mot pinnen
    linear_extrude(width) polygon([
        [x, -stop_reach], [x, stop_reach], [x - stop_length, stop_reach],
        [back, root], [back, -root], [x - stop_length, -stop_reach]]);
}

union() {
    translate([0, 0, width / 2]) rotate([0, 90, 0]) hull() {
        translate([0, 0, taper - length / 2]) rotate(30) cylinder(r = width / sqrt(3), h = length - 2 * taper, $fn = 6);
        translate([0, 0, -length / 2]) rotate(30) cylinder(r = tip / sqrt(3), h = length, $fn = 6);
    }
    stops();
}
