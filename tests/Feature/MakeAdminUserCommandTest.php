<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The panel only admits users holding the `admin` role, so the bootstrap
 * command must create the account *and* the pivot row — otherwise the "created"
 * admin would immediately hit a 403.
 */
class MakeAdminUserCommandTest extends TestCase
{
  use RefreshDatabase;

  public function test_it_creates_an_admin_with_the_admin_role(): void
  {
    $this->artisan('make:admin-user', [
      '--name' => 'Shop Owner',
      '--email' => 'owner@example.com',
      '--password' => 'secret-pass',
    ])->assertSuccessful();

    $user = User::query()->where('email', 'owner@example.com')->firstOrFail();

    $this->assertSame('Shop Owner', $user->name);
    $this->assertTrue(Hash::check('secret-pass', $user->password));
    $this->assertTrue($user->isAdmin());

    // The end goal: the new account really can open the back office.
    $this->assertTrue($user->canAccessPanel(Filament::getPanel('admin')));
  }

  public function test_it_reuses_an_existing_admin_role_instead_of_duplicating_it(): void
  {
    $existing = Role::create(['name' => 'admin']);

    $this->artisan('make:admin-user', [
      '--name' => 'Second Owner',
      '--email' => 'second@example.com',
      '--password' => 'secret-pass',
    ])->assertSuccessful();

    $this->assertSame(1, Role::query()->where('name', 'admin')->count());

    $user = User::query()->where('email', 'second@example.com')->firstOrFail();
    $this->assertTrue($user->roles()->whereKey($existing->id)->exists());
  }

  public function test_it_refuses_an_email_that_already_exists(): void
  {
    $customer = User::factory()->create(['email' => 'taken@example.com']);

    $this->artisan('make:admin-user', [
      '--name' => 'Impostor',
      '--email' => 'taken@example.com',
      '--password' => 'secret-pass',
    ])->assertFailed();

    // No new account and no silent promotion of an existing customer.
    $this->assertSame(1, User::query()->where('email', 'taken@example.com')->count());
    $this->assertFalse($customer->fresh()->isAdmin());
  }

  public function test_it_rejects_an_invalid_email_and_a_short_password(): void
  {
    $this->artisan('make:admin-user', [
      '--name' => 'Bad Email',
      '--email' => 'not-an-email',
      '--password' => 'secret-pass',
    ])->assertFailed();

    $this->artisan('make:admin-user', [
      '--name' => 'Short Password',
      '--email' => 'short@example.com',
      '--password' => 'short',
    ])->assertFailed();

    $this->assertSame(0, User::query()->count());
  }
}
