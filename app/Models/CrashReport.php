<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $combined_crash_report_id
 * @property bool $manually_grouped
 * @property string $trace_hash
 * @property string $trace
 * @property array $occurrences
 * @property array $comments
 * @property int $count
 * @property bool $handled
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property-read CombinedCrashReport|null $combinedCrashReport
 */
class CrashReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'trace_hash',
        'trace',
        'occurrences',
        'count',
        'handled',
    ];

    protected $casts = [
        'occurrences' => 'array',
        'comments' => 'array',
        'count' => 'integer',
        'handled' => 'boolean',
    ];

    /**
     * Set when a developer split this report off by hand, so automatic combining leaves it where it is.
     * The pgsql connection emulates prepares, which binds PHP booleans as integers; Postgres only accepts them as text.
     *
     * @return Attribute<bool, bool>
     */
    protected function manuallyGrouped(): Attribute
    {
        return Attribute::make(
            get: static fn (mixed $value): bool => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            set: static fn (mixed $value): string => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false',
        );
    }

    /**
     * @return BelongsTo<CombinedCrashReport, $this>
     */
    public function combinedCrashReport(): BelongsTo
    {
        return $this->belongsTo(CombinedCrashReport::class);
    }

    /**
     * The first trace line with fully qualified class names shortened, e.g. "Crashed annotator: StoreTierAnnotator".
     */
    public function getTitle(): string
    {
        $firstLine = trim(strtok($this->trace, "\n") ?: '');

        return preg_replace('/\b(?:[a-z_][\w$]*\.)+([A-Z][\w$]*)/', '$1', $firstLine) ?? $firstLine;
    }

    /**
     * The exception line beneath a "Crashed ...:" headline, or null when the trace starts with the exception itself.
     */
    public function getSubtitle(): ?string
    {
        $lines = preg_split('/\r\n|\r|\n/', $this->trace, 3);

        if (! str_starts_with($lines[0] ?? '', 'Crashed') || ! isset($lines[1])) {
            return null;
        }

        return trim($lines[1]);
    }

    public function getEarliestOccurrenceDate(): Carbon
    {
        $occurrence = $this->occurrences[0];

        return Carbon::parse($occurrence['time'] ?? $occurrence->time);
    }

    public function getLatestOccurrenceDate(): Carbon
    {
        $occurrence = $this->occurrences[count($this->occurrences) - 1];

        return Carbon::parse($occurrence['time'] ?? $occurrence->time);
    }

    public function getRouteKeyName(): string
    {
        return 'trace_hash';
    }

    public function scopeUnhandled(Builder $query): void
    {
        $query->whereRaw('handled = false');
    }
}
