<?php

use App\Exceptions\ApiResponseHandler;
use App\Http\Middleware\CorrelationIdMiddleware;
use App\Http\Middleware\TenantResolutionMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Modules\Payment\Application\Console\Commands\OrchestrateDunningCommand;
use Modules\Shared\Infrastructure\Console\DispatchOutboxEventsCommand;
use Modules\Subscription\Application\Console\Commands\RenewSubscriptionsCommand;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        // Module commands live outside app/Console, so Laravel does not find them on its own.
        OrchestrateDunningCommand::class,
        RenewSubscriptionsCommand::class,
        DispatchOutboxEventsCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            CorrelationIdMiddleware::class,
            TenantResolutionMiddleware::class,
        ]);

        // Applies the 'api' limiter defined in AppServiceProvider.
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                return ApiResponseHandler::render($e, $request);
            }

            return null; // Fall back to default behavior for web
        });
    })->create();
