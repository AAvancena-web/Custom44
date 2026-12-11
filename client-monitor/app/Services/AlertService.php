<?php

namespace App\Services;

use App\Mail\DailySummaryMail;
use App\Mail\SiteDownMail;
use App\Mail\SiteRecoveredMail;
use App\Mail\SslExpiringMail;
use App\Models\Site;
use App\Models\User;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends alert emails synchronously (shared hosting has no queue worker).
 * A mail failure is logged and never stops the checks.
 */
class AlertService
{
    /** @return list<string> */
    public function recipients(): array
    {
        return User::receivingAlerts()->pluck('email')
            ->merge(config('monitor.alert_emails'))
            ->map(fn ($email) => strtolower(trim($email)))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values()
            ->all();
    }

    public function siteDown(Site $site): bool
    {
        return $this->send(new SiteDownMail($site));
    }

    public function siteRecovered(Site $site, Carbon $downSince): bool
    {
        return $this->send(new SiteRecoveredMail($site, $downSince));
    }

    /** @param Collection<int, Site> $sites */
    public function sslExpiring(Collection $sites): bool
    {
        return $this->send(new SslExpiringMail($sites));
    }

    public function dailySummary(): bool
    {
        return $this->send(new DailySummaryMail);
    }

    private function send(Mailable $mail): bool
    {
        $to = $this->recipients();

        if ($to === []) {
            Log::warning('Monitor: no alert recipients. Switch on "Receives alerts" for a user or set ALERT_EMAILS.', ['mail' => $mail::class]);

            return false;
        }

        try {
            // Recipients are BCC'd so team addresses are not shared with each other.
            Mail::to($to[0])->bcc(array_slice($to, 1))->send($mail);

            return true;
        } catch (Throwable $e) {
            Log::error('Monitor: could not send alert email: '.$e->getMessage(), ['mail' => $mail::class]);

            return false;
        }
    }
}
