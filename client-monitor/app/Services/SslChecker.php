<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

class SslChecker
{
    public function __construct(
        private readonly SslCertificateFetcher $fetcher,
        private readonly AlertService $alerts,
    ) {}

    /**
     * Reads the certificate of every given site, then emails one warning
     * listing certificates that expire soon (once per certificate).
     *
     * @param  iterable<Site>  $sites
     */
    public function check(iterable $sites): void
    {
        $sites = collect($sites)->filter(fn (Site $site) => $site->is_active && filled($site->host()));

        foreach ($sites as $site) {
            $this->checkOne($site);
        }

        $this->warnAboutExpiring($sites);
    }

    public function checkOne(Site $site): void
    {
        try {
            $cert = $this->fetcher->fetch($site->host());

            $site->forceFill([
                'ssl_expires_at' => $cert['expires_at'],
                'ssl_issuer' => $cert['issuer'],
                'ssl_error' => null,
            ]);
        } catch (Throwable $e) {
            $site->forceFill([
                'ssl_expires_at' => null,
                'ssl_issuer' => null,
                'ssl_error' => Str::limit($e->getMessage(), 490),
            ]);
        }

        $site->ssl_checked_at = now();
        $site->save();
    }

    /** @param Collection<int, Site> $sites */
    private function warnAboutExpiring(Collection $sites): void
    {
        $limit = now()->addDays(config('monitor.ssl_warning_days'));

        $expiring = $sites
            ->filter(fn (Site $site) => $site->ssl_expires_at && $site->ssl_expires_at->lte($limit))
            // Warn once per certificate: a renewed certificate has a new expiry date.
            ->reject(fn (Site $site) => $site->ssl_warning_sent_for?->equalTo($site->ssl_expires_at))
            ->sortBy('ssl_expires_at')
            ->values();

        if ($expiring->isEmpty()) {
            return;
        }

        if ($this->alerts->sslExpiring($expiring)) {
            foreach ($expiring as $site) {
                $site->forceFill(['ssl_warning_sent_for' => $site->ssl_expires_at])->save();
            }
        }
    }
}
