<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);

        // Una cuenta desactivada pierde el acceso en su siguiente petición, aunque tenga la sesión abierta.
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureAccountIsActive::class);

        // Usuario de la app para los triggers de auditoría (también aplica a /livewire/update).
        $middleware->appendToGroup('web', \App\Http\Middleware\SetDatabaseAuditUser::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
