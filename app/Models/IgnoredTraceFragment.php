<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Crash reports whose trace contains this text are discarded when they are reported.
 *
 * @property int $id
 * @property string $fragment
 * @property string|null $reason
 * @property string|null $created_by
 * @property int $ignored_count
 * @property \Illuminate\Support\Carbon|null $last_ignored_at
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 */
class IgnoredTraceFragment extends Model
{
    use HasFactory;

    private const CACHE_KEY = 'crash-reports:ignored-fragments';

    protected $fillable = [
        'fragment',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'ignored_count' => 'integer',
        'last_ignored_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saved(static fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(static fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * Every ignored fragment, keyed by id. Cached because it is checked on every crash report.
     *
     * @return array<int, string>
     */
    public static function cachedFragments(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, static fn (): array => self::query()->pluck('fragment', 'id')->all());
    }

    /**
     * The first ignored fragment the trace contains, if any, counting the hit.
     */
    public static function matchAndRecord(string $trace): ?int
    {
        foreach (self::cachedFragments() as $id => $fragment) {
            if (str_contains($trace, $fragment)) {
                self::query()->whereKey($id)->toBase()->increment('ignored_count', 1, ['last_ignored_at' => now()]);

                return $id;
            }
        }

        return null;
    }
}
