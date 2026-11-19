<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /api/v1/auth/* is the single auth surface, shared by the storefront SPA and
 * any other JSON client.
 *
 * The SPA relies on: sign-up creating a `customer` (role resolved with
 * firstOrCreate, so a seeded row is reused), a bearer token in the JSON body
 * that authenticates later calls, and logout revoking only that token. The
 * former /customer/* aliases and the skeleton GET /api/user are gone, which is
 * pinned here too so they are not resurrected by accident.
 */
class AuthEndpointTest extends TestCase
{
  use RefreshDatabase;

  public function test_register_creates_a_customer_with_the_customer_role(): void
  {
    // The role already exists (seeded database): firstOrCreate must reuse it.
    Role::create(['name' => 'customer']);

    $response = $this->postJson('/api/v1/auth/register?lang=en', [
      'name' => 'Sara Hassan',
      'email' => 'SARA@Gmail.com',
      'password' => 'secret-pass',
      'password_confirmation' => 'secret-pass',
      'device_name' => 'storefront-web',
    ]);

    $response->assertCreated()
      ->assertJsonPath('data.user.email', 'sara@gmail.com')
      ->assertJsonPath('data.user.roles', ['customer'])
      ->assertJsonPath('data.tokenType', 'Bearer');

    $this->assertNotEmpty($response->json('data.token'));

    // One role row, one user, role attached, token labelled for the device.
    $this->assertSame(1, Role::query()->where('name', 'customer')->count());

    $user = User::query()->where('email', 'sara@gmail.com')->firstOrFail();

    $this->assertTrue($user->hasRole('customer'));
    $this->assertSame('storefront-web', $user->tokens()->first()->name);
  }

  public function test_the_token_issued_on_register_authenticates_protected_routes(): void
  {
    $token = $this->postJson('/api/v1/auth/register', $this->payload())
      ->assertCreated()
      ->json('data.token');

    // This is what the SPA does on every later call.
    $this->withHeader('Authorization', "Bearer {$token}")
      ->getJson('/api/v1/auth/me')
      ->assertOk()
      ->assertJsonPath('data.roles', ['customer']);
  }

  public function test_login_returns_a_fresh_token_for_valid_credentials(): void
  {
    $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

    $this->postJson('/api/v1/auth/login?lang=en', [
      'email' => 'sara@gmail.com',
      'password' => 'secret-pass',
      'device_name' => 'storefront-web-2',
    ])
      ->assertOk()
      ->assertJsonPath('data.user.roles', ['customer'])
      ->assertJsonPath('data.tokenType', 'Bearer')
      ->assertJsonStructure(['data' => ['user', 'token', 'tokenType']]);
  }

  public function test_logout_revokes_only_the_token_used_for_the_call(): void
  {
    $first = $this->postJson('/api/v1/auth/register', $this->payload())
      ->assertCreated()
      ->json('data.token');

    // A second device signs in, producing an independent token.
    $second = $this->postJson('/api/v1/auth/login', [
      'email' => 'sara@gmail.com',
      'password' => 'secret-pass',
    ])->assertOk()->json('data.token');

    $this->withHeader('Authorization', "Bearer {$first}")
      ->postJson('/api/v1/auth/logout')
      ->assertNoContent();

    // The guard caches the resolved user for the lifetime of the test's
    // application instance, so drop it before asserting the token is dead.
    $this->app['auth']->forgetGuards();

    // The revoked token no longer works; the other device is still signed in.
    $this->withHeader('Authorization', "Bearer {$first}")
      ->getJson('/api/v1/auth/me')
      ->assertUnauthorized();

    $this->withHeader('Authorization', "Bearer {$second}")
      ->getJson('/api/v1/auth/me')
      ->assertOk();
  }

  public function test_wrong_credentials_answer_the_same_401_in_both_languages(): void
  {
    $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

    $this->postJson('/api/v1/auth/login', [
      'email' => 'sara@gmail.com',
      'password' => 'wrong-password',
    ])->assertUnauthorized()->assertJsonPath('status', 401);

    // ?lang=ar answers in Arabic, like the rest of the API.
    $this->postJson('/api/v1/auth/login?lang=ar', [
      'email' => 'sara@gmail.com',
      'password' => 'wrong-password',
    ])->assertUnauthorized()
      ->assertJsonPath('message', __('auth.invalid_credentials', [], 'ar'));
  }

  public function test_registering_an_existing_email_is_a_validation_error(): void
  {
    $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

    $this->postJson('/api/v1/auth/register', $this->payload())
      ->assertUnprocessable()
      ->assertJsonValidationErrors('email');

    $this->assertSame(1, User::query()->where('email', 'sara@gmail.com')->count());
  }

  public function test_a_malformed_email_is_rejected_on_register(): void
  {
    // Every value below fails the RFC 5322 shape check in RegisterRequest.
    // (A syntactically valid but non-resolving domain is caught by the
    // "dns" part of the rule; it is not asserted here because that would
    // make the test depend on a live lookup.)
    foreach (['not-an-email', 'sara@', 'sara@@example.com', 'sara hassan@example.com', 'sara@exa_mple.com'] as $invalid) {
      $this->postJson('/api/v1/auth/register', [
        ...$this->payload(),
        'email' => $invalid,
      ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
    }

    $this->assertSame(0, User::query()->count());
  }

  public function test_a_malformed_email_is_rejected_on_login(): void
  {
    // Shape is checked before credentials: 422, not the generic 401.
    foreach (['not-an-email', 'sara@', 'sara hassan@example.com', 'sara@exa_mple.com'] as $invalid) {
      $this->postJson('/api/v1/auth/login', [
        'email' => $invalid,
        'password' => 'secret-pass',
      ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
    }
  }

  public function test_the_removed_alias_and_skeleton_routes_no_longer_exist(): void
  {
    // /auth/* is the only auth surface now.
    $this->postJson('/api/v1/customer/register', $this->payload())->assertNotFound();
    $this->postJson('/api/v1/customer/login', $this->payload())->assertNotFound();

    // The Laravel skeleton current-user route was dropped in favour of /auth/me.
    $this->getJson('/api/user')->assertNotFound();
  }

  /**
   * A valid sign-up body, reused by the tests above.
   *
   * @return array<string, string>
   */
  private function payload(): array
  {
    return [
      'name' => 'Sara Hassan',
      'email' => 'sara@gmail.com',
      'password' => 'secret-pass',
      'password_confirmation' => 'secret-pass',
    ];
  }
}
