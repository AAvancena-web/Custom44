<?php

namespace App\Console\Commands;

use App\Services\AlertService;
use Illuminate\Console\Command;

class SendDailySummary extends Command
{
    protected $signature = 'monitor:summary';

    protected $description = 'Email the daily summary to everyone who receives alerts';

    public function handle(AlertService $alerts): int
    {
        if (! $alerts->dailySummary()) {
            $this->error('Summary not sent: no recipients, or the mail server refused it. See storage/logs/laravel.log.');

            return self::FAILURE;
        }

        $this->info('Daily summary sent to '.implode(', ', $alerts->recipients()).'.');

        return self::SUCCESS;
    }
}
