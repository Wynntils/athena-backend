<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\DonatorType;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $id
 * @property string $username
 * @property string $auth_token
 * @property AccountType $account_type
 * @property DonatorType $donator_type
 * @property array|null $discord_info
 * @property array|null $cosmetic_info
 * @property array|null $used_versions
 * @property string|null $latest_version
 * @property int|null $last_activity
 */
class User extends Model implements AuthenticatableContract, AuthorizableContract
{
    use Authenticatable, Authorizable, HasApiTokens, HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'account_type',
        'donator_type',
        'username',
        'password',
        'auth_token',
        'last_activity',
        'latest_version',
        'discord_info',
        'cosmetic_info',
        'used_versions',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'auth_token',
        'remember_token',
    ];

    protected $casts = [
        'account_type' => AccountType::class,
        'donator_type' => DonatorType::class,
        'discord_info' => 'array',
        'cosmetic_info' => 'array',
        'used_versions' => 'array',
        'last_activity' => 'integer',
    ];

    public function updateAccount($username, $version): void
    {
        $this->auth_token = \Str::uuid()->toString();
        $this->last_activity = currentTimeMillis();
        $this->username = $username;
        $this->latest_version = $version;

        $usedVersions = $this->used_versions ?? [];
        $usedVersions[$version] = currentTimeMillis();
        $this->used_versions = $usedVersions;

        $this->save();
    }

    public function updateDiscord($id, $username): void
    {
        $this->discord_info = [
            'id' => $id,
            'username' => $username,
        ];
        $this->save();
    }

    public function scopeByDiscordId(Builder $query, string $id): void
    {
        $query->whereRaw("discord_info->>'id' = ?", [$id]);
    }

    public function scopeByCapeTexture(Builder $query, string $sha): void
    {
        $query->whereRaw("cosmetic_info->>'capeTexture' = ?", [$sha]);
    }

    // Cosmetic Info Helper Methods
    public function hasCape(): bool
    {
        if (app(\App\Http\Libraries\CapeManager::class)->isSpecialDate()) {
            return true;
        }

        $cosmeticInfo = $this->cosmetic_info ?? [];
        $elytraEnabled = $cosmeticInfo['elytraEnabled'] ?? false;

        return ! $elytraEnabled && $this->isTextureValid();
    }

    private function isTextureValid(): bool
    {
        $cosmeticInfo = $this->cosmetic_info ?? [];
        $capeTexture = $cosmeticInfo['capeTexture'] ?? '';

        return ! empty($capeTexture) && Storage::disk('approved')->exists($capeTexture);
    }

    public function canUseAnimatedCape(): bool
    {
        return in_array($this->account_type, [
            AccountType::DONATOR,
            AccountType::CONTENT_TEAM,
            AccountType::MODERATOR,
        ], true);
    }

    public function hasPart($part): bool
    {
        $cosmeticInfo = $this->cosmetic_info ?? [];
        $parts = $cosmeticInfo['parts'] ?? [];

        return ! empty($parts) && ($parts[$part] ?? false) === true;
    }

    public function hasElytra(): bool
    {
        if (app(\App\Http\Libraries\CapeManager::class)->isSpecialDate()) {
            return false;
        }

        $cosmeticInfo = $this->cosmetic_info ?? [];
        $elytraEnabled = $cosmeticInfo['elytraEnabled'] ?? false;

        return $elytraEnabled && $this->isTextureValid();
    }

    public function getFormattedTexture(): string
    {
        if (! $this->isTextureValid()) {
            return 'defaultCape';
        }

        $capeTexture = $this->cosmetic_info['capeTexture'];

        if ($this->canUseAnimatedCape()) {
            return $capeTexture;
        }

        return app(\App\Http\Libraries\CapeManager::class)->getStaticTexture($capeTexture);
    }
}
