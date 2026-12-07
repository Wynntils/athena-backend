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

    $this->approveCape = function (string $sha, bool $animated, bool $knownDimensions = true): string {
        $height = $animated ? 64 : 32;
        $image = imagecreatetruecolor(64, $height);
        imagefilledrectangle($image, 0, 0, 63, 31, imagecolorallocate($image, 255, 0, 0));
        if ($animated) {
            imagefilledrectangle($image, 0, 32, 63, 63, imagecolorallocate($image, 0, 0, 255));
        }
        ob_start();
        imagepng($image);
        $data = ob_get_clean();
        Storage::disk('approved')->put($sha, $data);

        CosmeticAsset::create([
            'sha' => $sha,
            'type' => CosmeticType::TEXTURE,
            'slot' => CosmeticSlot::BACK,
            'status' => CosmeticStatus::APPROVED,
            'width' => $knownDimensions ? 64 : null,
            'height' => $knownDimensions ? $height : null,
            'visibility' => CosmeticVisibility::PUBLIC,
            'uploaded_at' => now(),
        ]);

        return base64_encode($data);
    };

    $this->animatedSha = str_repeat('a', 40);
    $this->animatedTexture = ($this->approveCape)($this->animatedSha, true);
});

function expectFirstFrame(string $png): void
{
    $image = imagecreatefromstring($png);

    expect([imagesx($image), imagesy($image)])->toBe([64, 32])
        ->and(imagecolorsforindex($image, imagecolorat($image, 0, 0)))->toMatchArray(['red' => 255, 'blue' => 0]);
}

function userWearing(string $sha, AccountType $accountType, ?DonatorType $donatorType = null): User
{
    return User::factory()->create([
        'account_type' => $accountType,
        'donator_type' => $donatorType,
        'discord_info' => ['id' => '111', 'username' => 'testuser'],
        'cosmetic_info' => ['capeTexture' => $sha],
    ]);
}

it('serves the first frame of an animated cape to a non-donor', function () {
    $user = userWearing($this->animatedSha, AccountType::NORMAL);

    $response = $this->postJson('/user/getInfo', ['uuid' => $user->id])
        ->assertOk()
        ->assertJsonPath('user.cosmetics.hasCape', true);

    expectFirstFrame(base64_decode($response->json('user.cosmetics.texture')));
});

it('works out the dimensions of a legacy animated cape', function () {
    $sha = str_repeat('c', 40);
    ($this->approveCape)($sha, true, knownDimensions: false);
    $user = userWearing($sha, AccountType::NORMAL);

    $response = $this->postJson('/user/getInfo', ['uuid' => $user->id])->assertOk();

    expectFirstFrame(base64_decode($response->json('user.cosmetics.texture')));
    expect(CosmeticAsset::bySha($sha)->first()->only(['width', 'height']))->toBe(['width' => 64, 'height' => 64]);
});

it('still serves a static cape to a non-donor unchanged', function () {
    $sha = str_repeat('b', 40);
    $texture = ($this->approveCape)($sha, false);
    $user = userWearing($sha, AccountType::NORMAL);

    $this->postJson('/user/getInfo', ['uuid' => $user->id])
        ->assertOk()
        ->assertJsonPath('user.cosmetics.hasCape', true)
        ->assertJsonPath('user.cosmetics.texture', $texture);

    expect(Storage::disk('approved')->exists("static/{$sha}"))->toBeFalse();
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

it('serves the first frame once the pledge is revoked and keeps the saved choice', function () {
    $user = userWearing($this->animatedSha, AccountType::DONATOR, DonatorType::PATREON_LEVEL_1);

    app(PatreonMemberService::class)->syncMember('members:pledge:delete', '111', null, null);

    $response = $this->postJson('/user/getInfo', ['uuid' => $user->id])->assertOk();

    expectFirstFrame(base64_decode($response->json('user.cosmetics.texture')));
    expect($user->fresh()->cosmetic_info['capeTexture'])->toBe($this->animatedSha);
});

it('serves the same first frame from every endpoint after revoke', function () {
    $user = userWearing($this->animatedSha, AccountType::DONATOR, DonatorType::PATREON_LEVEL_1);

    app(PatreonMemberService::class)->syncMember('members:pledge:delete', '111', null, null);

    $legacy = base64_decode($this->postJson('/user/getInfo', ['uuid' => $user->id])->json('user.cosmetics.texture'));
    $v1 = base64_decode($this->getJson("/user/getInfo/{$user->id}")->json('user.cosmetics.texture'));
    $file = file_get_contents($this->get("/capes/user/{$user->id}")->getFile()->getPathname());

    expectFirstFrame($file);
    expect($legacy)->toBe($file)->and($v1)->toBe($file);
});

it('serves the animated cape again after re-pledging', function () {
    $user = userWearing($this->animatedSha, AccountType::DONATOR, DonatorType::PATREON_LEVEL_1);
    $service = app(PatreonMemberService::class);

    $service->syncMember('members:pledge:delete', '111', null, null);
    $this->postJson('/user/getInfo', ['uuid' => $user->id])->assertOk();
    $service->syncMember('members:pledge:create', '111', 'Level 1', null);

    $this->postJson('/user/getInfo', ['uuid' => $user->id])
        ->assertJsonPath('user.cosmetics.texture', $this->animatedTexture);
});
