<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

it('can roll every migration back and run them again', function () {
    Artisan::call('migrate:fresh');

    expect(Artisan::call('migrate:reset'))->toBe(0)
        ->and(Schema::hasTable('health_check_result_history_items'))->toBeFalse()
        ->and(Artisan::call('migrate'))->toBe(0)
        ->and(Schema::hasTable('health_check_result_history_items'))->toBeTrue();
});
