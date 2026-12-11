<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\ResultStores\ResultStore;

/**
 * Public health check for load balancers and uptime monitors. It runs the
 * checks in config/health.php and says only whether they all passed.
 * Operators see each check's result with `php artisan health:list`.
 */
class HealthController
{
    public function __invoke(ResultStore $resultStore): JsonResponse
    {
        if (config('health.oh_dear_endpoint.always_send_fresh_results')) {
            Artisan::call(RunHealthChecksCommand::class);
        }

        $results = $resultStore->latestResults();
        $failing = $results === null || $results->containsFailingCheck();

        $failureStatus = config('health.json_results_failure_status', 200);
        $statusCode = $failing && is_int($failureStatus) ? $failureStatus : 200;

        return response()->json([
            'status' => $failing ? 'failing' : 'ok',
            'checked_at' => $results?->finishedAt->format(DATE_ATOM),
        ], $statusCode)->header('Cache-Control', 'no-store');
    }
}
