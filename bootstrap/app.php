<?php

use App\Exceptions\Scraping\ScrapingException;
use App\Exceptions\ScrapingFailureRenderer;
use App\Http\Controllers\HealthController;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::get('/health', [HealthController::class, 'show']);
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Scraping failures are handled explicitly below; do not also report
        // them through the default ERROR exception logger.
        $exceptions->dontReport(ScrapingException::class);

        $exceptions->render(function (ScrapingException $exception, Request $request) {
            return app(ScrapingFailureRenderer::class)->render($exception, $request);
        });
    })->create();
