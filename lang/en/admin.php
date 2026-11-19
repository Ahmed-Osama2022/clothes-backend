<?php

/**
 * Admin-panel strings (English).
 *
 * The panel is bilingual like the storefront: every label goes through __()
 * so switching the panel language (session key `panel_locale`) translates the
 * whole back office. The default language is APP_LOCALE from .env.
 */
return [
  'language' => 'Language',
  'language_en' => 'English',
  'language_ar' => 'العربية',

  // Shown in front of every amount (forms, tables, dashboard, search results).
  'currency' => 'L.E',

  'groups' => [
    'catalog' => 'Catalog',
    'orders' => 'Orders',
    'content' => 'Content',
    'people' => 'People',
  ],

  'resources' => [
    'category' => 'Category',
    'categories' => 'Categories',
    'product' => 'Product',
    'products' => 'Products',
    'variant' => 'Variant',
    'variants' => 'Variants',
    'order' => 'Order',
    'orders' => 'Orders',
    'shipping_zone' => 'Delivery zone',
    'shipping_zones' => 'Delivery zones',
    'user' => 'User',
    'users' => 'Users',
    'page' => 'Page',
    'pages' => 'Pages',
    'section' => 'Section',
    'sections' => 'Sections',
  ],

  'sections' => [
    'details' => 'Details',
    'english' => 'English content',
    'arabic' => 'Arabic content',
    'photos' => 'Photos',
    'pricing' => 'Pricing & stock',
    'options' => 'Options',
    'summary' => 'Summary',
    'items' => 'Items',
    'status' => 'Status & totals',
    'shipping' => 'Delivery',
    'account' => 'Account',
    'roles' => 'Roles',
    'content' => 'Content block',
  ],

  'fields' => [
    'slug' => 'Slug',
    'name' => 'Name',
    'email' => 'Email address',
    'password' => 'Password',
    'password_confirmation' => 'Confirm password',
    'roles' => 'Roles',
    'category' => 'Category',
    'product' => 'Product',
    'customer' => 'Customer',
    'status' => 'Status',
    'number' => 'Order number',
    'total_amount' => 'Order total',
    'subtotal' => 'Subtotal',
    'shipping_amount' => 'Delivery charge',
    'shipping_zone' => 'Delivery zone',
    'shipping_label' => 'Delivery zone',
    'free_over' => 'Free delivery over',
    'discount_amount' => 'Discount',
    'line_total' => 'Line total',
    'variant_label' => 'Variant',
    'items' => 'Items',
    'price' => 'Price',
    'stock' => 'Stock',
    'quantity' => 'Quantity',
    'size' => 'Size',
    'color' => 'Color',
    'color_en' => 'Color (English)',
    'color_ar' => 'Color (Arabic)',
    'color_hex' => 'Color swatch',
    'sku' => 'SKU',
    'is_active' => 'Active',
    'is_featured' => 'Featured',
    'is_published' => 'Published',
    'sort_order' => 'Sort order',
    'title_en' => 'Title (English)',
    'title_ar' => 'Title (Arabic)',
    'description_en' => 'Description (English)',
    'description_ar' => 'Description (Arabic)',
    'intro_en' => 'Intro (English)',
    'intro_ar' => 'Intro (Arabic)',
    'heading_en' => 'Heading (English)',
    'heading_ar' => 'Heading (Arabic)',
    'body_en' => 'Body (English)',
    'body_ar' => 'Body (Arabic)',
    'type' => 'Block type',
    'value' => 'Value',
    'photo' => 'Photo',
    'photos' => 'Photos',
    'image' => 'Image',
    'created_at' => 'Created at',
    'updated_at' => 'Updated at',
    'products_count' => 'Products',
    'variants_count' => 'Variants',
    'orders_count' => 'Orders',
    'sections_count' => 'Sections',
  ],

  'helpers' => [
    'slug' => 'Generated from the name when left empty.',
    'sku' => 'Generated from product, size and color when left empty.',
    'price' => 'Leave empty to use the product price.',
    'free_over' => 'Leave empty to always charge the fee. Orders at or above this subtotal ship free.',
    'section_type' => 'Text renders as copy, stats/contact/social render as key-value lists.',
  ],

  'statuses' => [
    'pending' => 'Pending',
    'processing' => 'Processing',
    'shipped' => 'Shipped',
    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled',
  ],

  'types' => [
    'text' => 'Text',
    'stats' => 'Stats',
    'contact' => 'Contact',
    'social' => 'Social',
  ],

  'empty' => [
    'photos' => 'No photos yet',
    'variants' => 'No variants yet',
    'items' => 'No items',
    'sections' => 'No content blocks yet',
  ],

  'stats' => [
    'products' => 'Products',
    'orders' => 'Orders',
    'revenue' => 'Revenue',
    'pending' => 'Pending orders',
    'low_stock' => 'Low stock variants',
    'description' => [
      'products' => 'Products in the catalog',
      'orders' => 'All orders',
      'revenue' => 'Delivered + shipped + processing',
      'pending' => 'Waiting to be processed',
      'low_stock' => 'Active variants with 3 units or fewer',
    ],
  ],
];
