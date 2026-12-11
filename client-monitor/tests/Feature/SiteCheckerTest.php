<?php

namespace Tests\Feature;

use App\Enums\SiteStatus;
use App\Mail\SiteDownMail;
use App\Mail\SiteRecoveredMail;
use App\Models\Site;
use App\Models\User;
use App\Services\SiteChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SiteCheckerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        User::factory()->receivesAlerts()->create(['email' => 'team@agency.test']);
    }

    private function check(Site ...$sites)
    {
        return app(SiteChecker::class)->check($sites);
    }

    public function test_a_responding_site_is_marked_up_and_the_check_is_recorded(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $site = Site::factory()->create();

        $this->check($site);

        $site->refresh();
        $this->assertSame(SiteStatus::Up, $site->status);
        $this->assertSame(200, $site->last_status_code);
        $this->assertNotNull($site->last_checked_at);
        $this->assertDatabaseHas('site_checks', ['site_id' => $site->id, 'is_up' => true, 'status_code' => 200]);
    }

    public function test_requests_send_a_browser_user_agent(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $this->check(Site::factory()->create());

        Http::assertSent(fn (Request $r) => str_contains($r->header('User-Agent')[0] ?? '', 'Mozilla/5.0'));
    }

    #[DataProvider('upCodes')]
    public function test_codes_that_mean_the_server_answered_count_as_up(int $code): void
    {
        Http::fake(['*' => Http::response('', $code)]);
        $site = Site::factory()->create();

        $this->check($site);

        $this->assertSame(SiteStatus::Up, $site->refresh()->status);
    }

    public static function upCodes(): array
    {
        return [[200], [204], [301], [302], [401], [403], [429]];
    }

    #[DataProvider('downCodes')]
    public function test_error_codes_count_as_failures(int $code): void
    {
        Http::fake(['*' => Http::response('', $code)]);
        $site = Site::factory()->create();

        $this->check($site);

        $site->refresh();
        $this->assertSame(1, $site->consecutive_failures);
        $this->assertStringContainsString((string) $code, $site->last_error);
    }

    public static function downCodes(): array
    {
        return [[404], [500], [503]];
    }

    public function test_a_failed_site_is_retried_once_in_the_same_round(): void
    {
        Http::fake(['*' => Http::sequence()->push('', 500)->push('ok', 200)]);
        $site = Site::factory()->create();

        $this->check($site);

        Http::assertSentCount(2);
        $site->refresh();
        $this->assertSame(SiteStatus::Up, $site->status);
        $this->assertSame(0, $site->consecutive_failures);
        $this->assertSame(1, $site->checks()->count(), 'One history row per round');
    }

    public function test_a_site_is_marked_down_only_after_two_failed_rounds_and_alerts_once(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $site = Site::factory()->create();
        $site->forceFill(['status' => SiteStatus::Up])->save();

        $this->check($site);
        $this->assertSame(SiteStatus::Up, $site->refresh()->status, 'One failed round is not enough');
        Mail::assertNothingSent();

        $this->check($site);
        $site->refresh();
        $this->assertSame(SiteStatus::Down, $site->status);
        $this->assertNotNull($site->down_since);
        Mail::assertSent(SiteDownMail::class, fn (SiteDownMail $m) => $m->hasTo('team@agency.test') && $m->site->is($site));

        $this->check($site);
        Mail::assertSent(SiteDownMail::class, 1);
    }

    public function test_the_failure_threshold_is_configurable(): void
    {
        config(['monitor.failures_before_down' => 3]);
        Http::fake(['*' => Http::response('', 500)]);
        $site = Site::factory()->create();

        $this->check($site);
        $this->check($site);
        $this->assertNotSame(SiteStatus::Down, $site->refresh()->status);

        $this->check($site);
        $this->assertSame(SiteStatus::Down, $site->refresh()->status);
    }

    public function test_recovery_sends_an_email_with_the_downtime(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        $site = Site::factory()->create();
        $site->forceFill([
            'status' => SiteStatus::Down,
            'down_since' => now()->subMinutes(47),
            'consecutive_failures' => 9,
        ])->save();

        $this->check($site);

        $site->refresh();
        $this->assertSame(SiteStatus::Up, $site->status);
        $this->assertNull($site->down_since);
        $this->assertSame(0, $site->consecutive_failures);
        Mail::assertSent(SiteRecoveredMail::class, fn (SiteRecoveredMail $m) => str_contains($m->downtime, '47 minutes'));
    }

    public function test_connection_errors_are_failures_with_a_readable_message(): void
    {
        Http::fake(['*' => Http::failedConnection('cURL error 28: Operation timed out after 20001 milliseconds with 0 bytes received (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for https://x.com.au/')]);
        $site = Site::factory()->create();

        $this->check($site);

        $site->refresh();
        $this->assertSame(1, $site->consecutive_failures);
        $this->assertStringStartsWith('Timed out.', $site->last_error);
        $this->assertStringNotContainsString('curl.haxx.se', $site->last_error);
    }

    public function test_a_round_where_every_site_fails_to_connect_is_ignored(): void
    {
        Http::fake(['*' => Http::failedConnection('cURL error 6: Could not resolve host')]);
        $sites = Site::factory()->count(6)->create();

        app(SiteChecker::class)->check($sites);

        $this->assertDatabaseCount('site_checks', 0);
        $this->assertSame(0, Site::where('consecutive_failures', '>', 0)->count());
    }

    public function test_many_sites_are_checked_in_concurrent_batches(): void
    {
        Http::fake(fn (Request $r) => str_contains($r->url(), 'broken')
            ? Http::response('', 500)
            : Http::response('ok', 200));

        $sites = Site::factory()->count(23)->create();
        $broken = Site::factory()->create(['url' => 'https://broken.com.au']);

        app(SiteChecker::class)->check($sites->push($broken));

        Http::assertSentCount(25); // 24 sites + 1 retry
        $this->assertSame(23, Site::where('status', SiteStatus::Up)->count());
        $this->assertSame(1, $broken->refresh()->consecutive_failures);
    }

    public function test_paused_sites_and_sites_without_a_website_are_skipped(): void
    {
        Http::fake();
        $paused = Site::factory()->paused()->create();
        $none = Site::factory()->withoutWebsite()->create();

        $this->check($paused, $none);

        Http::assertNothingSent();
        $this->assertSame(SiteStatus::Paused, $paused->refresh()->status);
        $this->assertSame(SiteStatus::NoWebsite, $none->refresh()->status);
    }

    public function test_the_check_command_runs_a_round(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        Site::factory()->count(3)->create();
        Site::factory()->paused()->create();

        $this->artisan('monitor:check')
            ->expectsOutputToContain('Checked 3 sites')
            ->assertSuccessful();

        $this->assertDatabaseCount('site_checks', 3);
    }
}
