<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Services\CheckResult;
use App\Services\SiteChecker;
use Illuminate\Console\Command;

class CheckSites extends Command
{
    protected $signature = 'monitor:check {site?* : Only check these site IDs}';

    protected $description = 'Run one uptime check round for every monitored site';

    public function handle(SiteChecker $checker): int
    {
        @set_time_limit(0);

        $sites = Site::monitored()
            ->when($this->argument('site'), fn ($q, $ids) => $q->whereIn('id', $ids))
            ->orderBy('name')
            ->get();

        if ($sites->isEmpty()) {
            $this->info('No monitored sites to check.');

            return self::SUCCESS;
        }

        $started = microtime(true);
        $results = $checker->check($sites);

        $up = $results->filter(fn (CheckResult $r) => $r->isUp)->count();

        if ($this->output->isVerbose()) {
            $this->table(['Site', 'Up', 'Code', 'ms', 'Error'], $sites->map(fn (Site $s) => [
                $s->name,
                $results[$s->id]->isUp ? 'yes' : 'NO',
                $results[$s->id]->statusCode,
                $results[$s->id]->responseTimeMs,
                $results[$s->id]->error,
            ]));
        }

        $this->info(sprintf('Checked %d sites in %.1fs: %d up, %d failing.', $sites->count(), microtime(true) - $started, $up, $results->count() - $up));

        return self::SUCCESS;
    }
}
