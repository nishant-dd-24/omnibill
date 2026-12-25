<?php

declare(strict_types=1);

it('excludes sensitive and non-runtime files from the Docker build context', function () {
    $projectRoot = dirname(__DIR__, 3);
    $dockerignore = file($projectRoot.'/.dockerignore', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    expect($dockerignore)->not->toBeFalse();

    $patterns = array_values(array_filter(
        $dockerignore,
        fn (string $line): bool => ! str_starts_with($line, '#')
    ));

    expect($patterns)->toContain(
        '.git',
        '.github',
        '.env',
        '.env.*',
        'vendor',
        'node_modules',
        'database/*.sqlite*',
        'tests',
        'audit',
        'docs',
        'coverage',
        '.phpunit.cache',
        'storage/logs/*',
        'storage/framework/cache/*',
        'storage/framework/sessions/*',
        'storage/framework/testing/*',
        'storage/framework/views/*',
        'bootstrap/cache/*'
    );
});
