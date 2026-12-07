<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A group of coalesced crash reports whose traces are identical up to the first Wynntils mixin frame.
 *
 * @property int $id
 * @property string $combine_hash
 * @property list<string>|null $merged_combine_hashes Combine hashes of combinations merged into this one, so their new reports land here
 * @property bool $handled
 * @property string|null $handled_version
 * @property \Illuminate\Support\Carbon|null $handled_at Handled reports are pruned, with their coalesced reports, once this and their last occurrence are 30 days old
 * @property \Illuminate\Support\Carbon|null $muted_at Muted reports are hidden from the unhandled list and never alert Discord
 * @property string|null $muted_by
 * @property array|null $comments
 * @property \Illuminate\Support\Carbon|null $spike_alerted_at
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, CrashReport> $crashReports
 */
class CombinedCrashReport extends Model
{
    use HasFactory;
    use Prunable;

    protected $fillable = [
        'combine_hash',
        'handled',
        'handled_version',
        'merged_combine_hashes',
        'comments',
    ];

    protected $casts = [
        'merged_combine_hashes' => 'array',
        'comments' => 'array',
        'spike_alerted_at' => 'datetime',
        'muted_at' => 'datetime',
        'handled_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(static function (CombinedCrashReport $combinedCrashReport): void {
            if ($combinedCrashReport->isDirty('handled_at')) {
                return;
            }

            if ($combinedCrashReport->handled !== $combinedCrashReport->getOriginal('handled')) {
                $combinedCrashReport->handled_at = $combinedCrashReport->handled ? now() : null;
            }
        });
    }

    /**
     * Reports handled at least 30 days ago with no new occurrences for 30 days. A handled report keeps receiving
     * occurrences from versions it was handled for, so it is only pruned once it has gone quiet.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $cutoff = now()->subDays(30);

        return static::query()
            ->where('handled', 'true')
            ->where('handled_at', '<=', $cutoff)
            ->where('updated_at', '<=', $cutoff)
            ->whereDoesntHave('crashReports', static function (Builder $crashReportQuery) use ($cutoff): void {
                $crashReportQuery->where('updated_at', '>', $cutoff);
            });
    }

    /**
     * Delete the report, its coalesced reports and the merge/split history that snapshots them, in one transaction.
     * The row is locked and checked again so an occurrence attached since the prunable query ran keeps it alive.
     */
    public function prune(): bool
    {
        return DB::transaction(function (): bool {
            if ($this->prunable()->whereKey($this->getKey())->lockForUpdate()->first(['id']) === null) {
                return false;
            }

            $crashReportIds = $this->crashReports()->pluck('id')->all();

            CrashReportAction::query()
                ->where(function (Builder $actionQuery) use ($crashReportIds): void {
                    $actionQuery->whereJsonContains('combination_ids', $this->getKey());

                    foreach ($crashReportIds as $crashReportId) {
                        $actionQuery->orWhereJsonContains('payload->crash_report_ids', $crashReportId);
                    }
                })
                ->delete();

            $this->crashReports()->delete();

            return (bool) $this->delete();
        });
    }

    /**
     * The pgsql connection emulates prepares, which binds PHP booleans as integers; Postgres only accepts them as text.
     *
     * @return Attribute<bool, bool>
     */
    protected function handled(): Attribute
    {
        return Attribute::make(
            get: static fn (mixed $value): bool => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            set: static fn (mixed $value): string => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false',
        );
    }

    /**
     * @return HasMany<CrashReport, $this>
     */
    public function crashReports(): HasMany
    {
        return $this->hasMany(CrashReport::class);
    }

    public function scopeUnhandled(Builder $query): void
    {
        $query->whereRaw('handled = false');
    }

    public function scopeMuted(Builder $query): void
    {
        $query->whereNotNull('muted_at');
    }

    public function scopeNotMuted(Builder $query): void
    {
        $query->whereNull('muted_at');
    }

    public function isMuted(): bool
    {
        return $this->muted_at !== null;
    }

    /**
     * Combinations with at least one occurrence reported from the given mod version, e.g. "4.2.16".
     */
    public function scopeWithOccurrenceVersion(Builder $query, string $version): void
    {
        $versionPattern = '^v?'.preg_quote($version).'([+ ]|$)';

        $query->whereHas('crashReports', static function (Builder $crashReportQuery) use ($versionPattern): void {
            $crashReportQuery->whereRaw(
                "exists (select 1 from jsonb_array_elements(crash_reports.occurrences) as occurrence where occurrence->>'version' ~ ?)",
                [$versionPattern]
            );
        });
    }

    /**
     * @return Collection<int, array{version: string, time: string, user_agent?: string}>
     */
    public function allOccurrences(): Collection
    {
        return $this->crashReports
            ->flatMap(static fn (CrashReport $crashReport): array => $crashReport->occurrences ?? [])
            ->map(static fn (array|object $occurrence): array => (array) $occurrence);
    }

    /**
     * Occurrences reported at or after the start and before the end.
     */
    public function countOccurrencesBetween(Carbon $start, Carbon $end): int
    {
        return $this->allOccurrences()
            ->filter(static function (array $occurrence) use ($start, $end): bool {
                $time = Carbon::parse($occurrence['time']);

                return $time->greaterThanOrEqualTo($start) && $time->lessThan($end);
            })
            ->count();
    }

    public function getOccurrenceCount(): int
    {
        return $this->crashReports->sum(static fn (CrashReport $crashReport): int => count($crashReport->occurrences ?? []));
    }

    public function getEarliestOccurrenceDate(): ?Carbon
    {
        return $this->crashReports
            ->map(static fn (CrashReport $crashReport): Carbon => $crashReport->getEarliestOccurrenceDate())
            ->min();
    }

    public function getLatestOccurrenceDate(): ?Carbon
    {
        return $this->crashReports
            ->map(static fn (CrashReport $crashReport): Carbon => $crashReport->getLatestOccurrenceDate())
            ->max();
    }

    /**
     * Occurrences per day for the last given number of days, oldest first, ending today.
     *
     * @return list<int>
     */
    public function getDailyOccurrenceCounts(int $days): array
    {
        $today = now()->startOfDay();
        $counts = array_fill(0, $days, 0);

        foreach ($this->allOccurrences() as $occurrence) {
            $daysAgo = (int) Carbon::parse($occurrence['time'])->startOfDay()->diffInDays($today);

            if ($daysAgo >= 0 && $daysAgo < $days) {
                $counts[$days - 1 - $daysAgo]++;
            }
        }

        return $counts;
    }

    public function isNew(): bool
    {
        return $this->getEarliestOccurrenceDate()?->greaterThan(now()->subDay()) ?? false;
    }

    /**
     * The coalesced report whose trace represents this combination in listings.
     */
    public function getRepresentativeCrashReport(): ?CrashReport
    {
        return $this->crashReports
            ->sortByDesc(static fn (CrashReport $crashReport): int => count($crashReport->occurrences ?? []))
            ->first();
    }
}
