<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Services\SslChecker;
use Illuminate\Console\Command;

class CheckSsl extends Command
{
    protected $signature = 'monitor:ssl {site?* : Only check these site IDs}';

    protected $description = 'Read SSL certificate expiry dates and warn about ones expiring soon';

    public function handle(SslChecker $checker): int
    {
        @set_time_limit(0);

        $sites = Site::monitored()
            ->when($this->argument('site'), fn ($q, $ids) => $q->whereIn('id', $ids))
            ->orderBy('name')
            ->get();

        $checker->check($sites);

        $failed = $sites->filter(fn (Site $s) => $s->ssl_error)->count();
        $this->info("Read {$sites->count()} certificates ({$failed} could not be read).");

        return self::SUCCESS;
    }
}
