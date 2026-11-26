<?php

declare(strict_types=1);

namespace Tests\Resilience;

use App\Libraries\CredentialSheetExporter;
use App\Libraries\PasswordGenerator;
use CodeIgniter\Test\CIUnitTestCase;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class PasswordGeneratorUnitTest extends CIUnitTestCase
{
    public function testNormalizeOptionsClampsLengthAndSanitizesPrefix(): void
    {
        $opts = PasswordGenerator::normalizeOptions([
            'pattern' => 'unknown_mode',
            'length'  => 99,
            'prefix'  => 'SAS<script>-2026-LONGPREFIX',
        ]);

        $this->assertSame(PasswordGenerator::PATTERN_LETTERS_DIGITS, $opts['pattern']);
        $this->assertSame(12, $opts['length']);
        $this->assertSame('SASscript-20', $opts['prefix']);

        $minOpts = PasswordGenerator::normalizeOptions([
            'pattern' => PasswordGenerator::PATTERN_NUMERIC_PIN,
            'length'  => 2,
            'prefix'  => 'UTS_',
        ]);
        $this->assertSame(PasswordGenerator::PATTERN_NUMERIC_PIN, $minOpts['pattern']);
        $this->assertSame(6, $minOpts['length']);
        $this->assertSame('UTS_', $minOpts['prefix']);
    }

    public function testPatternsExcludeAmbiguousCharsAndRespectPrefixAndLength(): void
    {
        for ($i = 0; $i < 40; $i++) {
            $ld = PasswordGenerator::generate([
                'pattern' => PasswordGenerator::PATTERN_LETTERS_DIGITS,
                'length'  => 7,
                'prefix'  => 'SAS-',
            ]);
            $this->assertMatchesRegularExpression('/^SAS-[A-HJ-NP-Z]{4}[2-9]{3}$/', $ld);

            $alnum = PasswordGenerator::generate([
                'pattern' => PasswordGenerator::PATTERN_ALNUM_EASY,
                'length'  => 8,
                'prefix'  => '',
            ]);
            $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $alnum);

            $pin = PasswordGenerator::generate([
                'pattern' => PasswordGenerator::PATTERN_NUMERIC_PIN,
                'length'  => 6,
                'prefix'  => 'P-',
            ]);
            $this->assertMatchesRegularExpression('/^P-[0-9]{6}$/', $pin);
        }
    }

    public function testCredentialSheetExporterEnforcesOwnerIsolationAndPreservesLeadingZeros(): void
    {
        $rows = [
            [
                'username'  => '00891234',
                'password'  => '004129',
                'firstname' => 'Budi',
                'lastname'  => 'Santoso',
                'email'     => 'budi@example.test',
                'group'     => 'KELAS XII TKR',
            ],
        ];

        $token = CredentialSheetExporter::saveForOwner(777, $rows, 'phpunit');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $token);

        // Wrong owner must not resolve token
        $this->assertNull(CredentialSheetExporter::resolveForOwner(888, $token));
        $this->assertNull(CredentialSheetExporter::resolveForOwner(777, 'not-a-valid-token'));

        // Right owner resolves 0600 file and preserves leading zeros as string
        $path = CredentialSheetExporter::resolveForOwner(777, $token);
        $this->assertNotNull($path);
        $this->assertFileExists($path);
        $this->assertSame(0600, fileperms($path) & 0777);

        $book  = IOFactory::load($path);
        $sheet = $book->getActiveSheet();
        $arr   = $sheet->toArray();
        $book->disconnectWorksheets();

        $this->assertSame('Username', $arr[0][0]);
        $this->assertSame('Password', $arr[0][1]);
        $this->assertSame('Grup / Kelas', $arr[0][5]);
        $this->assertSame('00891234', (string) $arr[1][0]);
        $this->assertSame('004129', (string) $arr[1][1]);
        $this->assertSame('KELAS XII TKR', (string) $arr[1][5]);

        @unlink($path);
    }
}
