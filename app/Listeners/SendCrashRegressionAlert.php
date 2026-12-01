<?php

namespace App\Listeners;

use App\Events\CombinedCrashReportReopened;
use App\Services\CrashReportAlerter;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendCrashRegressionAlert implements ShouldQueue
{
    public function __construct(public CrashReportAlerter $crashReportAlerter) {}

    public function handle(CombinedCrashReportReopened $event): void
    {
        $this->crashReportAlerter->sendRegressionAlert(
            $event->combinedCrashReport,
            $event->crashReport,
            $event->isNewCoalescedReport,
            $event->version,
            $event->previousHandledVersion,
        );
    }
}
