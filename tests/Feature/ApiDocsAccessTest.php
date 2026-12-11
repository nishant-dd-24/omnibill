<?php

// The API docs list every endpoint and field. Outside local development
// they are open only when API_DOCS_PUBLIC is true.
it('closes the API docs outside local development', function () {
    config(['scramble.public' => false]);

    $this->get('/docs/api')->assertForbidden();
});

it('opens the API docs when they are set to public', function () {
    config(['scramble.public' => true]);

    $this->get('/docs/api')->assertOk();
});
