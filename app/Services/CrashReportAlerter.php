<?php

namespace App\Services;

use App\Http\Libraries\Notifications;
use App\Models\CombinedCrashReport;
use App\Models\CrashReport;
use DiscordWebhook\EmbedColor;

/**
 * Posts crash report alerts to the Discord crash webhook. Alerts are only sent in production, and never for muted combinations.
 */
class CrashReportAlerter
{
    public function sendRegressionAlert(
        CombinedCrashReport $combinedCrashReport,
        CrashReport $crashReport,
        bool $isNewCoalescedReport,
        ?string $version,
        ?string $previousHandledVersion,
    ): void {
        if (! $this->shouldSend($combinedCrashReport)) {
            return;
        }

        $reason = $isNewCoalescedReport
            ? 'A new variant of this crash was reported'
            : sprintf('Crashed again on `%s`', $version ?: 'an unknown version');

        Notifications::crash(
            title: sprintf('Crash report #%d regressed', $combinedCrashReport->id),
            description: sprintf(
                "**[%s](%s)**\n%s after being handled up to `%s`.\n```%s```",
                $crashReport->getTitle(),
                route('crash.combined.view', ['combinedCrashReport' => $combinedCrashReport, 'report' => $crashReport->trace_hash]),
                $reason,
                $previousHandledVersion !== null ? 'v'.$previousHandledVersion : 'an unknown version',
                str($crashReport->trace)->limit(500)->toString(),
            ),
            color: EmbedColor::ORANGE,
        );
    }

    public function sendSpikeAlert(CombinedCrashReport $combinedCrashReport, int $recentCount, float $baselineDailyAverage): void
    {
        if (! $this->shouldSend($combinedCrashReport)) {
            return;
        }

        $representativeCrashReport = $combinedCrashReport->getRepresentativeCrashReport();

        Notifications::crash(
            title: sprintf('Crash report #%d is spiking', $combinedCrashReport->id),
            description: sprintf(
                "**[%s](%s)**\n%s in the last 24 hours, against a daily average of %s over the previous %d days.\n```%s```",
                $representativeCrashReport?->getTitle() ?? 'Crash report #'.$combinedCrashReport->id,
                route('crash.combined.view', ['combinedCrashReport' => $combinedCrashReport]),
                trans_choice('{1} :count occurrence|[2,*] :count occurrences', $recentCount),
                rtrim(rtrim(number_format($baselineDailyAverage, 1), '0'), '.'),
                config('athena.crash_reports.spike.baseline_days'),
                str($representativeCrashReport?->trace ?? '')->limit(500)->toString(),
            ),
            color: EmbedColor::GOLD,
        );
    }

    /**
     * Muted combinations never alert.
     */
    public function shouldSend(CombinedCrashReport $combinedCrashReport): bool
    {
        return app()->environment('production') && ! $combinedCrashReport->fresh()?->isMuted();
    }
}
