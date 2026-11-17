<?php

namespace App\Filament\Widgets;

use App\Filament\Support\Money;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
  /**
   * At-a-glance shop health for the dashboard.
   *
   * Revenue counts the orders that represent real money (processing/shipped/
   * delivered) and ignores cancelled ones, which keeps the number honest.
   */
  protected function getStats(): array
  {
    $revenue = Order::query()
      ->whereIn('status', ['processing', 'shipped', 'delivered'])
      ->sum('total_amount');

    return [
      Stat::make(__('admin.stats.products'), Product::query()->count())
        ->description(__('admin.stats.description.products'))
        ->icon('heroicon-o-shopping-bag')
        ->color('primary'),

      Stat::make(__('admin.stats.orders'), Order::query()->count())
        ->description(__('admin.stats.description.orders'))
        ->icon('heroicon-o-clipboard-document-list')
        ->color('info'),

      Stat::make(__('admin.stats.revenue'), Money::format($revenue) ?? '-')
        ->description(__('admin.stats.description.revenue'))
        ->icon('heroicon-o-banknotes')
        ->color('success'),

      Stat::make(
        __('admin.stats.pending'),
        Order::query()->where('status', 'pending')->count()
      )
        ->description(__('admin.stats.description.pending'))
        ->icon('heroicon-o-clock')
        ->color('warning'),

      Stat::make(
        __('admin.stats.low_stock'),
        ProductVariant::query()
          ->where('is_active', true)
          ->where('quantity', '<=', 3)
          ->count()
      )
        ->description(__('admin.stats.description.low_stock'))
        ->icon('heroicon-o-exclamation-triangle')
        ->color('danger'),
    ];
  }
}
