<?php

namespace Tests\Feature;

use App\Enums\SeoStatus;
use App\Enums\SiteStatus;
use App\Mail\DailySummaryMail;
use App\Mail\SiteDownMail;
use App\Models\Site;
use App\Models\SiteCheck;
use App\Models\User;
use App\Services\AlertService;
use App\Services\MonitorStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AlertsAndSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipients_are_users_with_alerts_on_plus_alert_emails(): void
    {
        User::factory()->receivesAlerts()->create(['email' => 'ops@agency.test']);
        User::factory()->create(['email' => 'quiet@agency.test']);
        config(['monitor.alert_emails' => ['Boss@Agency.test', 'ops@agency.test', 'not-an-email']]);

        $this->assertSame(['ops@agency.test', 'boss@agency.test'], app(AlertService::class)->recipients());
    }

    public function test_nothing_is_sent_without_recipients(): void
    {
        Mail::fake();

        $this->assertFalse(app(AlertService::class)->siteDown(Site::factory()->create()));
        Mail::assertNothingSent();
    }

    public function test_a_mail_server_failure_does_not_throw(): void
    {
        User::factory()->receivesAlerts()->create();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);

        $this->assertFalse(app(AlertService::class)->siteDown(Site::factory()->create()));
    }

    public function test_alert_emails_render(): void
    {
        $site = Site::factory()->create(['name' => 'Custom 44', 'contact_name' => 'Jo', 'contact_phone' => '0400 000 000']);
        $site->forceFill(['status' => SiteStatus::Down, 'down_since' => now()->subHour(), 'last_error' => 'Timed out.', 'consecutive_failures' => 2])->save();

        $html = (new SiteDownMail($site))->render();

        $this->assertStringContainsString('Custom 44 is down', $html);
        $this->assertStringContainsString('Timed out.', $html);
        $this->assertStringContainsString('0400 000 000', $html);
    }

    public function test_daily_summary_lists_down_sites_ssl_and_slowest_sites(): void
    {
        User::factory()->receivesAlerts()->create();
        $down = Site::factory()->create(['name' => 'Broken Plumbing']);
        $down->forceFill(['status' => SiteStatus::Down, 'down_since' => now()->subHours(3), 'last_error' => 'HTTP 500'])->save();
        $slow = Site::factory()->create(['name' => 'Slowpoke Turf']);
        $slow->forceFill(['status' => SiteStatus::Up, 'ssl_expires_at' => now()->addDays(4)])->save();
        SiteCheck::create(['site_id' => $slow->id, 'is_up' => true, 'status_code' => 200, 'response_time_ms' => 4200, 'checked_at' => now()->subHour()]);
        SiteCheck::create(['site_id' => $down->id, 'is_up' => false, 'checked_at' => now()->subHour()]);

        $mail = new DailySummaryMail;
        $html = $mail->render();

        $this->assertStringContainsString('1 up, 1 down', $mail->envelope()->subject);
        $this->assertStringContainsString('Broken Plumbing', $html);
        $this->assertStringContainsString('Slowpoke Turf', $html);
        $this->assertStringContainsString('4,200 ms', $html);
        $this->assertStringContainsString('50%', $html);

        Mail::fake();
        $this->artisan('monitor:summary')->assertSuccessful();
        Mail::assertSent(DailySummaryMail::class);
    }

    public function test_stats(): void
    {
        $a = Site::factory()->create(['seo_status' => SeoStatus::Optimised]);
        $a->forceFill(['status' => SiteStatus::Up])->save();
        Site::factory()->create();
        Site::factory()->withoutWebsite()->create();

        foreach ([true, true, true, false] as $up) {
            SiteCheck::create(['site_id' => $a->id, 'is_up' => $up, 'response_time_ms' => $up ? 300 : null, 'checked_at' => now()->subDays(2)]);
        }
        SiteCheck::create(['site_id' => $a->id, 'is_up' => false, 'checked_at' => now()->subDays(40)]);

        $stats = app(MonitorStats::class);
        $c = $stats->counts();

        $this->assertSame(3, $c['total']);
        $this->assertSame(1, $c['up']);
        $this->assertSame(1, $c['pending']);
        $this->assertSame(1, $c['no_website']);
        $this->assertSame(1, $c['seo_optimised']);
        $this->assertSame(75.0, $stats->uptimePercent(30));
        $this->assertSame(300, (int) $stats->slowestSites(10, 7)->first()->avg_response_ms);
    }

    public function test_history_older_than_90_days_is_pruned(): void
    {
        $site = Site::factory()->create();
        SiteCheck::create(['site_id' => $site->id, 'is_up' => true, 'checked_at' => now()->subDays(91)]);
        SiteCheck::create(['site_id' => $site->id, 'is_up' => true, 'checked_at' => now()->subDays(89)]);

        $this->artisan('model:prune', ['--model' => [SiteCheck::class]])->assertSuccessful();

        $this->assertDatabaseCount('site_checks', 1);
    }

    public function test_the_schedule_contains_every_job(): void
    {
        Artisan::call('schedule:list');
        $out = Artisan::output();

        $this->assertMatchesRegularExpression('#\*/5 \*\s+\* \* \*\s+php artisan monitor:check#', $out);
        $this->assertMatchesRegularExpression('#0\s+6,18 \* \* \*\s+php artisan monitor:ssl#', $out);
        $this->assertMatchesRegularExpression('#0\s+8\s+\* \* \*\s+php artisan monitor:summary#', $out);
        $this->assertStringContainsString('model:prune', $out);
    }
}
