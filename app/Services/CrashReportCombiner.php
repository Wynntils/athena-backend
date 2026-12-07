<?php

namespace App\Services;

use App\Enums\CrashReportActionType;
use App\Events\CombinedCrashReportReopened;
use App\Models\CombinedCrashReport;
use App\Models\CrashReport;
use App\Models\CrashReportAction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Groups coalesced crash reports into combined crash reports.
 *
 * Coalescing (the trace hash) merges near-identical traces. Combining is looser: reports whose traces are
 * identical up to, but not including, the first Wynntils mixin frame end up in the same combined report.
 */
class CrashReportCombiner
{
    /**
     * Matches a Wynntils mixin frame, e.g. "handler$bel000$wynntils$keyPressedPre".
     */
    public const MIXIN_LINE_PATTERN = '/\$[a-z]{3}\d+\$wynntils\$/';

    /**
     * Matches the leading mod version of an occurrence, e.g. "v4.0.0-beta.4" in "v4.0.0-beta.4+MC-1.21.11 (client) FABRIC".
     */
    private const VERSION_PATTERN = '/^\s*v?(\d+\.\d+\.\d+(?:-[0-9A-Za-z.\-]+)?)/';

    /**
     * Attach a freshly reported crash to its combined report, reopening the combination when needed.
     *
     * A coalesced report joining the combination for the first time always reopens it. A new occurrence in a
     * coalesced report that is already part of it only reopens it when its version is newer than the handled version.
     */
    public function attach(CrashReport $crashReport, ?string $version): CombinedCrashReport
    {
        $combinedCrashReport = $this->combinationFor($crashReport);

        $isNewCoalescedReport = $crashReport->combined_crash_report_id !== $combinedCrashReport->id;

        if ($isNewCoalescedReport) {
            $crashReport->combinedCrashReport()->associate($combinedCrashReport);
            $crashReport->save();
        }

        $shouldReopen = $combinedCrashReport->handled
            && ($isNewCoalescedReport || $this->isNewerVersion($version, $combinedCrashReport->handled_version));
        $previousHandledVersion = $combinedCrashReport->handled_version;

        if ($shouldReopen) {
            $combinedCrashReport->handled = false;
            $combinedCrashReport->handled_version = null;
        }

        $combinedCrashReport->updated_at = now();
        $combinedCrashReport->save();

        if ($shouldReopen) {
            CombinedCrashReportReopened::dispatch($combinedCrashReport, $crashReport, $isNewCoalescedReport, $version, $previousHandledVersion);
        }

        return $combinedCrashReport;
    }

    /**
     * The combination a coalesced report belongs in: where a developer put it by hand, the combination that owns
     * its combine hash, or the combination its original combination was merged into.
     */
    public function combinationFor(CrashReport $crashReport): CombinedCrashReport
    {
        if ($crashReport->manually_grouped && $crashReport->combinedCrashReport !== null) {
            return $crashReport->combinedCrashReport;
        }

        $combineHash = $this->combineHashFor($crashReport->trace, $crashReport->trace_hash);

        return CombinedCrashReport::query()->where('combine_hash', $combineHash)->first()
            ?? CombinedCrashReport::query()->whereJsonContains('merged_combine_hashes', $combineHash)->first()
            ?? CombinedCrashReport::query()->firstOrCreate(['combine_hash' => $combineHash]);
    }

    /**
     * Move every coalesced report of the source into the target and delete the source. Future reports that would
     * have been combined into the source land in the target. The target stays handled only if both were handled.
     * The merge is recorded so it can be undone.
     */
    public function merge(CombinedCrashReport $source, CombinedCrashReport $target, ?User $user = null): CrashReportAction
    {
        return DB::transaction(function () use ($source, $target, $user): CrashReportAction {
            $isHandled = $source->handled && $target->handled;
            $movedCrashReportIds = CrashReport::query()->where('combined_crash_report_id', $source->id)->pluck('id')->all();
            $targetBefore = [
                'merged_combine_hashes' => $target->merged_combine_hashes ?? [],
                'handled' => $target->handled,
                'handled_version' => $target->handled_version,
                'handled_at' => $target->handled_at?->toIso8601String(),
                'created_at' => $target->created_at?->toIso8601String(),
                'updated_at' => $target->updated_at?->toIso8601String(),
            ];

            $target->merged_combine_hashes = collect($target->merged_combine_hashes ?? [])
                ->push($source->combine_hash)
                ->merge($source->merged_combine_hashes ?? [])
                ->unique()
                ->values()
                ->all();
            $target->handled = $isHandled;
            $target->handled_version = $isHandled ? $this->highestVersion([$source->handled_version, $target->handled_version]) : null;
            $target->handled_at = $isHandled ? $this->latestHandledAt($source, $target) : null;
            $target->comments = $this->mergeComments([$target->comments ?? [], $source->comments ?? []]);
            $target->created_at = $source->created_at->min($target->created_at);
            $target->updated_at = $source->updated_at->max($target->updated_at);
            $target->timestamps = false;

            CrashReport::query()->whereKey($movedCrashReportIds)->update(['combined_crash_report_id' => $target->id]);

            $source->delete();
            $target->save();
            $target->timestamps = true;

            return CrashReportAction::query()->create([
                'type' => CrashReportActionType::MERGE,
                'user_id' => $user?->id,
                'username' => $user?->username,
                'combination_ids' => [$source->id, $target->id],
                'payload' => [
                    'source' => [
                        'id' => $source->id,
                        'combine_hash' => $source->combine_hash,
                        'merged_combine_hashes' => $source->merged_combine_hashes ?? [],
                        'handled' => $source->handled,
                        'handled_version' => $source->handled_version,
                        'handled_at' => $source->handled_at?->toIso8601String(),
                        'muted_at' => $source->muted_at?->toIso8601String(),
                        'muted_by' => $source->muted_by,
                        'comments' => $source->comments ?? [],
                        'spike_alerted_at' => $source->spike_alerted_at?->toIso8601String(),
                        'created_at' => $source->created_at?->toIso8601String(),
                        'updated_at' => $source->updated_at?->toIso8601String(),
                    ],
                    'target_id' => $target->id,
                    'crash_report_ids' => $movedCrashReportIds,
                    'target_before' => $targetBefore,
                    'target_after' => [
                        'handled' => $target->handled,
                        'handled_version' => $target->handled_version,
                        'updated_at' => $target->updated_at?->toIso8601String(),
                    ],
                ],
            ]);
        });
    }

    /**
     * Move the given coalesced reports out of their combination into a new one, keeping its handled state.
     * The moved reports stay in the new combination when new occurrences arrive or everything is regrouped.
     * The split is recorded so it can be undone.
     *
     * @param  Collection<int, CrashReport>  $crashReports
     */
    public function split(CombinedCrashReport $source, Collection $crashReports, ?User $user = null): CrashReportAction
    {
        return DB::transaction(function () use ($source, $crashReports, $user): CrashReportAction {
            $combinedCrashReport = new CombinedCrashReport([
                'combine_hash' => hash('sha256', 'manual:'.Str::uuid()),
                'handled' => $source->handled,
                'handled_version' => $source->handled_version,
                'comments' => [],
            ]);
            $combinedCrashReport->handled_at = $source->handled_at;
            $combinedCrashReport->created_at = $crashReports->pluck('created_at')->filter()->min() ?? now();
            $combinedCrashReport->updated_at = $crashReports->pluck('updated_at')->filter()->max() ?? now();
            $combinedCrashReport->timestamps = false;
            $combinedCrashReport->save();
            $combinedCrashReport->timestamps = true;

            CrashReport::query()
                ->where('combined_crash_report_id', $source->id)
                ->whereKey($crashReports->modelKeys())
                ->update(['combined_crash_report_id' => $combinedCrashReport->id, 'manually_grouped' => 'true']);

            return CrashReportAction::query()->create([
                'type' => CrashReportActionType::SPLIT,
                'user_id' => $user?->id,
                'username' => $user?->username,
                'combination_ids' => [$source->id, $combinedCrashReport->id],
                'payload' => [
                    'source_id' => $source->id,
                    'new_id' => $combinedCrashReport->id,
                    'crash_report_ids' => $crashReports->modelKeys(),
                    'manually_grouped' => $crashReports
                        ->mapWithKeys(static fn (CrashReport $crashReport): array => [(string) $crashReport->id => $crashReport->manually_grouped])
                        ->all(),
                ],
            ]);
        });
    }

    /**
     * Why the action can no longer be undone, or null when it can.
     */
    public function undoBlockedReason(CrashReportAction $action): ?string
    {
        if ($action->isUndone()) {
            return 'This was already undone.';
        }

        $laterAction = CrashReportAction::query()
            ->notUndone()
            ->where('id', '>', $action->id)
            ->where(static function (Builder $query) use ($action): void {
                foreach ($action->combination_ids as $combinationId) {
                    $query->orWhereJsonContains('combination_ids', $combinationId);
                }
            })
            ->latest('id')
            ->first();

        if ($laterAction !== null) {
            return sprintf('Undo the later change first (%s).', $laterAction->describe());
        }

        $missingIds = match ($action->type) {
            CrashReportActionType::MERGE => [$action->payload['target_id']],
            CrashReportActionType::SPLIT => [$action->payload['source_id'], $action->payload['new_id']],
        };
        $existingIds = CombinedCrashReport::query()->whereKey($missingIds)->pluck('id')->all();

        foreach ($missingIds as $missingId) {
            if (! in_array($missingId, $existingIds, true)) {
                return sprintf('Crash report #%d has been deleted since.', $missingId);
            }
        }

        if ($action->type === CrashReportActionType::MERGE && CombinedCrashReport::query()->whereKey($action->payload['source']['id'])->exists()) {
            return sprintf('Crash report #%d exists again.', $action->payload['source']['id']);
        }

        return null;
    }

    /**
     * Reverse a merge or split. Check undoBlockedReason() first.
     *
     * @return CombinedCrashReport The combination that was brought back (merge) or merged back into (split)
     */
    public function undo(CrashReportAction $action, ?User $user = null): CombinedCrashReport
    {
        return DB::transaction(function () use ($action, $user): CombinedCrashReport {
            $combinedCrashReport = match ($action->type) {
                CrashReportActionType::MERGE => $this->undoMerge($action->payload),
                CrashReportActionType::SPLIT => $this->undoSplit($action->payload),
            };

            $action->undone_at = now();
            $action->undone_by = $user?->username;
            $action->save();

            return $combinedCrashReport;
        });
    }

    /**
     * Recreate the merged-away combination with its original id and state, and move its coalesced reports back:
     * the ones that were merged plus any that arrived through it since.
     *
     * @param  array<string, mixed>  $payload
     */
    private function undoMerge(array $payload): CombinedCrashReport
    {
        $snapshot = $payload['source'];
        $target = CombinedCrashReport::query()->with('crashReports')->findOrFail($payload['target_id']);
        $sourceHashes = array_merge([$snapshot['combine_hash']], $snapshot['merged_combine_hashes']);

        $source = new CombinedCrashReport;
        $source->forceFill([
            'id' => $snapshot['id'],
            'combine_hash' => $snapshot['combine_hash'],
            'merged_combine_hashes' => $snapshot['merged_combine_hashes'],
            'handled' => $snapshot['handled'],
            'handled_version' => $snapshot['handled_version'],
            'muted_at' => $snapshot['muted_at'],
            'muted_by' => $snapshot['muted_by'],
            'comments' => $snapshot['comments'],
            'spike_alerted_at' => $snapshot['spike_alerted_at'],
            'created_at' => $snapshot['created_at'],
            'updated_at' => $snapshot['updated_at'],
        ]);

        if (array_key_exists('handled_at', $snapshot)) {
            $source->handled_at = $snapshot['handled_at'];
        }

        $source->timestamps = false;
        $source->save();

        $returningCrashReportIds = $target->crashReports
            ->filter(fn (CrashReport $crashReport): bool => in_array($crashReport->id, $payload['crash_report_ids'], true)
                || (! $crashReport->manually_grouped && in_array($this->combineHashFor($crashReport->trace, $crashReport->trace_hash), $sourceHashes, true)))
            ->modelKeys();

        CrashReport::query()->whereKey($returningCrashReportIds)->update(['combined_crash_report_id' => $source->id]);

        $sourceCommentIds = array_map(static fn (array|object $comment): string => (string) ((array) $comment)['id'], $snapshot['comments']);
        $after = $payload['target_after'];
        $before = $payload['target_before'];

        $target->merged_combine_hashes = $before['merged_combine_hashes'];
        $target->comments = array_values(array_filter(
            $target->comments ?? [],
            static fn (array|object $comment): bool => ! in_array((string) ((array) $comment)['id'], $sourceCommentIds, true),
        ));
        $target->created_at = $before['created_at'];

        if ($target->handled === $after['handled'] && $target->handled_version === $after['handled_version']) {
            $target->handled = $before['handled'];
            $target->handled_version = $before['handled_version'];

            if (array_key_exists('handled_at', $before)) {
                $target->handled_at = $before['handled_at'];
            }
        }

        if ($target->updated_at?->toIso8601String() === $after['updated_at']) {
            $target->updated_at = $before['updated_at'];
        }

        $target->timestamps = false;
        $target->save();
        $target->timestamps = true;

        return $source;
    }

    /**
     * Move the split-off coalesced reports back into their original combination and delete the one they were split into.
     *
     * @param  array<string, mixed>  $payload
     */
    private function undoSplit(array $payload): CombinedCrashReport
    {
        $source = CombinedCrashReport::query()->findOrFail($payload['source_id']);
        $splitCombination = CombinedCrashReport::query()->with('crashReports')->findOrFail($payload['new_id']);
        $isHandled = $source->handled && $splitCombination->handled;

        foreach ($splitCombination->crashReports as $crashReport) {
            $crashReport->combined_crash_report_id = $source->id;
            $crashReport->manually_grouped = $payload['manually_grouped'][(string) $crashReport->id] ?? false;
            $crashReport->timestamps = false;
            $crashReport->save();
        }

        $source->handled = $isHandled;
        $source->handled_version = $isHandled ? $this->highestVersion([$source->handled_version, $splitCombination->handled_version]) : null;
        $source->handled_at = $isHandled ? $this->latestHandledAt($source, $splitCombination) : null;
        $source->comments = $this->mergeComments([$source->comments ?? [], $splitCombination->comments ?? []]);
        $source->updated_at = $source->updated_at->max($splitCombination->updated_at);
        $source->timestamps = false;
        $source->save();
        $source->timestamps = true;

        $splitCombination->delete();

        return $source;
    }

    /**
     * When combinations are joined and stay handled, the retention period runs from the most recent handling.
     */
    private function latestHandledAt(CombinedCrashReport ...$combinedCrashReports): Carbon
    {
        return collect($combinedCrashReports)->pluck('handled_at')->filter()->max() ?? now();
    }

    /**
     * @param  list<array<int, array<string, mixed>|object>>  $commentLists
     * @return list<array<string, mixed>>
     */
    private function mergeComments(array $commentLists): array
    {
        return collect($commentLists)
            ->flatten(1)
            ->map(static fn (array|object $comment): array => (array) $comment)
            ->unique('id')
            ->sortBy('id')
            ->values()
            ->all();
    }

    /**
     * Mark a combined report as handled, remembering the highest version it was handled for.
     */
    public function setHandled(CombinedCrashReport $combinedCrashReport, bool $handled): void
    {
        $combinedCrashReport->loadMissing('crashReports');

        $combinedCrashReport->handled = $handled;
        $combinedCrashReport->handled_version = $handled
            ? $this->highestVersion($combinedCrashReport->allOccurrences()->pluck('version'))
            : null;

        $combinedCrashReport->timestamps = false;
        $combinedCrashReport->save();
        $combinedCrashReport->timestamps = true;
    }

    public function combineHashFor(string $trace, string $traceHash): string
    {
        $combinablePrefix = $this->combinablePrefix($trace);

        if ($combinablePrefix === null) {
            return hash('sha256', 'standalone:'.$traceHash);
        }

        return hash('sha256', 'combined:'.implode("\n", $combinablePrefix));
    }

    /**
     * The trace lines before the first Wynntils mixin frame, or null when the trace cannot be combined.
     *
     * @return list<string>|null
     */
    public function combinablePrefix(string $trace): ?array
    {
        $prefix = [];

        foreach ($this->splitLines($trace) as $line) {
            if (preg_match(self::MIXIN_LINE_PATTERN, $line)) {
                return $prefix === [] ? null : $prefix;
            }

            $prefix[] = $line;
        }

        return null;
    }

    /**
     * The number of leading trace lines shared by every given trace. Zero when there is nothing to compare.
     *
     * @param  Collection<int, string>  $traces
     */
    public function sharedLineCount(Collection $traces): int
    {
        if ($traces->count() < 2) {
            return 0;
        }

        $splitTraces = $traces->map(fn (string $trace): array => $this->splitLines($trace))->values();
        $shortestLength = $splitTraces->min(static fn (array $lines): int => count($lines));

        for ($index = 0; $index < $shortestLength; $index++) {
            $line = $splitTraces[0][$index];

            foreach ($splitTraces as $lines) {
                if ($lines[$index] !== $line) {
                    return $index;
                }
            }
        }

        return $shortestLength;
    }

    /**
     * @return list<string>
     */
    public function splitLines(string $trace): array
    {
        return array_map(rtrim(...), preg_split('/\r\n|\r|\n/', rtrim($trace)));
    }

    public function extractVersion(?string $rawVersion): ?string
    {
        if ($rawVersion === null || ! preg_match(self::VERSION_PATTERN, $rawVersion, $matches)) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Whether the candidate version is newer than the baseline. Unparseable candidates are never considered newer.
     */
    public function isNewerVersion(?string $candidateVersion, ?string $baselineVersion): bool
    {
        $candidate = $this->extractVersion($candidateVersion);

        if ($candidate === null) {
            return false;
        }

        $baseline = $this->extractVersion($baselineVersion);

        if ($baseline === null) {
            return true;
        }

        return version_compare($candidate, $baseline, '>');
    }

    /**
     * @param  iterable<int, string|null>  $versions
     */
    public function highestVersion(iterable $versions): ?string
    {
        $highest = null;

        foreach ($versions as $version) {
            $parsed = $this->extractVersion($version);

            if ($parsed !== null && ($highest === null || version_compare($parsed, $highest, '>'))) {
                $highest = $parsed;
            }
        }

        return $highest;
    }

    /**
     * Every mod version that has reported a crash, newest first.
     *
     * @return list<string>
     */
    public function availableVersions(): array
    {
        return Cache::remember('crash-reports:versions', now()->addMinutes(10), static function (): array {
            return CrashReport::query()
                ->crossJoin(DB::raw('jsonb_array_elements(crash_reports.occurrences) as occurrence'))
                ->selectRaw("distinct substring(occurrence->>'version' from '^v?([0-9]+\\.[0-9]+\\.[0-9]+(-[0-9A-Za-z.-]+)?)') as version")
                ->toBase()
                ->pluck('version')
                ->filter()
                ->sort(static fn (string $first, string $second): int => version_compare($second, $first))
                ->values()
                ->all();
        });
    }

    public function isValidVersion(string $version): bool
    {
        return (bool) preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.\-]+)?$/', $version);
    }

    /**
     * @param  iterable<int, string|null>  $versions
     * @return array{lowest: string|null, highest: string|null}
     */
    public function versionRange(iterable $versions): array
    {
        $parsedVersions = collect($versions)
            ->map(fn (?string $version): ?string => $this->extractVersion($version))
            ->filter()
            ->sort(static fn (string $first, string $second): int => version_compare($first, $second))
            ->values();

        return [
            'lowest' => $parsedVersions->first(),
            'highest' => $parsedVersions->last(),
        ];
    }

    /**
     * Recalculate the combination of every coalesced report, e.g. after the combining rule changed.
     *
     * A combination is handled only when every coalesced report in it came from a handled combination
     * (or, for reports that were never combined, was itself handled). Comments of the previous combinations are kept.
     * Manual groupings survive: split-off reports stay in their combination and merged combinations stay merged.
     *
     * @return array{reports: int, combinations: int, combined: int, removed: int}
     */
    public function regroupAll(): array
    {
        $previousCombinations = CombinedCrashReport::query()->get()->keyBy('id');

        /** @var array<string, string> $mergedHashTargets */
        $mergedHashTargets = [];

        foreach ($previousCombinations as $previousCombination) {
            foreach ($previousCombination->merged_combine_hashes ?? [] as $mergedHash) {
                $mergedHashTargets[$mergedHash] = $previousCombination->combine_hash;
            }
        }

        /** @var array<string, list<array{id: int, previous_id: int|null, handled: bool, highest_version: string|null, comments: list<array<string, mixed>>, created_at: Carbon|null, updated_at: Carbon|null}>> $groups */
        $groups = [];

        CrashReport::query()
            ->select(['id', 'trace_hash', 'trace', 'occurrences', 'comments', 'handled', 'combined_crash_report_id', 'manually_grouped', 'created_at', 'updated_at'])
            ->lazyById(500)
            ->each(function (CrashReport $crashReport) use (&$groups, $previousCombinations, $mergedHashTargets): void {
                $manualCombination = $crashReport->manually_grouped ? $previousCombinations->get($crashReport->combined_crash_report_id) : null;
                $combineHash = $this->combineHashFor($crashReport->trace, $crashReport->trace_hash);
                $groupHash = $manualCombination?->combine_hash ?? $mergedHashTargets[$combineHash] ?? $combineHash;

                $groups[$groupHash][] = [
                    'id' => $crashReport->id,
                    'previous_id' => $crashReport->combined_crash_report_id,
                    'handled' => (bool) $crashReport->handled,
                    'highest_version' => $this->highestVersion(
                        collect($crashReport->occurrences ?? [])->map(static fn (array|object $occurrence): ?string => ((array) $occurrence)['version'] ?? null)
                    ),
                    'comments' => array_map(static fn (array|object $comment): array => (array) $comment, $crashReport->comments ?? []),
                    'created_at' => $crashReport->created_at,
                    'updated_at' => $crashReport->updated_at,
                ];
            });

        return DB::transaction(function () use ($groups, $previousCombinations): array {
            $usedCombinationIds = [];

            foreach ($groups as $combineHash => $members) {
                $combinedCrashReport = CombinedCrashReport::query()->firstOrNew(['combine_hash' => $combineHash]);

                $sources = collect($members)->map(static function (array $member) use ($previousCombinations): array {
                    $previous = $member['previous_id'] !== null ? $previousCombinations->get($member['previous_id']) : null;

                    if ($previous !== null) {
                        return ['handled' => $previous->handled, 'version' => $previous->handled_version, 'comments' => $previous->comments ?? []];
                    }

                    return ['handled' => $member['handled'], 'version' => $member['handled'] ? $member['highest_version'] : null, 'comments' => $member['comments']];
                });

                $isHandled = $sources->every(static fn (array $source): bool => $source['handled']);

                $combinedCrashReport->handled = $isHandled;
                $combinedCrashReport->handled_version = $isHandled ? $this->highestVersion($sources->pluck('version')) : null;
                $combinedCrashReport->comments = $sources
                    ->flatMap(static fn (array $source): array => array_map(static fn (array|object $comment): array => (array) $comment, $source['comments']))
                    ->unique('id')
                    ->sortBy('id')
                    ->values()
                    ->all();
                $combinedCrashReport->created_at = collect($members)->pluck('created_at')->filter()->min() ?? now();
                $combinedCrashReport->updated_at = collect($members)->pluck('updated_at')->filter()->max() ?? now();
                $combinedCrashReport->timestamps = false;
                $combinedCrashReport->save();

                collect($members)->pluck('id')->chunk(1000)->each(static function (Collection $ids) use ($combinedCrashReport): void {
                    CrashReport::query()->whereKey($ids->all())->toBase()->update(['combined_crash_report_id' => $combinedCrashReport->id]);
                });

                $usedCombinationIds[] = $combinedCrashReport->id;
            }

            $removed = CombinedCrashReport::query()->whereKeyNot($usedCombinationIds)->delete();

            return [
                'reports' => collect($groups)->sum(static fn (array $members): int => count($members)),
                'combinations' => count($groups),
                'combined' => collect($groups)->filter(static fn (array $members): bool => count($members) > 1)->count(),
                'removed' => $removed,
            ];
        });
    }
}
