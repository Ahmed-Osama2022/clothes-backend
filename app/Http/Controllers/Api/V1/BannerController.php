<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\BannerResource;
use App\Models\Banner;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Public marketing banners for the storefront.
 *
 * One request can serve the whole home page: rows are ordered by `sort_order`,
 * carry their `placement`, and are already translated for `?lang=`. The SPA
 * picks the first row of each placement it renders. `?placement=promo` narrows
 * the payload when a client only needs one slot.
 *
 * Only live rows are returned: inactive banners and campaigns outside their
 * `starts_at` / `ends_at` window are filtered by the model scope.
 */
class BannerController extends Controller
{
  /**
   * List the banners the storefront may show right now.
   */
  public function index(Request $request)
  {
    $validated = $request->validate([
      'placement' => ['sometimes', 'string', Rule::in(Banner::PLACEMENTS)],
    ]);

    $banners = Banner::query()
      ->active()
      ->when(
        $validated['placement'] ?? null,
        fn ($query, string $placement) => $query->placement($placement),
      )
      ->orderBy('sort_order')
      ->orderBy('id')
      ->get();

    return BannerResource::collection($banners);
  }
}
