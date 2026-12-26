// M+ 3D – blinkspill: en rund brikke, uten tall eller med det samme tallet innfelt på begge sider.

use <../fractions/fonts/LiberationSans-Bold.ttf>
use <../school.scad>

d       = 16;
h       = 4;
chamfer = 0.5;
text_depth = 0.6;
text_codes = [];        // tegnkoder (tom med skoleskrift, eller uten tall)
text_size  = 8;
text_y     = 0;
bar        = [];        // streken under 6 og 9: bredde, underkant og tykkelse
glyph_paths = [];       // skoleskrift, se school.scad
glyph_len   = [];
glyph_pts   = [];
glyph_pos   = [];
glyph_size  = 5;

eps = 0.01;

module number2d() {
    if (len(text_codes) > 0) translate([0, text_y])
        text(chr(text_codes), size = text_size, font = "Liberation Sans:style=Bold", halign = "center", valign = "center", $fn = 24);
    school_text(glyph_paths, glyph_len, glyph_pts, glyph_pos, glyph_size);
    if (len(bar) > 0) translate([-bar[0] / 2, bar[1]]) square([bar[0], bar[2]]);
}

difference() {
    hull() {
        cylinder(d = d - 2 * chamfer, h = h, $fn = 96);
        translate([0, 0, chamfer]) cylinder(d = d, h = h - 2 * chamfer, $fn = 96);
    }
    translate([0, 0, h - text_depth]) linear_extrude(text_depth + 1) number2d();
    translate([0, 0, text_depth]) rotate([180, 0, 0]) linear_extrude(text_depth + 1) number2d();
}
