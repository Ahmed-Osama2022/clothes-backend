<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ProductColorsResource;
use App\Http\Resources\Api\V1\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
  /**
   * List products in editorial order, with their gallery and their variants.
   * Color galleries are a separate call (see colors()).
   */
  public function index()
  {
    $products = Product::query()
      ->with(['images', 'variants'])
      ->orderBy('sort_order')
      ->orderBy('id')
      ->get();

    return ProductResource::collection($products);
  }

  /**
   * Store a newly created resource in storage.
   */
  public function store(Request $request)
  {
    //
  }

  /**
   * Show a single product with its category, its whole gallery and its
   * variants. Photos grouped per color are served by colors() instead, so a
   * client that does not need them never pays for them.
   * Returns a 404 payload when the slug matches no product.
   */
  public function show(string $product)
  {
    $item = Product::with(['category', 'images', 'variants'])
      ->where('slug', $product)
      ->first();

    if (! $item) {
      return response()->json([
        'message' => "Product ($product) not found, try to refresh the product list or use the correct slug name.",
        'status' => 404,
      ], 404);
    }

    return new ProductResource($item);
  }

  /**
   * Photos of a product grouped per color (one gallery per color, de-duplicated
   * by URL), with the sizes that carry each color.
   *
   * This is the only endpoint that loads variants.images; the product payloads
   * stay free of the repetition. Same 404 payload as show().
   */
  public function colors(string $product)
  {
    $item = Product::with(['variants.images'])
      ->where('slug', $product)
      ->first();

    if (! $item) {
      return response()->json([
        'message' => "Product ($product) not found, try to refresh the product list or use the correct slug name.",
        'status' => 404,
      ], 404);
    }

    return new ProductColorsResource($item);
  }

  /**
   * Update the specified resource in storage.
   */
  public function update(Request $request, string $id)
  {
    //
  }

  /**
   * Remove the specified resource from storage.
   */
  public function destroy(string $id)
  {
    //
  }
}
