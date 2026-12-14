<?php

namespace Tests\Feature;

use App\Contracts\PushNotifier;
use App\Events\CustomerRegistered;
use App\Events\OrderPlaced;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\ShippingZone;
use App\Models\User;
use App\Notifications\AdminAlertNotification;
use App\Support\AdminAlert;
use App\Support\Push\NullPushNotifier;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Admin notifications travel event → listener → notification → bell/feed.
 *
 * The suite runs with QUEUE_CONNECTION=sync, so the queued listeners execute
 * inline and the assertions can look at the real `notifications` rows instead
 * of a faked bus.
 */
class AdminNotificationsTest extends TestCase
{
  use RefreshDatabase;

  /**
   * A panel user; the admin role is reused across admins in one test.
   */
  private function admin(array $attributes = []): User
  {
    $user = User::factory()->create($attributes);
    $user->roles()->attach(Role::firstOrCreate(['name' => 'admin']));

    return $user;
  }

  /**
   * A storefront customer (the actor that triggers notifications).
   */
  private function customer(): User
  {
    $user = User::factory()->create();
    $user->roles()->attach(Role::firstOrCreate(['name' => 'customer']));

    return $user;
  }

  /**
   * The registration payload; the register endpoint requires confirmation.
   */
  private function registerPayload(array $attributes = []): array
  {
    return array_merge([
      'name' => 'Sara Hassan',
      'email' => 'sara@gmail.com',
      'password' => 'secret-pass',
      'password_confirmation' => 'secret-pass',
    ], $attributes);
  }

  public function test_registering_a_customer_notifies_every_admin_but_not_the_customer(): void
  {
    $firstAdmin = $this->admin();
    $secondAdmin = $this->admin(['email' => 'second-admin@example.com']);

    $this->postJson('/api/v1/auth/register?lang=en', $this->registerPayload())
      ->assertCreated();

    // One row per admin: read state is per person.
    $this->assertSame(1, $firstAdmin->notifications()->count());
    $this->assertSame(1, $secondAdmin->notifications()->count());

    $customer = User::query()->where('email', 'sara@gmail.com')->firstOrFail();
    $this->assertSame(0, $customer->notifications()->count());

    $data = $firstAdmin->notifications()->firstOrFail()->data;

    $this->assertSame(AdminAlert::TYPE_CUSTOMER, $data['type']);
    $this->assertSame('New customer', $data['title']);
    $this->assertStringContainsString('Sara Hassan', $data['body']);
    $this->assertStringContainsString('sara@gmail.com', $data['body']);
    // The bell action and the browser toast both deep-link to the customer.
    $this->assertSame('/admin/users/' . $customer->id, parse_url($data['url'], PHP_URL_PATH));
  }

  public function test_placing_an_order_notifies_every_admin(): void
  {
    $firstAdmin = $this->admin();
    $secondAdmin = $this->admin(['email' => 'second-admin@example.com']);
    $customer = $this->customer();

    $variant = ProductVariant::factory()->create([
      'quantity' => 5,
      'price' => '19.99',
      'product_id' => Product::factory()->create(['price' => '19.99'])->id,
    ]);

    $zone = ShippingZone::factory()->create([
      'name_en' => 'Cairo & Giza',
      'name_ar' => 'القاهرة والجيزة',
      'fee' => '50.00',
      'free_over' => null,
      'is_active' => true,
    ]);

    $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', [
      'items' => [['product_variant_id' => $variant->id, 'quantity' => 2]],
      'shipping_zone_id' => $zone->id,
    ])->assertCreated();

    $order = $customer->orders()->firstOrFail();

    foreach ([$firstAdmin, $secondAdmin] as $admin) {
      $this->assertSame(1, $admin->notifications()->count());
    }

    $data = $firstAdmin->notifications()->firstOrFail()->data;

    $this->assertSame(AdminAlert::TYPE_ORDER, $data['type']);
    $this->assertStringContainsString($order->number, $data['title']);
    $this->assertStringContainsString($customer->name, $data['body']);
    // 2 × 19.99 goods + 50.00 delivery, formatted for the admin's language.
    $this->assertStringContainsString('89.98', $data['body']);
    $this->assertStringContainsString('(2 items)', $data['body']);
    $this->assertSame('/admin/orders/' . $order->id, parse_url($data['url'], PHP_URL_PATH));
    $this->assertSame($order->id, $data['meta']['orderId']);
  }

  public function test_a_failed_checkout_does_not_notify_admins(): void
  {
    $admin = $this->admin();
    $customer = $this->customer();

    // Sold out: the guarded decrement fails and the transaction rolls back.
    $variant = ProductVariant::factory()->create(['quantity' => 0, 'price' => '19.99']);

    $zone = ShippingZone::factory()->create([
      'fee' => '50.00',
      'free_over' => null,
      'is_active' => true,
    ]);

    $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', [
      'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
      'shipping_zone_id' => $zone->id,
    ])->assertStatus(409);

    $this->assertSame(0, $admin->notifications()->count());
  }

  public function test_the_domain_events_are_dispatched_decoupled_from_the_notification_code(): void
  {
    // The events are the contract other features (email, push, webhooks) can
    // build on without touching the checkout/registration controllers.
    Event::fake([CustomerRegistered::class, OrderPlaced::class]);

    $customer = $this->customer();
    $variant = ProductVariant::factory()->create(['quantity' => 5]);
    $zone = ShippingZone::factory()->create(['fee' => '50.00', 'free_over' => null]);

    $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', [
      'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
      'shipping_zone_id' => $zone->id,
    ])->assertCreated();

    Event::assertDispatched(OrderPlaced::class);

    $this->postJson('/api/v1/auth/register', $this->registerPayload(['email' => 'new@gmail.com']))
      ->assertCreated();

    Event::assertDispatched(CustomerRegistered::class);
  }

  public function test_admin_notifications_are_written_in_the_admins_own_language(): void
  {
    $this->admin(['locale' => 'ar']);

    $this->postJson('/api/v1/auth/register?lang=en', $this->registerPayload())
      ->assertCreated();

    $data = User::query()->admins()->firstOrFail()->notifications()->firstOrFail()->data;

    // The customer registered in English, but the admin reads Arabic.
    $this->assertSame('عميل جديد', $data['title']);
    $this->assertStringContainsString('sara@gmail.com', $data['body']);
  }

  public function test_the_feed_returns_only_the_signed_in_admins_unread_notifications(): void
  {
    $admin = $this->admin();
    $otherAdmin = $this->admin(['email' => 'second-admin@example.com']);
    $customer = $this->customer();

    $admin->notifyNow(new AdminAlertNotification(AdminAlert::forCustomer($customer)));
    $otherAdmin->notifyNow(new AdminAlertNotification(AdminAlert::forCustomer($customer)));

    // A read row must not produce another desktop toast.
    $read = $admin->notifications()->firstOrFail();
    $read->markAsRead();

    $admin->notifyNow(new AdminAlertNotification(
      new AdminAlert(
        type: AdminAlert::TYPE_ORDER,
        title: 'New order ORD-2026-000001',
        body: 'Sara placed an order for L.E 89.98 (2 items).',
        status: AdminAlert::STATUS_SUCCESS,
        url: '/admin/orders/1',
      ),
    ));

    $response = $this->actingAs($admin)
      ->getJson(route('filament.admin.notifications.feed'))
      ->assertOk()
      ->assertJsonPath('unreadCount', 1)
      ->assertJsonCount(1, 'data')
      ->assertJsonPath('data.0.type', AdminAlert::TYPE_ORDER)
      ->assertJsonPath('data.0.url', '/admin/orders/1');

    $this->assertNotEmpty($response->json('data.0.id'));
    // The other admin's copy is untouched.
    $this->assertSame(1, $otherAdmin->notifications()->count());
  }

  public function test_the_feed_is_only_reachable_by_admins(): void
  {
    // Panel routes answer JSON to an unauthenticated XHR instead of redirecting.
    $this->getJson(route('filament.admin.notifications.feed'))
      ->assertUnauthorized();

    $customer = $this->customer();

    $this->actingAs($customer)
      ->getJson(route('filament.admin.notifications.feed'))
      ->assertForbidden();
  }

  public function test_the_panel_renders_the_bell_and_the_browser_notification_assets(): void
  {
    $this->actingAs($this->admin());

    $panel = Filament::getPanel('admin');

    $this->assertTrue($panel->hasDatabaseNotifications());

    $this->get('/admin')
      ->assertOk()
      // Permission button (hidden until the browser reports "default") ...
      ->assertSee('data-clothes-alert-permission', false)
      // ... and the script's polling target (`@json` escapes the slashes).
      ->assertSee(json_encode(route('filament.admin.notifications.feed')), false)
      ->assertSee('clothes-admin-alert-seen', false);
  }

  public function test_switching_the_panel_language_is_saved_on_the_admin(): void
  {
    $admin = $this->admin();

    $this->actingAs($admin)
      ->post(route('filament.admin.language', ['locale' => 'ar']))
      ->assertRedirect();

    $this->assertSame('ar', $admin->refresh()->locale);
  }

  public function test_the_push_seam_resolves_to_the_placeholder_driver(): void
  {
    // Web push is intentionally not wired yet; the contract must still resolve
    // so a real driver can be swapped in without touching the listeners.
    $this->assertInstanceOf(NullPushNotifier::class, app(PushNotifier::class));
  }
}
