<?php

namespace Tests\Feature;

use App\Events\OrderStatusChanged;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The customer's only live interest is "did my order move?".
 *
 * The trigger lives in OrderObserver, so every write path (panel row action,
 * bulk action, edit page, admin API) raises the same event. These tests pin
 * that contract: what fires, on which channel, and with which payload.
 *
 * QUEUE_CONNECTION=sync means a real ShouldBroadcast would execute inline;
 * Event::fake stops it before the broadcaster so the assertions stay offline.
 */
class OrderStatusBroadcastTest extends TestCase
{
  use RefreshDatabase;

  private function userWithRole(string $role, array $attributes = []): User
  {
    $user = User::factory()->create($attributes);
    $user->roles()->attach(Role::firstOrCreate(['name' => $role]));

    return $user;
  }

  private function customer(): User
  {
    return $this->userWithRole('customer');
  }

  public function test_a_status_change_is_broadcast_to_the_customer(): void
  {
    $customer = $this->customer();
    $order = Order::factory()->create(['user_id' => $customer->id, 'status' => 'pending']);

    Event::fake([OrderStatusChanged::class]);

    $order->update(['status' => 'shipped']);

    Event::assertDispatched(OrderStatusChanged::class, function (OrderStatusChanged $event) use ($order): bool {
      return $event->order->is($order)
        && $event->order->status === 'shipped'
        && $event->previousStatus === 'pending';
    });
  }

  public function test_the_event_targets_the_customers_private_channel(): void
  {
    $customer = $this->customer();
    $order = Order::factory()->create(['user_id' => $customer->id, 'status' => 'processing']);

    $event = new OrderStatusChanged($order, 'pending');

    $channels = $event->broadcastOn();

    $this->assertCount(1, $channels);
    $this->assertSame('private-App.Models.User.' . $customer->getKey(), $channels[0]->name);
    // Dot-prefixed on the client (`Echo.private(...).listen('.order-status-changed')`).
    $this->assertSame('order-status-changed', $event->broadcastAs());
    $this->assertSame([
      'orderId' => $order->getKey(),
      'number' => $order->number,
      'status' => 'processing',
      'previousStatus' => 'pending',
      'updatedAt' => $order->updated_at?->toIso8601String(),
    ], $event->broadcastWith());
  }

  public function test_the_broadcast_is_queued_so_a_reverb_outage_does_not_break_the_update(): void
  {
    $event = new OrderStatusChanged(
      Order::factory()->create(),
      'pending',
    );

    // ShouldBroadcast (queued) rather than ...Now: the status is already saved,
    // and a dead socket server must only fail the push, never the write.
    $this->assertInstanceOf(ShouldBroadcast::class, $event);
    $this->assertNotInstanceOf(ShouldBroadcastNow::class, $event);
  }

  public function test_saving_without_touching_the_status_does_not_broadcast(): void
  {
    $order = Order::factory()->create(['status' => 'pending']);

    Event::fake([OrderStatusChanged::class]);

    $order->update(['shipping_label_en' => 'Alexandria']);

    Event::assertNotDispatched(OrderStatusChanged::class);
  }

  public function test_re_saving_the_same_status_does_not_broadcast(): void
  {
    // `wasChanged('status')` compares values, so a no-op save stays silent
    // (e.g. the admin re-opens the edit page and saves without edits).
    $order = Order::factory()->create(['status' => 'pending']);

    Event::fake([OrderStatusChanged::class]);

    $order->update(['status' => 'pending']);

    Event::assertNotDispatched(OrderStatusChanged::class);
  }

  public function test_an_order_without_a_customer_does_not_broadcast(): void
  {
    // Deleting an account keeps the order history (user_id becomes null);
    // there is nobody left to notify.
    $order = Order::factory()->create(['user_id' => null, 'status' => 'pending']);

    Event::fake([OrderStatusChanged::class]);

    $order->update(['status' => 'cancelled']);

    Event::assertNotDispatched(OrderStatusChanged::class);
  }

  public function test_the_panel_row_action_broadcasts_through_the_observer(): void
  {
    $admin = $this->userWithRole('admin');
    $order = Order::factory()->create(['status' => 'pending']);

    Event::fake([OrderStatusChanged::class]);

    $this->actingAs($admin);

    Livewire::test(ListOrders::class)
      ->callTableAction('set_shipped', $order)
      ->assertHasNoTableActionErrors();

    $this->assertSame('shipped', $order->refresh()->status);
    Event::assertDispatched(OrderStatusChanged::class, fn (OrderStatusChanged $event): bool => $event->previousStatus === 'pending');
  }

  public function test_the_bulk_action_notifies_each_customer_separately(): void
  {
    // The bulk action saves per model (not one mass UPDATE) precisely so every
    // affected customer gets their own event.
    $admin = $this->userWithRole('admin');
    $selected = Order::factory()->count(2)->create(['status' => 'pending']);

    Event::fake([OrderStatusChanged::class]);

    $this->actingAs($admin);

    Livewire::test(ListOrders::class)
      ->selectTableRecords($selected->modelKeys())
      ->callAction(
        TestAction::make('change_status')->table()->bulk(),
        data: ['status' => 'processing'],
      )
      ->assertHasNoActionErrors();

    Event::assertDispatchedTimes(OrderStatusChanged::class, 2);
  }

  public function test_the_admin_api_update_broadcasts_too(): void
  {
    $admin = $this->userWithRole('admin');
    $order = Order::factory()->create(['status' => 'pending']);

    Event::fake([OrderStatusChanged::class]);

    $this->actingAs($admin, 'sanctum')
      ->putJson("/api/v1/orders/{$order->id}", ['status' => 'delivered'])
      ->assertOk();

    Event::assertDispatched(OrderStatusChanged::class);
  }

  public function test_a_customer_can_authorize_their_own_channel_with_a_token(): void
  {
    // Same trick as AdminNotificationsTest: the null broadcaster used by the
    // suite cannot sign subscriptions, so swap in Reverb and re-register the
    // channel callbacks as withBroadcasting() does at boot.
    config(['broadcasting.default' => 'reverb']);
    app(BroadcastManager::class)->purge();
    require base_path('routes/channels.php');

    $customer = $this->customer();
    $otherCustomer = $this->customer();

    $this->actingAs($customer, 'sanctum')
      ->postJson('/api/v1/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => 'private-App.Models.User.' . $customer->getKey(),
      ])
      ->assertOk()
      ->assertJsonStructure(['auth']);

    $this->actingAs($customer, 'sanctum')
      ->postJson('/api/v1/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => 'private-App.Models.User.' . $otherCustomer->getKey(),
      ])
      ->assertForbidden();
  }

  public function test_the_channel_authorization_requires_a_token(): void
  {
    $this->postJson('/api/v1/broadcasting/auth', [
      'socket_id' => '1234.5678',
      'channel_name' => 'private-App.Models.User.1',
    ])->assertUnauthorized();
  }

  public function test_an_unauthenticated_customer_cannot_mark_their_order_as_shipped(): void
  {
    $order = Order::factory()->create(['status' => 'pending']);

    // Belt and braces: even if a client tried to drive the status itself, the
    // policy keeps fulfilment in the back office.
    $this->actingAs($order->user, 'sanctum')
      ->putJson("/api/v1/orders/{$order->id}", ['status' => 'shipped'])
      ->assertForbidden();

    $this->assertSame('pending', $order->refresh()->status);
  }

  public function test_placing_an_order_does_not_broadcast_a_status_change(): void
  {
    Event::fake([OrderStatusChanged::class]);

    $customer = $this->customer();
    $order = Order::factory()->create(['user_id' => $customer->id, 'status' => 'pending']);

    // Factory `create` fires `created`, never `updated`: a brand-new order has
    // no status *change* to announce (the admin alert covers the "new order"
    // case on its own channel).
    Event::assertNotDispatched(OrderStatusChanged::class);

    $order->update(['status' => 'processing']);

    Event::assertDispatched(OrderStatusChanged::class);
  }
}
