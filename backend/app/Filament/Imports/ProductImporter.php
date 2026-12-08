<?php

namespace App\Filament\Imports;

use App\Filament\Exports\ProductExporter;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;

class ProductImporter extends Importer
{
    protected static ?string $model = Product::class;

    public static function getColumns(): array
    {
        return [
            // SKU is the matching key: an existing product with this SKU gets
            // updated, otherwise a new product is created. See resolveRecord().
            ImportColumn::make('sku')
                ->label('SKU')
                ->requiredMapping()
                ->rules(['required', 'string']),

            ImportColumn::make('name')
                ->label('الاسم')
                ->requiredMapping()
                ->rules(['required', 'string']),

            ImportColumn::make('name_en')
                ->label('الاسم (إنجليزي)')
                ->rules(['nullable', 'string']),

            ImportColumn::make('type')
                ->label('النوع')
                ->castStateUsing(fn (?string $state) => self::normalizeEnum($state, ProductExporter::TYPE_LABELS) ?: 'simple')
                ->rules(['nullable', Rule::in(['simple', 'variable'])]),

            ImportColumn::make('barcode')
                ->label('الباركود')
                ->rules(['nullable', 'string']),

            ImportColumn::make('unit')
                ->label('وحدة القياس')
                ->castStateUsing(fn (?string $state) => self::normalizeEnum($state, ProductExporter::UNIT_LABELS))
                ->rules(['nullable', Rule::in(['piece', 'box', 'pack', 'bag', 'kg', 'g', 'l', 'ml', 'dozen'])]),

            ImportColumn::make('short_description')->label('وصف مختصر'),
            ImportColumn::make('short_description_en')->label('وصف مختصر (إنجليزي)'),
            ImportColumn::make('description')->label('الوصف الكامل'),
            ImportColumn::make('description_en')->label('الوصف الكامل (إنجليزي)'),

            ImportColumn::make('regular_price')
                ->label('السعر الأساسي')
                ->requiredMapping()
                ->numeric()
                // regular_price/sale_price are decimal(10,2) — without this
                // upper bound, a garbage value (e.g. a barcode that ended up
                // in the wrong column, or a huge number Excel rewrote as
                // scientific notation like "4.14E+15") passes this "numeric"
                // validation fine and only fails once it hits the DB write,
                // as a raw, unhandled QueryException that crashes the row
                // instead of reporting cleanly as a failed row with a reason.
                ->rules(['required', 'numeric', 'min:0', 'max:99999999.99']),

            ImportColumn::make('sale_price')
                ->label('سعر العرض')
                ->numeric()
                ->rules(['nullable', 'numeric', 'min:0', 'max:99999999.99']),

            ImportColumn::make('stock_status')
                ->label('حالة المخزون')
                ->castStateUsing(fn (?string $state) => self::normalizeEnum($state, ProductExporter::STOCK_STATUS_LABELS) ?: 'instock')
                ->rules(['nullable', Rule::in(['instock', 'outofstock', 'onbackorder'])]),

            ImportColumn::make('stock_quantity')
                ->label('الكمية بالمخزون')
                ->numeric()
                ->rules(['nullable', 'integer', 'min:0']),

            ImportColumn::make('low_stock_threshold')
                ->label('تنبيه انخفاض المخزون')
                ->numeric()
                ->rules(['nullable', 'integer', 'min:0']),

            ImportColumn::make('bundle_qty')
                ->label('عرض البندل')
                ->numeric()
                ->rules(['nullable', 'integer', 'min:2']),

            ImportColumn::make('woo_product_id')
                ->label('رقم WooCommerce')
                ->numeric()
                ->rules(['nullable', 'integer']),

            ImportColumn::make('average_rating')
                ->label('التقييم')
                ->castStateUsing(fn (?string $state) => $state === null ? 0 : $state)
                ->numeric()
                ->rules(['nullable', 'numeric', 'min:0', 'max:5']),

            ImportColumn::make('rating_count')
                ->label('عدد المراجعات')
                ->castStateUsing(fn (?string $state) => $state === null ? 0 : $state)
                ->numeric()
                ->rules(['nullable', 'integer', 'min:0']),

            ImportColumn::make('total_sales')
                ->label('عدد المبيعات')
                ->castStateUsing(fn (?string $state) => $state === null ? 0 : $state)
                ->numeric()
                ->rules(['nullable', 'integer', 'min:0']),

            ImportColumn::make('is_featured')
                ->label('مميز')
                ->boolean()
                ->castStateUsing(fn (?bool $state) => $state ?? false),

            ImportColumn::make('is_active')
                ->label('مفعّل')
                ->boolean()
                ->castStateUsing(fn (?bool $state) => $state ?? true),

            ImportColumn::make('sort_order')
                ->label('الترتيب')
                ->castStateUsing(fn (?string $state) => $state === null ? 0 : $state)
                ->numeric()
                ->rules(['nullable', 'integer']),

            ImportColumn::make('brand')
                ->label('العلامة التجارية')
                ->fillRecordUsing(function (Product $record, ?string $state) {
                    if (blank($state)) {
                        return;
                    }
                    $record->brand_id = Brand::firstOrCreate(['name' => trim($state)])->id;
                }),

            ImportColumn::make('categories')
                ->label('التصنيفات')
                ->multiple()
                ->fillRecordUsing(function () {
                    // no-op — categories are synced via saveRelationshipsUsing() below, after the record is saved
                })
                ->saveRelationshipsUsing(function (Product $record, array $state) {
                    if (empty($state)) {
                        // Blank cell on an update row means "leave categories as they are",
                        // not "remove all categories".
                        return;
                    }
                    $ids = collect($state)
                        ->map(fn ($name) => Category::resolveByNameOrPath($name)->id);
                    $record->categories()->sync($ids);
                }),

            ImportColumn::make('tags')
                ->label('الوسوم')
                ->multiple()
                ->fillRecordUsing(function () {
                    // no-op — tags are synced via saveRelationshipsUsing() below, after the record is saved
                })
                ->saveRelationshipsUsing(function (Product $record, array $state) {
                    if (empty($state)) {
                        return;
                    }
                    $ids = collect($state)
                        ->map(fn ($name) => Tag::firstOrCreate(['name' => trim($name)])->id);
                    $record->tags()->sync($ids);
                }),
        ];
    }

    public function resolveRecord(): Product
    {
        // SKU is the primary matching key — an existing product with this SKU
        // is updated in place, otherwise a new one is created.
        return Product::firstOrNew([
            'sku' => $this->data['sku'],
        ]);
    }

    /**
     * Accepts either the Arabic label ProductExporter writes (so a
     * re-imported export round-trips) or the raw English value, so existing
     * spreadsheets built against the old English-only values keep working.
     */
    private static function normalizeEnum(?string $state, array $labels): ?string
    {
        if ($state === null) {
            return null;
        }
        $trimmed = trim($state);
        $englishValue = array_search($trimmed, $labels, true);

        return $englishValue !== false ? $englishValue : $trimmed;
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'اكتمل استيراد المنتجات — تم استيراد ' . Number::format($import->successful_rows) . ' صف.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' فشل استيراد ' . Number::format($failedRowsCount) . ' صف.';
        }

        return $body;
    }
}
