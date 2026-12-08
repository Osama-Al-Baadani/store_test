<?php

namespace App\Filament\Resources;

use App\Filament\RelationManagers\ActivityLogRelationManager;
use App\Filament\Resources\BannerResource\Pages;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Tag;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Cache;

class BannerResource extends Resource
{
    protected static ?string $model = Banner::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-photo';
    protected static \UnitEnum|string|null $navigationGroup = 'التسويق';
    protected static ?string $navigationLabel  = 'البنرات';
    protected static ?string $modelLabel       = 'بنر';
    protected static ?string $pluralModelLabel = 'البنرات';
    protected static ?int    $navigationSort   = 1;

    public static function form(Schema $form): Schema
    {
        return $form->components([

            Section::make('نوع البنر')->schema([
                Select::make('type')
                    ->label('النوع')
                    ->options([
                        'carousel'     => '📱 بنر خاص بالتطبيق (Carousel) — يظهر بالتطبيق فقط',
                        'web_carousel' => '🌐 بنر خاص بالموقع (Carousel) — يظهر بالموقع فقط',
                        'grid_stack'   => '🔲 بلاطة يسار البنر الرئيسي (الموقع) — أي عدد، تدور تلقائياً',
                        'grid_tile'    => '🔲 بلاطة يمين البنر الرئيسي (الموقع) — أي عدد، تدور تلقائياً',
                        'promo'        => '🃏 كارد صغير — منتصف الصفحة (وصل حديثاً / عروض اليوم)',
                        'promo_bottom' => '🎁 كارد سفلي — توصيل مجاني / برنامج الولاء',
                    ])
                    ->default('carousel')
                    ->required()
                    ->live()
                    ->helperText('البنر الكبير صار له نوعان منفصلان بمقاس مختلف لكل منصة (شاشة الجوال أضيق من شاشة الموقع) — ارفع نفس التصميم بالمقاسين لو تبيه بالاثنين. الكارد الصغير: أقصى 2 كاردات — تظهر في التطبيق والموقع معاً. بلاطة اليمين: خاصة بالموقع فقط، تظهر جنب أول 2 كارد صغير بشكل شبكة — ارفع أي عدد وبتدور 3 بمكانهم تلقائياً.'),
            ]),

            Section::make('صورة البنر')->schema([
                FileUpload::make('image_path')
                    ->label('ارفع صورة')
                    ->image()
                    ->disk('public')
                    ->directory('banners')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(3072)
                    // Client-side crop/resize (imageResizeMode + imageCropAspectRatio +
                    // imageResizeTargetWidth/Height) was removed: it makes the browser
                    // re-encode the file as a canvas-generated Blob before upload, and
                    // that Blob reaches Livewire's temp-upload endpoint without a usable
                    // original filename/extension — generateHashNameWithOriginalNameEmbedded()
                    // then produces a broken temp path and every upload fails silently
                    // (League\Flysystem\UnableToRetrieveMetadata). Confirmed by reproducing
                    // on staging: removing just these four lines fixed uploads immediately.
                    // Admins must size images correctly before upload for now — dimensions
                    // are still called out per banner type in the helper text below.
                    ->helperText(fn ($get) => match ($get('type')) {
                        'promo', 'promo_bottom' => 'مقاس الكارد: 600×600 — اتركه فارغاً للإبقاء على التدرج اللوني',
                        'web_carousel' => 'مقاس بنر الموقع: 1600×400 — عريض ليناسب شاشات سطح المكتب — PNG أو JPG أو WebP — حجم أقصى 3MB',
                        'grid_tile' => 'مقاس البلاطة: 600×900 (طولية) — الصورة تشمل كل النص والسعر، ما نعرض أي عنوان فوقها — PNG أو JPG أو WebP — حجم أقصى 3MB',
                        'grid_stack' => 'مقاس البلاطة: 800×600 (أفقية) — الصورة تشمل كل النص والسعر، ما نعرض أي عنوان فوقها — PNG أو JPG أو WebP — حجم أقصى 3MB',
                        default => 'مقاس بنر التطبيق: 1200×500 — يناسب شاشة الجوال — PNG أو JPG أو WebP — حجم أقصى 3MB',
                    })
                    ->hintAction(MediaLibraryResource::pickerAction('image_path', multiple: false))
                    ->columnSpanFull(),

                TextInput::make('external_url')
                    ->label('أو رابط صورة خارجي (اختياري)')
                    ->url()
                    ->placeholder('https://...')
                    ->helperText('إذا رفعت صورة أعلاه اتركه فارغاً')
                    ->columnSpanFull(),
            ]),

            Section::make('نص الكارد الصغير')->schema([
                TextInput::make('title_ar')
                    ->label('العنوان')
                    ->placeholder('مثال: وصل حديثاً')
                    ->maxLength(40),
                TextInput::make('subtitle_ar')
                    ->label('النص الفرعي')
                    ->placeholder('مثال: أحدث المنتجات بأسعار تنافسية')
                    ->maxLength(80),
            ])
            ->columns(2)
            ->visible(fn ($get) => in_array($get('type'), ['promo', 'promo_bottom'])),

            Section::make('الرابط عند الضغط')->schema([
                Select::make('link_type')
                    ->label('نوع الرابط')
                    ->options([
                        'none'     => 'بدون رابط',
                        'category' => 'قسم من المتجر',
                        'search'   => 'بحث عن كلمة',
                        'tag'      => 'وسم (صفحة عروض)',
                        'brand'    => 'علامة تجارية',
                    ])
                    ->default('none')
                    ->live()
                    ->required(),

                TextInput::make('link_value')
                    ->label('كلمة البحث')
                    ->placeholder('مثال: عروض')
                    ->visible(fn ($get) => $get('link_type') === 'search')
                    ->dehydrated(fn ($get) => $get('link_type') === 'search'),

                Select::make('link_value')
                    ->label('القسم')
                    ->options(fn () => Category::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->visible(fn ($get) => $get('link_type') === 'category')
                    ->dehydrated(fn ($get) => $get('link_type') === 'category'),

                Select::make('link_value')
                    ->label('الوسم')
                    ->options(fn () => Tag::orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->visible(fn ($get) => $get('link_type') === 'tag')
                    ->dehydrated(fn ($get) => $get('link_type') === 'tag'),

                Select::make('link_value')
                    ->label('العلامة التجارية')
                    ->options(fn () => Brand::where('is_active', true)->orderBy('name')->pluck('name', 'slug'))
                    ->searchable()
                    ->visible(fn ($get) => $get('link_type') === 'brand')
                    ->dehydrated(fn ($get) => $get('link_type') === 'brand'),
            ])->columns(2),

            Section::make('الإعدادات')->schema([
                TextInput::make('sort_order')
                    ->label('الترتيب')
                    ->numeric()
                    ->default(0)
                    ->minValue(0),

                Toggle::make('is_active')
                    ->label('مفعّل')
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
                    ->height(45)
                    ->width(120),

                Tables\Columns\TextColumn::make('type')
                    ->label('النوع')
                    ->formatStateUsing(fn ($state) => match($state) {
                        'promo'        => 'كارد علوي',
                        'promo_bottom' => 'كارد سفلي',
                        'web_carousel' => 'بنر الموقع',
                        'grid_tile'    => 'بلاطة يمين',
                        'grid_stack'   => 'بلاطة يسار',
                        default        => 'بنر التطبيق',
                    })
                    ->badge()
                    ->color(fn ($state) => match($state) {
                        'promo'        => 'warning',
                        'promo_bottom' => 'success',
                        'web_carousel' => 'purple',
                        'grid_tile'    => 'gray',
                        'grid_stack'   => 'indigo',
                        default        => 'info',
                    }),

                Tables\Columns\TextColumn::make('title_ar')
                    ->label('العنوان')
                    ->default('—'),

                Tables\Columns\TextColumn::make('link_type')
                    ->label('الرابط')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'category' => 'قسم', 'search' => 'بحث', 'tag' => 'وسم', 'brand' => 'علامة تجارية', default => '—',
                    })
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'category' => 'info', 'search' => 'warning', 'tag' => 'success', 'brand' => 'primary', default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('sort_order')->label('الترتيب')->sortable(),
                Tables\Columns\IconColumn::make('is_active')->label('مفعّل')->boolean(),
                Tables\Columns\TextColumn::make('updated_at')->label('آخر تعديل')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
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

    public static function getRelations(): array
    {
        return [
            ActivityLogRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListBanners::route('/'),
            'create' => Pages\CreateBanner::route('/create'),
            'edit'   => Pages\EditBanner::route('/{record}/edit'),
        ];
    }
}
