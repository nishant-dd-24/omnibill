<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('metrics:record')->hourly();
Schedule::command('backup:clean')->daily()->at('01:00');
Schedule::command('backup:run')->daily()->at('02:00');

// Billing workflow: renew subscriptions whose period has ended, and retry failed payments.
Schedule::command('omnibill:renew-subscriptions')->hourly()->withoutOverlapping();
Schedule::command('omnibill:orchestrate-dunning')->dailyAt('03:00')->withoutOverlapping();

// Outbox: hand recorded events (such as outbound webhooks) to the queues.
Schedule::command('omnibill:dispatch-outbox')->everyMinute()->withoutOverlapping();

// Delete API tokens that expired more than a day ago.
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('04:00');
