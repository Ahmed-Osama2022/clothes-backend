<?php

namespace Tests\Feature;

use App\Contracts\PushNotifier;
use App\Events\AdminAlertBroadcast;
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
use Filament\Notifications\Events\DatabaseNotificationsSent;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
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

  public function test_a_new_alert_is_pushed_to_the_admins_private_channel(): void
  {
    $admin = $this->admin();
    $customer = $this->customer();

    // The listeners still run (only the two broadcast events are recorded), so
    // this asserts the delivery layer the panel actually listens to.
    Event::fake([DatabaseNotificationsSent::class, AdminAlertBroadcast::class]);

    CustomerRegistered::dispatch($customer);

    // Filament's own signal: the bell re-renders instead of polling.
    Event::assertDispatchedTimes(DatabaseNotificationsSent::class, 1);

    Event::assertDispatched(AdminAlertBroadcast::class, function (AdminAlertBroadcast $event) use ($admin, $customer): bool {
      return $event->user->is($admin)
        // Private channel of that admin, the same one the bell subscribes to.
        && $event->broadcastOn()[0]->name === 'private-App.Models.User.' . $admin->getKey()
        && $event->broadcastAs() === 'admin-alert'
        && $event->broadcastWith()['type'] === AdminAlert::TYPE_CUSTOMER
        && $event->broadcastWith()['title'] !== ''
        // The payload names the customer, not the recipient admin.
        && str_contains($event->broadcastWith()['body'], $customer->name);
    });
  }

  public function test_an_admin_can_only_subscribe_to_their_own_notification_channel(): void
  {
    // The suite runs with the null broadcaster (no sockets), which does not
    // authorize channels. Re-resolve the Reverb driver — it signs the
    // subscription locally, no server involved — and register the channel file
    // on it, exactly as the boot-time withBroadcasting() hook does.
    config(['broadcasting.default' => 'reverb']);
    app(BroadcastManager::class)->purge();
    require base_path('routes/channels.php');

    $admin = $this->admin();
    $otherAdmin = $this->admin(['email' => 'second-admin@example.com']);

    $this->actingAs($admin)
      ->postJson('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => 'private-App.Models.User.' . $admin->getKey(),
      ])
      ->assertOk()
      ->assertJsonStructure(['auth']);

    $this->actingAs($admin)
      ->postJson('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => 'private-App.Models.User.' . $otherAdmin->getKey(),
      ])
      ->assertForbidden();
  }

  public function test_the_panel_receives_notifications_over_websockets_without_polling(): void
  {
    $admin = $this->admin();

    $this->actingAs($admin);

    $panel = Filament::getPanel('admin');

    $this->assertTrue($panel->hasDatabaseNotifications());

    // No timer on the bell: it waits for the broadcast.
    $this->assertNull($panel->getDatabaseNotificationsPollingInterval());

    // The polling endpoint is gone with the timers.
    $this->assertFalse(Route::has('filament.admin.notifications.feed'));

    $this->get('/admin')
      ->assertOk()
      // Permission button (hidden until the browser reports "default") ...
      ->assertSee('data-clothes-alert-permission', false)
      // ... Echo booted from config('filament.broadcasting.echo') ...
      ->assertSee('EchoFactory', false)
      // ... subscribed to this admin's private channel ...
      ->assertSee(json_encode('App.Models.User.' . $admin->getKey()), false)
      ->assertSee('.admin-alert', false)
      // ... and nothing on a timer. `wire:poll` is the attribute Filament would
      // render if any interval were set, so its absence is the actual guard.
      ->assertDontSee('wire:poll', false)
      ->assertDontSee('setInterval', false);

    // The rest of the panel must be timer-free too (tables, filters, widgets).
    foreach (['/admin/orders', '/admin/products', '/admin/categories'] as $page) {
      $this->get($page)
        ->assertOk()
        ->assertDontSee('wire:poll', false)
        ->assertDontSee('setInterval', false);
    }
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
