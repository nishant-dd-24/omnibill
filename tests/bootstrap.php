<?php

/*
 * Test bootstrap. No encryption key is committed for tests: they use the
 * APP_KEY from the environment or from .env, and when neither has one (a
 * fresh clone, before `php artisan key:generate`) a random key is made for
 * this run only.
 */

require __DIR__.'/../vendor/autoload.php';

$hasKey = static function (): bool {
    $fromEnvironment = getenv('APP_KEY');

    if (is_string($fromEnvironment) && $fromEnvironment !== '') {
        return true;
    }

    $envFile = dirname(__DIR__).'/.env';

    if (! is_file($envFile)) {
        return false;
    }

    $values = Dotenv\Dotenv::parse((string) file_get_contents($envFile));

    return ($values['APP_KEY'] ?? '') !== '';
};

if (! $hasKey()) {
    $key = 'base64:'.base64_encode(random_bytes(32));
    putenv('APP_KEY='.$key);
    $_ENV['APP_KEY'] = $key;
    $_SERVER['APP_KEY'] = $key;
}
