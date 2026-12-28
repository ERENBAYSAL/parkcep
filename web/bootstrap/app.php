<?php

use App\Http\Middleware\EnsureWebAccountIsActive;
use App\Http\Middleware\RequireWebPermission;
use App\Http\Middleware\RequireWebRole;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TranslateApiMessages;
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
        // Web paneli ayni sunucudan gelen tarayici isteklerini oturum cerezi + CSRF ile dogrular;
        // mobil istemciler ve diger isteklerde Bearer token kullanimi aynen devam eder.
        $middleware->append(SecurityHeaders::class);
        $middleware->api(append: [TranslateApiMessages::class]);

        $middleware->statefulApi();

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));

        $middleware->alias([
            'web.active' => EnsureWebAccountIsActive::class,
            'web.role' => RequireWebRole::class,
            'web.can' => RequireWebPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
