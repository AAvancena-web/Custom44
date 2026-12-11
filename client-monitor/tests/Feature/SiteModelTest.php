<?php

namespace Tests\Feature;

use App\Enums\SiteStatus;
use App\Models\Site;
use Database\Seeders\SiteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_follows_url_and_monitoring_switch(): void
    {
        $site = Site::factory()->create();
        $this->assertSame(SiteStatus::Pending, $site->status);

        $site->update(['is_active' => false]);
        $this->assertSame(SiteStatus::Paused, $site->status);

        $site->update(['is_active' => true]);
        $this->assertSame(SiteStatus::Pending, $site->status);

        $site->update(['url' => '   ']);
        $this->assertSame(SiteStatus::NoWebsite, $site->status);
        $this->assertNull($site->url);
    }

    public function test_changing_the_url_resets_the_check_state(): void
    {
        $site = Site::factory()->create();
        $site->forceFill(['status' => SiteStatus::Down, 'down_since' => now(), 'consecutive_failures' => 4, 'last_status_code' => 500, 'ssl_expires_at' => now()])->save();

        $site->update(['url' => 'https://new-domain.com.au']);

        $this->assertSame(SiteStatus::Pending, $site->status);
        $this->assertSame(0, $site->consecutive_failures);
        $this->assertNull($site->down_since);
        $this->assertNull($site->last_status_code);
        $this->assertNull($site->ssl_expires_at);
    }

    public function test_editing_notes_keeps_the_current_status(): void
    {
        $site = Site::factory()->create();
        $site->forceFill(['status' => SiteStatus::Down, 'down_since' => now()])->save();

        $site->update(['notes' => 'Client is moving hosts']);

        $this->assertSame(SiteStatus::Down, $site->status);
        $this->assertNotNull($site->down_since);
    }

    public function test_seeder_imports_the_65_client_sites_and_is_safe_to_rerun(): void
    {
        $this->seed(SiteSeeder::class);
        $this->seed(SiteSeeder::class);

        $this->assertSame(65, Site::count());
        $this->assertSame(64, Site::where('status', SiteStatus::Pending)->count());
        $this->assertSame(SiteStatus::NoWebsite, Site::firstWhere('name', 'Shad Artisan Coatings')->status);
        $this->assertSame('http://kirraservices.com.au', Site::firstWhere('name', 'Kirra Services')->url);
        $this->assertSame('kurtspoolfencing.au', Site::firstWhere('name', "Kurt's Glass Pool Fencing")->host());
    }
}
