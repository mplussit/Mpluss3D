// M+ 3D – snurrebass: platen, med opphøyde symboler og streker.
//
// Omriss, plassering og former regnes ut i PHP (SpinnerModel). Alt over
// z = thickness er symboler og streker, så ett filamentbytte der gir to farger.

use <../fractions/fonts/LiberationSans-Bold.ttf>
use <../school.scad>

outline   = [21.65, -12.5, 21.65, 12.5, 0, 25, -21.65, 12.5, -21.65, -12.5, 0, -25];
inner     = [21.25, -12.27, 21.25, 12.27, 0, 24.54, -21.25, 12.27, -21.25, -12.27, 0, -24.54];
thickness = 3;
chamfer   = 0.4;
symbol_h  = 0.6;
hole      = 3.2;        // fra flate til flate
sides     = 6;
line_w    = 0.8;
line_from = 3.4;
line_to   = 23;
text_codes = [];        // tegnkodene til alle tekstene etter hverandre
text_len   = [];        // antall tegn i hver tekst
text_pos   = [];        // [x, y, dreining, …]
text_size  = 5;
shape_len  = [];        // antall punkter i hver form
shape_pts  = [];        // [x, y, …]
glyph_paths = [];       // skoleskrift, se school.scad
glyph_len   = [];
glyph_pts   = [];
glyph_pos   = [];
glyph_size  = 5;

eps = 0.01;

function pairs(v) = [for (i = [0 : 2 : len(v) - 1]) [v[i], v[i + 1]]];
function before(v, n) = n == 0 ? 0 : v[n - 1] + before(v, n - 1);

module symbols2d() {
    for (i = [0 : 1 : sides - 1])
        rotate(-90 + (i + 0.5) * 360 / sides)
            translate([line_from, -line_w / 2]) square([line_to - line_from, line_w]);
    for (i = [0 : 1 : len(text_len) - 1])
        translate([text_pos[3 * i], text_pos[3 * i + 1]]) rotate(text_pos[3 * i + 2])
            text(chr([for (k = [0 : text_len[i] - 1]) text_codes[before(text_len, i) + k]]),
                 size = text_size, font = "Liberation Sans:style=Bold", halign = "center", valign = "center", $fn = 24);
    pts = pairs(shape_pts);
    for (i = [0 : 1 : len(shape_len) - 1])
        polygon([for (k = [0 : shape_len[i] - 1]) pts[before(shape_len, i) + k]]);
    school_text(glyph_paths, glyph_len, glyph_pts, glyph_pos, glyph_size);
}

difference() {
    union() {
        hull() {
            translate([0, 0, chamfer]) linear_extrude(thickness - chamfer) polygon(pairs(outline));
            linear_extrude(chamfer) polygon(pairs(inner));
        }
        translate([0, 0, thickness - eps]) linear_extrude(symbol_h + eps) symbols2d();
    }
    r = hole / sqrt(3);
    translate([0, 0, -1]) cylinder(r = r, h = thickness + 2, $fn = 6);
    translate([0, 0, -eps]) cylinder(r1 = r + chamfer + eps, r2 = r, h = chamfer + eps, $fn = 6);
}
