<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\ShippingZone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderEndpointTest extends TestCase
{
  use RefreshDatabase;

  /**
   * Create a user holding the given role (roles are seeded by name).
   */
  private function userWithRole(string $role): User
  {
    $user = User::factory()->create();
    $user->roles()->attach(Role::firstOrCreate(['name' => $role]));

    return $user;
  }

  /**
   * Create a sellable variant. A null price falls back to the product price,
   * matching the catalog rules.
   */
  private function variant(array $attributes = []): ProductVariant
  {
    return ProductVariant::factory()->create($attributes);
  }

  /**
   * A delivery rate the checkout can use. Every test that posts an order needs
   * one because the fee is never sent by the client.
   */
  private function zone(array $attributes = []): ShippingZone
  {
    return ShippingZone::factory()->create(array_merge([
      'name_en' => 'Cairo & Giza',
      'name_ar' => 'القاهرة والجيزة',
      'fee' => '50.00',
      'free_over' => null,
      'is_active' => true,
    ], $attributes));
  }

  public function test_checkout_requires_authentication(): void
  {
    $variant = $this->variant(['quantity' => 5]);

    $this->postJson('/api/v1/orders', [
      'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
      'shipping_zone_id' => $this->zone()->id,
    ])
      ->assertStatus(401)
      // Custom renderer in bootstrap/app.php — not Laravel's "Unauthenticated."
      ->assertExactJson([
        'message' => 'Authentication required. Please login first',
        'status' => 401,
      ]);

    $this->assertDatabaseCount('orders', 0);
  }

  public function test_customer_can_place_an_order(): void
  {
    $customer = $this->userWithRole('customer');
    $zone = $this->zone();

    $variant = $this->variant(['size' => 'M', 'color_en' => 'White', 'quantity' => 5, 'price' => '19.99']);
    $fallback = $this->variant([
      'size' => 'L',
      'quantity' => 3,
      'price' => null,
      'product_id' => Product::factory()->create(['price' => '49.50'])->id,
    ]);

    $response = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', [
      'items' => [
        ['product_variant_id' => $variant->id, 'quantity' => 2],
        ['product_variant_id' => $fallback->id, 'quantity' => 1],
      ],
      'shipping_zone_id' => $zone->id,
    ]);

    $response->assertCreated()
      ->assertJsonPath('data.status', 'pending')
      // 19.99 × 2 + 49.50 goods, plus the 50.00 delivery fee.
      ->assertJsonPath('data.subtotal', '89.48')
      ->assertJsonPath('data.shippingAmount', '50.00')
      ->assertJsonPath('data.shippingLabel', 'Cairo & Giza')
      ->assertJsonPath('data.discountAmount', '0.00')
      ->assertJsonPath('data.totalAmount', '139.48')
      ->assertJsonPath('data.number', fn ($number) => is_string($number)
        && preg_match('/^ORD-\d{4}-\d{6}$/', $number) === 1)
      ->assertJsonPath('data.customer.id', $customer->id)
      ->assertJsonPath('data.customer.email', $customer->email)
      ->assertJsonPath('data.itemsCount', 2)
      ->assertJsonPath('data.items.0.unitPrice', '19.99')
      ->assertJsonPath('data.items.0.lineTotal', '39.98')
      ->assertJsonPath('data.items.0.productName', $variant->product->name)
      ->assertJsonPath('data.items.0.variantLabel', 'White / M')
      ->assertJsonPath('data.items.0.sku', $variant->sku)
      ->assertJsonPath('data.items.0.variant.size', 'M')
      ->assertJsonCount(2, 'data.items');

    $this->assertDatabaseHas('orders', [
      'user_id' => $customer->id,
      'status' => 'pending',
      'subtotal' => '89.48',
      'shipping_amount' => '50.00',
      'shipping_label_en' => 'Cairo & Giza',
      'shipping_zone_id' => $zone->id,
      'total_amount' => '139.48',
    ]);

    // The line keeps a snapshot of what was bought, independent of the catalog.
    $this->assertDatabaseHas('order_items', [
      'product_id' => $variant->product_id,
      'product_name' => $variant->product->name,
      'variant_label' => 'White / M',
      'sku' => $variant->sku,
      'line_total' => '39.98',
    ]);

    // Stock is decremented for every line.
    $this->assertSame(3, $variant->fresh()->quantity);
    $this->assertSame(2, $fallback->fresh()->quantity);
  }

  public function test_shipping_fee_is_added_below_the_free_threshold(): void
  {
    $zone = $this->zone(['fee' => '50.00', 'free_over' => '100.00']);
    $variant = $this->variant(['quantity' => 5, 'price' => '30.00']);

    $this->actingAs($this->userWithRole('customer'), 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        'shipping_zone_id' => $zone->id,
      ])
      ->assertCreated()
      ->assertJsonPath('data.subtotal', '30.00')
      ->assertJsonPath('data.shippingAmount', '50.00')
      ->assertJsonPath('data.totalAmount', '80.00');
  }

  public function test_shipping_is_free_from_the_zone_threshold(): void
  {
    // The threshold is inclusive: 120.00 >= 100.00 ships free.
    $zone = $this->zone(['fee' => '50.00', 'free_over' => '100.00']);
    $variant = $this->variant(['quantity' => 5, 'price' => '60.00']);

    $this->actingAs($this->userWithRole('customer'), 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 2]],
        'shipping_zone_id' => $zone->id,
      ])
      ->assertCreated()
      ->assertJsonPath('data.subtotal', '120.00')
      ->assertJsonPath('data.shippingAmount', '0.00')
      ->assertJsonPath('data.totalAmount', '120.00');
  }

  public function test_order_freezes_the_shipping_label_and_fee(): void
  {
    $zone = $this->zone(['fee' => '50.00']);
    $variant = $this->variant(['quantity' => 5, 'price' => '20.00']);

    $this->actingAs($this->userWithRole('customer'), 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        'shipping_zone_id' => $zone->id,
      ])
      ->assertCreated();

    // An admin later renames and reprices the zone.
    $zone->update(['name_en' => 'Cairo', 'name_ar' => 'القاهرة', 'fee' => '99.00']);

    $order = Order::firstOrFail();

    // The order still reports what the customer actually paid.
    $this->assertSame('Cairo & Giza', $order->shipping_label_en);
    $this->assertSame('50.00', $order->shipping_amount);
    $this->assertSame('70.00', $order->total_amount);
  }

  public function test_checkout_rejects_a_missing_or_inactive_shipping_zone(): void
  {
    $customer = $this->userWithRole('customer');
    $variant = $this->variant(['quantity' => 5]);
    $inactive = ShippingZone::factory()->inactive()->create();

    // No zone chosen at all.
    $this->actingAs($customer, 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
      ])
      ->assertStatus(422)
      ->assertJsonValidationErrors('shipping_zone_id');

    // A retired rate cannot be replayed from an old checkout payload.
    $this->actingAs($customer, 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        'shipping_zone_id' => $inactive->id,
      ])
      ->assertStatus(422)
      ->assertJsonValidationErrors('shipping_zone_id');

    $this->assertDatabaseCount('orders', 0);
    $this->assertSame(5, $variant->fresh()->quantity);
  }

  public function test_deleting_a_customer_keeps_their_orders(): void
  {
    $customer = $this->userWithRole('customer');
    $order = Order::factory()->create(['user_id' => $customer->id]);

    $customer->delete();

    // ON DELETE SET NULL: the receipt survives, only the account reference goes.
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'user_id' => null]);
    $this->assertNull($order->fresh()->user);
  }

  public function test_deleting_a_product_keeps_the_order_lines(): void
  {
    $customer = $this->userWithRole('customer');
    $zone = $this->zone();
    $variant = $this->variant(['quantity' => 5, 'price' => '25.00']);
    $productName = $variant->product->name;

    $this->actingAs($customer, 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 2]],
        'shipping_zone_id' => $zone->id,
      ])
      ->assertCreated();

    $variant->product->delete();

    $order = Order::firstOrFail();
    $item = $order->items()->firstOrFail();

    // The FK is SET NULL, and the line keeps its own snapshot.
    $this->assertNull($item->product_id);
    $this->assertNull($item->product_variant_id);
    $this->assertSame($productName, $item->product_name);
    $this->assertSame('50.00', $item->line_total);
    $this->assertSame('100.00', $order->total_amount);
  }

  public function test_order_is_rejected_when_stock_is_insufficient(): void
  {
    $customer = $this->userWithRole('customer');
    $variant = $this->variant(['size' => 'M', 'quantity' => 2, 'price' => '15.00']);

    $response = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', [
      'items' => [['product_variant_id' => $variant->id, 'quantity' => 3]],
      'shipping_zone_id' => $this->zone()->id,
    ]);

    $response->assertStatus(409)
      ->assertJsonPath('message', 'Size «M» is out of stock: only 2 left, 3 requested.')
      ->assertJsonPath('status', 409);

    // Nothing was written and the stock is untouched.
    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_items', 0);
    $this->assertSame(2, $variant->fresh()->quantity);
  }

  public function test_order_is_rejected_when_a_variant_is_inactive(): void
  {
    $customer = $this->userWithRole('customer');
    $variant = $this->variant(['size' => 'XL', 'quantity' => 10, 'is_active' => false]);

    $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', [
      'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
      'shipping_zone_id' => $this->zone()->id,
    ])
      ->assertStatus(409)
      ->assertJsonPath('message', 'Size «XL» is no longer available.');

    $this->assertDatabaseCount('orders', 0);
  }

  public function test_order_requires_at_least_one_line(): void
  {
    $this->actingAs($this->userWithRole('customer'), 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [],
        'shipping_zone_id' => $this->zone()->id,
      ])
      ->assertStatus(422)
      ->assertJsonValidationErrors('items');
  }

  public function test_order_rejects_unknown_variants(): void
  {
    $this->actingAs($this->userWithRole('customer'), 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => 999999, 'quantity' => 1]],
        'shipping_zone_id' => $this->zone()->id,
      ])
      ->assertStatus(422)
      ->assertJsonValidationErrors('items.0.product_variant_id');

    $this->assertDatabaseCount('orders', 0);
  }

  public function test_order_rejects_duplicate_variant_lines(): void
  {
    $variant = $this->variant(['quantity' => 10]);

    $this->actingAs($this->userWithRole('customer'), 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [
          ['product_variant_id' => $variant->id, 'quantity' => 1],
          ['product_variant_id' => $variant->id, 'quantity' => 2],
        ],
        'shipping_zone_id' => $this->zone()->id,
      ])->assertStatus(422);

    $this->assertDatabaseCount('orders', 0);
  }

  public function test_order_rejects_non_positive_quantities(): void
  {
    $variant = $this->variant(['quantity' => 10]);

    $this->actingAs($this->userWithRole('customer'), 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 0]],
        'shipping_zone_id' => $this->zone()->id,
      ])
      ->assertStatus(422)
      ->assertJsonValidationErrors('items.0.quantity');
  }

  public function test_shipping_zones_endpoint_lists_only_active_zones_in_display_order(): void
  {
    ShippingZone::factory()->create([
      'name_en' => 'Cairo & Giza',
      'name_ar' => 'القاهرة والجيزة',
      'fee' => '50.00',
      'free_over' => '1500.00',
      'sort_order' => 1,
    ]);
    ShippingZone::factory()->create([
      'name_en' => 'Alexandria',
      'name_ar' => 'الإسكندرية',
      'fee' => '60.00',
      'free_over' => null,
      'sort_order' => 2,
    ]);
    ShippingZone::factory()->inactive()->create([
      'name_en' => 'Aswan',
      'name_ar' => 'أسوان',
      'sort_order' => 0,
    ]);

    // Without ?lang the app locale (en in tests) is used.
    $this->getJson('/api/v1/shipping-zones')
      ->assertOk()
      ->assertJsonPath('data.0.name', 'Cairo & Giza');

    // Arabic names follow ?lang, and the inactive zone is never offered.
    $this->getJson('/api/v1/shipping-zones?lang=ar')
      ->assertOk()
      ->assertJsonCount(2, 'data')
      ->assertJsonPath('data.0.name', 'القاهرة والجيزة')
      ->assertJsonPath('data.0.fee', '50.00')
      ->assertJsonPath('data.0.freeOver', '1500.00')
      ->assertJsonPath('data.1.name', 'الإسكندرية')
      ->assertJsonPath('data.1.freeOver', null);
  }

  public function test_order_item_factory_snapshots_the_chosen_variant(): void
  {
    $item = OrderItem::factory()->create();

    $this->assertSame($item->variant->product_id, $item->product_id);
    $this->assertSame($item->variant->sku, $item->sku);
    $this->assertNotNull($item->product_name);
    $this->assertSame(
      number_format((float) $item->unit_price * $item->quantity, 2, '.', ''),
      $item->line_total
    );
  }

  public function test_checkout_snapshots_the_products_primary_photo_on_each_line(): void
  {
    $variant = $this->variant(['quantity' => 5]);
    $product = $variant->product;

    // Inserted out of order on purpose: `sort_order` picks the primary photo,
    // not the id.
    Image::factory()->for($product, 'imageable')->create([
      'image_url' => 'https://example.test/second.jpg',
      'sort_order' => 20,
    ]);
    Image::factory()->for($product, 'imageable')->create([
      'image_url' => 'https://example.test/first.jpg',
      'sort_order' => 0,
    ]);

    $this->actingAs($this->userWithRole('customer'), 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        'shipping_zone_id' => $this->zone()->id,
      ])
      ->assertCreated()
      ->assertJsonPath('data.items.0.image', 'https://example.test/first.jpg');
  }

  public function test_checkout_snapshots_the_ordered_colors_photo(): void
  {
    // Photos live on the variant rows (that is exactly how the colors endpoint
    // groups them: one gallery per color). The receipt must therefore follow the
    // ordered color, not the product's first photo — picking navy must not save
    // the white picture.
    $variant = $this->variant(['quantity' => 5, 'color_en' => 'Navy']);
    $product = $variant->product;

    Image::factory()->for($product, 'imageable')->create([
      'image_url' => 'https://example.test/product-white.jpg',
      'sort_order' => 0,
    ]);
    Image::factory()->for($variant, 'imageable')->create([
      'image_url' => 'https://example.test/variant-navy.jpg',
      'sort_order' => 0,
    ]);

    $this->actingAs($this->userWithRole('customer'), 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        'shipping_zone_id' => $this->zone()->id,
      ])
      ->assertCreated()
      // Variant gallery wins over the product gallery.
      ->assertJsonPath('data.items.0.image', 'https://example.test/variant-navy.jpg');
  }

  public function test_the_receipt_keeps_its_photo_after_the_product_is_deleted(): void
  {
    // A line is a receipt: deleting the catalog row (panel "delete product")
    // nulls the FKs and drops the relation, but the snapshot must survive —
    // including the photo, which the API otherwise cannot serve any more.
    $customer = $this->userWithRole('customer');
    $variant = $this->variant(['quantity' => 5]);
    $product = $variant->product;
    $productName = $product->name;

    Image::factory()->for($product, 'imageable')->create([
      'image_url' => 'https://example.test/tee.jpg',
    ]);

    $orderId = $this->actingAs($customer, 'sanctum')
      ->postJson('/api/v1/orders', [
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 2]],
        'shipping_zone_id' => $this->zone()->id,
      ])
      ->assertCreated()
      ->json('data.id');

    $product->delete();

    $this->actingAs($customer, 'sanctum')
      ->getJson("/api/v1/orders/{$orderId}")
      ->assertOk()
      // Catalog is gone (relation null), the receipt is not.
      ->assertJsonPath('data.items.0.product', null)
      ->assertJsonPath('data.items.0.productName', $productName)
      ->assertJsonPath('data.items.0.quantity', 2)
      ->assertJsonPath('data.items.0.image', 'https://example.test/tee.jpg');
  }

  public function test_admin_can_list_every_order(): void
  {
    Order::factory()->count(3)->create();

    $this->actingAs($this->userWithRole('admin'), 'sanctum')
      ->getJson('/api/v1/orders')
      ->assertOk()
      ->assertJsonCount(3, 'data')
      ->assertJsonPath('data.0.itemsCount', 0)
      // Every listed order exposes its number and its customer.
      ->assertJsonPath('data.0.number', fn ($number) => is_string($number)
        && preg_match('/^ORD-\d{4}-\d{6}$/', $number) === 1)
      ->assertJsonPath('data.0.customer.id', fn ($id) => is_int($id));
  }

  public function test_customer_lists_only_their_own_orders(): void
  {
    $customer = $this->userWithRole('customer');
    $otherCustomer = $this->userWithRole('customer');

    $mine = Order::factory()->count(2)->create(['user_id' => $customer->id]);
    Order::factory()->create(['user_id' => $otherCustomer->id]);

    $this->actingAs($customer, 'sanctum')
      ->getJson('/api/v1/orders')
      ->assertOk()
      // Same endpoint as the back office, scoped by the controller: only this
      // customer's two orders come back, newest first.
      ->assertJsonCount(2, 'data')
      ->assertJsonPath('data.0.id', $mine->last()->id)
      ->assertJsonPath('data.1.id', $mine->first()->id)
      ->assertJsonPath('data.0.customer.id', $customer->id);
  }

  public function test_customer_without_orders_gets_an_empty_list(): void
  {
    // Not a 404: an empty history is a valid answer for a signed-in shopper.
    $this->actingAs($this->userWithRole('customer'), 'sanctum')
      ->getJson('/api/v1/orders')
      ->assertOk()
      ->assertJsonCount(0, 'data');
  }

  public function test_guest_cannot_list_orders(): void
  {
    $this->getJson('/api/v1/orders')
      ->assertStatus(401)
      ->assertExactJson([
        'message' => 'Authentication required. Please login first',
        'status' => 401,
      ]);
  }

  public function test_owner_can_view_their_order(): void
  {
    $customer = $this->userWithRole('customer');
    $order = Order::factory()->create(['user_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
      ->getJson("/api/v1/orders/{$order->id}")
      ->assertOk()
      ->assertJsonPath('data.id', $order->id)
      ->assertJsonPath('data.number', $order->number)
      ->assertJsonPath('data.customer.id', $customer->id);
  }

  public function test_another_customer_cannot_view_someone_elses_order(): void
  {
    $owner = $this->userWithRole('customer');
    $other = $this->userWithRole('customer');
    $order = Order::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($other, 'sanctum')
      ->getJson("/api/v1/orders/{$order->id}")
      ->assertStatus(403);
  }

  public function test_admin_can_view_any_customers_order(): void
  {
    $order = Order::factory()->create();

    $this->actingAs($this->userWithRole('admin'), 'sanctum')
      ->getJson("/api/v1/orders/{$order->id}")
      ->assertOk()
      ->assertJsonPath('data.id', $order->id)
      ->assertJsonPath('data.customer.id', $order->user_id);
  }

  public function test_unknown_order_returns_the_json_404_payload(): void
  {
    $this->actingAs($this->userWithRole('admin'), 'sanctum')
      ->getJson('/api/v1/orders/999999')
      ->assertStatus(404)
      ->assertExactJson([
        'message' => 'Order (999999) not found, try to refresh the order list or use the correct id.',
        'status' => 404,
      ]);
  }

  public function test_admin_can_update_the_order_status(): void
  {
    $order = Order::factory()->status('pending')->create();

    $this->actingAs($this->userWithRole('admin'), 'sanctum')
      ->patchJson("/api/v1/orders/{$order->id}", ['status' => 'shipped'])
      ->assertOk()
      ->assertJsonPath('data.status', 'shipped');

    $this->assertSame('shipped', $order->fresh()->status);
  }

  public function test_update_rejects_an_unknown_status(): void
  {
    $order = Order::factory()->create();

    $this->actingAs($this->userWithRole('admin'), 'sanctum')
      ->patchJson("/api/v1/orders/{$order->id}", ['status' => 'lost'])
      ->assertStatus(422)
      ->assertJsonValidationErrors('status');
  }

  public function test_customer_cannot_update_an_order(): void
  {
    $customer = $this->userWithRole('customer');
    $order = Order::factory()->create(['user_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
      ->patchJson("/api/v1/orders/{$order->id}", ['status' => 'delivered'])
      ->assertStatus(403);
  }

  public function test_admin_can_delete_an_order(): void
  {
    $order = Order::factory()->create();

    $this->actingAs($this->userWithRole('admin'), 'sanctum')
      ->deleteJson("/api/v1/orders/{$order->id}")
      ->assertNoContent();

    // Soft delete: the financial record is hidden, not destroyed.
    $this->assertSoftDeleted('orders', ['id' => $order->id]);

    $this->actingAs($this->userWithRole('admin'), 'sanctum')
      ->getJson("/api/v1/orders/{$order->id}")
      ->assertStatus(404);
  }

  public function test_customer_cannot_delete_an_order(): void
  {
    $customer = $this->userWithRole('customer');
    $order = Order::factory()->create(['user_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
      ->deleteJson("/api/v1/orders/{$order->id}")
      ->assertStatus(403);

    $this->assertDatabaseHas('orders', ['id' => $order->id]);
  }
}
