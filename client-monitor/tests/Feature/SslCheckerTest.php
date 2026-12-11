<?php

namespace Tests\Feature;

use App\Mail\SslExpiringMail;
use App\Models\Site;
use App\Models\User;
use App\Services\SslCertificateFetcher;
use App\Services\SslChecker;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class SslCheckerTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Carbon|string> host => expiry or error */
    private array $certs = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        User::factory()->receivesAlerts()->create();

        $this->app->instance(SslCertificateFetcher::class, new class($this->certs) extends SslCertificateFetcher
        {
            public function __construct(private array &$certs) {}

            public function fetch(string $host, int $port = 443): array
            {
                $cert = $this->certs[$host] ?? 'No SSL certificate found on port 443';

                if (is_string($cert)) {
                    throw new RuntimeException($cert);
                }

                return ['expires_at' => $cert, 'issuer' => "Let's Encrypt"];
            }
        });
    }

    public function test_it_stores_expiry_and_warns_once_per_certificate(): void
    {
        $soon = Site::factory()->create(['url' => 'https://soon.com.au/']);
        $fine = Site::factory()->create(['url' => 'https://fine.com.au']);
        $this->certs['soon.com.au'] = now()->addDays(5)->startOfSecond();
        $this->certs['fine.com.au'] = now()->addDays(80)->startOfSecond();

        app(SslChecker::class)->check(Site::all());

        $this->assertSame("Let's Encrypt", $soon->refresh()->ssl_issuer);
        $this->assertContains($soon->sslDaysLeft(), [4, 5]);
        Mail::assertSent(SslExpiringMail::class, fn (SslExpiringMail $m) => $m->sites->pluck('id')->all() === [$soon->id]);

        // Second run the same day: no repeat warning.
        app(SslChecker::class)->check(Site::all());
        Mail::assertSent(SslExpiringMail::class, 1);

        // Renewed, then close to expiry again later: a new certificate, so a new warning.
        $this->certs['soon.com.au'] = now()->addDays(3)->startOfSecond();
        app(SslChecker::class)->check(Site::all());
        Mail::assertSent(SslExpiringMail::class, 2);

        $this->assertNull($fine->refresh()->ssl_warning_sent_for);
    }

    public function test_an_unreadable_certificate_is_recorded_as_an_error(): void
    {
        $site = Site::factory()->create(['url' => 'http://kirra.com.au']);

        app(SslChecker::class)->check([$site]);

        $site->refresh();
        $this->assertNull($site->ssl_expires_at);
        $this->assertSame('No SSL certificate found on port 443', $site->ssl_error);
        $this->assertNotNull($site->ssl_checked_at);
        Mail::assertNothingSent();
    }

    public function test_the_command_skips_unmonitored_sites(): void
    {
        $this->certs['a.com.au'] = now()->addYear()->startOfSecond();
        Site::factory()->create(['url' => 'https://a.com.au']);
        $paused = Site::factory()->paused()->create();

        $this->artisan('monitor:ssl')->expectsOutputToContain('Read 1 certificates')->assertSuccessful();

        $this->assertNull($paused->refresh()->ssl_checked_at);
    }
}
