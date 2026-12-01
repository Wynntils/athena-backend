<?php

namespace App\Console\Commands;

use App\Services\CrashReportSpikeDetector;
use Illuminate\Console\Command;

class DetectCrashReportSpikes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'crash-reports:detect-spikes';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Alert Discord about unhandled crash reports that are occurring far more often than usual';

    /**
     * Execute the console command.
     */
    public function handle(CrashReportSpikeDetector $crashReportSpikeDetector): int
    {
        $spikes = $crashReportSpikeDetector->detectAndAlert();

        if ($spikes === []) {
            $this->info('No spiking crash reports.');

            return self::SUCCESS;
        }

        $this->table(
            ['Combination', 'Last 24 hours', 'Baseline daily average'],
            array_map(static fn (array $spike): array => ['#'.$spike['id'], $spike['recent'], round($spike['baseline'], 1)], $spikes),
        );

        return self::SUCCESS;
    }
}
