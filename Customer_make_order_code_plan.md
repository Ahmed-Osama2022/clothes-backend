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

> **Status (2026-11-19): the recommended shipping + schema design is implemented.**
>
> - `shipping_zones` table, model, seeder, factory, `GET /api/v1/shipping-zones`,
>   and a Filament CRUD resource.
> - Checkout requires an active `shipping_zone_id`; the server computes
>   `subtotal + shipping - discount`, applies `free_over`, and stores the fee plus
>   localized labels on the order.
> - `orders` gained `number`, the money breakdown, `shipping_zone_id`,
>   soft deletes, indexes and a nullable `user_id` (`nullOnDelete`).
> - `order_items` keeps its history: `product_id` is nullable (`nullOnDelete`)
>   and lines snapshot `product_name`, `variant_label`, `sku` and `line_total`.
> - Not implemented yet: delivery address/recipient fields, payments, the status
>   state machine, `GET /me/orders` and `POST /orders/{order}/cancel`.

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

---

## 4. Shipping charge — should the admin be able to edit it?

A shipping charge can be edited in four different places, and they are not
equivalent: editing the **rate policy** is safe, editing a **placed order** is
not.

| Option | What the admin edits | What the order stores | Pros | Cons | Verdict |
|---|---|---|---|---|---|
| A. Free shipping everywhere | nothing | `shipping_amount = 0` | zero code, no disputes | no revenue recovery; unrealistic for Egypt | Only if the business decides so |
| B. One global flat fee in a settings page | a single number | `shipping_amount` snapshot | ~1 form, 1 column; fee changes apply only to new orders | same fee to Cairo and Aswan; no free-shipping threshold | Acceptable MVP |
| C. Shipping zones / rate table (`shipping_zones`) | rows: zone name, fee, free-over, active | `shipping_zone_id` + `shipping_label` + `shipping_amount` | realistic per-governorate pricing; history stays reproducible; admin CRUD in Filament | new table + resource + checkout wiring | **Recommended** |
| D. Per-order editable charge on the order form | the charge of one order | the edited amount is the record | handles remote areas/negotiation | rewrites the price after placement; needs recalculation, audit and customer re-confirmation; invites disputes | Only as an audited exception |
| E. Charge computed on the client and posted | the client | whatever was sent | none | trivial price tampering | Never |

**Recommendation:** C, plus D only as a constrained exception.

- The fee is a **policy**, the order is a **fact**. Admins should edit the rate
  table, and the order should freeze the amount that was actually charged
  (`shipping_amount`) together with a human label (`shipping_label`) and the
  zone id for reporting.
- A per-order override is legitimate (remote village, bulk deal), but it must be:
  admin-only, require a reason, recompute `total_amount` **server-side**, be
  recorded in an audit trail, and be allowed only while the order is
  `pending`/`processing` (and unpaid, once payments exist).
- The free-shipping threshold belongs on the zone row (`free_over`), not on the
  order — otherwise two customers in the same city can pay different fees with
  no explanation.
- Whatever is chosen, the client must never send the fee: checkout receives the
  zone/address, the server resolves the active rate and computes the total.

Minimum shape of the rate table:

```
shipping_zones
  id
  name_en, name_ar          -- "Cairo & Giza", "الدلتا"
  fee decimal(10,2)         -- EGP, 0 allowed (free zone)
  free_over decimal(10,2) nullable   -- order subtotal that makes it free
  is_active boolean default true
  position smallint default 0
  timestamps
```

Seed 3–5 groups (Cairo/Giza, Alexandria, Delta, Upper Egypt, Red Sea/Sinai)
rather than one row per governorate; splitting later is a data change, not a
schema change.

---

## 5. Does the `orders` table need to change?

Verified against the live schema (`php artisan db:table orders`): 6 columns
(`id`, `user_id`, `status`, `total_amount`, `created_at`, `updated_at`), a plain
PK, one FK index, and `user_id` declared `ON DELETE CASCADE`.

### 5.1 Blocking findings in the current schema

| # | Finding | Effect today |
|---|---|---|
| 1 | `orders.user_id` is `NOT NULL ... ON DELETE CASCADE` | Deleting a customer from the Filament panel **erases their orders** (and the lines). Accounting/history is destroyed. Guests can never check out. |
| 2 | `order_items.product_id` is `NOT NULL ... ON DELETE CASCADE` | Deleting a product in the panel **deletes the historical order lines**; the parent order keeps its `total_amount` but its items no longer add up. Verified FK. |
| 3 | No address / phone fields | The shop cannot deliver anything; there is nowhere to ship to. |
| 4 | No `subtotal` / `shipping_amount` / `discount_amount` | `total_amount` is goods-only and cannot be decomposed once shipping or a discount is added. |
| 5 | No order number | Support, invoices and couriers only have the auto-increment id (which also leaks volume). |
| 6 | No product/variant snapshot on `order_items` | When a variant is deleted (`SET NULL`) the line keeps a price but loses what was bought — no name, size, colour or SKU. |
| 7 | No soft deletes | Admin "Delete" is irreversible for an accounting record. |
| 8 | No index on `status` / `created_at` | The admin status filter and the future customer-history query do full scans. |
| 9 | Status enum has no payment/refund states | Cannot represent paid, refunded or returned once payments exist. |
| 10 | No `currency` | Fine while EGP-only; a blocker for a second currency. |

### 5.2 Proposed `orders` columns

| Column | Now | Suggested | Why | Backfill |
|---|---|---|---|---|
| `id` | bigint PK | keep | internal id | — |
| `number` | — | `string(24) unique` (`ORD-2026-000123`) | support/invoice/courier reference | generate for existing rows |
| `user_id` | NOT NULL, cascade | nullable + `nullOnDelete` (or `restrict`) | keep history when an account is deleted; enables guest checkout | keep values |
| `status` | enum(5), default `pending` | keep, add `pending_payment` / `paid` / `refunded` / `returned` when payments ship | payment lifecycle | default for existing rows |
| `subtotal` | — | `decimal(10,2)` | goods-only amount | `= total_amount` |
| `shipping_amount` | — | `decimal(10,2) default 0` | amount actually charged, frozen | `0` |
| `shipping_label` | — | `string(120) nullable` | readable snapshot ("Cairo & Giza – standard") | `null` |
| `shipping_zone_id` | — | nullable FK → `shipping_zones`, `nullOnDelete` | reporting; rate changes never rewrite the order | `null` |
| `discount_amount` | — | `decimal(10,2) default 0` | coupons later; keeps the math explicit | `0` |
| `total_amount` | decimal(10,2) | keep | must equal `subtotal + shipping - discount`, computed server-side | unchanged |
| `currency` | — | `char(3) default 'EGP'` (optional) | future-proofing | `'EGP'` |
| `recipient_name`, `phone` | — | `string(120)`, `string(20)` | delivery | nullable |
| `governorate`, `city`, `address_line`, `notes` | — | columns on `orders` (MVP) | cannot ship without an address | nullable |
| `cancelled_at` | — | `timestamp nullable` | status timeline / SLA | `null` |
| `deleted_at` | — | `softDeletes` | orders must never disappear | `null` |
| indexes | PK + `user_id` | + `(status, created_at)`, `(user_id, created_at)` | admin filters, customer history | — |

Address decision: keep the address **on the order** for now (one shipment, one
address). Split into `order_addresses` only when billing ≠ shipping or an order
can have several shipments — that is a later, additive change.

### 5.3 Proposed `order_items` changes

| Column | Now | Suggested | Why |
|---|---|---|---|
| `order_id` | NOT NULL, cascade | keep | lines belong to the order |
| `product_id` | NOT NULL, **cascade delete** | nullable + `nullOnDelete` (or `restrict`) | deleting a product must not delete history |
| `product_variant_id` | nullable, `SET NULL` | keep | correct behaviour |
| `product_name` | — | `string(255)` snapshot | show what was bought after the catalog changes |
| `variant_label` | — | `string(60)` snapshot (colour / size) | same |
| `sku` | — | `string(64) nullable` snapshot | support and returns |
| `quantity` | int | keep | — |
| `unit_price` | decimal(10,2) | keep | price snapshot |
| `line_total` | computed at runtime | `decimal(10,2)` stored | immutable receipt; avoids recomputing from live data |
| `discount_amount` | — | optional `decimal(10,2) default 0` | per-line promotions later |

### 5.4 Migration order (new migrations only — never edit the applied ones)

1. Additive `orders` columns with defaults + backfill (`subtotal = total_amount`,
   `shipping_amount = 0`), `number` generation, `softDeletes`.
2. `order_items`: relax `product_id` FK and add the snapshot columns (backfill
   from `products` / `product_variants` before the FK is relaxed).
3. `orders.user_id`: nullable + `nullOnDelete`/`restrict` (aligns with the guest
   checkout decision).
4. `shipping_zones` table + Filament resource + seeder.
5. Checkout wiring: `StoreOrderRequest` accepts the zone/address, the controller
   resolves the active rate and computes `subtotal + shipping - discount`;
   `OrderResource` exposes `subtotal`, `shippingAmount`, `shippingLabel`,
   address; docs + tests updated.
6. Payments, status state machine, customer history/cancel — after the above.

### 5.5 Spin-off work this creates

- `StoreOrderRequest` / `OrderController@store`: shipping resolution and total
  computation (never trust a client-sent fee).
- `OrderResource`: new fields; `docs/api/v1.php` Orders group examples.
- Filament: `ShippingZoneResource` (CRUD), order form shows the snapshot
  read-only; an audited "adjust shipping" action instead of a free input.
- Tests: flat-fee vs zone fee, free-over threshold, per-order override refused on
  `shipped`, product deletion no longer removes order lines, user deletion keeps
  orders.
