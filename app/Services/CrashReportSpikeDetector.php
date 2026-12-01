<?php

namespace App\Services;

use App\Models\CombinedCrashReport;

/**
 * Finds unhandled combined crash reports whose last 24 hours are well above their usual daily rate.
 */
class CrashReportSpikeDetector
{
    public function __construct(private readonly CrashReportAlerter $crashReportAlerter) {}

    /**
     * Alert on every spiking combination that has not been alerted on within the cooldown.
     *
     * @return list<array{id: int, recent: int, baseline: float}>
     */
    public function detectAndAlert(): array
    {
        $minimumOccurrences = (int) config('athena.crash_reports.spike.min_occurrences');
        $multiplier = (float) config('athena.crash_reports.spike.multiplier');
        $baselineDays = (int) config('athena.crash_reports.spike.baseline_days');
        $cooldownHours = (int) config('athena.crash_reports.spike.cooldown_hours');

        $now = now();
        $recentStart = $now->copy()->subDay();
        $baselineStart = $recentStart->copy()->subDays($baselineDays);
        $spikes = [];

        CombinedCrashReport::query()
            ->unhandled()
            ->notMuted()
            ->where('updated_at', '>=', $recentStart)
            ->where(static function ($query) use ($now, $cooldownHours): void {
                $query->whereNull('spike_alerted_at')
                    ->orWhere('spike_alerted_at', '<', $now->copy()->subHours($cooldownHours));
            })
            ->with('crashReports')
            ->lazyById(100)
            ->each(function (CombinedCrashReport $combinedCrashReport) use ($now, $recentStart, $baselineStart, $baselineDays, $minimumOccurrences, $multiplier, &$spikes): void {
                $recentCount = $combinedCrashReport->countOccurrencesBetween($recentStart, $now);
                $baselineDailyAverage = $combinedCrashReport->countOccurrencesBetween($baselineStart, $recentStart) / max(1, $baselineDays);

                if ($recentCount < $minimumOccurrences || $recentCount < $multiplier * max(1.0, $baselineDailyAverage)) {
                    return;
                }

                $this->crashReportAlerter->sendSpikeAlert($combinedCrashReport, $recentCount, $baselineDailyAverage);

                $combinedCrashReport->spike_alerted_at = $now;
                $combinedCrashReport->timestamps = false;
                $combinedCrashReport->save();

                $spikes[] = ['id' => $combinedCrashReport->id, 'recent' => $recentCount, 'baseline' => $baselineDailyAverage];
            });

        return $spikes;
    }
}
