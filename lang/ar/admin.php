<?php

/**
 * Admin-panel strings (Arabic).
 *
 * Mirrors lang/en/admin.php key for key so nothing falls back to English when
 * the panel language is switched to Arabic (which also flips the layout to RTL
 * through Filament's own `filament-panels::layout.direction` translation).
 */
return [
  'language' => 'اللغة',
  'language_en' => 'English',
  'language_ar' => 'العربية',

  // تظهر قبل كل مبلغ (النماذج والجداول ولوحة المعلومات ونتائج البحث).
  'currency' => 'جنية مصري',

  'groups' => [
    'catalog' => 'الكتالوج',
    'orders' => 'الطلبات',
    'content' => 'المحتوى',
    'people' => 'المستخدمون',
  ],

  'resources' => [
    'category' => 'قسم',
    'categories' => 'الأقسام',
    'product' => 'منتج',
    'products' => 'المنتجات',
    'variant' => 'مقاس',
    'variants' => 'المقاسات',
    'order' => 'طلب',
    'orders' => 'الطلبات',
    'shipping_zone' => 'منطقة توصيل',
    'shipping_zones' => 'مناطق التوصيل',
    'user' => 'مستخدم',
    'users' => 'المستخدمون',
    'page' => 'صفحة',
    'pages' => 'الصفحات',
    'section' => 'قسم محتوى',
    'sections' => 'أقسام المحتوى',
  ],

  'sections' => [
    'details' => 'التفاصيل',
    'english' => 'المحتوى بالإنجليزية',
    'arabic' => 'المحتوى بالعربية',
    'photos' => 'الصور',
    'pricing' => 'السعر والمخزون',
    'options' => 'الخيارات',
    'summary' => 'الملخص',
    'items' => 'العناصر',
    'status' => 'الحالة والإجمالي',
    'shipping' => 'التوصيل',
    'account' => 'الحساب',
    'roles' => 'الأدوار',
    'content' => 'قسم المحتوى',
  ],

  'fields' => [
    'slug' => 'الرابط',
    'name' => 'الاسم',
    'email' => 'البريد الإلكتروني',
    'password' => 'كلمة المرور',
    'password_confirmation' => 'تأكيد كلمة المرور',
    'roles' => 'الأدوار',
    'category' => 'القسم',
    'product' => 'المنتج',
    'customer' => 'العميل',
    'status' => 'الحالة',
    'number' => 'رقم الطلب',
    'total_amount' => 'إجمالي الطلب',
    'subtotal' => 'إجمالي المنتجات',
    'shipping_amount' => 'رسوم التوصيل',
    'shipping_zone' => 'منطقة التوصيل',
    'shipping_label' => 'منطقة التوصيل',
    'free_over' => 'توصيل مجاني عند',
    'discount_amount' => 'الخصم',
    'line_total' => 'إجمالي السطر',
    'variant_label' => 'المقاس/اللون',
    'items' => 'العناصر',
    'price' => 'السعر',
    'stock' => 'المخزون',
    'quantity' => 'الكمية',
    'size' => 'المقاس',
    'color' => 'اللون',
    'color_en' => 'اللون (بالإنجليزية)',
    'color_ar' => 'اللون (بالعربية)',
    'color_hex' => 'لون العينة',
    'sku' => 'رمز المنتج',
    'is_active' => 'مفعّل',
    'is_featured' => 'مميّز',
    'is_published' => 'منشورة',
    'sort_order' => 'ترتيب العرض',
    'title_en' => 'العنوان (بالإنجليزية)',
    'title_ar' => 'العنوان (بالعربية)',
    'description_en' => 'الوصف (بالإنجليزية)',
    'description_ar' => 'الوصف (بالعربية)',
    'intro_en' => 'المقدمة (بالإنجليزية)',
    'intro_ar' => 'المقدمة (بالعربية)',
    'heading_en' => 'العنوان (بالإنجليزية)',
    'heading_ar' => 'العنوان (بالعربية)',
    'body_en' => 'النص (بالإنجليزية)',
    'body_ar' => 'النص (بالعربية)',
    'type' => 'نوع القسم',
    'value' => 'القيمة',
    'photo' => 'صورة',
    'photos' => 'الصور',
    'image' => 'صورة',
    'created_at' => 'تاريخ الإنشاء',
    'updated_at' => 'آخر تحديث',
    'products_count' => 'المنتجات',
    'variants_count' => 'المقاسات',
    'orders_count' => 'الطلبات',
    'sections_count' => 'الأقسام',
  ],

  'helpers' => [
    'slug' => 'يُولَّد من الاسم إذا تُرك فارغًا.',
    'sku' => 'يُولَّد من المنتج والمقاس واللون إذا تُرك فارغًا.',
    'price' => 'اتركه فارغًا لاستخدام سعر المنتج.',
    'free_over' => 'اتركه فارغًا لتحصيل الرسوم دائمًا. الطلبات التي تبلغ هذا المبلغ أو أكثر تُشحن مجانًا.',
    'section_type' => 'النص يُعرض كمحتوى، والإحصاءات والتواصل والتواصل الاجتماعي تُعرض كقوائم.',
  ],

  'statuses' => [
    'pending' => 'قيد الانتظار',
    'processing' => 'قيد المعالجة',
    'shipped' => 'تم الشحن',
    'delivered' => 'تم التسليم',
    'cancelled' => 'ملغي',
  ],

  'types' => [
    'text' => 'نص',
    'stats' => 'إحصاءات',
    'contact' => 'تواصل',
    'social' => 'تواصل اجتماعي',
  ],

  'empty' => [
    'photos' => 'لا توجد صور بعد',
    'variants' => 'لا توجد مقاسات بعد',
    'items' => 'لا توجد عناصر',
    'sections' => 'لا توجد أقسام محتوى بعد',
  ],

  'stats' => [
    'products' => 'المنتجات',
    'orders' => 'الطلبات',
    'revenue' => 'الإيرادات',
    'pending' => 'طلبات قيد الانتظار',
    'low_stock' => 'مقاسات منخفضة المخزون',
    'description' => [
      'products' => 'عدد المنتجات في الكتالوج',
      'orders' => 'جميع الطلبات',
      'revenue' => 'المسلَّمة والمشحونة وقيد المعالجة',
      'pending' => 'بانتظار المعالجة',
      'low_stock' => 'مقاسات مفعّلة بثلاث وحدات أو أقل',
    ],
  ],
];
