<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\OrderPlaced;
use App\Exceptions\OrderConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Requests\UpdateOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
  /**
   * Relations every order payload needs. Kept in one place so index, store,
   * show and update always return the same shape.
   */
  private const RELATIONS = ['user', 'items.product', 'items.variant'];

  /**
   * Order list, newest first, with the customer and their lines.
   *
   * One endpoint, two audiences: an admin gets the whole shop (the back-office
   * list), a customer gets only their own history (the storefront's orders
   * page). Scoping happens in the query rather than with a separate endpoint so
   * the storefront has a single URL to fetch and the payload shape is identical.
   */
  public function index(Request $request)
  {
    Gate::authorize('viewAny', Order::class);

    /** @var \App\Models\User $user */
    $user = $request->user();

    $orders = Order::query()
      ->with(self::RELATIONS)
      ->withCount('items')
      // A customer must never see another customer's order; admins skip the
      // filter and receive every row.
      ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->getKey()))
      ->latest('id')
      ->get();

    return OrderResource::collection($orders);
  }

  /**
   * Place an order for the authenticated customer.
   *
   * The whole checkout runs in one transaction:
   *  1. read the chosen variants and the delivery zone,
   *  2. reject inactive ones (409),
   *  3. decrement stock with a guarded UPDATE (quantity >= ordered), which is
   *     the actual oversell gate — if it affects no row, another request took
   *     the last unit and we abort with 409,
   *  4. write the order and its price snapshots, then the total.
   *
   * Prices and the shipping fee always come from the database, never from the
   * request.
   */
  public function store(StoreOrderRequest $request)
  {
    // Guaranteed by the auth:sanctum middleware on the route.
    $user = $request->user();

    $lines = $request->validated('items');
    $zoneId = (int) $request->validated('shipping_zone_id');

    $order = DB::transaction(function () use ($lines, $user, $zoneId) {
      // Re-read inside the transaction: the zone may have been deactivated
      // between validation and checkout.
      $zone = ShippingZone::query()
        ->whereKey($zoneId)
        ->where('is_active', true)
        ->first();

      if (! $zone) {
        throw ValidationException::withMessages([
          'shipping_zone_id' => __('validation.custom.shipping_zone_id.exists'),
        ]);
      }

      $variants = ProductVariant::query()
        // Both galleries are eager-loaded ONCE for the whole checkout (never per
        // line): the ordered variant's own photo is the primary choice (a navy
        // tee must not come back with the white photo), the product gallery is
        // the fallback for variants that carry no photos. Snapshotting keeps the
        // receipt rendering after the product/gallery is deleted.
        ->with(['images', 'product.images'])
        ->whereIn('id', array_column($lines, 'product_variant_id'))
        ->get()
        ->keyBy('id');

      $items = [];
      $subtotalCents = 0;

      foreach ($lines as $line) {
        /** @var ProductVariant $variant */
        $variant = $variants->get($line['product_variant_id']);
        $quantity = (int) $line['quantity'];

        if (! $variant->is_active) {
          throw OrderConflictException::unavailable($variant);
        }

        // Guarded decrement: the WHERE clause makes the check and the write a
        // single atomic statement, so two simultaneous checkouts cannot both
        // pass the stock check.
        $decremented = ProductVariant::query()
          ->whereKey($variant->id)
          ->where('is_active', true)
          ->where('quantity', '>=', $quantity)
          ->decrement('quantity', $quantity);

        if ($decremented === 0) {
          throw OrderConflictException::insufficientStock($variant, $quantity);
        }

        // Variant price wins; a null variant price falls back to the product.
        $unitPrice = $variant->price ?? $variant->product->price;
        $lineCents = (int) round((float) $unitPrice * 100) * $quantity;

        // Snapshot what was bought: the catalog rows can change or disappear,
        // the receipt must not.
        $items[] = [
          'product_id' => $variant->product_id,
          'product_name' => $variant->product->name,
          'variant_label' => trim(implode(' / ', array_filter([
            $variant->color_en,
            $variant->size,
          ]))) ?: null,
          'sku' => $variant->sku,
          // Raw value (URL or public-disk path); OrderItem resolves it on read.
          // The variant's own gallery comes first — it is where the catalog keeps
          // a color's photos (see ProductColorsResource) — then the product
          // gallery, so a shopper who picked navy never gets the white photo.
          'image_url' => $variant->images
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->first()?->getRawOriginal('image_url')
            ?? $variant->product->images->first()?->getRawOriginal('image_url'),
          'product_variant_id' => $variant->id,
          'quantity' => $quantity,
          'unit_price' => $unitPrice,
          'line_total' => number_format($lineCents / 100, 2, '.', ''),
        ];

        // Sum in cents so decimal money never picks up float rounding drift.
        $subtotalCents += $lineCents;
      }

      $subtotal = $subtotalCents / 100;
      // The zone decides the fee (free shipping above its threshold); the
      // client never sends an amount.
      $shippingCents = (int) round((float) $zone->feeFor($subtotal) * 100);
      $totalCents = $subtotalCents + $shippingCents;

      $order = Order::create([
        // Nullable since the history-safe migration: null only for orders
        // whose customer account was deleted.
        'user_id' => $user->id,
        'status' => 'pending',
        'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
        'shipping_amount' => number_format($shippingCents / 100, 2, '.', ''),
        'discount_amount' => '0.00',
        'shipping_label_en' => $zone->name_en,
        'shipping_label_ar' => $zone->name_ar,
        'shipping_zone_id' => $zone->id,
        'total_amount' => number_format($totalCents / 100, 2, '.', ''),
      ]);

      $order->items()->createMany($items);

      return $order;
    });

    $order->load(self::RELATIONS)->loadCount('items');

    // Only after the transaction returned: a 409 (stock/zone) rolls back and
    // must never notify admins about an order that does not exist.
    OrderPlaced::dispatch($order);

    return (new OrderResource($order))->response()->setStatusCode(201);
  }

  /**
   * Show one order to its owner or an admin.
   * Explicit lookup keeps the project's resource-named JSON 404 body.
   */
  public function show(Request $request, string $order)
  {
    $item = $this->findOrder($order);

    if (! $item) {
      return $this->notFound($order);
    }

    Gate::authorize('view', $item);

    return new OrderResource($item);
  }

  /**
   * Update the order status (admin only). Items, price snapshots and the total
   * are historical records and stay immutable.
   */
  public function update(UpdateOrderRequest $request, string $order)
  {
    $item = $this->findOrder($order);

    if (! $item) {
      return $this->notFound($order);
    }

    Gate::authorize('update', $item);

    $item->update(['status' => $request->validated('status')]);

    $item->load(self::RELATIONS)->loadCount('items');

    return new OrderResource($item);
  }

  /**
   * Delete an order (admin only). `order_items` rows cascade at the DB level.
   */
  public function destroy(string $order)
  {
    $item = $this->findOrder($order);

    if (! $item) {
      return $this->notFound($order);
    }

    Gate::authorize('delete', $item);

    $item->delete();

    return response()->noContent();
  }

  /**
   * Look an order up by id with everything the resource renders.
   */
  private function findOrder(string $id): ?Order
  {
    return Order::query()
      ->with(self::RELATIONS)
      ->withCount('items')
      ->find($id);
  }

  /**
   * Shared not-found payload (see AGENTS.md § 5).
   */
  private function notFound(string $id)
  {
    return response()->json([
      'message' => "Order ($id) not found, try to refresh the order list or use the correct id.",
      'status' => 404,
    ], 404);
  }
}
