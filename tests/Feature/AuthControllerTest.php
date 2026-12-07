<?php

use App\Events\LoginEvent;
use App\Events\SignUpEvent;
use App\Http\Libraries\MinecraftFakeAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    Storage::fake('configs');
    Event::fake([LoginEvent::class, SignUpEvent::class]);
});

it('does not write the login request to disk', function () {
    config(['app.debug' => true]);

    $this->mock(MinecraftFakeAuth::class)
        ->shouldReceive('getGameProfile')
        ->once()
        ->with('Scyu_', 'abcd')
        ->andReturn(['id' => '069a79f444e94726a5befca90e38aaf5', 'name' => 'Scyu_']);

    $this->postJson('/auth/responseEncryption', [
        'username' => 'Scyu_',
        'key' => 'abcd',
        'version' => '3.0.0',
    ])
        ->assertOk()
        ->assertJsonPath('message', 'Authentication code generated.');

    Storage::assertMissing('request.json');
});

it('rejects an unknown profile', function () {
    $this->mock(MinecraftFakeAuth::class)
        ->shouldReceive('getGameProfile')
        ->andReturn(null);

    $this->postJson('/auth/responseEncryption', [
        'username' => 'Nobody',
        'key' => 'abcd',
        'version' => '3.0.0',
    ])->assertUnauthorized();

    Storage::assertMissing('request.json');
});
