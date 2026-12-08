<?php

namespace App\Filament\Resources;

use App\Filament\RelationManagers\ActivityLogRelationManager;
use App\Filament\Resources\BrandResource\Pages;
use App\Models\Brand;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';
    protected static \UnitEnum|string|null $navigationGroup = 'المنتجات';
    protected static ?string $navigationLabel = 'البراندات';
    protected static ?string $modelLabel = 'براند';
    protected static ?string $pluralModelLabel = 'البراندات';
    protected static ?int $navigationSort = 2;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Section::make('بيانات البراند')->schema([
                TextInput::make('name')
                    ->label('اسم البراند')
                    ->required()
                    ->maxLength(150)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, callable $set, ?Brand $record) {
                        if (! $record) {
                            $set('slug', Brand::generateUniqueSlug($state ?? ''));
                        }
                    }),

                TextInput::make('name_en')
                    ->label('الاسم بالإنجليزية (اختياري)')
                    ->maxLength(150)
                    ->helperText('يظهر لعملاء الموقع/التطبيق عند اختيار الإنجليزية — يبقى الاسم العربي إذا تُرك فارغاً'),

                TextInput::make('slug')
                    ->label('الرابط (Slug)')
                    ->required()
                    ->maxLength(150)
                    ->unique(ignoreRecord: true),

                TextInput::make('product_count')
                    ->label('عدد المنتجات')
                    ->numeric()
                    ->default(0)
                    ->helperText('يُحدَّث تلقائياً عند المزامنة من WooCommerce، أو عدّله يدوياً لبراند محلي'),
            ])->columns(2),

            Section::make('الصورة')->schema([
                FileUpload::make('image_path')
                    ->label('شعار البراند')
                    ->image()
                    ->disk('public')
                    ->directory('brands')
                    ->imageResizeMode('cover')
                    ->imageCropAspectRatio('1:1')
                    ->maxSize(2048)
                    ->hintAction(MediaLibraryResource::pickerAction('image_path', multiple: false)),

                TextInput::make('external_url')
                    ->label('أو رابط صورة خارجي (اختياري)')
                    ->url()
                    ->placeholder('https://...')
                    ->helperText('إذا رفعت شعاراً أعلاه اتركه فارغاً'),
            ])->columns(2),

            Section::make('الإعدادات')->schema([
                TextInput::make('sort_order')
                    ->label('الترتيب')
                    ->numeric()
                    ->default(0),

                Toggle::make('is_active')
                    ->label('مفعّل بالكتالوج')
                    ->default(true),

                TextInput::make('woo_brand_id')
                    ->label('معرّف WooCommerce (اختياري)')
                    ->numeric()
                    ->helperText('يُملأ تلقائياً عند المزامنة — اتركه فارغاً لبراند محلي بالكامل'),
            ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('image_path')
                    ->label('الشعار')
                    ->disk('public')
                    ->circular()
                    ->height(44)
                    ->width(44),

                Tables\Columns\TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('slug')->label('Slug')->color('gray'),

                Tables\Columns\TextColumn::make('woo_brand_id')
                    ->label('المصدر')
                    ->formatStateUsing(fn ($state) => $state ? 'WooCommerce' : 'محلي')
                    ->badge()
                    ->color(fn ($state) => $state ? 'warning' : 'info'),

                Tables\Columns\TextColumn::make('product_count')
                    ->label('عدد المنتجات')
                    ->sortable()
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'success' : 'gray'),

                Tables\Columns\TextColumn::make('sort_order')->label('الترتيب')->sortable(),
                Tables\Columns\IconColumn::make('is_active')->label('مفعّل')->boolean(),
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

    public static function getRelations(): array
    {
        return [
            ActivityLogRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBrands::route('/'),
            'create' => Pages\CreateBrand::route('/create'),
            'edit' => Pages\EditBrand::route('/{record}/edit'),
        ];
    }
}
