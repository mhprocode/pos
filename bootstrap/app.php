<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'izin' => \App\Http\Middleware\CheckIzin::class,
            'kunci-outlet' => \App\Http\Middleware\ButuhKunciOutlet::class,
        ]);
        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();
            if ($user && $user->isKasir()) {
                $terbuka = $user->outlet_id
                    ? \App\Support\KunciOutlet::aktifUntuk($user, (int) $user->outlet_id)
                    : \App\Support\KunciOutlet::outletAktif($user) !== null;

                return $terbuka ? route('web.pos.index') : route('web.kunci.form');
            }

            return route('web.dashboard');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
