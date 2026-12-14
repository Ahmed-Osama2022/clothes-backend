<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\RelationManagers\ItemsRelationManager;
use App\Filament\Support\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The order pages must speak the same visual language: one colour per status and
 * one small 4:5 photo per line — wherever staff opens the order (view or edit).
 */
class AdminOrderPageTest extends TestCase
{
  use RefreshDatabase;

  private function admin(): User
  {
    $user = User::factory()->create();
    $user->roles()->attach(Role::firstOrCreate(['name' => 'admin']));

    return $user;
  }

  public function test_the_edit_page_shows_the_coloured_current_status(): void
  {
    $this->actingAs($this->admin());

    $order = Order::factory()->create(['status' => 'shipped']);

    $this->get("/admin/orders/{$order->id}/edit")
      ->assertOk()
      // The read-only badge next to the editable select carries the same label
      // and colour as the list/view pages (see OrderStatus).
      ->assertSee(__('admin.fields.current_status'))
      ->assertSee(__('admin.statuses.shipped'))
      // And the status is still editable in place, no trip to a separate form.
      ->assertSee(__('admin.fields.status'));
  }

  public function test_the_items_table_shows_the_photo_on_the_edit_page(): void
  {
    $this->actingAs($this->admin());

    $order = Order::factory()->create();
    $item = OrderItem::factory()->for($order)->create([
      'product_name' => 'Classic White Tee',
      'image_url' => 'https://shop.test/storage/shop/uploads/navy-tee.jpg',
    ]);

    // The items table under the form is a lazily-loaded relation manager (it
    // hydrates after the page opens), so it is asserted through Livewire rather
    // than the page HTML.
    Livewire::test(ItemsRelationManager::class, [
      'ownerRecord' => $order,
      'pageClass' => EditOrder::class,
    ])
      ->assertSuccessful()
      ->assertCanSeeTableRecords([$item])
      ->assertSee('https://shop.test/storage/shop/uploads/navy-tee.jpg', false);
  }

  public function test_the_view_page_shows_the_line_photo_too(): void
  {
    $this->actingAs($this->admin());

    $order = Order::factory()->create();
    OrderItem::factory()->for($order)->create([
      'product_name' => 'Boutique Blazer',
      'image_url' => 'https://shop.test/storage/shop/uploads/blazer.jpg',
    ]);

    // The order page renders its lines from the infolist, so the thumbnail is
    // part of the initial HTML (the table below it loads lazily).
    $this->get("/admin/orders/{$order->id}")
      ->assertOk()
      ->assertSee('https://shop.test/storage/shop/uploads/blazer.jpg', false);
  }

  public function test_a_line_without_a_photo_falls_back_to_the_neutral_tile(): void
  {
    $this->actingAs($this->admin());

    $order = Order::factory()->create(['status' => 'pending']);
    $item = OrderItem::factory()->for($order)->create(['image_url' => null]);

    // The placeholder is a data-URI SVG: the cell is never empty and never a
    // broken image, even for a product that had no photo at checkout.
    Livewire::test(ItemsRelationManager::class, [
      'ownerRecord' => $order,
      'pageClass' => EditOrder::class,
    ])
      ->assertSuccessful()
      ->assertCanSeeTableRecords([$item])
      ->assertSee('data:image/svg+xml;utf8,', false);
  }

  public function test_every_status_has_one_shared_colour_and_label(): void
  {
    // Guard against the four order surfaces drifting apart again.
    $this->assertSame('warning', OrderStatus::color('pending'));
    $this->assertSame('info', OrderStatus::color('processing'));
    $this->assertSame('primary', OrderStatus::color('shipped'));
    $this->assertSame('success', OrderStatus::color('delivered'));
    $this->assertSame('danger', OrderStatus::color('cancelled'));
    $this->assertSame('gray', OrderStatus::color('unknown'));

    // Options cover the enum exactly, keyed by the stored value.
    $this->assertSame(Order::STATUSES, array_keys(OrderStatus::options()));
    $this->assertSame(__('admin.statuses.shipped'), OrderStatus::label('shipped'));
  }
}
