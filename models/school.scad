// M+ 3D – tekst med skoleskrift. Tegnene kommer som tall fra SchoolScript::scad() (PHP),
// for skriften ligger ikke i repositoriet.
//
//   paths  antall mangekanter i hvert ulikt tegn
//   lens   antall punkter i hver mangekant
//   pts    [x, y, …] i tusendeler av høyden på en stor bokstav
//   pos    [tegn, x, y, dreining, …] i mm og grader
//   size   høyden på en stor bokstav (mm)

function before(v, n) = n == 0 ? 0 : v[n - 1] + before(v, n - 1);

// Mangekantene i ett tegn. Den som ligger inne i en annen, blir et hull.
module school_glyph(paths, lens, pts, n) {
    first = before(paths, n);
    l = [for (i = [0 : paths[n] - 1]) lens[first + i]];
    from = before(lens, first);
    polygon([for (k = [0 : before(l, len(l)) - 1]) [pts[2 * (from + k)], pts[2 * (from + k) + 1]]],
            [for (i = [0 : len(l) - 1]) [for (k = [0 : l[i] - 1]) before(l, i) + k]]);
}

module school_text(paths, lens, pts, pos, size) {
    for (i = [0 : 4 : len(pos) - 1])
        translate([pos[i + 1], pos[i + 2]]) rotate(pos[i + 3]) scale(size / 1000)
            school_glyph(paths, lens, pts, pos[i]);
}
