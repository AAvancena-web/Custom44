<?php

namespace App\Mail;

use App\Enums\SiteStatus;
use App\Models\Site;
use App\Services\MonitorStats;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DailySummaryMail extends Mailable
{
    public array $counts;

    public function __construct()
    {
        $this->counts = app(MonitorStats::class)->counts();
    }

    public function envelope(): Envelope
    {
        $date = now()->timezone(config('monitor.summary_timezone'))->format('D j M Y');

        return new Envelope(subject: "Daily website summary, {$date}: {$this->counts['up']} up, {$this->counts['down']} down");
    }

    public function content(): Content
    {
        $stats = app(MonitorStats::class);

        return new Content(markdown: 'mail.daily-summary', with: [
            'counts' => $this->counts,
            'uptime24h' => $stats->uptimePercent(1),
            'uptime30d' => $stats->uptimePercent(30),
            'avgResponse' => $stats->averageResponseMs(24),
            'downSites' => Site::where('status', SiteStatus::Down)->orderBy('down_since')->get(),
            'pendingSites' => Site::where('status', SiteStatus::Pending)->orderBy('name')->get(),
            'sslSites' => Site::sslExpiringSoon()->orderBy('ssl_expires_at')->get(),
            'slowSites' => $stats->slowestSites(10, 1),
            'slowThreshold' => config('monitor.slow_threshold_ms'),
            'dashboardLink' => url('/'),
        ]);
    }
}
