// M+ 3D – blinkspill: ringene som ligger oppå arket. Ekene i den ytterste ringen går ned i sporene i bunnen.
// Den ene fortsetter ut i et håndtak med bokstaven til ringene (A, B eller C).

use <../fractions/fonts/LiberationSans-Bold.ttf>
use <../school.scad>

radii    = [22.5, 45, 67.5, 89.3];      // midten av veggene
sectors  = [1, 4, 4, 4];                // antall felt i hver ring, fra midten og ut
wall     = 1.6;
height   = 8;
bevel    = 0.4;
spoke_to = 92.1;
tag_from = 93.1;                        // håndtaket: innerste kant, lengde og bredde
tag_l    = 12;
tag_w    = 14;
text_depth = 0.8;
text_codes = [66];                      // tegnkoder (tom med skoleskrift)
text_size  = 7.5;
text_y     = 0;
glyph_paths = [];                       // skoleskrift, se school.scad
glyph_len   = [];
glyph_pts   = [];
glyph_pos   = [];
glyph_size  = 5;

eps = 0.01;
last = len(radii) - 1;

module profile() polygon([[-wall / 2, 0], [wall / 2, 0], [wall / 2, height - 2 * bevel], [wall / 2 - bevel, height],
                          [bevel - wall / 2, height], [-wall / 2, height - 2 * bevel]]);

module ring(r) rotate_extrude($fn = 256) translate([r, 0]) profile();

module spoke(from, to) rotate([90, 0, 90]) translate([0, 0, from]) linear_extrude(to - from) profile();

module tag2d() translate([0, -tag_from - tag_l / 2]) offset(r = 2, $fn = 48) square([tag_w - 4, tag_l - 4], center = true);

difference() {
    union() {
        for (r = radii) ring(r);
        // Ringene ligger dreid 45° på byggeplaten: ekene med fire felt peker langs aksene.
        for (i = [1 : last]) for (k = [0 : sectors[i] - 1]) rotate(-135 + (k + 0.5) * 360 / sectors[i])
            spoke(radii[i - 1], i == last ? spoke_to : radii[i]);
        rotate(-90) spoke(radii[last], tag_from + 1);
        linear_extrude(height) tag2d();
    }
    translate([0, -tag_from - tag_l / 2, height - text_depth]) linear_extrude(text_depth + 1) {
        if (len(text_codes) > 0) translate([0, text_y])
            text(chr(text_codes), size = text_size, font = "Liberation Sans:style=Bold", halign = "center", valign = "center", $fn = 24);
        school_text(glyph_paths, glyph_len, glyph_pts, glyph_pos, glyph_size);
    }
}
