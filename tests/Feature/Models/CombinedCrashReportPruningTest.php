<?php

use App\Models\CombinedCrashReport;
use App\Models\CrashReport;
use App\Models\CrashReportAction;
use App\Services\CrashReportCombiner;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('stamps handled_at when handled, keeps it on later saves and clears it when unhandled', function () {
    $combinedCrashReport = CombinedCrashReport::factory()->create();
    expect($combinedCrashReport->handled_at)->toBeNull();

    $this->travelTo('2026-01-01 12:00:00');
    $combinedCrashReport->update(['handled' => true]);
    expect($combinedCrashReport->handled_at->toDateTimeString())->toBe('2026-01-01 12:00:00');

    $this->travelTo('2026-01-05 12:00:00');
    $combinedCrashReport->refresh()->update(['handled' => true, 'handled_version' => '1.0.1']);
    expect($combinedCrashReport->handled_at->toDateTimeString())->toBe('2026-01-01 12:00:00');

    $combinedCrashReport->update(['handled' => false]);
    expect($combinedCrashReport->handled_at)->toBeNull();
});

it('prunes reports handled over 30 days ago with their coalesced reports', function () {
    $this->travelTo('2026-01-01 12:00:00');
    $expired = CombinedCrashReport::factory()->handled()->create();
    $expiredCrashReport = CrashReport::factory()->create(['combined_crash_report_id' => $expired->id]);
    $unhandled = CombinedCrashReport::factory()->create();

    $this->travelTo('2026-01-02 12:00:00');
    $recent = CombinedCrashReport::factory()->handled()->create();

    $this->travelTo('2026-01-31 13:00:00');
    $this->artisan('model:prune', ['--model' => CombinedCrashReport::class])->assertSuccessful();

    expect(CombinedCrashReport::query()->pluck('id')->sort()->values()->all())->toBe([$unhandled->id, $recent->id])
        ->and(CrashReport::query()->whereKey($expiredCrashReport->id)->exists())->toBeFalse();
});

it('keeps a handled report that still receives occurrences from handled versions', function () {
    $this->travelTo('2026-01-01 12:00:00');
    $active = CombinedCrashReport::factory()->handled('1.0.0')->create();
    $crashReport = CrashReport::factory()->create([
        'combined_crash_report_id' => $active->id,
        'manually_grouped' => true,
        'occurrences' => [],
    ]);

    $this->travelTo('2026-01-20 12:00:00');
    app(CrashReportCombiner::class)->attach($crashReport, 'v1.0.0');

    $this->travelTo('2026-02-15 12:00:00');
    $this->artisan('model:prune', ['--model' => CombinedCrashReport::class])->assertSuccessful();

    expect($active->fresh())->not->toBeNull()
        ->and($active->fresh()->handled)->toBeTrue()
        ->and(CrashReport::query()->whereKey($crashReport->id)->exists())->toBeTrue();
});

it('never prunes an unhandled report with a stale handled_at', function () {
    $this->travelTo('2026-01-01 12:00:00');
    $unhandled = CombinedCrashReport::factory()->create();
    CombinedCrashReport::query()->whereKey($unhandled->id)->update(['handled_at' => now()]);

    $this->travelTo('2026-03-01 12:00:00');
    $this->artisan('model:prune', ['--model' => CombinedCrashReport::class])->assertSuccessful();

    expect($unhandled->fresh())->not->toBeNull();
});

it('keeps the later handled_at when merging two handled reports', function () {
    $this->travelTo('2026-01-01 12:00:00');
    $target = CombinedCrashReport::factory()->handled()->create();

    $this->travelTo('2026-01-10 12:00:00');
    $source = CombinedCrashReport::factory()->handled()->create();

    $this->travelTo('2026-01-15 12:00:00');
    app(CrashReportCombiner::class)->merge($source, $target);

    expect($target->fresh()->handled_at->toDateTimeString())->toBe('2026-01-10 12:00:00');
});

it('restores the original handled_at when a merge is undone', function () {
    $this->travelTo('2026-01-01 12:00:00');
    $target = CombinedCrashReport::factory()->handled()->create();

    $this->travelTo('2026-01-10 12:00:00');
    $source = CombinedCrashReport::factory()->handled()->create();

    $this->travelTo('2026-01-15 12:00:00');
    $combiner = app(CrashReportCombiner::class);
    $restoredSource = $combiner->undo($combiner->merge($source, $target));

    expect($restoredSource->fresh()->handled_at->toDateTimeString())->toBe('2026-01-10 12:00:00')
        ->and($target->fresh()->handled_at->toDateTimeString())->toBe('2026-01-01 12:00:00');
});

it('keeps handled_at when splitting a handled report', function () {
    $this->travelTo('2026-01-01 12:00:00');
    $source = CombinedCrashReport::factory()->handled()->create();
    $crashReport = CrashReport::factory()->create(['combined_crash_report_id' => $source->id, 'occurrences' => []]);

    $this->travelTo('2026-01-15 12:00:00');
    $action = app(CrashReportCombiner::class)->split($source, CrashReport::query()->whereKey($crashReport->id)->get());

    expect(CombinedCrashReport::query()->find($action->payload['new_id'])->handled_at->toDateTimeString())->toBe('2026-01-01 12:00:00');
});

it('deletes the merge and split history of a pruned report', function () {
    $this->travelTo('2026-01-01 12:00:00');
    $combiner = app(CrashReportCombiner::class);
    $pruned = CombinedCrashReport::factory()->handled()->create();
    $mergedAway = CombinedCrashReport::factory()->handled()->create();
    $prunedCrashReport = CrashReport::factory()->create(['combined_crash_report_id' => $mergedAway->id, 'occurrences' => []]);
    $kept = CombinedCrashReport::factory()->create();
    $keptCrashReport = CrashReport::factory()->create(['combined_crash_report_id' => $kept->id, 'occurrences' => []]);

    $mergeAction = $combiner->merge($mergedAway, $pruned);
    $splitAction = $combiner->split($kept, CrashReport::query()->whereKey($keptCrashReport->id)->get());
    $actionOnPrunedCrashReport = CrashReportAction::factory()->create([
        'combination_ids' => [999998, 999999],
        'payload' => ['source_id' => 999998, 'new_id' => 999999, 'crash_report_ids' => [$prunedCrashReport->id], 'manually_grouped' => []],
    ]);

    $this->travelTo('2026-02-15 12:00:00');
    $this->artisan('model:prune', ['--model' => CombinedCrashReport::class])->assertSuccessful();

    expect($pruned->fresh())->toBeNull()
        ->and(CrashReportAction::query()->whereKey([$mergeAction->id, $actionOnPrunedCrashReport->id])->exists())->toBeFalse()
        ->and(CrashReportAction::query()->whereKey($splitAction->id)->exists())->toBeTrue();
});
