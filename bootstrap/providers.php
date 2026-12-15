<?php

use App\Providers\AppServiceProvider;
use App\Providers\DomainEventServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\TelescopeServiceProvider;

return [
    AppServiceProvider::class,
    DomainEventServiceProvider::class,
    HorizonServiceProvider::class,
    TelescopeServiceProvider::class,
];
