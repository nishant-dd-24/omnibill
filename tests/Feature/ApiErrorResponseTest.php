<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// A database error's text holds the SQL and the connection's host, port
// and database name. .env.example turns debug on, so a server started from
// it must still not show that text: the error is logged with its
// correlation id instead.
it('never shows database error text in an API response, even in debug mode', function () {
    config(['app.debug' => true]);

    Route::middleware('api')->get('api/v1/testing/database-error', function () {
        return DB::select('select * from table_that_does_not_exist');
    });

    $response = $this->getJson('api/v1/testing/database-error');

    $response->assertStatus(500)
        ->assertJsonPath('error.code', 'database_error')
        ->assertJsonPath('error.message', 'A database error occurred. Please contact support with your correlation_id.');

    expect($response->getContent())
        ->not->toContain('table_that_does_not_exist')
        ->not->toContain('SQLSTATE');
});

it('still shows other server errors in debug mode', function () {
    config(['app.debug' => true]);

    Route::middleware('api')->get('api/v1/testing/plain-error', function () {
        throw new RuntimeException('Something specific broke');
    });

    $this->getJson('api/v1/testing/plain-error')
        ->assertStatus(500)
        ->assertJsonPath('error.message', 'Something specific broke');
});
