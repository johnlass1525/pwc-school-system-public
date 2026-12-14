<?php

use App\Modules\Accounts\Http\Middleware\ApplySystemParameters;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(ApplySystemParameters::class);
        $middleware->redirectGuestsTo(fn (Request $request): string => match (true) {
            $request->routeIs('parent-portal.*') => '/parent/login',
            $request->routeIs('student-portal.*') => '/student/login',
            $request->is('faculty', 'faculty/*') => '/faculty/login',
            default => '/admin/login',
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['card_code', 'setup_code']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
