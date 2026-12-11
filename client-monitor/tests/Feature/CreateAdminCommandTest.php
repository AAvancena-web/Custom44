<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_admin_who_receives_alerts(): void
    {
        $this->artisan('monitor:admin', ['--name' => 'Arnie', '--email' => 'Admin@Agency.test', '--password' => 'long-password'])
            ->assertSuccessful();

        $user = User::firstWhere('email', 'admin@agency.test');
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertTrue($user->receives_alerts);
        $this->assertTrue(Hash::check('long-password', $user->password));
    }

    public function test_it_prompts_when_options_are_missing(): void
    {
        $this->artisan('monitor:admin')
            ->expectsQuestion('Name', 'Pat')
            ->expectsQuestion('Email', 'pat@agency.test')
            ->expectsQuestion('Password (at least 8 characters)', 'another-password')
            ->assertSuccessful();

        $this->assertTrue(User::firstWhere('email', 'pat@agency.test')->isAdmin());
    }

    public function test_it_rejects_a_short_password(): void
    {
        $this->artisan('monitor:admin', ['--name' => 'A', '--email' => 'a@agency.test', '--password' => 'short'])
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
