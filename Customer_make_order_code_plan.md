# Customer purchase flow — current implementation and planning

> Scope: how an order is placed today in the JSON API, what happens to stock and
> status afterwards, and what is missing before this can be called a real
> purchase flow.
>
> This is a planning document only. No code was changed to produce it.
>
> Sources: `routes/api.php`, `app/Http/Controllers/Api/V1/OrderController.php`,
> `app/Http/Requests/StoreOrderRequest.php`, `app/Http/Requests/UpdateOrderRequest.php`,
> `app/Models/Order.php`, `app/Models/OrderItem.php`, `app/Policies/OrderPolicy.php`,
> `app/Exceptions/OrderConflictException.php`,
> `app/Http/Resources/Api/V1/OrderResource.php`,
> `app/Http/Resources/Api/V1/OrderItemResource.php`, the `orders` /
> `order_items` / `product_variants` migrations, the Filament order resource,
> and `tests/Feature/OrderEndpointTest.php`.

---

## 1. The flow, step by step

### 0. Browsing (public)

`GET /categories`, `/products`, `/products/{slug}`, `/products/{slug}/colors`.

Variants carry `size`, `color`, `price`, `quantity`, `is_active`. There is no
server-side cart: the cart lives in the SPA (`localStorage` per the handoff
docs), so the API never sees it before checkout.

### 1. Authentication

`POST /api/v1/auth/register` or `/auth/login` returns a Sanctum bearer token;
registration creates the `customer` role.

Checkout is behind `auth:sanctum` (`routes/api.php:37`), so **any** authenticated
user passes — there is no `customer`-only check. `OrderPolicy@create` exists but
is never called.

### 2. `POST /api/v1/orders` — `OrderController@store`

Validated by `StoreOrderRequest`; the payload is only
`items[] = { product_variant_id, quantity }`:

- at least one line, at most 99 units per line;
- `product_variant_id` must exist and may not repeat (`distinct`, with a custom
  message telling the client to merge quantities);
- prices are deliberately **not** part of the contract.

Inside `DB::transaction` (`OrderController.php:47-108`):

1. Load every chosen variant with its product, keyed by id.
2. Per line: `is_active = false` → **409**
   `Size «XL» is no longer available.`
3. **Atomic stock gate**
   (`UPDATE product_variants SET quantity = quantity - N WHERE id = ? AND is_active = 1 AND quantity >= N`).
   If no row is affected, another request took the last units → **409**
   `Size «M» is out of stock: only 2 left, 3 requested.`
   Check and write are one statement, so two simultaneous checkouts cannot both
   pass the stock check.
4. Snapshot the unit price: `variant.price ?? variant.product.price`, always
   read from the database, never from the request.
5. Accumulate the total in cents (to avoid float drift), then create the
   `orders` row (`user_id`, `status = pending`, `total_amount`) and the
   `order_items` rows (`product_id`, `product_variant_id`, `quantity`,
   `unit_price`).
6. Any failure rolls the entire transaction back — order rows *and* stock
   decrements.

Response **201** with `OrderResource`: `id`, `status`, `totalAmount`,
`itemsCount`, `customer`, `items[]` (each with `unitPrice`, `lineTotal`, and
compact product/variant snapshots), `createdAt`, `updatedAt`.

Error codes: **401** no token, **422** malformed payload, **404** unknown order,
**403** another customer's order, **409** inactive variant / insufficient stock.

### 3. After the order exists

- Stock is decremented **immediately** at checkout; there is no reservation or
  expiry concept.
- The customer can read the order via `GET /orders/{id}` (owner-only). They
  cannot list their own orders — `GET /me/orders` is only "planned".
- The shop works the order in Filament `/admin/orders`: status filter, view,
  edit **status only** (customer and total are read-only), delete.
  `PATCH /api/v1/orders/{id}` does the same over the API and is admin-only.
- `GET /orders` (all orders, newest first) is admin-only and unpaginated.
- `DELETE /orders/{id}` is admin-only; `order_items` cascade at the DB level.
- Nothing else happens: no payment, no email/notification, no shipping step, no
  stock restoration.

---

## 2. What is missing before this is a real purchase

| Area | Current state |
|---|---|
| Payment | None. No gateway, no payment intent/status/webhook; the order is `pending` without money moving. |
| Shipping & tax | None. No address, method, fee or tax; `total_amount` is goods only. |
| Customer history / cancel | Missing. `GET /me/orders` and `POST /orders/{id}/cancel` are documented as planned only. |
| Stock lifecycle | Cancel or delete never restocks; an abandoned/unpaid order holds stock forever (no reservation expiry). |
| Status rules | Any status → any status. No allowed transitions, no per-stage timestamps, no audit of who changed it; concurrent admin edits are last-write-wins. |
| Idempotency | None. A double-tap or client retry creates a second order and takes stock twice. |
| Order identity | No human-readable order number — only the auto-increment `id`, which is all support has to work with. |
| Guest checkout | Impossible: `orders.user_id` is NOT NULL, and deleting an account cascades away its order history. |
| Multi-line deadlocks | Variants are decremented in client-supplied order; two carts with reversed lines can deadlock in MySQL. Sorting the ids before the decrement loop removes it. |
| Publish state | Only variant `is_active` is checked; `products` has no active/published column, so an "unpublished" product is still buyable while its variants are active. |
| Pagination / limits | `GET /orders` returns every order unpaginated; no max lines per order; no throttle on checkout (only register/login are throttled). |
| Notifications | None to the customer or the shop (order placed, shipped, cancelled). |
| Dead code / stale docs | `OrderPolicy@create` is unused; `Order::user()` still says "null for guest checkouts" although the column is non-nullable. |
| Currency | No currency column; totals are computed as cents from decimal strings. Fine for EGP-only, not for multi-currency. |

---

## 3. Open business decision

Because stock is decremented at `POST /orders` and nothing restores it, the
question "when is stock actually committed?" (at order placement vs at payment)
is still undecided. Everything downstream depends on that answer:

- cancellation and stock restoration;
- unpaid-order cleanup / reservation expiry;
- whether admins should be able to cancel from the panel;
- whether idempotency and payment-intent wiring are needed at checkout time.

Recommendation for planning: decide this first, then sequence the work as
payment → status state machine → customer history/cancel → stock restoration →
notifications.
