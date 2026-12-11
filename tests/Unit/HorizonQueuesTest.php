<?php

use Modules\Shared\Domain\Constants\QueueName;

it('has Horizon work every queue the app sends jobs to', function () {
    $queues = (new ReflectionClass(QueueName::class))->getConstants();
    $config = require dirname(__DIR__, 2).'/config/horizon.php';

    $worked = collect($config['defaults'])->flatMap(fn ($supervisor) => (array) $supervisor['queue'])->all();

    expect(array_diff(array_values($queues), $worked))->toBe([]);
});
