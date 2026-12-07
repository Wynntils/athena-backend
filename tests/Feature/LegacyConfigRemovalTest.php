<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('no longer serves legacy config endpoints', function (string $method, string $uri) {
    $user = User::factory()->create();

    $status = $this->withHeaders(['authToken' => $user->auth_token])
        ->json($method, $uri)
        ->status();

    expect($status)->toBeIn([404, 405]);
})->with([
    'upload' => ['POST', '/user/uploadConfigs'],
    'download' => ['GET', '/user/getConfigs'],
    'master token lookup' => ['POST', '/api/getUserConfig/some-key'],
]);
