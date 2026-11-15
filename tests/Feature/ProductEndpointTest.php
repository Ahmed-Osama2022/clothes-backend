<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The product payload is the product page's only data source, so these tests pin
 * how photos attach to variants and how those variants are grouped per color.
 */
class ProductEndpointTest extends TestCase
{
  use RefreshDatabase;

  private const WHITE_HERO = 'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?w=900';
  private const WHITE_SECOND = 'https://images.unsplash.com/photo-1523381210434-271e8be1f52b?w=900';

  /**
   * A small catalog with two colors: White is buyable in two sizes and shares
   * its photos across them; Black has one size and is sold out.
   *
   * @return array{product: Product, white: array<int, ProductVariant>}
   */
  private function catalog(): array
  {
    $product = Product::factory()->create(['price' => '24.99']);

    $whiteMedium = $product->variants()->create([
      'size' => 'M',
      'color_en' => 'White',
      'color_ar' => 'أبيض',
      'color_hex' => '#FFFFFF',
      'quantity' => 5,
      'sort_order' => 1,
    ]);

    $whiteLarge = $product->variants()->create([
      'size' => 'L',
      'color_en' => 'White',
      'color_ar' => 'أبيض',
      'color_hex' => '#FFFFFF',
      'quantity' => 2,
      'sort_order' => 2,
    ]);

    $product->variants()->create([
      'size' => 'M',
      'color_en' => 'Black',
      'color_ar' => 'أسود',
      'color_hex' => '#111111',
      'quantity' => 0,
      'sort_order' => 11,
    ]);

    // The same photo is attached to both White sizes on purpose: one color, one
    // gallery, no duplicates in the response.
    Image::factory()->for($whiteMedium, 'imageable')->create([
      'image_url' => self::WHITE_HERO,
      'sort_order' => 1,
    ]);

    Image::factory()->for($whiteLarge, 'imageable')->create([
      'image_url' => self::WHITE_HERO,
      'sort_order' => 1,
    ]);

    Image::factory()->for($whiteLarge, 'imageable')->create([
      'image_url' => self::WHITE_SECOND,
      'sort_order' => 2,
    ]);

    return ['product' => $product, 'white' => [$whiteMedium, $whiteLarge]];
  }

  public function test_colors_endpoint_groups_variants_and_shares_one_gallery(): void
  {
    ['product' => $product] = $this->catalog();

    $response = $this->getJson("/api/v1/products/{$product->slug}/colors?lang=en")->assertOk();

    $colors = $response->json('data');

    $this->assertCount(2, $colors);

    // White: two sizes, one gallery of two de-duplicated photos.
    $this->assertSame('white', $colors[0]['key']);
    $this->assertSame('White', $colors[0]['name']);
    $this->assertSame('#FFFFFF', $colors[0]['colorHex']);
    $this->assertTrue($colors[0]['inStock']);
    $this->assertCount(2, $colors[0]['sizes']);
    $this->assertSame(['M', 'L'], array_column($colors[0]['sizes'], 'size'));
    $this->assertCount(2, $colors[0]['images']);
    $this->assertSame(self::WHITE_HERO, $colors[0]['images'][0]['url']);
    $this->assertSame(self::WHITE_SECOND, $colors[0]['images'][1]['url']);

    // Black: sold out, so the swatch can be rendered disabled.
    $this->assertSame('black', $colors[1]['key']);
    $this->assertFalse($colors[1]['inStock']);
    $this->assertCount(1, $colors[1]['sizes']);
    $this->assertSame(0, $colors[1]['sizes'][0]['quantity']);
  }

  public function test_product_payload_returns_gallery_and_variants_without_color_grouping(): void
  {
    ['product' => $product, 'white' => [$whiteMedium]] = $this->catalog();

    Image::factory()->for($product, 'imageable')->create([
      'image_url' => 'https://images.unsplash.com/photo-1489987707025-afc232f7ea0f?w=900',
      'sort_order' => 1,
    ]);

    $data = $this->getJson("/api/v1/products/{$product->slug}?lang=en")->assertOk()->json('data');

    // The product's own gallery is returned in full...
    $this->assertCount(1, $data['images']);
    // ...together with every variant...
    $this->assertCount(3, $data['variants']);
    // ...and no color grouping (that is the separate /colors call).
    $this->assertArrayNotHasKey('colors', $data);

    $medium = collect($data['variants'])->firstWhere('id', $whiteMedium->id);
    $this->assertSame('M', $medium['size']);
    $this->assertSame('White', $medium['color']);
    // Variant photos are only served by /products/{slug}/colors.
    $this->assertArrayNotHasKey('images', $medium);
  }

  public function test_color_name_follows_the_lang_parameter(): void
  {
    ['product' => $product] = $this->catalog();

    $this->getJson("/api/v1/products/{$product->slug}/colors?lang=ar")
      ->assertOk()
      ->assertJsonPath('data.0.name', 'أبيض')
      ->assertJsonPath('data.1.name', 'أسود');
  }

  public function test_collection_returns_gallery_and_variants(): void
  {
    ['product' => $product] = $this->catalog();

    $first = $this->getJson('/api/v1/products?lang=en')->assertOk()->json('data.0');

    $this->assertSame($product->id, $first['id']);
    $this->assertArrayHasKey('images', $first);
    $this->assertCount(3, $first['variants']);
    $this->assertArrayNotHasKey('colors', $first);
  }

  public function test_product_without_variants_returns_an_empty_color_list(): void
  {
    $product = Product::factory()->create();

    $this->getJson("/api/v1/products/{$product->slug}/colors?lang=en")
      ->assertOk()
      ->assertJsonPath('data', []);
  }

  public function test_unknown_product_returns_the_documented_404_payload(): void
  {
    $expected = [
      'message' => 'Product (unknown-slug) not found, try to refresh the product list or use the correct slug name.',
      'status' => 404,
    ];

    $this->getJson('/api/v1/products/unknown-slug?lang=en')
      ->assertStatus(404)
      ->assertExactJson($expected);

    // The color gallery route follows the same not-found contract.
    $this->getJson('/api/v1/products/unknown-slug/colors?lang=en')
      ->assertStatus(404)
      ->assertExactJson($expected);
  }
}
