<?php

use App\Models\SiteCheck;
use Illuminate\Support\Facades\Schedule;

/*
| Everything below runs from ONE cPanel cron job, every minute:
|   * * * * * /usr/local/bin/php /home/USER/monitor/artisan schedule:run >> /dev/null 2>&1
*/

$interval = max(1, min(60, (int) config('monitor.interval_minutes')));

// SSL certificate expiry, twice a day.
Schedule::command('monitor:ssl')
    ->twiceDaily(6, 18)
    ->timezone(config('monitor.summary_timezone'))
    ->withoutOverlapping(60);

// Daily summary email, 08:00 Asia/Manila by default.
Schedule::command('monitor:summary')
    ->dailyAt(config('monitor.summary_time'))
    ->timezone(config('monitor.summary_timezone'));

// Delete check history older than MONITOR_HISTORY_DAYS (default 90).
Schedule::command('model:prune', ['--model' => [SiteCheck::class]])
    ->dailyAt('02:30')
    ->timezone(config('monitor.summary_timezone'));

// Uptime checks (listed last so the summary above is not delayed by a slow round), every MONITOR_INTERVAL_MINUTES (default 5).
Schedule::command('monitor:check')
    ->cron($interval >= 60 ? '0 * * * *' : "*/{$interval} * * * *")
    ->withoutOverlapping(30);
