<?php

namespace App\Console\Commands;

use App\Services\FraudMonitoringService;
use Illuminate\Console\Command;

class ScanFraudSignals extends Command
{
    protected $signature = 'cinema:scan-fraud';

    protected $description = 'Identify configured suspicious activity signals';

    public function handle(FraudMonitoringService $fraud): int
    {
        $counts = $fraud->scan();
        $this->info('Fraud signal scan complete: '.json_encode($counts, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
