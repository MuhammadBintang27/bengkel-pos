<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BackupService;
use Illuminate\Http\Request;

/** Owner mengunduh backup, supaya ada salinan di luar server. Isinya semua cabang, jadi hanya untuk owner cabang pertama. */
class BackupController extends Controller
{
    public function __invoke(Request $r, BackupService $backup)
    {
        abort_unless($r->user()->isAdminJaringan() && ! $r->user()->isPusat(), 403, 'Backup berisi data semua cabang: hanya owner cabang pertama.');
        $file = $backup->buat();

        return response()->download($file, basename($file), ['Content-Type' => 'application/gzip']);
    }
}
