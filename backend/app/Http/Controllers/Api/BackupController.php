<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BackupService;

/** Owner mengunduh backup, supaya ada salinan di luar server. */
class BackupController extends Controller
{
    public function __invoke(BackupService $backup)
    {
        $file = $backup->buat();

        return response()->download($file, basename($file), ['Content-Type' => 'application/gzip']);
    }
}
