<?php

use App\Http\Middleware\BlockNonWynntilsUserAgents;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(BlockNonWynntilsUserAgents::class);
});

it('caches unknown players and forgets them when the user is created', function () {
    $uuid = '0b5e1b5a-1c7e-4f4e-9d4e-2f6b7c8d9e0f';

    $this->postJson('/user/getInfo', ['uuid' => $uuid])
        ->assertNotFound()
        ->assertExactJson(['error' => 'User not found']);
    expect(Cache::get("user-{$uuid}"))->toBeFalse();

    DB::enableQueryLog();
    $this->postJson('/user/getInfo', ['uuid' => $uuid])
        ->assertNotFound()
        ->assertExactJson(['error' => 'User not found']);
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, '"users"')))->toBeEmpty();

    User::factory()->create(['id' => $uuid]);

    expect(Cache::has("user-{$uuid}"))->toBeFalse();
    $this->postJson('/user/getInfo', ['uuid' => $uuid])->assertOk();
});
