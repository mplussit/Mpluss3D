// M+ 3D – regnenøkkel.
//
// Omrisset regnes ut i PHP (WrapKeyShape) og sendes som en flat liste
// [x1, y1, x2, y2, …] mot klokka. Her gjøres det om til en plate fra z = 0 til
// z = thickness, med 45° fas langs alle kanter, og hullene skjæres ut.
// x = 0 er brettekanten. Forsiden er +z, og snorhullet ligger på −y.

outline   = [0, -28.5, 172.5, -28.5, 172.5, 28.5, 0, 28.5];
thickness = 4;
chamfer   = 0.4;
cord_x = 10.9;
cord_y = -24;
cord_d = 3;
finger_x = 156.5;
finger_y = 0;
finger_d = 20;

n = len(outline) / 2;
pts = [for (i = [0 : n - 1]) [outline[2 * i], outline[2 * i + 1]]];

function left_normal(a, b) = let(d = b - a) [-d[1], d[0]] / norm(d);

// Omrisset flyttet innover, punkt for punkt.
inner = [for (i = [0 : n - 1])
    let(a = left_normal(pts[(i + n - 1) % n], pts[i]), b = left_normal(pts[i], pts[(i + 1) % n]))
    pts[i] + chamfer * (a + b) / (1 + a * b)];

// OpenSCAD vil ha flatene med klokka sett utenfra.
module plate() {
    rings = [[inner, 0], [pts, chamfer], [pts, thickness - chamfer], [inner, thickness]];
    polyhedron(
        points = [for (r = rings, p = r[0]) [p[0], p[1], r[1]]],
        faces = concat(
            [[for (i = [0 : n - 1]) i]],
            [[for (i = [0 : n - 1]) 3 * n + n - 1 - i]],
            [for (k = [0 : 2], i = [0 : n - 1], t = [0, 1])
                let(a = k * n + i, b = k * n + (i + 1) % n)
                t == 0 ? [a, a + n, b] : [b, a + n, b + n]]
        ));
}

module hole(x, y, d) {
    c = chamfer;
    r = d / 2;
    translate([x, y, 0]) rotate_extrude($fn = 64)
        polygon([[0, -1], [r + c + 1, -1], [r, c], [r, thickness - c], [r + c + 1, thickness + 1], [0, thickness + 1]]);
}

difference() {
    plate();
    hole(cord_x, cord_y, cord_d);
    hole(finger_x, finger_y, finger_d);
}
