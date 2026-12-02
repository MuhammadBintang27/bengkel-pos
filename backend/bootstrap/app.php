<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->alias([
            'role' => \App\Http\Middleware\Role::class,
            'aktif' => \App\Http\Middleware\AkunAktif::class,
            'lisensi' => \App\Http\Middleware\Lisensi::class,
            'cabang' => \App\Http\Middleware\PilihCabang::class,
            'shift' => \App\Http\Middleware\ShiftTerbuka::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $r) => $r->is('api/*') || $r->expectsJson());
    })->create();

// Aplikasi desktop (folder tauri/) menaruh storage dan cache di luar folder program, yang tidak boleh ditulis.
foreach (range('A', 'Z') as $drive) {
    $app->addAbsoluteCachePathPrefix("$drive:"); // bawaannya "C:\..." dianggap path relatif
}
if ($storage = getenv('LARAVEL_STORAGE_PATH')) {
    $app->useStoragePath($storage);
}

return $app;
