<?php

declare(strict_types=1);

namespace Modules\Webhook\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Modules\Webhook\Infrastructure\Http\UnsafeWebhookUrl;
use Modules\Webhook\Infrastructure\Http\WebhookUrlGuard;

class UpdateWebhookConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageWebhookConfig');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'webhook_url' => [
                'nullable',
                'url',
                'max:2048',
                // The server posts to this URL, so it must be a public address.
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value)) {
                        return; // The url rule reports anything that is not a URL.
                    }

                    try {
                        app(WebhookUrlGuard::class)->check($value);
                    } catch (UnsafeWebhookUrl $e) {
                        $fail($e->getMessage());
                    }
                },
            ],
        ];
    }
}
