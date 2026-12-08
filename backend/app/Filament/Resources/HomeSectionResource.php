<?php

namespace App\Filament\Resources;

use App\Filament\RelationManagers\ActivityLogRelationManager;
use App\Filament\Resources\HomeSectionResource\Pages;
use App\Models\Category;
use App\Models\HomeSection;
use App\Models\Product;
use App\Models\Tag;
use Filament\Forms\Components\FileUpload;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class HomeSectionResource extends Resource
{
    protected static ?string $model = HomeSection::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-view-columns';
    protected static ?string                 $navigationLabel = 'أقسام الرئيسية';
    protected static \UnitEnum|string|null   $navigationGroup = 'واجهة التطبيق';
    protected static ?int                    $navigationSort  = 1;
    protected static ?string                 $modelLabel      = 'قسم';
    protected static ?string                 $pluralModelLabel = 'أقسام الصفحة الرئيسية';

    public static function form(Schema $form): Schema
    {
        return $form->components([

            // ── Title + Icon ─────────────────────────────────────────────────
            Grid::make(2)->schema([
                TextInput::make('title')
                    ->label('عنوان القسم')
                    ->required()
                    ->maxLength(100)
                    ->placeholder('مثال: ألبان ومعلبات'),
                TextInput::make('title_en')
                    ->label('العنوان بالإنجليزي (اختياري)')
                    ->maxLength(100)
                    ->placeholder('Example: Dairy & Canned Goods')
                    ->helperText('يبقى يعرض العنوان العربي بالموقع الإنجليزي لين تعبّيه'),
                TextInput::make('icon')
                    ->label('أيقونة (Emoji)')
                    ->maxLength(10)
                    ->placeholder('مثال: 🥛')
                    ->helperText('اضغط Win + . لفتح لوحة الـ Emoji'),
            ]),

            // ── Source type ───────────────────────────────────────────────────
            Select::make('source_type')
                ->label('نوع مصدر المنتجات')
                ->options([
                    'category'    => 'تصنيف',
                    'tag'         => 'وسم (Tag)',
                    'bestsellers' => 'الأكثر مبيعاً',
                    'featured'    => 'المنتجات المميزة',
                ])
                ->default('category')
                ->required()
                ->live()
                ->helperText('اختر مصدر المنتجات لهذا القسم — كل الخيارات تُختار من كتالوج المنتجات بلوحة التحكم'),

            // ── Category IDs (searchable, multiple) ───────────────────────────
            Select::make('source_ids')
                ->label('التصنيفات')
                ->helperText('يمكنك اختيار أكثر من تصنيف')
                ->multiple()
                ->searchable()
                ->visible(fn ($get) => $get('source_type') === 'category')
                ->options(fn () => Category::where('is_active', true)->orderBy('name')->pluck('name', 'id')),

            // ── Tag IDs (searchable, multiple) ────────────────────────────────
            Select::make('source_ids')
                ->label('الوسوم (Tags)')
                ->helperText('يمكنك اختيار أكثر من وسم')
                ->multiple()
                ->searchable()
                ->visible(fn ($get) => $get('source_type') === 'tag')
                ->options(fn () => Tag::orderBy('name')->pluck('name', 'id')),

            // ── Specific products override ─────────────────────────────────────
            Select::make('product_ids')
                ->label('منتجات محددة (اختياري)')
                ->helperText('اتركه فارغاً لعرض منتجات التصنيف تلقائياً — أو اختر منتجات بعينها')
                ->multiple()
                ->searchable()
                ->visible(fn ($get) => in_array($get('source_type'), ['category', 'tag']))
                ->options(fn () => Product::where('is_active', true)->orderBy('name')->pluck('name', 'id')),

            // ── Display settings ──────────────────────────────────────────────
            Grid::make(3)->schema([
                TextInput::make('sort_order')
                    ->label('ترتيب العرض')
                    ->numeric()
                    ->default(0)
                    ->helperText('الأصغر يظهر أولاً'),
                TextInput::make('products_limit')
                    ->label('أقصى عدد منتجات')
                    ->numeric()
                    ->default(10)
                    ->minValue(4)
                    ->maxValue(30),
                Toggle::make('visible')
                    ->label('مرئي في التطبيق')
                    ->default(true),
            ]),

            // ── Marketing banners ─────────────────────────────────────────────
            Section::make('بنرات تسويقية (اختياري)')
                ->description('تظهر أعلى القسم بالتناوب — لكل منصة بنراتها الخاصة بمقاسها المناسب — أضف أكثر من بنر لعرضهم بالتتابع، أو اتركه فارغاً إذا لم تُرد بنراً')
                ->collapsed()
                ->schema([
                    Repeater::make('banners_app')
                        ->label('بنرات التطبيق')
                        ->schema([
                            FileUpload::make('url')
                                ->label('صورة البنر')
                                ->image()
                                ->disk('public')
                                ->directory('home-sections/app')
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                ->maxSize(2048)
                                // No client-side crop/resize here — see BannerResource's
                                // identical note: imageResizeMode + imageCropAspectRatio +
                                // imageResizeTargetWidth/Height together make the browser
                                // re-encode the upload as a canvas Blob with no usable
                                // filename/extension, which breaks Livewire's temp-upload
                                // path (League\Flysystem\UnableToRetrieveMetadata) or, short
                                // of that, rejects a near-but-not-exact resize against the
                                // strict dimensions:ratio validation imageCropAspectRatio()
                                // adds — which is exactly the "invalid image dimensions"
                                // error reported here. Admins size images before upload.
                                ->required(),
                            TextInput::make('link')
                                ->label('الرابط عند الضغط (اختياري)')
                                ->placeholder('/browse?category=123')
                                ->maxLength(300),
                        ])
                        ->columns(1)
                        ->addActionLabel('إضافة بنر')
                        ->reorderableWithButtons()
                        ->collapsed()
                        ->itemLabel(fn (array $state): ?string => 'بنر تطبيق')
                        ->helperText('مقاس بنر التطبيق: 1200×500 — يناسب شاشة الجوال'),

                    Repeater::make('banners_web')
                        ->label('بنرات الموقع')
                        ->schema([
                            FileUpload::make('url')
                                ->label('صورة البنر')
                                ->image()
                                ->disk('public')
                                ->directory('home-sections/web')
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                ->maxSize(2048)
                                ->required(),
                            TextInput::make('link')
                                ->label('الرابط عند الضغط (اختياري)')
                                ->placeholder('/browse?category=123')
                                ->maxLength(300),
                        ])
                        ->columns(1)
                        ->addActionLabel('إضافة بنر')
                        ->reorderableWithButtons()
                        ->collapsed()
                        ->itemLabel(fn (array $state): ?string => 'بنر موقع')
                        ->helperText('مقاس بنر الموقع: 1600×400 — عريض ليناسب شاشات سطح المكتب'),
                ]),

        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')
                    ->label('#')
                    ->sortable()
                    ->width(50),
                TextColumn::make('icon')
                    ->label('')
                    ->width(40),
                TextColumn::make('title')
                    ->label('القسم')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('source_type')
                    ->label('النوع')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'category'    => 'تصنيف',
                        'tag'         => 'وسم',
                        'bestsellers' => 'الأكثر مبيعاً',
                        'featured'    => 'مميزة',
                        default       => $state,
                    })
                    ->badge(),
                TextColumn::make('source_ids')
                    ->label('التصنيفات')
                    ->formatStateUsing(function ($state) {
                        if (! is_array($state) || empty($state)) return '—';
                        return count($state) . ' تصنيف';
                    }),
                TextColumn::make('product_ids')
                    ->label('منتجات مختارة')
                    ->formatStateUsing(function ($state) {
                        if (! is_array($state) || empty($state)) return 'تلقائي';
                        return count($state) . ' منتج';
                    }),
                TextColumn::make('products_limit')
                    ->label('الحد')
                    ->suffix(' منتج'),
                IconColumn::make('visible')
                    ->label('مرئي')
                    ->boolean(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->actions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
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
            'index'  => Pages\ListHomeSections::route('/'),
            'create' => Pages\CreateHomeSection::route('/create'),
            'edit'   => Pages\EditHomeSection::route('/{record}/edit'),
        ];
    }
}
