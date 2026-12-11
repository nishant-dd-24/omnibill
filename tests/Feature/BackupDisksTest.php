<?php

// Backups and their monitor use the disks in BACKUP_DISKS (comma
// separated), so a server can keep them on S3; without it they stay on the
// local disk.
afterEach(function () {
    putenv('BACKUP_DISKS');
    unset($_ENV['BACKUP_DISKS'], $_SERVER['BACKUP_DISKS']);
});

it('stores backups on the disks named in BACKUP_DISKS', function () {
    putenv('BACKUP_DISKS=s3,local');
    $_ENV['BACKUP_DISKS'] = $_SERVER['BACKUP_DISKS'] = 's3,local';

    $config = require config_path('backup.php');

    expect($config['backup']['destination']['disks'])->toBe(['s3', 'local'])
        ->and($config['monitor_backups'][0]['disks'])->toBe(['s3', 'local']);
});

it('keeps backups on the local disk by default', function () {
    $config = require config_path('backup.php');

    expect($config['backup']['destination']['disks'])->toBe(['local'])
        ->and($config['monitor_backups'][0]['disks'])->toBe(['local']);
});
