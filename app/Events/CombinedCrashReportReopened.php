<?php

namespace App\Events;

use App\Models\CombinedCrashReport;
use App\Models\CrashReport;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A handled combined crash report regressed: a new coalesced report joined it, or a newer version crashed again.
 */
class CombinedCrashReportReopened
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public CombinedCrashReport $combinedCrashReport,
        public CrashReport $crashReport,
        public bool $isNewCoalescedReport,
        public ?string $version,
        public ?string $previousHandledVersion,
    ) {}
}
