<?php
namespace App\Libraries\Import;

use CodeIgniter\HTTP\Files\UploadedFile;

final class ImportUpload
{
    public static function enqueue(string $kind, int $owner, ?UploadedFile $file, array $options, string $requestId): array
    {
        if (!$file || !$file->isValid() || $file->hasMoved()) throw new ImportFailure('File tidak valid atau gagal diunggah.');
        $extension = strtolower($file->getClientExtension());
        $allowed = $kind === 'word' ? ['docx'] : ['xls', 'xlsx'];
        $maxBytes = ($kind === 'word' ? 15 : 10) * 1024 * 1024;
        if (!in_array($extension, $allowed, true) || $file->getSize() > $maxBytes) {
            throw new ImportFailure($kind === 'word' ? 'Gunakan file .docx maksimal 15 MiB.' : 'Gunakan file .xls/.xlsx maksimal 10 MiB.');
        }
        if ($requestId === '') throw new ImportFailure('ID permintaan impor wajib diisi. Muat ulang formulir.');
        return (new ImportQueue())->enqueue($kind, $owner, $file->getTempName(), $options, $requestId, $extension);
    }

    /** Bound decompressed input before either Office parser allocates its objects. */
    public static function checkArchive(string $path): void
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'xls'
            && file_get_contents($path, false, null, 0, 8) === hex2bin('d0cf11e0a1b11ae1')) return;
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) throw new ImportFailure('Dokumen Office rusak atau formatnya tidak sesuai.');
        try {
            $size = 0;
            if ($zip->numFiles > 4000) throw new ImportFailure('Dokumen memiliki terlalu banyak bagian.');
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) throw new ImportFailure('Dokumen Office rusak atau tidak dapat dibaca.');
                $name = (string) ($stat['name'] ?? '');
                if ($name === ''
                    || str_contains($name, "\0")
                    || str_contains($name, '\\')
                    || str_starts_with($name, '/')
                    || preg_match('/^[a-zA-Z]:/', $name) === 1
                    || in_array('..', explode('/', $name), true)) {
                    throw new ImportFailure('Struktur arsip dokumen tidak valid atau mengandung path berbahaya.');
                }
                $opsys = 0;
                $attr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr)
                    && $opsys === \ZipArchive::OPSYS_UNIX
                    && (($attr >> 16) & 0170000) === 0120000) {
                    throw new ImportFailure('Arsip dokumen mengandung tautan simbolik yang tidak diizinkan.');
                }
                $entrySize = (int) ($stat['size'] ?? 0);
                if ($entrySize < 0) throw new ImportFailure('Dokumen Office rusak atau tidak dapat dibaca.');
                $size += $entrySize;
                if ($size > 64 * 1024 * 1024) throw new ImportFailure('Ukuran isi dokumen melebihi batas 64 MiB.');
            }
        } finally { $zip->close(); }
    }
}
