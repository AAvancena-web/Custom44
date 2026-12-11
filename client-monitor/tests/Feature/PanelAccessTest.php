<?php

namespace Tests\Feature;

use App\Enums\SeoStatus;
use App\Enums\SiteStatus;
use App\Enums\UserRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\SiteResource\Pages\CreateSite;
use App\Filament\Resources\SiteResource\Pages\EditSite;
use App\Filament\Resources\SiteResource\Pages\ListSites;
use App\Filament\Resources\SiteResource\Pages\ViewSite;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Widgets\SlowestSites;
use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\StatusBoard;
use App\Models\Site;
use App\Models\SiteCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class PanelAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_requires_a_login(): void
    {
        $site = Site::factory()->create();

        foreach (['/', '/sites', "/sites/{$site->id}", '/users'] as $path) {
            $this->get($path)->assertRedirect('/login');
        }

        $this->get('/login')->assertOk();
    }

    public function test_staff_can_use_the_dashboard_and_sites_but_not_users(): void
    {
        $staff = User::factory()->staff()->create();
        $site = Site::factory()->create();

        $this->actingAs($staff);
        $this->get('/')->assertOk()->assertSee('Air traffic control');
        $this->get('/sites')->assertOk();
        $this->get("/sites/{$site->id}")->assertOk();
        $this->get("/sites/{$site->id}/edit")->assertOk();
        $this->get('/sites/create')->assertForbidden();
        $this->get('/users')->assertForbidden();
    }

    public function test_admin_can_manage_users(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/users')->assertOk();

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'New Person',
                'email' => 'new@agency.test',
                'password' => 'secret-password',
                'role' => UserRole::Staff->value,
                'receives_alerts' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::firstWhere('email', 'new@agency.test');
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->assertTrue($user->receives_alerts);
        $this->assertSame(UserRole::Staff, $user->role);
    }

    public function test_admin_cannot_delete_themselves(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->create();
        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('delete', $admin)
            ->assertTableActionVisible('delete', $other);
    }

    public function test_staff_can_edit_seo_contacts_and_notes_but_not_the_url(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $site = Site::factory()->create(['url' => 'https://original.com.au']);

        Livewire::test(EditSite::class, ['record' => $site->getRouteKey()])
            ->assertFormFieldIsDisabled('url')
            ->assertFormFieldIsDisabled('name')
            ->assertFormFieldIsEnabled('contact_name')
            ->fillForm([
                'url' => 'https://hacked.com.au',
                'seo_status' => SeoStatus::InProgress->value,
                'contact_name' => 'Sam',
                'contact_email' => 'sam@client.test',
                'notes' => 'Prefers phone calls',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $site->refresh();
        $this->assertSame('https://original.com.au', $site->url);
        $this->assertSame(SeoStatus::InProgress, $site->seo_status);
        $this->assertSame('Sam', $site->contact_name);
        $this->assertSame('Prefers phone calls', $site->notes);
    }

    public function test_only_admins_can_delete_sites(): void
    {
        $site = Site::factory()->create();

        $this->actingAs(User::factory()->staff()->create());
        Livewire::test(ListSites::class)->assertTableActionHidden('delete', $site);

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ListSites::class)->callTableAction('delete', $site);
        $this->assertModelMissing($site);
    }

    public function test_admin_can_add_a_site_without_a_website(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateSite::class)
            ->fillForm(['name' => 'Brand New Client', 'url' => null, 'seo_status' => SeoStatus::NotReviewed->value])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(SiteStatus::NoWebsite, Site::firstWhere('name', 'Brand New Client')->status);
    }

    public function test_staff_can_run_check_now_from_the_table_and_the_site_page(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $this->actingAs(User::factory()->staff()->create());
        $site = Site::factory()->create();
        $other = Site::factory()->create();

        Livewire::test(ListSites::class)
            ->callTableAction('checkNow', $site)
            ->assertNotified();
        $this->assertSame(SiteStatus::Up, $site->refresh()->status);

        Livewire::test(ListSites::class)
            ->callTableBulkAction('checkNow', [$other])
            ->assertNotified();
        $this->assertSame(SiteStatus::Up, $other->refresh()->status);

        Livewire::test(ViewSite::class, ['record' => $site->getRouteKey()])
            ->callAction('checkNow')
            ->assertNotified();
        $this->assertSame(3, SiteCheck::count());
    }

    public function test_table_lists_sites_with_down_first_and_filters(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $up = Site::factory()->create(['name' => 'Aaa Up']);
        $up->forceFill(['status' => SiteStatus::Up])->save();
        $down = Site::factory()->create(['name' => 'Zzz Down']);
        $down->forceFill(['status' => SiteStatus::Down, 'down_since' => now()])->save();

        Livewire::test(ListSites::class)
            ->assertCanSeeTableRecords([$down, $up], inOrder: true)
            ->filterTable('status', [SiteStatus::Up->value])
            ->assertCanSeeTableRecords([$up])
            ->assertCanNotSeeTableRecords([$down]);
    }

    public function test_dashboard_widgets_render(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $site = Site::factory()->create(['name' => 'Speedy Gonzales']);
        $site->forceFill(['status' => SiteStatus::Up, 'last_response_time_ms' => 900])->save();
        SiteCheck::create(['site_id' => $site->id, 'is_up' => true, 'status_code' => 200, 'response_time_ms' => 900, 'checked_at' => now()]);
        Site::factory()->withoutWebsite()->create(['name' => 'No Site Co']);

        Livewire::test(Dashboard::class)->assertOk();
        Livewire::test(StatsOverview::class)->assertSee('Total sites')->assertSee('100%')->assertSee('900 ms');
        Livewire::test(StatusBoard::class)->assertSee('Speedy Gonzales')->assertSee('No Site Co')->assertSee('No website yet');
        Livewire::test(SlowestSites::class)->assertCanSeeTableRecords([$site]);
    }
}
