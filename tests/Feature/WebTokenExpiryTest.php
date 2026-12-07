<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;

uses(Tests\TestCase::class, RefreshDatabase::class);

function webTokenFor(User $user, ?\DateTimeInterface $lastUsedAt, ?\DateTimeInterface $createdAt = null): string
{
    $newToken = $user->createToken('web');
    $newToken->accessToken->forceFill([
        'last_used_at' => $lastUsedAt,
        'created_at' => $createdAt ?? now(),
    ])->save();

    return $newToken->plainTextToken;
}

it('accepts a web token used within the last 30 days', function () {
    $token = webTokenFor(User::factory()->create(), now()->subDays(29), now()->subYear());

    $this->withToken($token)->getJson('/auth/me')->assertOk();
});

it('rejects a web token unused for more than 30 days', function () {
    $token = webTokenFor(User::factory()->create(), now()->subDays(31), now()->subYear());

    $this->withToken($token)->getJson('/auth/me')->assertUnauthorized();
});

it('rejects a never-used web token created more than 30 days ago', function () {
    $token = webTokenFor(User::factory()->create(), null, now()->subDays(31));

    $this->withToken($token)->getJson('/auth/me')->assertUnauthorized();
});

it('accepts a fresh web token from login', function () {
    $token = webTokenFor(User::factory()->create(), null);

    $this->withToken($token)->getJson('/auth/me')->assertOk();
});

it('does not expire the mod auth token', function () {
    $user = User::factory()->create();

    $this->travel(60)->days();

    $this->withHeaders(['authToken' => $user->auth_token])
        ->getJson('/user/cape/elytra-mode')
        ->assertOk();
});

it('prunes only inactive web tokens', function () {
    $user = User::factory()->create();
    webTokenFor($user, now()->subDays(31), now()->subYear());
    webTokenFor($user, null, now()->subDays(31));
    webTokenFor($user, now()->subDay(), now()->subYear());
    webTokenFor($user, null);

    $this->artisan('sanctum:prune-inactive')->assertSuccessful();

    expect(PersonalAccessToken::count())->toBe(2);
});
