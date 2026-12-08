<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BrandSettingResource\Pages;
use App\Models\Brand;
use App\Models\BrandSetting;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;

class BrandSettingResource extends Resource
{
    protected static ?string $model = BrandSetting::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-eye';
    protected static \UnitEnum|string|null $navigationGroup = 'المنتجات';
    protected static ?string $navigationLabel  = 'عرض البراندات بالتطبيق';
    protected static ?string $modelLabel       = 'عرض براند';
    protected static ?string $pluralModelLabel = 'عرض البراندات';
    protected static ?int    $navigationSort   = 4;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Section::make('اختيار البراند')->schema([
                Select::make('brand_id')
                    ->label('البراند')
                    ->relationship('brand', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->helperText('اختر براند من كتالوج "البراندات" — إذا ما وجدته أضفه هناك أولاً'),
            ]),

            Section::make('إعدادات الظهور بالتطبيق')->schema([
                TextInput::make('sort_order')
                    ->label('الترتيب (الأصغر يظهر أولاً)')
                    ->numeric()
                    ->default(0),

                Toggle::make('is_active')
                    ->label('يظهر في التطبيق')
                    ->default(true),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('image_url')
                    ->label('الصورة')
                    ->circular()
                    ->height(44)
                    ->width(44)
                    ->defaultImageUrl(fn ($record) => null),

                Tables\Columns\TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('product_count')
                    ->label('عدد المنتجات')
                    ->sortable()
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'success' : 'gray'),

                Tables\Columns\TextColumn::make('sort_order')
                    ->label('الترتيب')
                    ->sortable(),

                Tables\Columns\ToggleColumn::make('is_active')
                    ->label('يظهر في التطبيق'),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->actions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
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
            'index'  => Pages\ListBrandSettings::route('/'),
            'create' => Pages\CreateBrandSetting::route('/create'),
            'edit'   => Pages\EditBrandSetting::route('/{record}/edit'),
        ];
    }

    /**
     * Copy the selected Brand's display fields (name/slug/image/woo id/product count)
     * onto the brand_settings row, so the existing /api/brands endpoint — which reads
     * these columns directly — keeps working unchanged.
     */
    public static function denormalizeFromBrand(array $data): array
    {
        $brand = Brand::find($data['brand_id'] ?? null);

        if ($brand) {
            $data['name'] = $brand->name;
            $data['slug'] = $brand->slug;
            $data['image_url'] = $brand->image_url;
            $data['woo_brand_id'] = $brand->woo_brand_id;
            $data['product_count'] = $brand->product_count;
        }

        return $data;
    }
}
