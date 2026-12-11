<?php

namespace App\Services;

use App\Enums\SiteStatus;
use App\Models\Site;
use App\Models\SiteCheck;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs one uptime "round" for a set of sites: every site is requested
 * concurrently (in batches), failures are retried once, then each site's
 * result is stored and status changes trigger alerts.
 */
class SiteChecker
{
    public function __construct(private readonly AlertService $alerts) {}

    /**
     * @param  iterable<Site>  $sites
     * @return Collection<int, CheckResult> keyed by site id
     */
    public function check(iterable $sites): Collection
    {
        /** @var Collection<int, Site> $sites */
        $sites = collect($sites)
            ->filter(fn (Site $site) => $site->is_active && filled($site->url))
            ->keyBy('id');

        if ($sites->isEmpty()) {
            return collect();
        }

        $results = $this->requestAll($sites);

        $failed = $sites->filter(fn (Site $site) => ! $results[$site->id]->isUp);

        if ($failed->isNotEmpty()) {
            if (($delay = config('monitor.retry_delay_seconds')) > 0) {
                sleep($delay);
            }

            foreach ($this->requestAll($failed) as $id => $retry) {
                $results[$id] = $retry;
            }
        }

        if ($this->looksLikeOurOwnOutage($results)) {
            Log::warning('Monitor: every site failed this round; assuming this server lost its connection. Round ignored.', [
                'sites' => $results->count(),
                'first_error' => $results->first()?->error,
            ]);

            return $results;
        }

        foreach ($sites as $id => $site) {
            $this->record($site, $results[$id]);
        }

        return $results;
    }

    /**
     * @param  Collection<int, Site>  $sites
     * @return Collection<int, CheckResult>
     */
    private function requestAll(Collection $sites): Collection
    {
        $results = collect();

        foreach ($sites->chunk(max(1, config('monitor.concurrency'))) as $batch) {
            $responses = Http::pool(fn (Pool $pool) => $batch->map(
                fn (Site $site) => $pool->as((string) $site->id)
                    ->withUserAgent(config('monitor.user_agent'))
                    ->withHeaders([
                        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                        'Accept-Language' => 'en-AU,en;q=0.9',
                        'Cache-Control' => 'no-cache',
                    ])
                    ->timeout(config('monitor.timeout_seconds'))
                    ->connectTimeout(config('monitor.connect_timeout_seconds'))
                    ->withOptions([
                        'allow_redirects' => ['max' => 10, 'track_redirects' => true],
                        'verify' => config('monitor.verify_ssl'),
                    ])
                    ->get($site->url)
            )->all());

            foreach ($batch as $site) {
                $results[$site->id] = $this->toResult($responses[(string) $site->id] ?? null);
            }
        }

        return $results;
    }

    private function toResult(mixed $response): CheckResult
    {
        if ($response instanceof Response) {
            $code = $response->status();
            $seconds = $response->transferStats?->getTransferTime();
            $timeMs = $seconds === null ? null : (int) round($seconds * 1000);
            $up = ($code >= 200 && $code < 400) || in_array($code, config('monitor.up_status_codes'), true);

            return new CheckResult(
                isUp: $up,
                statusCode: $code,
                responseTimeMs: $timeMs,
                error: $up ? null : 'HTTP '.$code.($response->reason() ? ' '.$response->reason() : ''),
            );
        }

        $message = $response instanceof Throwable ? $response->getMessage() : 'No response';

        return new CheckResult(isUp: false, error: self::friendlyError($message));
    }

    /** Turns raw cURL messages into something readable in an email. */
    public static function friendlyError(string $message): string
    {
        $message = preg_replace('/\s*\(see https?:\/\/curl\.[^)]*\)/', '', $message);
        $message = preg_replace('/\s+for https?:\/\/\S+$/', '', $message);

        $friendly = match (true) {
            str_contains($message, 'cURL error 6:') => 'Domain name does not resolve (DNS). ',
            str_contains($message, 'cURL error 7:') => 'Connection refused or server unreachable. ',
            str_contains($message, 'cURL error 28:') => 'Timed out. ',
            str_contains($message, 'cURL error 35:'), str_contains($message, 'cURL error 60:') => 'SSL certificate problem. ',
            str_contains($message, 'cURL error 47:') => 'Too many redirects. ',
            default => '',
        };

        return Str::limit($friendly.trim($message), 990);
    }

    /** @param Collection<int, CheckResult> $results */
    private function looksLikeOurOwnOutage(Collection $results): bool
    {
        $min = config('monitor.ignore_round_if_all_fail_min_sites');

        return $min > 0
            && $results->count() >= $min
            && $results->every(fn (CheckResult $r) => ! $r->isUp && $r->statusCode === null);
    }

    private function record(Site $site, CheckResult $result): void
    {
        $now = now();

        SiteCheck::create([
            'site_id' => $site->id,
            'is_up' => $result->isUp,
            'status_code' => $result->statusCode,
            'response_time_ms' => $result->responseTimeMs,
            'error' => $result->error,
            'checked_at' => $now,
        ]);

        $site->forceFill([
            'last_checked_at' => $now,
            'last_status_code' => $result->statusCode,
            'last_response_time_ms' => $result->responseTimeMs,
            'last_error' => $result->error,
        ]);

        if ($result->isUp) {
            $wasDown = $site->status === SiteStatus::Down;
            $downSince = $site->down_since;

            $site->consecutive_failures = 0;
            $site->first_failed_at = null;
            $site->setStatus(SiteStatus::Up);
            $site->save();

            if ($wasDown) {
                $this->alerts->siteRecovered($site, $downSince ?? $now);
            }

            return;
        }

        $site->consecutive_failures++;
        $site->first_failed_at ??= $now;

        $goesDown = $site->status !== SiteStatus::Down
            && $site->consecutive_failures >= config('monitor.failures_before_down');

        if ($goesDown) {
            $site->setStatus(SiteStatus::Down);
            $site->down_since = $site->first_failed_at;
        }

        $site->save();

        if ($goesDown) {
            $this->alerts->siteDown($site);
        }
    }
}
