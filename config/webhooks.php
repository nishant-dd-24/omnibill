<?php

return [

    /*
    | Outbound webhooks to a tenant's own systems. Their URL must point to a
    | public address, so a tenant cannot make the server call internal
    | services. Allow private addresses only on a developer's machine.
    */
    'allow_private_urls' => (bool) env('WEBHOOKS_ALLOW_PRIVATE_URLS', false),

    // Seconds to wait for the tenant's server.
    'timeout' => (int) env('WEBHOOKS_TIMEOUT', 10),

];
