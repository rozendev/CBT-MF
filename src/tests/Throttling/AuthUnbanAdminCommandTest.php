<?php

namespace Tests\Throttling;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Database;

final class AuthUnbanAdminCommandTest extends CIUnitTestCase
{
    // CLI::write/error menulis ke STDOUT/STDERR; tangkap via StreamFilterTrait.
    use StreamFilterTrait;

    public function testUnknownOptionIsRejected(): void
    {
        $exit = service('commands')->run('auth:unban-admin', ['tidak-ada' => null]);

        $this->assertSame(EXIT_ERROR, $exit);
        $this->assertStringContainsString('Opsi tidak dikenal: --tidak-ada', $this->getStreamFilterBuffer());
    }

    public function testMissingUserValueIsRejected(): void
    {
        command('auth:unban-admin --user');
        $this->assertStringContainsString('Nilai --user wajib diisi', $this->getStreamFilterBuffer());

        $this->resetStreamFilterBuffer();
        $exit = service('commands')->run('auth:unban-admin', ['user' => '   ']);
        $this->assertSame(EXIT_ERROR, $exit);
        $this->assertStringContainsString('Nilai --user wajib diisi', $this->getStreamFilterBuffer());
    }

    public function testMutuallyExclusiveFlagsAreRejected(): void
    {
        $exit = service('commands')->run('auth:unban-admin', ['list' => null, 'all' => null]);
        $this->assertSame(EXIT_ERROR, $exit);
        $this->assertStringContainsString('Gunakan salah satu', $this->getStreamFilterBuffer());

        $this->resetStreamFilterBuffer();
        command('auth:unban-admin --user admin --all');
        $this->assertStringContainsString('Gunakan salah satu', $this->getStreamFilterBuffer());
    }

    public function testListAndAllRejectUnexpectedValues(): void
    {
        $exitList = service('commands')->run('auth:unban-admin', ['list' => 'admin']);
        $this->assertSame(EXIT_ERROR, $exitList);
        $this->assertStringContainsString('Opsi --list tidak menerima argumen tambahan', $this->getStreamFilterBuffer());

        $this->resetStreamFilterBuffer();
        $exitAll = service('commands')->run('auth:unban-admin', ['all' => 'admin']);
        $this->assertSame(EXIT_ERROR, $exitAll);
        $this->assertStringContainsString('Opsi --all tidak menerima argumen tambahan', $this->getStreamFilterBuffer());
    }

    public function testPositionalConflictAndExtraArgsAreRejected(): void
    {
        command('auth:unban-admin --user admin lain');
        $this->assertStringContainsString('Argumen berlebih', $this->getStreamFilterBuffer());

        $this->resetStreamFilterBuffer();
        $exit = service('commands')->run('auth:unban-admin', ['admin1', 'admin2']);
        $this->assertSame(EXIT_ERROR, $exit);
        $this->assertStringContainsString('Terlalu banyak argumen', $this->getStreamFilterBuffer());
    }

    public function testListAdminsOutputsCleanlyWhenSchemaExists(): void
    {
        if (! Database::connect()->tableExists('users')) {
            $this->markTestSkipped('Tabel users belum termigrasi di environment testing; alur DB penuh diuji di admin-unban.integration.php.');
        }

        $exit = service('commands')->run('auth:unban-admin', ['list' => null]);
        $this->assertSame(EXIT_SUCCESS, $exit);

        $output = $this->getStreamFilterBuffer();
        $this->assertTrue(
            str_contains($output, 'Daftar akun admin:') || str_contains($output, 'Tidak ada akun admin aktif di database.'),
            'Output --list tidak sesuai perkiraan: ' . $output
        );
    }
}
