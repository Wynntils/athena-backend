<?php

namespace App\Console\Commands;

use App\Services\CrashReportCombiner;
use Illuminate\Console\Command;

class CombineCrashReports extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'crash-reports:combine';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Recalculate which coalesced crash reports are combined, e.g. after the combining rule changed';

    /**
     * Execute the console command.
     */
    public function handle(CrashReportCombiner $crashReportCombiner): int
    {
        $this->info('Combining crash reports...');

        $result = $crashReportCombiner->regroupAll();

        $this->table(
            ['Coalesced reports', 'Combinations', 'With 2+ reports', 'Removed combinations'],
            [[$result['reports'], $result['combinations'], $result['combined'], $result['removed']]],
        );

        return self::SUCCESS;
    }
}
