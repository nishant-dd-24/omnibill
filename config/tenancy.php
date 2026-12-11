<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Base domain for company subdomains
    |--------------------------------------------------------------------------
    |
    | Companies are found by a short name in the subdomain, as in
    | acme.omnibill.app. When this is set (for example omnibill.app), only
    | hosts directly under it are read as company subdomains. When it is
    | empty, the first part of any host with three or more parts is used,
    | except api and www.
    |
    */
    'base_domain' => env('TENANCY_BASE_DOMAIN'),
];
