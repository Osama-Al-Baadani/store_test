<?php

namespace App\Filament\Exports;

use App\Models\Product;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;

class ProductExporter extends Exporter
{
    protected static ?string $model = Product::class;

    // Shared with ProductImporter so a re-imported export round-trips
    // cleanly — export writes the Arabic label, import accepts it back.
    public const UNIT_LABELS = [
        'piece' => 'قطعة',
        'box' => 'كرتون',
        'pack' => 'عبوة',
        'bag' => 'كيس',
        'kg' => 'كيلوجرام',
        'g' => 'جرام',
        'l' => 'لتر',
        'ml' => 'مليلتر',
        'dozen' => 'دزينة',
    ];

    public const TYPE_LABELS = [
        'simple' => 'بسيط',
        'variable' => 'متعدد (له خيارات)',
    ];

    public const STOCK_STATUS_LABELS = [
        'instock' => 'متوفر',
        'outofstock' => 'غير متوفر',
        'onbackorder' => 'بطلب مسبق',
    ];

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('sku')->label('SKU'),
            ExportColumn::make('barcode')->label('الباركود'),
            ExportColumn::make('unit')
                ->label('وحدة القياس')
                ->formatStateUsing(fn (?string $state) => self::UNIT_LABELS[$state] ?? $state),
            ExportColumn::make('name')->label('الاسم'),
            ExportColumn::make('name_en')->label('الاسم (إنجليزي)'),
            ExportColumn::make('type')
                ->label('النوع')
                ->formatStateUsing(fn (?string $state) => self::TYPE_LABELS[$state] ?? $state),
            ExportColumn::make('short_description')->label('وصف مختصر'),
            ExportColumn::make('short_description_en')->label('وصف مختصر (إنجليزي)'),
            ExportColumn::make('description')->label('الوصف الكامل'),
            ExportColumn::make('description_en')->label('الوصف الكامل (إنجليزي)'),
            ExportColumn::make('regular_price')->label('السعر الأساسي'),
            ExportColumn::make('sale_price')->label('سعر العرض'),
            ExportColumn::make('stock_status')
                ->label('حالة المخزون')
                ->formatStateUsing(fn (?string $state) => self::STOCK_STATUS_LABELS[$state] ?? $state),
            ExportColumn::make('stock_quantity')->label('الكمية بالمخزون'),
            ExportColumn::make('low_stock_threshold')->label('تنبيه انخفاض المخزون'),
            ExportColumn::make('bundle_qty')->label('عرض البندل'),
            ExportColumn::make('brand.name')->label('العلامة التجارية'),
            ExportColumn::make('categories')
                ->label('التصنيفات')
                // Full ancestor path per category (e.g. "المشروبات ← عصائر"),
                // not just the leaf name — otherwise a product filed under a
                // deep category exported as indistinguishable from any other
                // same-named leaf elsewhere in the tree. Matches pathLabel()/
                // resolveByNameOrPath() already used everywhere else category
                // paths are shown or re-imported, so this round-trips cleanly.
                ->state(fn (Product $record) => $record->categories->map(fn ($category) => $category->pathLabel())->implode(', ')),
            ExportColumn::make('tags.name')->label('الوسوم'),
            ExportColumn::make('images')
                ->label('روابط الصور')
                ->state(fn (Product $record) => collect($record->images ?? [])
                    ->map(fn ($path) => \Illuminate\Support\Facades\Storage::disk('public')->url($path))
                    ->implode(',')),
            ExportColumn::make('average_rating')->label('التقييم'),
            ExportColumn::make('rating_count')->label('عدد المراجعات'),
            ExportColumn::make('total_sales')->label('عدد المبيعات'),
            ExportColumn::make('woo_product_id')->label('رقم WooCommerce'),
            ExportColumn::make('is_featured')->label('مميز'),
            ExportColumn::make('is_active')->label('مفعّل'),
            ExportColumn::make('sort_order')->label('الترتيب'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'اكتمل تصدير المنتجات — تم تصدير ' . Number::format($export->successful_rows) . ' صف.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' فشل تصدير ' . Number::format($failedRowsCount) . ' صف.';
        }

        return $body;
    }
}
