# OPENCODE_WORK.md

Running reference of what the AI assistant changed in this repository, so the
chat output can stay short. Newest work is appended at the bottom.

**How to use:** after each task the assistant adds one dated section here and
replies with a one-line summary pointing to this file.

---

## Session 1

### 1. Project rules — `AGENTS.md`
Created the agent rules file with four rules:
- **Rule 1:** follow `.editorconfig` on every write (utf-8, LF, 2-space indent,
  final newline, no trailing whitespace; `*.md` keeps trailing whitespace).
- **Rule 2:** do not touch `config/`, `.env`, `.env.example` without asking first.
- **Rule 3:** comment harder classes/functions (business rules, non-obvious contracts).
- **Rule 4:** scaffold models with `php artisan make:model <Name> --all --api`
  (JSON-only API).

### 2. Schema reference — `DATABASE.md`
Wrote the table list from `BACKEND_HANDOFF.md` as a note file (git-ignored via
`.gitignore`).

### 3. Database chosen
Confirmed the project targets a relational DB (MySQL) — schema from the handoff:
`users, categories, products, product_sizes, reviews, promo, testimonials,
orders, order_items` (+ `images` we added).

### 4. Polymorphic `images` table
- Added `database/migrations/..._create_images_table.php`:
  `id`, `morphs('imageable')` (`imageable_type` + `imageable_id` + index),
  `url`, `sort_order` (unsigned smallint, default 0), timestamps.
- Removed the redundant `image` string column from
  `..._create_categories_table.php` (category gets images via the morph relation).

### 5. Image model + setup
- `app/Models/Image.php` — `$fillable` (`url`, `sort_order`) + `imageable(): MorphTo`.
- `app/Models/Category.php` — added `$fillable` and
  `images(): MorphMany` (`morphMany(Image::class, 'imageable')->orderBy('sort_order')`).
- `database/factories/ImageFactory.php` — `url` + `sort_order`; owner attached at
  call time via `->for($model, 'imageable')`.
- Scaffolded (minus a duplicate migration): `ImageController` (API),
  `StoreImageRequest`/`UpdateImageRequest`, `ImagePolicy`, `ImageSeeder`.

### 6. Soft deletes — PLANNED, NOT APPLIED
Plan was to add `$table->softDeletes()` + `SoftDeletes` trait to Category and
Product, and rebuild with `migrate:fresh` (user chose "edit original + refresh").
This was **not** executed — verified later: no `deleted_at` and no `SoftDeletes`
trait anywhere. Still to do.

### 7. `Order` + `OrderItem` models
User added the migrations/models; assistant added the model code:
- `app/Models/Order.php` — `$fillable` (`user_id`, `status`, `total_amount`),
  `total_amount` cast `decimal:2`, `user(): BelongsTo`, `items(): HasMany`.
- `app/Models/OrderItem.php` — `$fillable` (`order_id`, `product_id`, `size`,
  `quantity`, `unit_price`), casts (`quantity` int, `unit_price` decimal:2),
  `order(): BelongsTo`, `product(): BelongsTo`.

### 8. Migration fixes
- `..._create_products_sizes_table.php`: removed a stray dead line `('quantity');`.
- `..._create_orders_table.php`: `foreignIdFor('user_id')` → `foreignId('user_id')`
  (passing a column name to `foreignIdFor()` throws), and made `user_id`
  `nullable()->nullOnDelete()` so guests can check out (handoff §5).
- `..._create_order_items_table.php`: same fix for `order_id` / `product_id`.

### 9. API-layer work reverted
An order-placement controller/validation/routes were written, then removed at the
user's request so we stay on models + migrations. Reverted files:
`OrderController.php`, `StoreOrderRequest.php`, `CategoryFactory.php`,
`ProductFactory.php`, `OrderFactory.php`, `OrderItemFactory.php`, `routes/api.php`.
(`ImageController`/`ImagePolicy`/requests scaffolding remains.)

### 10. Factories + seeders
- `app/Models/ProductSize.php`: added `HasFactory`.
- `database/factories/ProductSizeFactory.php`: new (`product_id`, `size`, `quantity`;
  0 = sold out).
- Filled: `CategoryFactory`, `ProductFactory`, `OrderFactory`, `OrderItemFactory`
  (`ImageFactory` done in step 5; `UserFactory` already complete).
- Seeders:
  - `CategorySeeder` — the 3 required slugs, idempotent `updateOrCreate`.
  - `ProductSeeder` — 6 products per category + one `product_sizes` row per XS–XL.
  - `ImageSeeder` — 2 images per category, 3 per product (polymorphic).
  - `OrderSeeder` — orders for users + 2 guest orders (`user_id = null`).
  - `OrderItemSeeder` — line items, snapshots `unit_price`, recomputes `total_amount`.
  - `DatabaseSeeder` — wired in order: Category → Product → Image → Order → OrderItem.
- Verified via `php artisan migrate:fresh --seed`:
  11 users, 3 categories, 18 products, 90 sizes, 60 images, 12 orders (2 guest),
  17 items.

### 11. Auto slug + route binding — `HasSlug`
- Added `app/Models/Concerns/HasSlug.php`:
  - `bootHasSlug()` generates a unique `slug` from `name` on create when none is
    given (collisions get `-2`, `-3`, …).
  - `getRouteKeyName()` returns `slug`, so API routes bind by slug.
- `Category` and `Product` now `use HasSlug;`.
- Verified: `Summer Essentials` → `summer-essentials`, duplicate → `summer-essentials-2`,
  explicit slug preserved, route key = `slug`.

### 12. User roles — `roles` + `role_user` (many-to-many)
Decision: roles are many-to-many (not a `users.role` column). Guests remain
users-less (they only exist as `orders.user_id = null`), so no guest role row.
- `database/migrations/2026_10_11_225310_create_roles_table.php`:
  `id`, `name` (unique), timestamps.
- `database/migrations/2026_10_11_225311_create_role_user_table.php`:
  pivot `id`, `user_id` FK, `role_id` FK (both cascade), unique
  (`user_id`, `role_id`), timestamps.
  - Note: this file was renamed from `..._225310_...` to `..._225311_...`
    because `create_role_user` sorts before `create_roles` at the same
    timestamp, which would have run the pivot before the `roles` table existed.
- `app/Models/Role.php` — scaffolded per rule 4
  (`make:model Role --all --api`); `$fillable = ['name']`, `users(): BelongsToMany`.
- `app/Models/User.php` — added `roles(): BelongsToMany`, `hasRole(string): bool`,
  `isAdmin(): bool`.
- `RoleFactory` (unique name), `RoleSeeder` (idempotent `firstOrCreate` for
  `admin`, `customer`).
- `DatabaseSeeder` — seeds roles first, creates an admin
  (`admin@example.com`) + 10 customers + `test@example.com`, attaching roles.
- Scaffolded with the model (rule 4): `RoleController`, `RolePolicy`,
  `StoreRoleRequest`/`UpdateRoleRequest` (stubs, no routes yet).
- Verified via `migrate:fresh --seed`: roles `admin,customer`, 12 pivot rows,
  admin `isAdmin() = true`, customer `isAdmin() = false`.

---

## Session 2 — API reference page

### 1. Docs rule — `AGENTS.md` § 7 (+ § 6 exception)
Every API endpoint must now be documented in the same change. Single source of
truth is `docs/api/v1.php`; § 6 gained the one approved web-UI exception (the
internal docs page), kept separate from storefront work.

### 2. Reference content — `docs/api/v1.php`
Structured spec: meta (title/version/base URL/description), cross-cutting
conventions (localization, slugs, money, timestamps, errors, pagination), two
groups (`Catalog` with the 4 live endpoints, `Authentication` with `GET /api/user`)
and a `planned` list for the stubbed/unregistered routes. Examples were copied
from real responses of the running API.

### 3. Web route + controller + view
- `GET /docs/api` → `App\Http\Controllers\Docs\ApiDocsController@index`
  (`app/Http/Controllers/Docs/ApiDocsController.php`), which `require`s the spec
  and returns `resources/views/docs/api.blade.php`.
- `GET /docs` → 302 to `/docs/api`.
- View: single self-contained page (inline CSS, no build step, no external
  assets) with sticky sidebar, method/status badges, parameter tables, and
  pretty-printed JSON examples.

### 4. Verified
- `php artisan route:list --path=docs` shows both routes.
- `curl /docs/api` → 200 (~30 KB); `/docs` → 302.
- All 8 JSON example blocks decode as valid JSON after HTML-entity decoding.
- `php artisan test` still passes (2 skeleton tests).

### 5. Foldable endpoints
Each endpoint card is now a native `<details>/<summary>` accordion — collapsed by
default, opens only on click (keyboard accessible, no JS for the fold). A small
inline script adds a 250ms `cubic-bezier(0.4, 0, 0.2, 1)` height/fade/slide
transition for expand and collapse (instant under `prefers-reduced-motion`), and
opens the card targeted by a sidebar anchor (`#get-products-product`) so deep
links still land on an expanded endpoint. The chevron animates over the same
250ms.

---

## Session 3 — Real catalog images

### 1. `database/seeders/ImageSeeder.php`
Replaced the Faker placeholder URLs with a curated pool of **60 Unsplash
clothing/fashion photos** (`public const PHOTOS`), every link HTTP-verified and
visually reviewed. Photos are handed out sequentially: 2 per category, 3 per
product, `sort_order` 1..n so the first image is a stable hero. 60 links map
exactly onto 3×2 + 18×3 = 60 slots, so every gallery is distinct.

### 2. `database/factories/ImageFactory.php`
`url` now comes from `ImageSeeder::PHOTOS` (random element), so factory-made
images are never placeholders either — one source of truth for the pool.

### 3. `images.url` → `images.image_url` (aligned end to end)
Per the owner's decision, the column was renamed **in the original create
migration** (`$table->string('image_url')`) instead of adding a rename
migration, then the DB was rebuilt. Updated with it: `ImageFactory`
(`image_url`), `ImageSeeder` (`image_url`, back to plain `create()` since the
allow-list now matches), and `ImageResource` (`'url' => $this->image_url`, so the
public JSON key stays `url`). `docs/api/v1.php` examples now use real Unsplash
links instead of the old placeholder URLs.

### 4. Re-seeded (one-off, user-approved)
`php artisan migrate:fresh --seed` — 60 images, 60 distinct URLs, 0 placeholders,
2 images per category, 3 per product; other counts unchanged (12 users,
3 categories, 18 products, 360 variants, 32 orders, 48 items). Verified through
the API: `GET /api/v1/products/classic-white-tee` and
`GET /api/v1/categories/signature-collection` return the Unsplash URLs.

### 6. `ImageResource` aligned with the other resources
Image objects were the only snake_case payload (`sort_order`) and lacked
timestamps. Now: `id`, `url`, `sortOrder`, `createdAt`, `updatedAt` — same
camelCase + ISO-8601 shape as Category/Product/Variant. The 5 image examples in
`docs/api/v1.php` were updated to match (including a `+02:00` offset, since the
seeded rows are now in November). `Report.md` §3.4/§7.5 updated.

---

## Session 4 — Orders API

> Superseded in part by Session 5: checkout now requires authentication and
> `orders.user_id` is NOT NULL, so there are no guest orders anymore.

### 1. Model
`Order` gained `STATUSES` (mirrors the DB enum) and `items()` now orders by `id`,
so line order in the JSON is stable.

### 2. Validation — `app/Http/Requests/`
- `StoreOrderRequest`: `items` (array, min 1), `items.*.product_variant_id`
  (exists + `distinct`), `items.*.quantity` (1–99). **Prices are not accepted** —
  they are snapshotted from the DB. A custom message explains the `distinct` rule.
- `UpdateOrderRequest`: `status` must be one of `Order::STATUSES`; nothing else is
  mutable after checkout.

### 3. Checkout transaction — `OrderController@store`
Reads the variants, rejects inactive ones, then decrements with a **guarded
`UPDATE ... WHERE quantity >= ?`** (the atomic oversell gate — no lock, no
read-then-write race), snapshots `unit_price` (variant price, falling back to the
product price), sums the total **in cents** to avoid float drift, and writes the
order + items inside `DB::transaction`. Any shortfall throws
`OrderConflictException` → transaction rolls back → `409 {message, status}`.
Guests get `user_id = null`; a token/session links the order.

### 4. Resources
`OrderResource`: `id, status, totalAmount, itemsCount, customer{id,name,email}|null,
items[], createdAt, updatedAt`. `OrderItemResource`: `id, productId,
productVariantId, quantity, unitPrice, lineTotal, product{id,slug,name,title},
variant{id,size,color,colorHex,sku}` — nested snapshots stay compact, and the
product title / variant color honour `?lang=`.

### 5. Policy + routes
`OrderPolicy` is real: admin lists/updates/deletes, owner-or-admin views (guest
orders are admin-only). `Gate::authorize()` runs in every action.
`Route::apiResource('orders')->middlewareFor(['index','show','update','destroy'],
'auth:sanctum')` — checkout stays public for guests.

### 6. `bootstrap/app.php` — JSON-only API errors
Guests hitting a protected route without `Accept: application/json` used to 500
with `Route [login] not defined` (the default `redirectGuestsTo` calls
`route('login')`, which does not exist here). Now guests under `/api/*` get no
redirect and `shouldRenderJsonWhen` forces JSON rendering, so every API error
keeps the `{ message, status }` shape.

### 6b. Custom 401 body
An `AuthenticationException` renderer was added to `bootstrap/app.php`:
`/api/*` now answers `401 {"message":"Authentication required. Please login
first","status":401}` instead of the framework default
`{"message":"Unauthenticated."}`. It covers every protected route
(`/api/v1/orders*`, `/api/user`, future ones) and returns `null` for non-API
requests so web behaviour is unchanged. `docs/api/v1.php` 401 examples (6)
updated, and the two 401 tests now assert the exact body. Verified live:
`GET /api/v1/orders`, `GET /api/user` and a request without `Accept` all return
the new body with status 401; `/docs/api` renders it (0 "Unauthenticated.").

### 7. Docs
New **Orders** group in `docs/api/v1.php`: `GET/POST /orders`,
`GET/PUT|PATCH/DELETE /orders/{order}` with parameters (`lang`, body fields),
status codes (200/201/204/401/403/404/409/422) and accurate examples; the three
order rows were removed from `planned` (replaced by `/me/orders` and
`/orders/{order}/cancel`). The blade now prints "No response body." when a status
has `example => null` (used by 204).

### 8. Tests — `tests/Feature/OrderEndpointTest.php` (20 tests)
Guest checkout (total `89.48`, stock decremented, `customer: null`), authenticated
checkout linked to the account, `409` on insufficient stock (nothing written),
`409` on inactive variant, `422` for empty/unknown/duplicate/zero-quantity lines,
admin list vs customer `403` vs guest `401`, owner view vs other-customer `403`,
admin view of a guest order, JSON `404` payload, admin status update vs customer
`403`, invalid status `422`, admin delete `204` vs customer `403`.

### 9. Verified
- `php artisan test` → **29 passed** (121 assertions) on sqlite `:memory:`.
- Live smoke on MySQL (read-only): admin token → `GET /api/v1/orders?lang=ar`
  returns 27 orders with localized product title (`طقم استرخاء من قطعتين`) and
  color (`أبيض`), `itemsCount`, nullable `customer`; `GET /api/v1/orders/1` → 200.
  The temporary token was deleted afterwards.
- `/docs/api` renders 200 with the Orders group; unauthenticated calls return 401
  JSON.

---

## Session 5 — Orders belong to a customer (no guests)

### 1. Schema — `database/migrations/2026_10_11_221240_create_orders_table.php`
Per the owner's decision (dev project), the rule was changed **in the original
create migration** instead of adding an alter migration:
`foreignId('user_id')->constrained()->cascadeOnDelete()` — NOT NULL, and deleting a
user deletes their orders. The previously added
`..._make_orders_user_id_required.php` was deleted. Any environment that already
ran the old version needs `migrate:fresh` (or a rename-style alter) to pick it up.

### 2. API — checkout is authenticated
- `routes/api.php`: `Route::apiResource('orders', 'OrderController')->middleware('auth:sanctum')`
  (all five actions; the `middlewareFor(...)` carve-out for a public POST is gone).
- `OrderController@store`: `$user = $request->user()`; `user_id => $user->id`.
- `OrderPolicy`: guest-order branch removed; `view()` stays owner-or-admin.
- `StoreOrderRequest` / `OrderResource` docblocks no longer describe guests.

### 3. Factories & seeders hardened (they already existed)
- `OrderFactory`: `user_id => User::factory()` (never null), status from
  `Order::STATUSES`, new `status(string $status)` state helper.
- `OrderSeeder`: skips customers who already have orders (idempotent — re-running
  `db:seed` used to duplicate orders); still spreads dates over 12 months.
- `OrderItemSeeder`: skips orders that already have lines (no duplicate lines, no
  double recompute) and corrects `total_amount` with `timestamps = false` so the
  seeded "placed at" date is not overwritten.
- `User::orders()` hasMany added (used by the seeder, useful for `/me/orders`).

### 4. Tests
`tests/Feature/OrderEndpointTest.php` rewritten for the new contract: `POST`
without a token → `401`; authenticated checkout (total `89.48`, stock decremented,
`customer` always an object); `Order::factory()->create(['user_id' => null])`
throws `QueryException` (NOT NULL enforced by the DB); deleting a user cascades
their orders; all previous authorization/validation/`409` cases kept.

### 5. Docs
`docs/api/v1.php` Orders group: auth now "Sanctum" for every endpoint, POST gains a
`401` response and a `customer` object in its 201 example, every guest mention
removed. `DATABASE.md`, `API_DESIGN.md` and `BACKEND_HANDOFF.md` updated so the
frontend contract says checkout requires a signed-in customer.

---

## Session 6 — Authentication API

### 1. Routes — `routes/api.php`
Auth lives inside the versioned group, under an `auth` prefix:
`POST /api/v1/auth/register` and `POST /api/v1/auth/login` (public,
`throttle:6,1`), `POST /api/v1/auth/logout` and `GET /api/v1/auth/me`
(`auth:sanctum`). `GET /api/user` is kept as a legacy alias outside the prefix.

### 2. Controller — `app/Http/Controllers/Api/V1/AuthController.php`
- `register`: creates the user, assigns the `customer` role (self-registration can
  never create an admin), returns `201` + token.
- `login`: `Hash::check`; one generic `401 {"message":"Invalid email or password.","status":401}`
  for both unknown email and wrong password, so the endpoint cannot enumerate accounts.
- `logout`: deletes the `PersonalAccessToken` used for the call only (`204`), so
  other devices stay signed in.
- `me`: `UserResource` with role names.
- `respondWithToken()` keeps a single envelope for register/login:
  `{ "data": { "user": {...}, "token": "id|plainText", "tokenType": "Bearer" } }`.

### 3. Validation & serialization
- `RegisterRequest` / `LoginRequest`: trim + lowercase the email in
  `prepareForValidation()`; registration requires a unique email, a password of
  at least 8 characters (`Password::defaults()`) sent twice (`password` +
  `password_confirmation`, enforced by the `confirmed` rule); optional
  `device_name` labels the token.
- Both requests define an explicit `messages()` for every rule. The project
  ships no `lang/` files, so Laravel would otherwise answer with raw keys
  (`validation.unique`); the messages are what `docs/api/v1.php` documents
  (e.g. "An account with this email already exists. Try logging in instead.",
  "The two passwords do not match.", "The password must be at least 8
  characters long."). `password.min` overrides the message produced by the
  `Password` rule.
- New `UserResource` (camelCase, `roles` only when eager-loaded). Password,
  `remember_token` and token rows are never serialized.

### 4. Docs
`docs/api/v1.php` Authentication group now uses `base: /api/v1` and documents the
four endpoints (parameters, 200/201/204/401/422/429 with examples); `GET /user`
keeps its `/api` base through a per-endpoint `base` override added to the docs
blade. The auth rows were removed from `planned`. `API_DESIGN.md` and
`BACKEND_HANDOFF.md` auth tables now describe the bearer-token flow (the SPA
cookie/CSRF flow is still not enabled).

### 5. Verified
Live smoke on a throwaway server: register `201` (`customer` role + token), `me`
`200`, login `200` (second token), logout `204`, revoked token → `401` while the
first token still works, duplicate email → `422`, wrong password → `401`,
`/docs/api` `200` showing the four new paths. `php artisan test` → 31 passed.

---

## Session 7 — Arabic localization (?lang)

### 1. Locale middleware — `app/Http/Middleware/SetLocale.php`
Registered with `$middleware->api(prepend: [SetLocale::class])` in
`bootstrap/app.php`. A valid `?lang=en|ar` sets `app()->setLocale()` **before**
validation and authorization run, which is what makes 422/401 bodies bilingual;
any other value silently keeps `APP_LOCALE`. Content resources still resolve
their `{field}_{locale}` columns as before.

### 2. Translation files
`php artisan lang:publish` plus a full Arabic translation:
`lang/en/{auth,passwords,pagination,validation}.php` and the same four under
`lang/ar/`. `validation.php` carries the auth-specific messages in its `custom`
block and bilingual `attributes` (e.g. `items` → "عناصر الطلب") for the order
endpoints.

### 3. Auth messages now come from lang files
The `messages()` methods added to `RegisterRequest`/`LoginRequest` were removed —
hard-coded English defeats `?lang`. Their strings live in
`validation.custom` in both locales, so `password.confirmed` answers
"The two passwords do not match." or "كلمتا المرور غير متطابقتين." depending on
the request. The 401 renderer and the login failure use `__('auth.unauthenticated')`
and `__('auth.invalid_credentials')` (en/ar).

### 4. Tests & docs
`phpunit.xml` now pins `APP_LOCALE=en` / `APP_FALLBACK_LOCALE=en` (`.env` has
`ar`, and the tests assert the English docs examples). `docs/api/v1.php`: the
Localization convention states that 422/401 messages follow `?lang`, and every
auth endpoint documents a `lang` query parameter.

### 5. Verified
`?lang=en` → English 422/401 bodies; `?lang=ar` → Arabic; no `lang` → Arabic
(`APP_LOCALE=ar`); `?lang=fr` → default, no error. Orders 422/401 translated the
same way (`items` → "عناصر الطلب"). `php artisan test` → 31 passed.

---

## Session 8 — Photos on colors (variant images + derived `colors[]`)

### 1. The problem
`images` is polymorphic and listed `ProductVariant` as an owner, `ProductVariant::images()`
existed, and `ProductVariantResource` already emitted `images` — but the controllers
only eager-loaded `variants` (not `variants.images`) and the seeder attached photos to
categories and products only. So the admin's future "photo for a color" had nowhere
to appear.

### 2. Decision — per-variant storage, no migration
A color is not its own row; it is the group of variants sharing `color_en`. A photo
still attaches to a variant (the row that carries size + color), so:
- `ProductController@index/show` now eager-load `variants.images`;
- `ProductResource` emits a **derived** `colors` array (nothing stored): one entry per
  color with `key`, localized `name`, `colorHex`, `inStock`, `sizes`
  (`variantId`, `size`, `sku`, `price`, `quantity`, `isActive`) and `images` gathered
  from all of that color's variants, de-duplicated by URL and ordered by `sort_order`;
- `ProductVariantResource` keeps the per-variant `images` (now actually populated).
Images are read only from loaded relations, so building `colors` can never trigger an N+1.

### 3. Seeders/factories shaped like a live shop
- `ProductSeeder`: 2–3 colors per product (rotated through the palette, not the full
  matrix), one sold-out size per color, a stock curve (`XS 3 … M 18 … XL 7`), and a
  +10% price override on XL so `variant.price ?? product.price` is exercised.
- `ProductVariantFactory`: palette grew to 8 colors (Grey/Olive/Burgundy/Sand added)
  and gained `color('White')`, `outOfStock()` and `withStock(3)` states.
- `ImageSeeder`: two photos per category, three per product, and **two per color**
  written to every size row of that color (one bulk insert per product).
Result after `migrate:fresh --seed`: 225 variants, 512 images
(6 category + 54 product + 450 color), 45 sold-out variants, 45 XL price overrides.

### 4. Bug fixed on the way
The committed catch-all `$exceptions->render(Throwable …)` in `bootstrap/app.php` was
registered first and swallowed the specific handlers: `AuthenticationException`
answered `500 {"success":false,…}` and `ValidationException` lost its 422 body. It now
returns `null` for those two, so the 401 (`{message,status}`) and 422
(`{message,errors}`) responses are back. 7 order tests that were red are green again.

### 5. Docs + tests
`docs/api/v1.php`: new "Colors & images" convention, both product endpoints describe
`colors`, examples show variant images and the color gallery. `DATABASE.md` and
`API_DESIGN.md` updated with the new seed counts and the grouping rule.
`tests/Feature/ProductEndpointTest.php` (6 tests) pins grouping, de-duplication,
per-variant images, `?lang=ar` color names, the empty-variants case and the 404 body.
`php artisan test` → 37 passed / 155 assertions.

---

## Session 9 — Color galleries moved to their own endpoint

### 1. Product endpoints back to gallery + variants
`GET /products` and `GET /products/{slug}` no longer carry the derived `colors`
array. They return the product, its **own** `images[]` and its `variants[]` (the
variant resource emits `images` only when loaded, and the controllers no longer
load them, so variants stay lean). Controllers are back to
`with(['images', 'variants'])` / `with(['category', 'images', 'variants'])`.

### 2. New route — `GET /api/v1/products/{product}/colors`
`ProductController@colors` loads `variants.images` and returns
`ProductColorsResource`: a list of colors (`key`, localized `name`, `colorHex`,
`inStock`, `sizes[]` with `variantId`, and `images[]` de-duplicated by URL).
The grouping logic moved out of `ProductResource` into that resource, so it now
has exactly one consumer and one job. Same explicit 404 payload as `show()`.
Route registered next to the resource: `api.v1.products.colors`.

### 3. Demand-driven payload
A client that only needs the product header/gallery/sizes pays for 3 product
photos + 10 variants; only a client rendering a color gallery pays for the 2
photos per color. Seeder/factory data needed no change — the photos were already
written per color (`ImageSeeder`) and the palette/states from Session 8 still apply.

### 4. Docs + tests
`docs/api/v1.php`: products list/detail examples are gallery + variants again, a
new "Show the photos of a product grouped by color" endpoint is documented (params,
200 example, 404), and the "Colors & images" convention explains the opt-in call.
`API_DESIGN.md` updated. `ProductEndpointTest` now covers: `/colors` grouping and
de-duplication, `?lang=ar` color names, product payload has images + variants and
no `colors`/variant `images`, empty `/colors` for variant-less products, and the
404 body on both routes. `php artisan test` → 37 passed / 162 assertions.

---

## Session 10 — Filament admin panel (bilingual, light pink-purple)

### 1. Panel configuration
`AdminPanelProvider` is now the back office for the shop: path `/admin`, light
theme only (`darkMode(false)`), brand name "Clothes Shop", primary colour
`#9333ea` (purple extracted from the storefront build CSS) plus rose/emerald/
amber/sky status colours and slate neutrals. `maxContentWidth(Width::Full)` and
`sidebarCollapsibleOnDesktop()` keep wide tables usable while phones get the
off-canvas drawer. `FilamentInfoWidget` was dropped from the dashboard.

### 2. Access control
`User` implements `FilamentUser`; `canAccessPanel()` returns `isAdmin()`, so
customers are rejected with 403 while admins log in normally. The catalog /
content / media policies (Category, Product, ProductVariant, Image, Page,
PageSection, Role, OrderItem) now allow admins for
view/create/update/delete/deleteAny/reorder/restore/forceDelete — `deleteAny`
and `reorder` are the abilities Filament checks for bulk delete and drag-and-drop
ordering. `OrderPolicy` keeps its owner/admin rules untouched (the API depends on
them).

### 3. Resources
- **Catalog**: Categories (name/slug, EN+AR title/description, photos),
  Products (category, price, featured, EN+AR copy, gallery) with a **Variants**
  relation manager, and a standalone Variants resource (color EN/AR/hex, size,
  SKU, price, stock, active, photos).
- **Orders**: read-only order view + status editing, items relation manager with
  computed line totals; **no create page** because orders only enter through the
  checkout API (`canCreate()` false).
- **Users**: account + password (required on create, only written when filled) +
  roles; self-deletion hidden.
- **Content**: Pages (EN/AR title/intro, published flag, photos) with a
  **Sections** relation manager for the About CMS blocks.
- Dashboard: `StatsOverview` widget (products, orders, revenue from
  processing/shipped/delivered, pending orders, low-stock variants).

### 4. Photo-per-color workflow
`App\Filament\Components\ImageGallery` is one reusable relationship repeater:
one item = one polymorphic `images` row (`image_url` + `sort_order`), reorderable
so `sort_order` matches the API order. Uploads go to the `public` disk
(`shop/uploads`); `Image::imageUrl()` turns the stored path into a URL on read,
while seeded absolute Unsplash URLs pass through untouched. `storage:link` was
created. This makes "attach a photo to a color" a matter of opening the product →
Variants → editing the size row and uploading in its Photos section; the
`/products/{slug}/colors` endpoint groups those rows back per color.

### 5. Bilingual panel
`SetPanelLocale` middleware applies `session('panel_locale')`, falling back to
`APP_LOCALE` from .env (Arabic by default in this project). A "Language" action in
the user menu switches EN/AR and reloads the page; Filament translates its own UI
(its `ar` translation files are installed) and flips the layout to RTL via
`filament-panels::layout.direction`. Resource labels, form/table/infolist labels
and statuses come from `lang/{en,ar}/admin.php`, resolved through methods
(`getNavigationLabel()`, `getModelLabel()`, …) so they follow the request locale.

### 6. Tests
`tests/Feature/AdminPanelTest.php`: guest redirect, admin access to every list and
every create/edit/view page, the variant relation manager opening its create form,
customer 403, language default + session switch (LTR/RTL), and an end-to-end
category creation with an uploaded photo (public disk + polymorphic row + URL
accessor). Full suite: 45 passed / 197 assertions.

### 7. Creating admin accounts
`php artisan make:filament-user` writes only name/email/password, but the panel
gate (`User::canAccessPanel()` → `isAdmin()` → `role_user`) needs the `admin`
role, so that account logs in and lands on a 403. `php artisan make:admin-user`
(`app/Console/Commands/MakeAdminUserCommand.php`) is the supported path: it
prompts for the missing values (or accepts `--name/--email/--password`),
validates the email/password, reuses `Role::firstOrCreate(['name' => 'admin'])`,
creates the user and attaches the role with `syncWithoutDetaching()` — no
`is_admin` column and no second authorization path. Existing emails are refused
so a customer is never silently promoted. `make:filament-user` stays available
for raw accounts; assign the role from Admin → Users → Roles afterwards.

### 8. Top-bar global search
Filament ships global search on by default, and every resource already had a
`$recordTitleAttribute`, so the top-bar field worked — but it searched that one
column only: no Arabic titles, no user emails, no customer names, and page
headings were English-only. Each resource now declares
`getGloballySearchableAttributes()`:

| Resource | Searches |
| --- | --- |
| Categories | `name`, `title_en`, `title_ar` |
| Products | `name`, `title_en`, `title_ar`, `variants.sku` |
| Variants | `sku`, `color_en`, `color_ar`, `size`, `product.name` |
| Orders | `id`, `user.name`, `user.email` |
| Users | `name`, `email` |
| Pages | `title_en`, `title_ar`, `slug` |

`App\Filament\Support\SearchTitle` resolves result headings per locale
(`{field}_{locale}` → `{field}_en` → neutral column), so an Arabic panel shows
`تيشيرت أبيض` / `من نحن` instead of the English titles; orders are headed `#id`.
`getGlobalSearchResultDetails()` adds one-line context (category + price,
product + size + colour, customer + status + total, email + roles, slug), and
`getGlobalSearchEloquentQuery()` eager-loads `category` / `product` / `user` /
`roles` so a 50-result dropdown does not become 50 queries. `admin.fields.color`
was added to both language files for the locale-neutral "Colour" label.

`tests/Feature/AdminGlobalSearchTest.php` (9 tests) pins each case, including
Arabic-title search, SKU→product and SKU→variant matches, email→customer and
email→order, localized page headings, the detail rows, and the Livewire top-bar
component rendering a match. Full suite: 58 passed / 236 assertions.

### 9. Egyptian pound in the panel
Prices were rendered with `.money('USD')` (ISO-code formatting) and a literal
`$` prefix, so the back office showed dollars. `App\Filament\Support\Money`
centralizes it: `Money::symbol()` returns `__('admin.currency')` — **L.E** in
English, **جنية مصري** in Arabic — and `Money::format($amount)` renders
`<symbol> 1,234.50`, returning `null` for a blank amount so existing `-`
placeholders still apply. Every money surface now goes through it: product,
variant and order tables, the variants/items relation managers, the four
infolists, the product/variant price inputs and the order-total field (as a
form prefix) and the dashboard revenue stat. Global-search detail rows and
status totals use the same helper, so no `$` or `USD` remains in `app/Filament`.

`tests/Feature/AdminCurrencyTest.php` pins the helper in both locales, the
null/blank behaviour, and that `/admin/products` renders `L.E 24.99` in English
and `جنية مصري 24.99` when `panel_locale` is `ar`.

### 10. Notes
- Uploads build their URL from `APP_URL` (currently `http://localhost`). Point it
  at the public host if the storefront must load uploaded images cross-origin.
- No API endpoint changed, so `docs/api/v1.php` is untouched in this session.

---

## Session 11 — One auth family for the SPA, RFC email validation

### 1. Decision: `/api/v1/auth/*` is the only auth surface
An intermediate `/customer/register` + `/customer/login` alias group was added
and then removed. `/auth/*` already covers the whole flow — register, login,
logout, me — and is what the handoff docs promise, so duplicating two of the
four routes under a second prefix bought nothing: same controller, same rules,
same throttling. The storefront SPA signs up and in through `/auth/register`
and `/auth/login`, gets the `customer` role, stores the bearer token from the
JSON body and sends `Authorization: Bearer <token>` on protected calls. No
CSRF cookie or session is involved, so a SPA on another origin only depends on
the API's CORS policy (framework default for `api/*`; the project has no
`config/cors.php`).

### 2. `GET /api/user` removed
The Laravel skeleton closure (outside the version prefix, raw user model, no
roles) was superseded by `GET /api/v1/auth/me`. Route deleted together with the
now-unused `Illuminate\Http\Request` import; the doc entry, the
`API_DESIGN.md` / `BACKEND_HANDOFF.md` rows and the `docs/api.blade.php`
comment that referenced it are gone too.

### 3. Email is validated as a real email address
`email` uses `email:rfc,dns` in both `RegisterRequest` and `LoginRequest`, so
every auth endpoint checks the RFC 5322 shape **and** that the domain can
actually receive mail (MX/A record) before creating an account or checking a
credential. The trade-off is one DNS lookup per attempt. Malformed values
(`sara@`, `sara@@example.com`, `sara hassan@example.com`,
`sara@exa_mple.com`) answer 422 before any user row is created; a
syntactically valid address on a dead domain (e.g. `@example.com`, which has a
null MX) is rejected the same way. Auth fixtures use `sara@gmail.com`, so the
suite depends on a working resolver. Each endpoint keeps its own request file
(`RegisterRequest`, `LoginRequest`), which is where the rules live.

### 4. Register still provisions the `customer` role
`AuthController@register` creates the user, resolves the role with
`Role::firstOrCreate(['name' => 'customer'])` (a seeded row is reused, never
duplicated) and attaches it with `syncWithoutDetaching`. Admins are never
created by self-registration.

### 5. Docs + tests
`docs/api/v1.php` keeps a single "Authentication" group with the four
endpoints; both `email` parameters state the RFC 5322 + DNS requirement, and the
group/top-level descriptions now say the SPA uses the same routes (no alias
family, no CSRF step). `BACKEND_HANDOFF.md`, `API_DESIGN.md` and the Arabic
handoff (`BACKEND_HANDOFF_AR.md`, which still described `/api/auth/*` plus a
CSRF cookie flow) were corrected to `/api/v1/auth/*` bearer-token auth.
`tests/Feature/AuthEndpointTest.php` covers role assignment/reuse, token auth
of `/auth/me`, login, logout revoking only the calling token, 401 in both
languages, duplicate and malformed emails, and asserts `/api/v1/customer/*`
and `/api/user` are gone. Full suite: **70 passed / 313 assertions**.

---

## Open items / next steps
- Apply soft deletes to `Category` and `Product` (step 6) — not done yet.
- `GET /me/orders` (customer order history) and `POST /orders/{order}/cancel`
  (owner, `pending`/`processing` only) — documented as planned.
- Per-variant stock endpoint (`GET /products/{id}/stock` → `{product_id, sizes[]}`)
  and an aggregated `/api/home` feed — still missing.
- Admin photo upload endpoint (writes the photo to every variant of the chosen color)
  — not built yet; the storage/response side is ready.
- `reviews`, `promo`, `testimonials` tables/seeders not created yet.
- Pending decision: rename the About CMS model `Page` → `About` (tables are
  migrated now, so it needs a migration/rename step).
- Order/catalog 404 and 409 messages (`OrderController`, `OrderConflictException`)
  are still hard-coded English; they do not follow `?lang` yet.
- `bootstrap/app.php` now returns `{success:false,message,status}` for generic API
  errors while the documented 401/404 bodies stay `{message,status}` — the two
  envelopes should be reconciled (docs follow the latter).

---

## Session 12 — Shipping charges + history-safe orders

### 1. Delivery is a rate table, not a client input
- New `shipping_zones` table (`name_en`, `name_ar`, `fee`, `free_over`, `is_active`,
  `sort_order`) + `App\Models\ShippingZone` with `active()` scope, localized
  `displayName()` and `feeFor($subtotal)` (threshold is inclusive; `null`
  `free_over` = never free).
- `GET /api/v1/shipping-zones` is public and returns only active zones, ordered by
  `sort_order` then `id`; `name` follows `?lang`, money is a decimal string.
- `ShippingZoneFactory`, `ShippingZoneSeeder` (5 Egyptian regions) and
  `DatabaseSeeder` wiring (zones are seeded before orders).
- Filament: `ShippingZoneResource` (list/create/edit, reorderable, searchable in
  both translations) + `ShippingZonePolicy` (admin-only). Labels and the
  `free_over` helper live in `lang/{en,ar}/admin.php`.

### 2. Checkout snapshots the delivery charge
- `StoreOrderRequest` now requires an **active** `shipping_zone_id`
  (`Rule::exists(...)->where('is_active', true)`), with localized messages under
  `validation.custom.shipping_zone_id`.
- `OrderController@store` re-reads the zone inside the transaction, resolves the
  fee from `feeFor(subtotal)` (the client never sends an amount), and stores the
  localized labels so renaming/deleting a zone cannot rewrite an order.

### 3. Orders are financial records
- Migration `2026_11_19_100100_add_shipping_and_number_to_orders_table`:
  `number` (`ORD-<year>-<6-digit id>`, assigned by the `Order` model's `created`
  event), `subtotal`, `shipping_amount`, `discount_amount`,
  `shipping_label_en/ar`, `shipping_zone_id` (`nullOnDelete`), `softDeletes`,
  `(status, created_at)` + `(user_id, created_at)` indexes, and `user_id`
  relaxed to nullable + `nullOnDelete` (deleting a customer no longer wipes
  their orders). Existing rows are backfilled.
- Migration `2026_11_19_100200_make_order_items_history_safe`:
  `order_items.product_id` becomes nullable + `nullOnDelete` (was cascade), plus
  `product_name`, `variant_label`, `sku` and stored `line_total` snapshots.
- `total_amount = subtotal + shipping_amount - discount_amount`; the API emits
  `number`, `subtotal`, `shippingAmount`, `shippingLabel`, `discountAmount`, and
  the line snapshots.
- Factories/seeders updated: `OrderFactory::withZone()` keeps the totals
  coherent, `OrderItemFactory` copies product/label/SKU from the chosen variant
  and stores `line_total`, `OrderItemSeeder` recomputes the order totals from
  its lines.

### 4. Filament order screens
`OrdersTable`/`OrderInfolist`/`OrderForm`/`ItemsRelationManager` now show the
order number (also used by global search), subtotal, delivery zone label,
delivery charge, discount and line totals; the order lines are read-only.

### 5. Docs + tests
- `docs/api/v1.php`: new public "Delivery" group for `GET /shipping-zones`, and
  the Orders group/examples updated for `number`, the money breakdown, the
  frozen shipping label and `shipping_zone_id`; DELETE is documented as a soft
  delete.
- `OrderEndpointTest` grew to 28 tests: fee below the threshold, free shipping
  from the threshold, frozen label/fee after a zone edit, missing/inactive zone
  → 422, customer deletion keeps orders, product deletion keeps lines with
  snapshots, order-number format, soft delete + 404 after delete, the
  public `GET /shipping-zones` (active only, localized, ordered), and the
  order-item factory snapshot.
- `AdminPanelTest` covers `/admin/shipping-zones` list/create/edit;
  `AdminGlobalSearchTest` finds zones by either translation.
- Auth fixtures now use `sara@gmail.com` so `email:rfc,dns` resolves; the auth
  suite is green again.
- Full suite: **77 passed / 370 assertions** (in-memory SQLite). Migrations have
  **not** been run against the dev database — run `php artisan migrate` when you
  are ready.

---

## Session 13 — Storefront banners (API-driven, bilingual, scheduled)

### 1. One table, one public endpoint, many slots
- Migration `2026_12_14_100000_create_banners_table`: `placement`
  (`announcement` | `promo`, plain string so new slots need no migration),
  bilingual `eyebrow` / `title` (required in both languages) / `subtitle` /
  `cta_label`, shared `cta_url` + `image_url`, `starts_at` / `ends_at`,
  `is_active`, `sort_order`, and an index on
  `(placement, is_active, sort_order)`.
- `App\Models\Banner`: `PLACEMENTS`, `scopeActive()` (inclusive schedule window,
  both edges optional) + `scopePlacement()`, `localized()` with the project-wide
  `_en` fallback, `displayTitle()`, and an `imageUrl` accessor that accepts both
  seeded absolute URLs and public-disk upload paths.
- `GET /api/v1/banners` (public, `api.v1.banners.index`): live rows only,
  ordered by `sort_order` then `id`, optional `?placement=` filtered with
  `Rule::in(Banner::PLACEMENTS)` (unknown → 422), copy resolved for `?lang=`.
- `BannerResource` emits `{ id, placement, eyebrow, title, subtitle, ctaLabel,
  ctaUrl, image, startsAt, endsAt }` (ISO 8601 timestamps).

### 2. Admin panel + data
- Filament `BannerResource` (group Content, megaphone icon, sort 2):
  `BannerForm` (placement select, schedule pickers with `after:starts_at`,
  active toggle, EN/AR sections, upload-or-URL image, CTA link),
  `BannersTable` (placement badge, localized title searchable in both
  languages, schedule/active filters, reorderable), list/create/edit pages.
- `BannerPolicy` admin-only; `BannerFactory` (`announcement()`, `inactive()`,
  `expired()`, `upcoming()`); idempotent `BannerSeeder` (seeds the announcement
  strip + promo panel only when a placement has no rows yet) wired into
  `DatabaseSeeder`; EN/AR admin labels, helpers and placement names added.

### 3. Docs + tests
- `docs/api/v1.php`: new "Marketing" group documenting `GET /banners`
  (params `lang` + `placement`, announcement + promo examples, 422); verified
  the rendered page at `GET /docs/api` contains the group.
- `BannerEndpointTest` (11 tests): shape + order, EN/AR copy, `_en` fallback on
  optional fields, placement filter, unknown placement 422, inactive/expired/
  upcoming hidden, live-within-window + no-dates returned, empty list is 200.
- `AdminPanelTest` opens `/admin/banners` list/create/edit;
  `AdminGlobalSearchTest` finds banners by either translation.
- Full suite: **88 passed / 422 assertions**. Dev DB migrated and
  `BannerSeeder` run (user-approved); `GET /api/v1/banners` returns the two
  banners in EN and AR.

### 4. Vue storefront wired to the API (clothes-frontend)
- New `src/api/banners.js` (`GET /banners?lang=`) and `src/stores/banners.js`
  (locale-aware, no sessionStorage mirror — a paused campaign must not linger;
  `byPlacement(slot)` returns the slot's first live row; failure hides banner).
- New `src/components/BannerLink.vue`: internal `ctaUrl` → `RouterLink`,
  external/mail/tel → `<a target="_blank" rel="noopener noreferrer">`.
- `AnnouncementBanner.vue` and `PromoBanner.vue` now render API data and hide
  themselves when their slot is empty; the promo countdown uses `endsAt` and
  only shows while the date is in the future; image/eyebrow/subtitle optional.
- `HomeView.vue` loads the store on mount and refetches on locale change;
  removed the static `promo` block from `src/data/site.js` and the unused
  `announcement.*` i18n keys (countdown labels stay under `promo.*`).
- `npm run build` green; headless screenshot of `http://localhost:3200/`
  confirms both banners (strip + promo panel with countdown) render from the API.

### 5. Hero slider added to the same banners endpoint
- `Banner::PLACEMENTS` now includes `hero` (the home carousel). Each row with
  placement `hero` is one slide; `sort_order` is the slide order.
- Migration `2026_12_14_110000_add_hero_fields_to_banners_table` adds nullable
  bilingual hero-only columns: `accent_en/ar` (second colored headline line),
  `tag_en/ar`, `price_label_en/ar`, `discount_label_en/ar`, `pill_en/ar` (image
  card labels) and `secondary_cta_label_en/ar` + `secondary_cta_url` (second
  button). Other placements leave them null.
- `BannerResource` adds `accent`, `tag`, `priceLabel`, `discountLabel`, `pill`,
  `secondaryCtaLabel`, `secondaryCtaUrl`; `GET /banners?placement=hero` returns
  every live slide in order, `?lang=` localized like every other field.
- Filament `BannerForm`: placement select is `live()`; a "Hero slider fields"
  section appears only for the hero placement (with EN/AR inputs + helpers).
  `BannersTable` placement filter/badge knows `hero`. Seeder seeds the three
  original hero slides only when the hero slot is empty; `BannerFactory::hero()`.
- Docs (`docs/api/v1.php`): Marketing group updated — placement enum, hero
  example row, new response fields on all examples.
- Tests: `BannerEndpointTest` covers hero slides (order, fields, AR copy), null
  hero fields on non-hero slots, unknown placement (now `bogus`); `AdminPanelTest`
  creates a hero slide through Livewire and asserts the live section is visible.
  Full suite: **91 passed / 460 assertions**.
- Vue: `banners` store maps the hero fields and gains `allByPlacement('hero')`;
  `HeroSection.vue` now renders the API slides (7s rotation kept, controls hidden
  for a single slide, image + overlay cards transition together), CTAs use
  `BannerLink`; `heroSlides` removed from `src/data/site.js` and unused
  `hero.shopNow` / `hero.exploreCollection` i18n keys removed. Dev DB migrated
  and re-seeded (user-approved); hero renders from the API in the browser.

### 6. Panel schedule UX (hero campaigns)
- Hero end dates are the field admins forget. `BannerForm` now has a dedicated
  **Schedule** section (`admin.sections.schedule`) holding both pickers, with
  quick-fill buttons in its header: `1 week`, `2 weeks`, `1 month`,
  `Clear dates`. Each button only writes form state via `Set` — the admin still
  presses Save, so behaviour matches a manual edit.
- `BannerForm::withScheduleDefault()`: for `placement = hero` with an empty
  `ends_at`, it fills `starts_at + 1 week`, or `now() + 1 week` when no start
  date is set. Announcement/promo stay open-ended on purpose.
- Wired into `CreateBanner::mutateFormDataBeforeCreate`,
  `EditBanner::mutateFormDataBeforeSave` (what gets stored) and
  `EditBanner::mutateFormDataBeforeFill` (the default is visible in the picker
  before saving; nothing is persisted until Save).
- EN/AR labels for the section, buttons and the new `banner_ends_at` helper.
- Tests: quick-fill + save writes `now + 1 week`, edit form prefilled (and no DB
  write on open), create-time default, start-date basis, non-hero stays null.
  Full suite: **96 passed / 486 assertions**.

## Session 14 — Admin: create the first variant from the product page

### 1. Why the variants tab had no button
- `ProductResource` has a `view` page (`/admin/products/{slug}`), and Filament
  makes relation managers read-only there by default. The empty table showed
  Filament's stock copy "Create a product variant to get started." with no
  action, because `emptyStateActions()` was never configured.
- Filament also redirected to that view page after `create`, so a brand-new
  product always landed on the page that *cannot* create variants.

### 2. Changes
- `VariantsRelationManager` now sets its own empty-state copy
  (`admin.helpers.variants_empty` / `variants_empty_view`) and actions:
  `create_variant` (opens the usual create modal, hidden on read-only pages)
  and `edit_product` (a link to the product editor, shown only on the view
  page). Visibility is driven by `isReadOnly()`, so the same table serves both
  pages without turning the view page into an editor.
- `CreateProduct::getRedirectUrl()` sends the admin to the edit page instead of
  the view page, so the variants tab + "Add variant" button are immediately
  reachable after saving.
- EN/AR labels: `buttons.add_variant`, `buttons.edit_product`, both helpers.
- Tests: empty-state action order/visibility on edit and view pages, the create
  modal mounts, and create → edit redirect.
  Full suite: **99 passed / 510 assertions**.

## Session 15 — One-click language circle in the admin topbar

- Removed the user-menu `locale` item (it forced a modal + select). The switch
  is now a single POST form rendered through `PanelsRenderHook::USER_MENU_BEFORE`,
  so it sits immediately beside the avatar in `fi-topbar-end`.
- `resources/views/filament/topbar/language-switcher.blade.php`: a 2rem circle
  showing the **other** language's code — `AR` while reading English, `EN` while
  reading Arabic. Styles are inline in the partial because the panel ships
  Filament's compiled CSS (no custom theme build); light/dark and focus states
  included. Tooltip/aria label: `language_switch_to`.
- `SwitchPanelLocaleController` (POST `/admin/language/{locale}`, route
  `filament.admin.language`, registered with `authenticatedRoutes`): validates
  against `SetLocale::SUPPORTED` (unknown → 404), stores the choice in
  `panel_locale` (`SetPanelLocale::SESSION_KEY`) and redirects back to the page
  the admin was on (panel home fallback).
- Tests: the topbar offers AR/EN in both directions, POST stores the session
  locale, unknown locales 404, guests are redirected to the panel login.
  Full suite: **102 passed / 519 assertions**.

## Session 16 — Required variant fields + duplicate guard

- `ProductVariantForm`: `size`, `color_en`, `color_ar` are now `->required()`
  (and `->trim()`). They are `NOT NULL` in `product_variants`, so leaving one
  empty used to fail on insert with
  `SQLSTATE[23000] NOT NULL constraint failed: product_variants.color_ar`
  instead of showing a form error. `size` also carries a one-line helper
  (`helpers.variant_options`) explaining why the options are mandatory.
- Duplicate guard: `size` uses a scoped `->unique()` on `product_variants`
  that compares `product_id` + `color_en` and ignores the edited record, so the
  composite unique index `(product_id, size, color_en)` is reported as a
  validation error on the row instead of a 500. The product id comes from the
  relation manager's owner record (no product field there) or from
  `product_id` on the standalone resource. Message:
  `admin.validation.variant_duplicate` (EN/AR).
- Verified both fill paths: the relation manager's `create_variant` modal and
  the standalone `/admin/product-variants/create` page.
- Tests: required errors for the three options, a successful create from the
  product page, duplicate size+color blocked (same combo on another product and
  the same size with another color still allowed), and editing a variant does
  not trip its own unique rule.
  Full suite: **106 passed / 548 assertions**.

## Session 17 — Event-driven admin notifications (bell + desktop)

- Domain events (`app/Events`): `OrderPlaced` (dispatched by `OrderController::store`
  *after* the checkout transaction returns, so a 409 rollback never notifies) and
  `CustomerRegistered` (dispatched by `AuthController::register`, not on the model,
  so staff accounts created in the panel stay silent).
- Event discovery enabled with `->withEvents()` in `bootstrap/app.php`; the two
  listeners in `app/Listeners` are queued (`ShouldQueue`) and turn an event into
  one `AdminAlert` per admin.
- `app/Support/AdminAlert.php`: the channel-agnostic payload (type, title, body,
  status, url, icon, meta) with `forOrder()` / `forCustomer()` factories. The
  Filament bell (`toFilament()`), the feed (`toArray()`) and future push all read
  from it.
- `app/Notifications/AdminAlertNotification.php`: `via()` = `['database']` today;
  `toDatabase()` stores Filament's message plus `type`/`url`/`meta`, and the bell
  row carries a "View" action that links to the record and marks it read.
- Language: `users.locale` (new nullable column) is written when the topbar
  language circle is used; `SetPanelLocale` falls back session → `users.locale` →
  `APP_LOCALE`. `AdminNotifier` switches to each admin's `panelLocale()` before
  building the alert, so an English sign-up still emails/bells an Arabic admin in
  Arabic.
- Queue: everything is queued (`QUEUE_CONNECTION=database`) — a worker
  (`php artisan queue:work`) must be running for rows to appear.
- Filament: `->databaseNotifications()` + `->databaseNotificationsPollingInterval('15s')`.
- Desktop notifications: `GET /admin/notifications/feed` (inside
  `authenticatedRoutes`, scoped to the signed-in admin, unread only) plus
  `resources/views/filament/notifications/browser-alerts-script.blade.php` at
  `BODY_END`: 15s polling, id de-duplication in localStorage, native
  `Notification` toasts for rows that arrive after the page load, click → focus +
  navigate. Permission needs a gesture, so
  `filament/topbar/browser-alerts-button.blade.php` (a desktop icon beside the
  language circle) asks for it and disappears after a choice.
- Push seam: `App\Contracts\PushNotifier` bound to `NullPushNotifier` in
  `AppServiceProvider`. Nothing is sent yet; swapping the binding (service worker
  + VAPID/FCM) needs no change to events, listeners or the DTO.
- Tests (`tests/Feature/AdminNotificationsTest.php`): one row per admin and none
  for the customer on sign-up, order notification payload (number, total, item
  count, URL), no notification on a 409 checkout, events dispatched with
  `Event::fake`, Arabic rendering from `users.locale`, feed scoping/read
  filtering/guest/customer access, panel renders bell + browser assets, language
  switch persists `users.locale`, push binding resolves.
  Full suite: **116 passed / 593 assertions**.
- Pending approval before it works in the running app: `php artisan migrate`
  (notifications table + users.locale) and a running queue worker.
- Applied on 2026-12-14: both migrations ran (`notifications`, `users.locale`);
  the dev database now has them and `User::admins()` finds 2 admins. A queue
  worker (`php artisan queue:work`) is still required to write the rows.
- Browser caveat: the desktop Notification API needs a secure context, so it
  works on `https://…` or `http://localhost`; on `http://api.clothes.test` the
  button stays hidden by design (Chrome refuses the permission there).

## Session 18 — Quick order status + notification write-up

- `app/Filament/Resources/Orders/Actions/OrderStatusActions.php` (new): the order
  list now doubles as the fulfilment queue.
  - `group()` — a row `ActionGroup` (`->iconButton()`) listing every
    `Order::STATUSES` entry once, each coloured/iconed like the badge. The current
    status stays visible but `->disabled()`, so the menu never reorders or hides
    steps. Visibility reuses `Gate::allows('update', $record)` (same rule as the
    edit page); `apply()` re-validates the value against `Order::STATUSES` before
    writing, so a future rename cannot push an unknown string into the column.
  - `bulk()` — toolbar `BulkAction` with a required status `Select`; one
    `whereKey($records->modelKeys())->update([...])` for the whole selection,
    `->deselectRecordsAfterCompletion()` + a success toast.
- `OrdersTable` (modified): `OrderStatusActions::group()` in `recordActions`,
  `OrderStatusActions::bulk()` inside the existing `BulkActionGroup`. `EditAction`
  removed from the row: the edit page only exposes the status (everything else is
  written by checkout), so it was a two-click detour that also pushed Delete out
  of the viewport on narrower screens. The edit page stays reachable from the view
  page; the `OrderForm::statusOptions()` import replaced the old inline FQCN.
- Lang (`lang/{en,ar}/admin.php`): `buttons.change_status` and a new `messages`
  group (`status_changed`, `status_changed_bulk`).
- Tests (`tests/Feature/AdminOrderStatusTest.php`): change from the list,
  current status disabled while the rest stay enabled, every lifecycle status
  exists, bulk move only touches the selection, bulk rejects an unknown status.
- `Notifications.md` (new, project root): full write-up of the Session 17 feature —
  ASCII architecture diagram, responsibility table, both runtime flows, the
  `notifications` / `users.locale` data model with a real payload sample, the
  complete source of all 15 created files, the exact snippets of the 9 modified
  files, operations (queue worker, polling intervals, browser permission, read
  state), a "add a new alert type" recipe, the web-push roadmap, trade-off table
  and a file map.
- Full suite after this session: **121 passed / 624 assertions**. The temporary
  screenshot test used to eyeball the row actions was removed.

## Session 19 — Reverb websockets, all polling removed

The bell and the desktop toast used to *read* their new rows on a 15 s timer
(`POST /livewire/update` for Filament's bell + `GET /admin/notifications/feed`
for our script = 8 requests/minute). Notifications were already event-driven on
the write side; only the read side was polling. Replaced it with a websocket so
an idle panel now sends **no periodic requests at all**.

- `composer require laravel/reverb` (`^1.13`, MIT, self-hosted). `config/reverb.php`
  published; `config/filament.php` published with `broadcasting.echo` filled for
  Reverb (Filament's compiled JS already bundles `laravel-echo` + `pusher-js`, so
  no npm build was needed). Framework default `config/broadcasting.php` already
  ships the `reverb` connection — not published.
- `.env` (approved): `BROADCAST_CONNECTION=reverb` + `REVERB_APP_ID/KEY/SECRET`,
  `REVERB_HOST=api.clothes.test`, `REVERB_PORT=8080`, `REVERB_SCHEME=http`.
  **`.env.example` still says `log` — pending your approval (protected file).**
- `routes/channels.php` (new): `Broadcast::channel('App.Models.User.{id}')` so an
  admin may only join their own channel. Channel params arrive as strings, hence
  the `(int)` cast. Loaded by `->withBroadcasting(...)` in `bootstrap/app.php`,
  which also registers `POST /broadcasting/auth` behind the web/session guard.
- `app/Events/AdminAlertBroadcast.php` (new): `ShouldBroadcast` event carrying
  `AdminAlert::toArray()` on the admin's private channel, `broadcastAs()`
  `admin-alert`. Queued (not `ShouldBroadcastNow`) so a websocket outage retries
  the broadcast job only, never the already-committed notification insert.
- `AdminNotifier` now dispatches, per admin, after `sendNow()`:
  Filament's `DatabaseNotificationsSent` (bell refresh, no payload) and
  `AdminAlertBroadcast` (toast payload).
- `AdminPanelProvider`: `->databaseNotificationsPollingInterval(null)` (renders no
  `wire:poll` at all) and the feed route removed.
- `resources/views/filament/notifications/browser-alerts-script.blade.php`:
  rewritten from `setInterval` + `fetch` to a single
  `Echo.private('App.Models.User.{id}').listen('.admin-alert', …)` subscription,
  with `EchoLoaded` fallback and an SPA-safe subscribe guard.
- Deleted `app/Http/Controllers/Admin/AdminNotificationsFeedController.php` — dead
  with the timers.
- `phpunit.xml`: `BROADCAST_CONNECTION=null` so `ShouldBroadcast` events never
  open a socket in tests (sync queue would otherwise hit Reverb inline).
- Tests: the two feed tests became
  `test_a_new_alert_is_pushed_to_the_admins_private_channel` (channel name +
  `admin-alert` + payload) and
  `test_an_admin_can_only_subscribe_to_their_own_notification_channel`
  (200 for own id, 403 for another admin, via a locally-signed Reverb auth);
  `test_the_panel_receives_notifications_over_websockets_without_polling`
  asserts `getDatabaseNotificationsPollingInterval() === null`, no feed route,
  `EchoFactory` + channel + `.admin-alert` in the HTML and no `setInterval`.
  Full suite: **121 passed / 624 assertions**.
- Verified: `php artisan route:list` shows `broadcasting/auth`; `reverb:start`
  binds `0.0.0.0:8080`; a `BroadcastEvent` job hand-delivered to Reverb without
  error; the rendered panel HTML contains no `wire:poll` and no `setInterval`.
- Runtime requirement: **two** daemons — `php artisan queue:work` and
  `php artisan reverb:start`.
- `Notifications.md` rewritten for the websocket architecture (diagram, flows,
  new files 4.10/4.11, rewritten 4.12, operations, trade-offs, file map).

## Session 20 — Customer order tracking (list + live status over Reverb)

The customer side of the panel notifications: a shopper can see **their own**
orders and gets a websocket push when an admin changes a status. Same channel
naming, same daemons, no polling.

### Backend (`clothes-backend`)

- `app/Events/OrderStatusChanged.php` (new): `ShouldBroadcast` (queued) event;
  `broadcastOn()` → `PrivateChannel($order->user->notificationChannelName())`,
  `broadcastAs()` → `order-status-changed`, payload
  `{ orderId, number, status, previousStatus, updatedAt }` (no translated label —
  the client translates the status code).
- `app/Observers/OrderObserver.php` (new): `updated()` skips unless
  `wasChanged('status')`, skips `user_id === null` (deleted account keeps history)
  and dispatches the event with `getOriginal('status')`. Registered with
  `#[ObservedBy([OrderObserver::class])]` on `Order`, so panel row actions, the
  bulk action, the edit page and `PUT /api/v1/orders/{order}` share one trigger.
- `OrderStatusActions::bulk()`: mass `UPDATE` → per-model `update()`, because a
  query-builder update fires no model events.
- `User::notificationChannelName()` (new): single source of the channel name
  (mirrors Filament's `receivesBroadcastNotificationsOn()`); `AdminAlertBroadcast`
  now delegates to it.
- `OrderController::index()`: role-aware — admins get every order, customers get
  `where('user_id', …)`; `OrderPolicy::viewAny()` now only rejects guests.
- `routes/api.php`: `POST /api/v1/broadcasting/auth` →
  `BroadcastController@authenticate` behind `auth:sanctum` (the token twin of the
  panel's session handshake), under `api/*` so CORS already covers it.
- Tests: `tests/Feature/OrderStatusBroadcastTest.php` (13 tests — trigger,
  payload, channel, queued-not-now, no-op saves, null owner, row action, bulk
  per-order, admin API, token channel auth 200/403/401, customer cannot update);
  `OrderEndpointTest` — "customer cannot list" became "customer lists only their
  own" + empty-list case. Full suite: **135 passed / 672 assertions**.
- `docs/api/v1.php`: `GET /orders` re-documented (admin all / customer own, 403
  removed), new **Realtime (WebSockets)** group with `POST /broadcasting/auth`,
  the now-implemented `/me/orders` planned entry dropped.
- `Notifications.md`: §2.4 customer flow, §4.17/§4.18 (event + observer, verbatim),
  §5.2 `index()` scope, §5.5 `notificationChannelName()`, §5.10–5.13, §6.3 config
  keys + storefront note, §6.7 Echo/Vue snippet, §10 file map, status line.

### Storefront (`clothes-frontend`, separate repo)

- `npm i laravel-echo pusher-js` (official Laravel packages).
- `src/lib/echo.js` (new): one Reverb Echo instance, ws/wss only, bearer
  `authEndpoint` `{API}/broadcasting/auth`; empty `VITE_REVERB_APP_KEY` disables
  the socket without breaking the page.
- `src/stores/orders.js` (new): `GET /orders` (locale-aware, no polling) +
  `connect()`/`disconnect()` around `private-App.Models.User.{id}` and
  `.order-status-changed`; patches the cached row and toasts
  `orders.statusChanged`.
- `src/components/OrderStatusBar.vue` (new): in-flow slim strip (newest order +
  status pill, expandable to 4 more); hidden for guests/no orders.
- `src/views/OrdersView.vue` (new) + `/orders` route (`requiresAuth`): skeleton /
  error+retry / empty / order cards with frozen line snapshots.
- `src/utils/orderStatus.js` (new): status enum + badge colours shared by bar,
  page and store; `src/api/orders.js` gains `fetchOrders()`.
- Navbar link (desktop + dynamic mobile list), `orders.*` + `nav.orders` keys in
  `en.js`/`ar.js`, `VITE_REVERB_*` in `.env` and `.env.example`.
- Verified without `npm run build`: `node --check`, `@vue/compiler-sfc`
  parse/compile of the touched SFCs, tailwind CLI compile, backend suite green.
- `Report.md` (frontend, local notes): routes table, API table, gaps, new §13.

### Still pending

- `php artisan reverb:start` is not running; the queue worker predates
  `BROADCAST_CONNECTION=reverb` → `php artisan queue:restart`.
- `.env.example` (backend) still says `BROADCAST_CONNECTION=log` — protected file.
- Nothing committed in either repo.

## Session 21 — Receipt photos, order detail page, browser notifications

An order line is a receipt, not a link: the last thing still read through the
catalog was the product photo. Snapshotted it on the line, so deleting a product
never leaves a receipt without its picture, then built the storefront's order
detail page on top of it and made the status push raise a real OS notification.

### Backend (`clothes-backend`)

- `database/migrations/2026_12_15_100000_add_image_url_to_order_items_table.php`
  (new, **applied**): nullable `image_url` after `sku` + a chunked backfill from
  each product's primary image (`sort_order`, then `id`) — **50/50 rows** filled.
  `down()` drops the column.
- `OrderItem`: `image_url` added to `$fillable`; `imageUrl` accessor resolves the
  raw value exactly like `Image::imageUrl` (absolute URL passes through, a
  public-disk path becomes `Storage::disk('public')->url(...)`).
- `OrderController::store()`: eager-loads the variant gallery **and**
  `product.images` once for the whole checkout and stores
  `getRawOriginal('image_url')` of the ordered **variant's** first photo (falling
  back to the product gallery — that is where the catalog keeps a color's
  photos), so a navy tee never comes back with the white picture.
- `OrderItemResource`: new `image` field (null when the product had no photo).
- Tests (`OrderEndpointTest`): checkout snapshots the ordered color's photo
  (variant gallery beats the product gallery), falls back to the product photo
  when the variant has none (`sort_order` wins over insertion order) and the
  receipt keeps its photo after `$product->delete()` (product relation null,
  name/qty/image intact). Full suite: **138 passed / 682 assertions**.
- `docs/api/v1.php`: `image` added to every order-item example (5 samples), the
  group description says the frozen receipt now includes the photo of the
  ordered color.
- `Notifications.md`: new §2.5 (storefront browser notifications), §8 updated
  (open-tab `Notification` path vs. the closed-tab web push roadmap).

### Storefront (`clothes-frontend`, separate repo)

- `src/utils/image.js` (new): `thumbUrl()` / `thumbSrcSet()` rewrite Unsplash
  `w`/`h`/`q` to the rendered size (48×60 → 720×900), every other host passes
  through — the server never resizes anything.
- `src/components/OrderItemThumb.vue` (new): 4:5 lazy thumbnail, explicit
  width/height (no CLS), `decoding="async"`, 2x `srcset`, neutral icon tile when
  the snapshot is missing or the file is gone.
- `src/components/OrderStatusPill.vue` (new): one badge shared by bar, list and
  detail page.
- `src/views/OrderDetailView.vue` (new) + `/orders/:id` route (`requiresAuth`):
  header, item rows with click-to-zoom photo (720px rendition, Escape/backdrop
  close), summary card with server-computed totals, four-step progress timeline,
  `cancelled` side notice, skeleton / outage (`ErrorState` + auto-retry) /
  not-found states. One `GET /orders/{id}` per visit, skipped when the list
  already holds the order in the same language.
- `src/stores/cart.js` (bug fix): a cart line used to store `product.image` — the
  product's first photo — so the picked color never followed the line into the
  cart, checkout or receipt. Lines now resolve `colorImageOf(product, variant)`
  (variant `colorKey` -> `product.colorGroups[].images[0]`, product photo as
  fallback), keep `colorKey` for later re-resolution, and `syncProduct()`
  upgrades lines saved before the fix.
- `src/api/orders.js`: `fetchOrder(id)`; `src/stores/orders.js`: `current*` state,
  `loadOrder()` / `retryOrder()`, `applyStatusChange()` now patches the open
  receipt as well and delegates the OS notification, toast only when the tab is
  visible; `reset()` clears the detail state.
- `src/lib/notifications.js` + `src/stores/notifications.js` (new): permission
  state, `ask()`, `notifyOrderStatus()` (`tag: order-{id}`, click → focus +
  `/orders/{id}`), `reset()` on logout; dismissal in `sessionStorage`, cleared on
  logout so every sign-in asks again.
- `src/components/NotificationPrompt.vue` (new, mounted in `App.vue`): slim
  "Enable notifications / Not now" bar, asks only while the permission is
  `default`, short delay after sign-in, toast on grant, hint when blocked.
- `OrdersView` / `OrderStatusBar`: cards and bar rows now link to `/orders/{id}`
  and use the shared pill; the list rows show the snapshot thumbnail.
- `orders.detail.*` + `orders.notifications.*` keys added to `en.js` and `ar.js`.
- Verified without `npm run build`: `node --check`, `@vue/compiler-sfc`
  parse+compile, `vite.ssrLoadModule` (no cycles), a temporary Pinia driver
  replaying a status push (list + receipt patched, notification tag/title, no
  toast while hidden, denial suppresses, dismissal cleared on logout, no refetch
  when cached) and `tailwindcss --minify` class generation.

### Still pending

- The file-behind-the-snapshot case: if an upload is removed from `/storage` the
  URL 404s — the UI falls back to a placeholder tile. Soft-deleting products
  instead of hard-deleting is still an open, larger decision.
- Closed-tab notifications need a service worker + VAPID web push (§8 of
  `Notifications.md`); the storefront path only needs an open tab.
- Nothing committed in either repo.

## Session 22 — Quick status change on the order page

The list already had a one-click status menu, but opening an order and moving it
still sent the admin to `/admin/orders/{id}/edit`, a page that only exposes that
single field. The same menu now lives in the view page's header.

- `OrderStatusActions`: extracted the entries into a private `menu()` and kept
  two placements on top of it — `group()` (icon button for list rows, unchanged)
  and `header()` (labelled "Change status" button for the page header). Same
  statuses, same colour/icon mapping, same `Gate::allows('update', …)` rule, same
  disabled-current-status behaviour, same success notification: the two surfaces
  cannot drift, and the write stays one model `update()` so `OrderObserver` fires
  and the customer gets the websocket push.
- `ViewOrder::getHeaderActions()`: `OrderStatusActions::header()` next to
  `EditAction`. Moving `pending → shipped` is now one click on the page the admin
  is already reading; the edit page stays for whoever wants it.
- Tests (`AdminOrderStatusTest`): the status changes from `ViewOrder`, the header
  menu mirrors the list rules (every status present, current one disabled) and
  the labelled trigger renders. Full suite: **140 passed / 696 assertions**.

## Session 23 — Same colours and line photos on the order pages

The order list and the order page spoke one colour language, the edit page did
not; and no admin screen ever showed the product photos the receipts carry. Both
surfaces now share one definition of "how a status looks" and one thumbnail.

- `app/Filament/Support/OrderStatus.php` (new): `label()` / `color()` / `icon()` /
  `options()`. The list badge, the view-page badge, the quick-change menus (rows +
  order page header), the bulk select and now the edit form all read it, so a
  status can no longer be amber in one place and blue in another. Removed the two
  private copies in `OrderStatusActions` and the two inline `match` blocks in
  `OrdersTable` / `OrderInfolist`; `OrderForm::statusOptions()` now delegates.
- `app/Filament/Support/OrderPhoto.php` (new): the line photo as a small 4:5
  thumbnail (40×50, `loading="lazy"`, rounded) for both the table (`column()`) and
  the read-only page (`entry()`), plus a neutral data-URI tile for a line with no
  photo or a file removed from `/storage`.
- `OrderForm`: a coloured, read-only **Current status** badge (`TextEntry` with
  `OrderStatus`), sitting next to the existing status `Select` — the colours of
  the list/view pages are now visible on the edit page too, without duplicating
  the one-click menu that already lives on the order page header.
- `ItemsRelationManager` + `OrderInfolist`: the photo column/entry, so the items
  table on the edit page and the lines on the order page show the same thumbnail
  of the snapshotted picture (the ordered colour's photo).
- `lang/{en,ar}/admin.php`: `fields.current_status`. `fields.photo` already
  existed and is reused.
- Tests (`tests/Feature/AdminOrderPageTest.php`, new): edit page renders the
  coloured current status; the items table shows the photo (asserted through
  Livewire, since relation managers hydrate lazily after the page opens); the
  order page shows it in the infolist; a missing photo falls back to the neutral
  tile; the colour/label map matches the enum. Full suite: **145 passed / 717
  assertions**.
- Note: the items table is a lazily-loaded relation manager, which is why the
  page HTML test cannot see its rows — the Livewire assertion is the honest check.
