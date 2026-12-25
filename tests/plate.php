<?php
declare(strict_types=1);

/** Byggeplaten: STL og 3MF fra nettleserkoden, og 3MF-filen som sliceren henter fra serveren. */

echo "\nByggeplate og slicer\n";

test('byggeplate: STL, filnavn og slicerlenker (node), og serveren tar bare imot 3MF fra M+ 3D', function () use ($tmp) {
    $node = trim((string) shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
    if ($node === '') {
        throw new SkipTest('node finnes ikke');
    }
    $file = "$tmp/plate-test.3mf";
    putenv("PLATE_OUT=$file");
    exec(escapeshellarg(explode("\n", $node)[0]) . ' --test ' . escapeshellarg(__DIR__ . '/plate.test.mjs') . ' 2>&1', $out, $code);
    putenv('PLATE_OUT');
    ok($code === 0, implode("\n", array_slice($out, 0, 40)));

    $storage = "$tmp/storage-plate";
    mkdir($storage);
    $files = new GeneratedFiles($storage, 3600);
    $plates = new PlateUpload($files, $storage);
    $bytes = (string) file_get_contents($file);
    $saved = $plates->store($bytes, 'Brøk/../sirkler "5B"');
    eq('Brok_sirkler_5B.3mf', $saved['filename']);
    $found = $plates->find($saved['id']);
    eq($bytes, file_get_contents($found['path']));
    eq(null, $plates->find('../../etc/passwd'));
    eq(null, $plates->find(str_repeat('a', 32)));
    eq('byggeplate', PlateUpload::cleanName('***'));

    // Andre filer avvises, og blir ikke liggende.
    $zip = new ZipArchive();
    $zip->open("$tmp/annen.zip", ZipArchive::CREATE);
    $zip->addFromString('virus.exe', 'x');
    $zip->close();
    foreach (['', 'hei', (string) file_get_contents("$tmp/annen.zip")] as $bad) {
        $reason = null;
        try {
            $plates->store($bad, 'x');
        } catch (GenerationException $e) {
            $reason = $e->httpStatus();
        }
        eq(400, $reason);
    }
    eq(1, count(glob("$storage/generated/*")));

    // Slettes sammen med de andre genererte filene.
    touch($storage . '/generated/' . $saved['id'], time() - 4000);
    $files->cleanup();
    eq(null, $plates->find($saved['id']));
});
