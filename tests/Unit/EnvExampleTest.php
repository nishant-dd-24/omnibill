<?php

use Dotenv\Dotenv;
use Predis\Client;

// .env.example is the starting .env for every setup, with or without Docker.
// The predis client is a Composer package, so it works on any PHP; the
// phpredis client needs the redis extension, and without it every artisan
// command fails at start.
it('uses a Redis client that needs no PHP extension', function () {
    $values = Dotenv::parse((string) file_get_contents(dirname(__DIR__, 2).'/.env.example'));

    expect($values['REDIS_CLIENT'] ?? null)->toBe('predis')
        ->and(class_exists(Client::class))->toBeTrue();
});

// Tests take their encryption key from .env, the environment or
// tests/bootstrap.php, so no key is kept in the repository.
it('keeps no committed test settings file with a key in it', function () {
    expect(file_exists(dirname(__DIR__, 2).'/.env.testing'))->toBeFalse();
});

// APP_NAME is the sender name on e-mails and the name of each backup.
it('names the app OmniBill', function () {
    $values = Dotenv::parse((string) file_get_contents(dirname(__DIR__, 2).'/.env.example'));

    expect($values['APP_NAME'] ?? null)->toBe('OmniBill');
});
