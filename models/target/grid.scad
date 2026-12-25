// M+ 3D – blinkspill: ringene som ligger oppå arket. Ekene stikker ut i sporene i bunnen.

radii    = [22.5, 45, 67.5, 89.3];      // midten av veggene
wall     = 1.6;
height   = 8;
bevel    = 0.4;
spoke_to = 92.1;

module ring(r) rotate_extrude($fn = 256) translate([r, 0])
    polygon([[-wall / 2, 0], [wall / 2, 0], [wall / 2, height - 2 * bevel], [wall / 2 - bevel, height],
             [bevel - wall / 2, height], [-wall / 2, height - 2 * bevel]]);

module spoke() rotate([90, 0, 90]) translate([0, 0, radii[0]]) linear_extrude(spoke_to - radii[0])
    polygon([[-wall / 2, 0], [wall / 2, 0], [wall / 2, height - 2 * bevel], [wall / 2 - bevel, height],
             [bevel - wall / 2, height], [-wall / 2, height - 2 * bevel]]);

union() {
    for (r = radii) ring(r);
    for (a = [0 : 90 : 270]) rotate(a) spoke();
}
