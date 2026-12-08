<?php

namespace App\Filament\Imports;

use App\Filament\Exports\ProductExporter;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;

/**
 * Update-only variant of ProductImporter — matches an existing product by
 * SKU and updates only the columns actually present in the sheet. Most
 * columns use ->ignoreBlankState(), Filament's own mechanism for "blank
 * cell means leave it as-is", not "reset to default" — the deliberate
 * exceptions are sale_price and bundle_qty, both on/off switches for an
 * active offer, where a blank cell has to actively clear the value to end
 * that offer (see their own comments below). A row whose SKU isn't found is
 * reported as a failed row with a reason instead of creating a new,
 * half-empty product. Requested explicitly: "بس رقم SKU يكون إلزامي، وأي
 * SKU مو موجود يظهر تحت مع السبب، زي ووكومورس".
 */
class ProductUpdateImporter extends Importer
{
    protected static ?string $model = Product::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('sku')
                ->label('SKU')
                ->requiredMapping()
                ->rules(['required', 'string']),

            ImportColumn::make('name')
                ->label('الاسم')
                ->rules(['nullable', 'string'])
                ->ignoreBlankState(),

            ImportColumn::make('name_en')
                ->label('الاسم (إنجليزي)')
                ->rules(['nullable', 'string'])
                ->ignoreBlankState(),

            ImportColumn::make('type')
                ->label('النوع')
                ->castStateUsing(fn (?string $state) => self::normalizeEnum($state, ProductExporter::TYPE_LABELS))
                ->rules(['nullable', Rule::in(['simple', 'variable'])])
                ->ignoreBlankState(),

            ImportColumn::make('barcode')
                ->label('الباركود')
                ->rules(['nullable', 'string'])
                ->ignoreBlankState(),

            ImportColumn::make('unit')
                ->label('وحدة القياس')
                ->castStateUsing(fn (?string $state) => self::normalizeEnum($state, ProductExporter::UNIT_LABELS))
                ->rules(['nullable', Rule::in(['piece', 'box', 'pack', 'bag', 'kg', 'g', 'l', 'ml', 'dozen'])])
                ->ignoreBlankState(),

            ImportColumn::make('short_description')
                ->label('وصف مختصر')
                ->ignoreBlankState(),

            ImportColumn::make('short_description_en')
                ->label('وصف مختصر (إنجليزي)')
                ->ignoreBlankState(),

            ImportColumn::make('description')
                ->label('الوصف الكامل')
                ->ignoreBlankState(),

            ImportColumn::make('description_en')
                ->label('الوصف الكامل (إنجليزي)')
                ->ignoreBlankState(),

            ImportColumn::make('regular_price')
                ->label('السعر الأساسي')
                ->numeric()
                // regular_price/sale_price are decimal(10,2) — without this
                // upper bound, a garbage value (e.g. a barcode that ended up
                // in the wrong column, or a huge number Excel rewrote as
                // scientific notation like "4.14E+15") passes this "numeric"
                // validation fine and only fails once it hits the DB write,
                // as a raw, unhandled QueryException that crashes the row
                // instead of reporting cleanly as a failed row with a reason.
                ->rules(['nullable', 'numeric', 'min:0', 'max:99999999.99'])
                ->ignoreBlankState(),

            // No ->ignoreBlankState() here, unlike every other column: a
            // blank sale_price cell is the only way to end an offer through
            // this importer (set the column to empty and re-upload), so a
            // blank cell must actively clear the existing sale_price rather
            // than leave it as-is.
            ImportColumn::make('sale_price')
                ->label('سعر العرض')
                ->numeric()
                ->rules(['nullable', 'numeric', 'min:0', 'max:99999999.99']),

            ImportColumn::make('stock_status')
                ->label('حالة المخزون')
                ->castStateUsing(fn (?string $state) => self::normalizeEnum($state, ProductExporter::STOCK_STATUS_LABELS))
                ->rules(['nullable', Rule::in(['instock', 'outofstock', 'onbackorder'])])
                ->ignoreBlankState(),

            ImportColumn::make('stock_quantity')
                ->label('الكمية بالمخزون')
                ->numeric()
                ->rules(['nullable', 'integer', 'min:0'])
                ->ignoreBlankState(),

            ImportColumn::make('low_stock_threshold')
                ->label('تنبيه انخفاض المخزون')
                ->numeric()
                ->rules(['nullable', 'integer', 'min:0'])
                ->ignoreBlankState(),

            // No ->ignoreBlankState() here either — same reasoning as
            // sale_price above. bundle_qty is the on/off switch for the
            // bundle offer (ProductController@show checks `if
            // ($product->bundle_qty)`), so blank must clear it to end the
            // offer, not leave the old bundle quantity silently active.
            ImportColumn::make('bundle_qty')
                ->label('عرض البندل')
                ->numeric()
                ->rules(['nullable', 'integer', 'min:2']),

            ImportColumn::make('average_rating')
                ->label('التقييم')
                ->numeric()
                ->rules(['nullable', 'numeric', 'min:0', 'max:5'])
                ->ignoreBlankState(),

            ImportColumn::make('rating_count')
                ->label('عدد المراجعات')
                ->numeric()
                ->rules(['nullable', 'integer', 'min:0'])
                ->ignoreBlankState(),

            ImportColumn::make('total_sales')
                ->label('عدد المبيعات')
                ->numeric()
                ->rules(['nullable', 'integer', 'min:0'])
                ->ignoreBlankState(),

            ImportColumn::make('is_featured')
                ->label('مميز')
                ->boolean()
                ->ignoreBlankState(),

            ImportColumn::make('is_active')
                ->label('مفعّل')
                ->boolean()
                ->ignoreBlankState(),

            ImportColumn::make('sort_order')
                ->label('الترتيب')
                ->numeric()
                ->rules(['nullable', 'integer'])
                ->ignoreBlankState(),

            ImportColumn::make('brand')
                ->label('العلامة التجارية')
                ->ignoreBlankState()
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
                        // Blank cell means "leave categories as they are", not "remove all categories".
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

    /**
     * SKU must already exist — this importer never creates a product. A
     * row whose SKU isn't found fails with a clear reason instead, so it
     * shows up (with the reason) in Filament's own failed-rows download,
     * matching WooCommerce's import report.
     */
    public function resolveRecord(): Product
    {
        $sku = trim((string) ($this->data['sku'] ?? ''));

        $product = Product::where('sku', $sku)->first();

        if (! $product) {
            throw new RowImportFailedException("SKU غير موجود: \"{$sku}\" — لا يوجد منتج بهذا الرقم، لم يتم إنشاء منتج جديد.");
        }

        return $product;
    }

    /**
     * Accepts either the Arabic label ProductExporter writes (so a
     * re-exported sheet round-trips) or the raw English value.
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
        $body = 'اكتمل تحديث المنتجات — تم تحديث ' . Number::format($import->successful_rows) . ' منتج.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' تعذّر تحديث ' . Number::format($failedRowsCount) . ' صف — نزّل ملف الصفوف الفاشلة لمعرفة السبب (غالباً SKU غير موجود).';
        }

        return $body;
    }
}
