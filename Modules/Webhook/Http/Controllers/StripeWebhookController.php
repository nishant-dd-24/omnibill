<?php

declare(strict_types=1);

namespace Modules\Webhook\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Webhook\Application\Services\RecordInboundWebhookService;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, RecordInboundWebhookService $recordInboundWebhook): JsonResponse
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');
        $secret = config('services.stripe.webhook_secret');

        if (! is_string($secret) || $secret === '') {
            return response()->json(['error' => 'Webhook secret not configured'], 500);
        }

        if (! is_string($sigHeader)) {
            return response()->json(['error' => 'Invalid signature header'], 400);
        }

        try {
            $event = Webhook::constructEvent($payload, $sigHeader, $secret);
        } catch (\UnexpectedValueException $e) {
            return response()->json(['error' => 'Invalid payload'], 400);
        } catch (SignatureVerificationException $e) {
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        $recorded = $recordInboundWebhook->execute('stripe', $event->id, $event->type, $request->all());

        if (! $recorded) {
            return response()->json(['status' => 'already processed']);
        }

        return response()->json(['status' => 'success']);
    }
}
