<?php

use App\Enums\AccountType;
use App\Enums\CosmeticSlot;
use App\Enums\CosmeticStatus;
use App\Enums\CosmeticType;
use App\Enums\CosmeticVisibility;
use App\Enums\DonatorType;
use App\Http\Middleware\BlockNonWynntilsUserAgents;
use App\Models\CosmeticAsset;
use App\Models\User;
use App\Services\PatreonMemberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(BlockNonWynntilsUserAgents::class);
    Storage::fake('approved');
    Storage::fake('special');

    $this->approveCape = function (string $sha, bool $animated): string {
        $height = $animated ? 64 : 32;
        $image = imagecreatetruecolor(64, $height);
        ob_start();
        imagepng($image);
        $data = ob_get_clean();
        Storage::disk('approved')->put($sha, $data);

        CosmeticAsset::create([
            'sha' => $sha,
            'type' => CosmeticType::TEXTURE,
            'slot' => CosmeticSlot::BACK,
            'status' => CosmeticStatus::APPROVED,
            'width' => 64,
            'height' => $height,
            'visibility' => CosmeticVisibility::PUBLIC,
            'uploaded_at' => now(),
        ]);

        return base64_encode($data);
    };

    $this->animatedSha = str_repeat('a', 40);
    $this->animatedTexture = ($this->approveCape)($this->animatedSha, true);
});

function userWearing(string $sha, AccountType $accountType, ?DonatorType $donatorType = null): User
{
    return User::factory()->create([
        'account_type' => $accountType,
        'donator_type' => $donatorType,
        'discord_info' => ['id' => '111', 'username' => 'testuser'],
        'cosmetic_info' => ['capeTexture' => $sha],
    ]);
}

it('does not serve an animated cape to a non-donor', function () {
    $user = userWearing($this->animatedSha, AccountType::NORMAL);

    $this->postJson('/user/getInfo', ['uuid' => $user->id])
        ->assertOk()
        ->assertJsonPath('user.cosmetics.hasCape', false)
        ->assertJsonMissing(['texture' => $this->animatedTexture]);
});

it('still serves a static cape to a non-donor', function () {
    $sha = str_repeat('b', 40);
    $texture = ($this->approveCape)($sha, false);
    $user = userWearing($sha, AccountType::NORMAL);

    $this->postJson('/user/getInfo', ['uuid' => $user->id])
        ->assertOk()
        ->assertJsonPath('user.cosmetics.hasCape', true)
        ->assertJsonPath('user.cosmetics.texture', $texture);
});

it('serves an animated cape to accounts allowed to animate', function (AccountType $accountType, ?DonatorType $donatorType) {
    $user = userWearing($this->animatedSha, $accountType, $donatorType);

    $this->postJson('/user/getInfo', ['uuid' => $user->id])
        ->assertOk()
        ->assertJsonPath('user.cosmetics.hasCape', true)
        ->assertJsonPath('user.cosmetics.texture', $this->animatedTexture);
})->with([
    'patreon donator' => [AccountType::DONATOR, DonatorType::PATREON_LEVEL_1],
    'special donator' => [AccountType::DONATOR, DonatorType::SPECIAL],
    'content team' => [AccountType::CONTENT_TEAM, null],
    'moderator' => [AccountType::MODERATOR, null],
]);

it('stops serving the animated cape once the pledge is revoked', function () {
    $user = userWearing($this->animatedSha, AccountType::DONATOR, DonatorType::PATREON_LEVEL_1);

    app(PatreonMemberService::class)->syncMember('members:pledge:delete', '111', null, null);

    $this->postJson('/user/getInfo', ['uuid' => $user->id])
        ->assertOk()
        ->assertJsonPath('user.cosmetics.hasCape', false)
        ->assertJsonMissing(['texture' => $this->animatedTexture]);

    expect($user->fresh()->cosmetic_info['capeTexture'])->toBe($this->animatedSha);
});

it('serves the user cape endpoint as the default cape after revoke', function () {
    Storage::disk('special')->put('defaultCape', 'default');
    $user = userWearing($this->animatedSha, AccountType::DONATOR, DonatorType::PATREON_LEVEL_1);

    app(PatreonMemberService::class)->syncMember('members:pledge:delete', '111', null, null);

    expect($this->get("/capes/user/{$user->id}")->getFile()->getPathname())
        ->toBe(Storage::disk('special')->path('defaultCape'));
});
