<?php

namespace App\Services;

use Ifsnop\Mysqldump\Mysqldump;
use RuntimeException;

/** Backup database dengan PHP murni (shared hosting sering mematikan mysqldump dan exec). Hasil: storage/app/backups. */
class BackupService
{
    public const SIMPAN = 14;

    public function buat(): string
    {
        $db = config('database.connections.'.config('database.default'));
        if (! in_array($db['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Backup hanya untuk database MySQL atau MariaDB.');
        }

        $dir = storage_path('app/backups');
        if (! is_dir($dir) && ! mkdir($dir, 0700, true)) {
            throw new RuntimeException("Folder backup tidak bisa dibuat: $dir");
        }
        // akhiran acak: dua backup di detik yang sama tidak saling menimpa
        $file = $dir.'/bengkel-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sql.gz';
        $sementara = $file.'.part';

        $dsn = ! empty($db['unix_socket'])
            ? "mysql:unix_socket={$db['unix_socket']};dbname={$db['database']}"
            : "mysql:host={$db['host']};port={$db['port']};dbname={$db['database']}";

        try {
            (new Mysqldump($dsn, $db['username'], $db['password'] ?? '', [
                'compress' => Mysqldump::GZIP,
                'add-drop-table' => true,
                'single-transaction' => true,
                'default-character-set' => Mysqldump::UTF8MB4,
            ]))->start($sementara);
            $this->periksa($sementara);
            rename($sementara, $file);
        } finally {
            if (is_file($sementara)) {
                unlink($sementara);
            }
        }

        // yang lama dihapus hanya setelah backup baru jadi
        $semua = glob("$dir/bengkel-*.sql.gz");
        rsort($semua);
        array_map('unlink', array_slice($semua, self::SIMPAN));

        return $file;
    }

    /** Backup yang terpotong tidak punya penanda penutup. */
    private function periksa(string $file): void
    {
        $gz = gzopen($file, 'rb');
        $ekor = '';
        while ($gz && ! gzeof($gz)) {
            $ekor = substr($ekor.gzread($gz, 65536), -200);
        }
        if ($gz) {
            gzclose($gz);
        }
        if (! str_contains($ekor, 'Dump completed')) {
            throw new RuntimeException('Backup tidak lengkap.');
        }
    }
}
