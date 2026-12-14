<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The order list doubles as the fulfilment queue: changing a status must be one
 * click from the row, not a trip through the edit page.
 */
class AdminOrderStatusTest extends TestCase
{
  use RefreshDatabase;

  private function admin(): User
  {
    $user = User::factory()->create();
    $user->roles()->attach(Role::firstOrCreate(['name' => 'admin']));

    return $user;
  }

  public function test_admin_can_change_an_order_status_from_the_list(): void
  {
    $this->actingAs($this->admin());

    $order = Order::factory()->create(['status' => 'pending']);

    Livewire::test(ListOrders::class)
      ->callTableAction('set_shipped', $order)
      ->assertHasNoTableActionErrors();

    $this->assertSame('shipped', $order->refresh()->status);
  }

  public function test_the_quick_menu_keeps_the_current_status_disabled(): void
  {
    $this->actingAs($this->admin());

    $order = Order::factory()->create(['status' => 'delivered']);

    Livewire::test(ListOrders::class)
      // The whole lifecycle stays listed, the current step is just greyed out.
      ->assertTableActionDisabled('set_delivered', $order)
      ->assertTableActionEnabled('set_pending', $order)
      ->assertTableActionEnabled('set_cancelled', $order);
  }

  public function test_the_quick_menu_offers_every_lifecycle_status(): void
  {
    $this->actingAs($this->admin());

    $order = Order::factory()->create(['status' => 'pending']);

    $table = Livewire::test(ListOrders::class);

    foreach (Order::STATUSES as $status) {
      $table->assertTableActionExists('set_' . $status, record: $order);
    }
  }

  public function test_admin_can_move_several_orders_to_one_status_at_once(): void
  {
    $this->actingAs($this->admin());

    $selected = Order::factory()->count(2)->create(['status' => 'pending']);
    $untouched = Order::factory()->create(['status' => 'pending']);

    Livewire::test(ListOrders::class)
      ->selectTableRecords($selected->modelKeys())
      ->callAction(
        TestAction::make('change_status')->table()->bulk(),
        data: ['status' => 'processing'],
      )
      ->assertHasNoActionErrors();

    $this->assertSame(2, Order::query()->where('status', 'processing')->count());
    $this->assertSame('pending', $untouched->refresh()->status);
  }

  public function test_the_bulk_action_rejects_an_unknown_status(): void
  {
    $this->actingAs($this->admin());

    $order = Order::factory()->create(['status' => 'pending']);

    Livewire::test(ListOrders::class)
      ->selectTableRecords([$order->getKey()])
      ->callAction(
        TestAction::make('change_status')->table()->bulk(),
        data: ['status' => 'teleported'],
      )
      ->assertHasActionErrors(['status']);

    $this->assertSame('pending', $order->refresh()->status);
  }
}
