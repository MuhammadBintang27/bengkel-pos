<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Dijalankan lewat cron `schedule:run`. call() (bukan command()) karena shared hosting sering mematikan proc_open.
Schedule::call(fn () => Artisan::call('db:backup'))->name('backup-harian')->dailyAt('23:30');
