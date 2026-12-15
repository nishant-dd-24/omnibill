<?php

declare(strict_types=1);

namespace Modules\Webhook\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Shared\Domain\Contracts\GetTenantSettings;
use Modules\Tenant\Application\Services\UpdateTenantSettingsService;
use Modules\Webhook\Http\Requests\UpdateWebhookConfigRequest;

class TenantWebhookConfigController extends Controller
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly GetTenantSettings $getTenantSettings,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->config()]);
    }

    public function update(
        UpdateWebhookConfigRequest $request,
        UpdateTenantSettingsService $updateService
    ): JsonResponse {
        $changes = ['webhook_url' => $request->validated('webhook_url')];

        // Each webhook is signed with this secret so the company can check
        // it came from OmniBill. It is made once and kept when the URL changes.
        if (($this->config()['signing_secret'] ?? null) === null) {
            $changes['webhook_secret'] = 'whsec_'.Str::random(40);
        }

        $updateService->execute($this->tenantId(), $changes);

        return response()->json(['data' => $this->config()]);
    }

    /**
     * @return array{webhook_url: mixed, signing_secret: mixed}
     */
    private function config(): array
    {
        $values = $this->getTenantSettings->execute($this->tenantId());

        return [
            'webhook_url' => $values['webhook_url'] ?? null,
            'signing_secret' => $values['webhook_secret'] ?? null,
        ];
    }

    /**
     * Webhook settings belong to a company, so a request without one finds
     * nothing.
     */
    private function tenantId(): string
    {
        return $this->currentTenant->id() ?? abort(404);
    }
}
