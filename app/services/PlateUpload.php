<?php
declare(strict_types=1);

/**
 * Tar imot 3MF-filen fra byggeplaten, så sliceren på lærerens maskin kan hente den.
 *
 * Bare 3MF-filer laget av M+ 3D (write3mf() i public/js/plate.js) godtas, så
 * serveren ikke kan brukes til å dele andre filer. Filen får en tilfeldig adresse og
 * slettes sammen med de andre genererte filene (generated_ttl).
 */
final class PlateUpload
{
    public const MAX_BYTES = 20 * 1024 * 1024;
    private const MAX_MODEL_BYTES = 200 * 1024 * 1024;     // utpakket
    private const MAX_STORED_BYTES = 1024 * 1024 * 1024;   // alle filene til sammen
    private const ENTRIES = ['3D/3dmodel.model', '[Content_Types].xml', '_rels/.rels'];

    public function __construct(private GeneratedFiles $files, private string $storageDir)
    {
    }

    /** @return array{id:string, filename:string} */
    public function store(string $bytes, string $name): array
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new GenerationException('Byggeplaten er for stor til å åpnes direkte. Lagre filen i stedet.', 'For stor 3MF.', 413, 'too_large');
        }
        $this->files->cleanup();
        $stored = array_sum(array_map(fn($f) => (int) @filesize($f), glob($this->storageDir . '/generated/*/plate.3mf') ?: []));
        if ($stored + strlen($bytes) > self::MAX_STORED_BYTES) {
            throw new GenerationException('Serveren er opptatt. Lagre filen i stedet.', 'For mange 3MF-filer lagret.', 503, 'busy');
        }
        [$token, $dir] = $this->files->createWorkspace();
        $path = $dir . '/plate.3mf';
        if (file_put_contents($path, $bytes) !== strlen($bytes) || !self::isOurs($path)) {
            $this->files->remove($token);
            throw new GenerationException('Ugyldig 3MF-fil.', 'Opplastingen er ikke en 3MF-fil fra M+ 3D.', 400, 'bad_request');
        }
        $filename = self::cleanName($name) . '.3mf';
        $this->files->saveMeta($token, ['filename' => $filename]);
        return ['id' => $token, 'filename' => $filename];
    }

    /** @return array{path:string, filename:string}|null */
    public function find(string $id): ?array
    {
        $path = $this->files->file($id, 'plate.3mf');
        $meta = $path ? $this->files->meta($id) : null;
        return $meta ? ['path' => $path, 'filename' => $meta['filename']] : null;
    }

    /** Bare a–z, 0–9, _ og -, så alle slicerne tåler navnet i adressen. */
    public static function cleanName(string $name): string
    {
        $name = strtr($name, ['æ' => 'ae', 'ø' => 'o', 'å' => 'a', 'Æ' => 'Ae', 'Ø' => 'O', 'Å' => 'A']);
        $name = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', $name), '_');
        return substr($name, 0, 60) ?: 'byggeplate';
    }

    private static function isOurs(string $path): bool
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }
        $names = [];
        for ($i = 0; $i < min($zip->numFiles, 4); $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        sort($names);
        $ok = $names === self::ENTRIES
            && ($zip->statName('3D/3dmodel.model')['size'] ?? PHP_INT_MAX) <= self::MAX_MODEL_BYTES
            && str_contains((string) $zip->getFromName('3D/3dmodel.model', 2000), '<metadata name="Application">M+ 3D</metadata>');
        $zip->close();
        return $ok;
    }
}
