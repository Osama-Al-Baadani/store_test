<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductQtyLimitResource\Pages;
use App\Models\Product;
use App\Models\ProductQtyLimit;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Cache;

class ProductQtyLimitResource extends Resource
{
    protected static ?string $model = ProductQtyLimit::class;

    protected static string|\BackedEnum|null $navigationIcon   = 'heroicon-o-archive-box';
    protected static \UnitEnum|string|null $navigationGroup  = 'المنتجات';
    protected static ?string                 $navigationLabel  = 'حدود الكميات';
    protected static ?string                 $modelLabel       = 'حد كمية';
    protected static ?string                 $pluralModelLabel = 'حدود الكميات';
    protected static ?int                    $navigationSort   = 3;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Select::make('product_id')
                ->label('المنتج')
                ->relationship('product', 'name')
                ->searchable()
                ->preload()
                ->required()
                ->live()
                ->helperText(function ($state) {
                    if (! $state) {
                        return 'اختر منتجاً من الكتالوج المحلي.';
                    }
                    $hasWooId = Product::find($state)?->woo_product_id;
                    return $hasWooId
                        ? null
                        : '⚠️ هذا المنتج ما له رقم WooCommerce مرتبط — الحد لن يُطبَّق بالتطبيق حالياً حتى تربطه من صفحة المنتج (لأن التطبيق لسه يقرأ من WooCommerce مباشرة).';
                }),

            TextInput::make('max_qty')
                ->label('الحد الأقصى للكمية')
                ->numeric()
                ->required()
                ->minValue(1)
                ->helperText('أقل من الحد العالمي المحدد في إعدادات المتجر'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('woo_product_id')
                    ->label('Product ID')
                    ->sortable(),
                Tables\Columns\TextColumn::make('product_name')
                    ->label('اسم المنتج')
                    ->searchable(),
                Tables\Columns\TextColumn::make('max_qty')
                    ->label('الحد الأقصى')
                    ->badge()
                    ->color('warning')
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('آخر تعديل')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('product_name')
            ->actions([
                EditAction::make()->label('تعديل')
                    ->after(fn () => Cache::forget('app_config')),
                DeleteAction::make()->label('حذف')
                    ->after(fn () => Cache::forget('app_config')),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('حذف المحدد'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListProductQtyLimits::route('/'),
            'create' => Pages\CreateProductQtyLimit::route('/create'),
            'edit'   => Pages\EditProductQtyLimit::route('/{record}/edit'),
        ];
    }

    /**
     * Copy the selected Product's name/woo_product_id onto the qty-limit row, so the
     * existing /api/app-config endpoint — which reads product_name/woo_product_id
     * directly — keeps working unchanged.
     */
    public static function denormalizeFromProduct(array $data): array
    {
        $product = Product::find($data['product_id'] ?? null);

        if ($product) {
            $data['product_name'] = $product->name;
            $data['woo_product_id'] = $product->woo_product_id;
        }

        return $data;
    }
}
