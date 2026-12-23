<?php

namespace App\Libraries;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Writes short-lived, owner-bound `.xlsx` credential sheets formatted 1:1 for
 * CBT-MF's `/admin/users/print-cards` (Cetak Kartu Peserta) and `/admin/users/import`.
 *
 * Security invariant:
 * - Plaintext passwords are NEVER written to MariaDB; they exist only inside this
 *   `0600` temporary `.xlsx` spool file for at most 15 minutes so the Admin can
 *   download and print exam cards.
 */
final class CredentialSheetExporter
{
    private const TTL_SECONDS = 900; // 15 minutes

    /**
     * @param list<array{username: string, password: string, firstname: string, lastname?: string, email?: string|null, group?: string}> $rows
     */
    public static function saveForOwner(int $ownerUserId, array $rows, string $sourceLabel = 'users'): string
    {
        self::pruneExpired();

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Kartu Peserta');

        $headers = [
            'A1' => 'Username',
            'B1' => 'Password',
            'C1' => 'Nama Depan',
            'D1' => 'Nama Belakang',
            'E1' => 'Email',
            'F1' => 'Grup / Kelas',
        ];
        foreach ($headers as $cell => $title) {
            $sheet->setCellValue($cell, $title);
        }

        $sheet->getStyle('A1:F1')->applyFromArray([
            'font'    => ['bold' => true],
            'fill'    => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2EFDA']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $r = 2;
        foreach ($rows as $item) {
            $sheet->setCellValueExplicit('A' . $r, (string) ($item['username'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B' . $r, (string) ($item['password'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C' . $r, (string) ($item['firstname'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('D' . $r, (string) ($item['lastname'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('E' . $r, (string) ($item['email'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('F' . $r, (string) ($item['group'] ?? ''), DataType::TYPE_STRING);
            $r++;
        }

        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $token    = bin2hex(random_bytes(16));
        $safeTag  = preg_replace('/[^a-z0-9_-]/i', '', $sourceLabel) ?: 'users';
        $filePath = self::spoolDir() . '/u' . $ownerUserId . '_' . $safeTag . '_' . $token . '.xlsx';

        $writer = new Xlsx($spreadsheet);
        $writer->save($filePath);
        $spreadsheet->disconnectWorksheets();
        @chmod($filePath, 0600);

        return $token;
    }

    /**
     * Resolve an owner-bound `.xlsx` path by 32-hex token, returning null if expired or not owned.
     */
    public static function resolveForOwner(int $ownerUserId, string $token): ?string
    {
        self::pruneExpired();

        if ($ownerUserId < 1 || ! preg_match('/^[a-f0-9]{32}$/D', $token)) {
            return null;
        }

        $matches = glob(self::spoolDir() . '/u' . $ownerUserId . '_*_' . $token . '.xlsx') ?: [];
        if ($matches === [] || ! is_file($matches[0]) || ! is_readable($matches[0])) {
            return null;
        }

        return $matches[0];
    }

    public static function pruneExpired(): void
    {
        $dir    = self::spoolDir();
        $cutoff = time() - self::TTL_SECONDS;
        foreach (glob($dir . '/*.xlsx') ?: [] as $file) {
            if (is_file($file) && (int) @filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }

    private static function spoolDir(): string
    {
        $base = (string) env('IMPORT_QUEUE_PATH', WRITEPATH . 'imports');
        $dir  = rtrim($base, '/') . '/credential_exports';
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        @chmod($dir, 0700);

        return $dir;
    }
}
