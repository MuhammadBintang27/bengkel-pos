<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'db:backup';

    protected $description = 'Backup database ke storage/app/backups (14 terbaru disimpan)';

    public function handle(BackupService $backup): int
    {
        $this->info('Backup: '.$backup->buat());

        return self::SUCCESS;
    }
}
