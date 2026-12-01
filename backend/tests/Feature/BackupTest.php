<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Isi backup diuji di MariaDB oleh deploy/tes-backup-mariadb.ps1; di sini hanya akses dan jadwal. */
class BackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_hanya_owner_yang_boleh_mengunduh(): void
    {
        foreach (['kasir', 'mekanik'] as $role) {
            $u = User::create(['nama' => $role, 'username' => $role, 'password' => 'rahasia1', 'role' => $role]);
            $this->login($u)->getJson('/api/backup')->assertForbidden();
        }
    }

    public function test_backup_terjadwal_harian(): void
    {
        $this->artisan('schedule:list')->assertOk();
        $jadwal = collect(app(Schedule::class)->events())->firstWhere('description', 'backup-harian');
        $this->assertSame('30 23 * * *', $jadwal?->expression);
    }
}
