<?php

namespace App\Models;

use App\Enums\CrashReportActionType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A merge or split of combined crash reports, kept so it can be shown in the history and undone.
 *
 * @property int $id
 * @property CrashReportActionType $type
 * @property string|null $user_id
 * @property string|null $username
 * @property list<int> $combination_ids Every combination the action touched; a later action on any of them blocks undoing this one
 * @property array<string, mixed> $payload What is needed to reverse the action
 * @property \Illuminate\Support\Carbon|null $undone_at
 * @property string|null $undone_by
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 */
class CrashReportAction extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'user_id',
        'username',
        'combination_ids',
        'payload',
    ];

    protected $casts = [
        'type' => CrashReportActionType::class,
        'combination_ids' => 'array',
        'payload' => 'array',
        'undone_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeNotUndone(Builder $query): void
    {
        $query->whereNull('undone_at');
    }

    public function scopeTouchingCombination(Builder $query, int $combinationId): void
    {
        $query->whereJsonContains('combination_ids', $combinationId);
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    /**
     * A sentence describing the action, e.g. "merged #12 into #34".
     */
    public function describe(): string
    {
        return match ($this->type) {
            CrashReportActionType::MERGE => sprintf('merged #%d into #%d', $this->payload['source']['id'], $this->payload['target_id']),
            CrashReportActionType::SPLIT => sprintf(
                'split %s off #%d into #%d',
                trans_choice('{1} :count coalesced report|[2,*] :count coalesced reports', count($this->payload['crash_report_ids'])),
                $this->payload['source_id'],
                $this->payload['new_id'],
            ),
        };
    }
}
