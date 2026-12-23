<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Validasi ketat & penyimpanan terisolasi untuk lampiran Materi, Tugas, dan Pengumpulan Siswa.
 * - Maksimum 5 MB (5242880 byte).
 * - Hanya ekstensi & MIME nyata (finfo): pdf, jpg, jpeg, png, docx.
 * - Disimpan di `writable/uploads/assignments/YYYY/MM/` (di luar webroot public/)
 *   dengan nama acak kriptografis, lalu disajikan lewat endpoint terautentikasi.
 */
class LearningAttachmentGuard
{
    public const MAX_BYTES = 5242880; // 5 MB

    /** @var array<string, list<string>> */
    public const ALLOWED_TYPES = [
        'pdf'  => ['application/pdf'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/octet-stream',
        ],
    ];

    public static function baseDir(): string
    {
        return rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'assignments';
    }

    /**
     * Validasi & simpan UploadedFile.
     *
     * @return array{ok:bool, error?:string, path?:string, name?:string, size?:int, mime?:string}
     */
    public static function storeUploadedFile(?UploadedFile $file, ?string $customBaseDir = null): array
    {
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true]; // tidak ada file diunggah
        }

        if (! $file->isValid()) {
            return ['ok' => false, 'error' => 'File unggahan tidak valid atau gagal diterima server.'];
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return ['ok' => false, 'error' => 'Ukuran file maksimal 5 MB.'];
        }

        $origName = self::sanitizeDisplayName((string) $file->getClientName());
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext === '' || ! array_key_exists($ext, self::ALLOWED_TYPES)) {
            return ['ok' => false, 'error' => 'Format file tidak didukung. Hanya PDF, JPG, PNG, atau DOCX.'];
        }

        $tmpPath = $file->getTempName();
        $mime    = self::detectMime($tmpPath);
        if ($mime === '' || ! in_array($mime, self::ALLOWED_TYPES[$ext], true)) {
            return ['ok' => false, 'error' => 'Tipe konten file tidak cocok dengan ekstensinya (' . $mime . ').'];
        }

        // Khusus DOCX: pastikan benar-benar arsip ZIP valid yang berisi word/document.xml
        if ($ext === 'docx' && ! self::isValidDocx($tmpPath)) {
            return ['ok' => false, 'error' => 'File DOCX tidak valid atau rusak.'];
        }

        $subDir  = date('Y') . DIRECTORY_SEPARATOR . date('m');
        $rootDir = $customBaseDir !== null ? rtrim($customBaseDir, '/\\') : self::baseDir();
        $destDir = $rootDir . DIRECTORY_SEPARATOR . $subDir;
        if (! is_dir($destDir) && ! @mkdir($destDir, 0750, true) && ! is_dir($destDir)) {
            return ['ok' => false, 'error' => 'Gagal menyiapkan folder penyimpanan lampiran.'];
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        if (! $file->move($destDir, $storedName, true)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan file lampiran ke server.'];
        }

        $relPath = str_replace(DIRECTORY_SEPARATOR, '/', $subDir . '/' . $storedName);
        return [
            'ok'   => true,
            'path' => $relPath,
            'name' => $origName,
            'size' => $size,
            'mime' => $mime === 'application/octet-stream' && $ext === 'docx'
                ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                : $mime,
        ];
    }

    /**
     * Resolve path absolut secara aman (mencegah path traversal).
     */
    public static function resolveAbsolutePath(?string $relPath, ?string $customBaseDir = null): ?string
    {
        $clean = trim((string) ($relPath ?? ''));
        if ($clean === '' || str_contains($clean, '..') || str_starts_with($clean, '/')) {
            return null;
        }
        $root = realpath($customBaseDir !== null ? $customBaseDir : self::baseDir());
        if ($root === false) {
            return null;
        }
        $full = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean));
        if ($full === false || ! str_starts_with($full, $root . DIRECTORY_SEPARATOR) || ! is_file($full)) {
            return null;
        }
        return $full;
    }

    public static function deleteStoredFile(?string $relPath, ?string $customBaseDir = null): void
    {
        $full = self::resolveAbsolutePath($relPath, $customBaseDir);
        if ($full !== null) {
            @unlink($full);
        }
    }

    public static function sanitizeDisplayName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = preg_replace('/[\x00-\x1f\x7f]+/', '', $base) ?? 'lampiran';
        $base = trim($base);
        if ($base === '') {
            $base = 'lampiran';
        }
        return mb_substr($base, 0, 200);
    }

    public static function detectMime(string $filePath): string
    {
        if (! is_file($filePath)) {
            return '';
        }
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = (string) @finfo_file($finfo, $filePath);
                @finfo_close($finfo);
                if ($mime !== '') {
                    return strtolower(trim($mime));
                }
            }
        }
        return '';
    }

    public static function isValidDocx(string $filePath): bool
    {
        if (! class_exists(\ZipArchive::class)) {
            return true;
        }
        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            return false;
        }
        $hasDocXml = $zip->locateName('word/document.xml') !== false;
        $zip->close();
        return $hasDocXml;
    }
}
