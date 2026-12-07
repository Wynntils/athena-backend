<?php

use App\Models\CombinedCrashReport;
use App\Models\CrashReport;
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
