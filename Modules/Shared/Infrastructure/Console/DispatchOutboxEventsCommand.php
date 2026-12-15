<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Console;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Shared\Domain\Constants\QueueName;
use Modules\Shared\Domain\Contracts\QueuesOutboundWebhooks;
use Modules\Shared\Domain\Models\OutboxEvent;
use Modules\Shared\Infrastructure\Database\PostgresRlsManager;
use Modules\Shared\Infrastructure\Jobs\ProcessOutboxEventJob;

class DispatchOutboxEventsCommand extends Command
{
    protected $signature = 'omnibill:dispatch-outbox {--limit=100 : Number of events to process}';

    protected $description = 'Polls the outbox_events table and dispatches events to the appropriate queues';

    public function handle(PostgresRlsManager $rlsManager, QueuesOutboundWebhooks $webhooks): int
    {
        $limit = (int) $this->option('limit');

        // The outbox holds every tenant's rows, and the tenant rules hide
        // them all from the app's login, so read it on the system connection.
        $dispatched = $rlsManager->executeBypassed(fn () => DB::transaction(function () use ($limit, $webhooks) {
            $events = OutboxEvent::withoutGlobalScopes()
                ->whereNull('processed_at')
                ->orderBy('created_at', 'asc')
                ->limit($limit)
                // Two dispatchers never take the same row.
                ->lock('for update skip locked')
                ->get();

            $count = 0;

            /** @var OutboxEvent $event */
            foreach ($events as $event) {
                try {
                    $this->dispatchEvent($event, $webhooks);

                    $event->update(['processed_at' => now()]);
                    $count++;
                } catch (Exception $e) {
                    Log::error("Failed to dispatch outbox event {$event->id}: ".$e->getMessage(), [
                        'event_id' => $event->id,
                        'exception' => $e,
                    ]);
                }
            }

            return $count;
        }));

        $this->info("Dispatched {$dispatched} outbox event(s).");

        return self::SUCCESS;
    }

    private function dispatchEvent(OutboxEvent $event, QueuesOutboundWebhooks $webhooks): void
    {
        $queue = $event->queue ?? QueueName::DEFAULT;

        /** @var array<string, mixed> $payload */
        $payload = $event->payload;

        if ($queue === QueueName::WEBHOOKS_OUTBOUND) {
            // The outbox row's id doubles as the delivery's id, so a row sent
            // twice is recorded as one delivery.
            $webhooks->queue((string) $event->tenant_id, $event->event_name, $payload, (string) $event->id, $queue);

            return;
        }

        ProcessOutboxEventJob::dispatch(
            $event->tenant_id ?? '',
            $event->event_name,
            $payload
        )->onQueue($queue);
    }
}
