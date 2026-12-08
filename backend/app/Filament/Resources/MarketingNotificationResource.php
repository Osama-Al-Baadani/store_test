<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MarketingNotificationResource\Pages;
use App\Models\Category;
use App\Models\MarketingNotification;
use App\Models\Product;
use App\Models\Tag;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;

class MarketingNotificationResource extends Resource
{
    protected static ?string $model = MarketingNotification::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-megaphone';
    protected static \UnitEnum|string|null $navigationGroup = 'المبيعات';
    protected static ?string $navigationLabel  = 'إشعارات تسويقية';
    protected static ?string $modelLabel       = 'إشعار تسويقي';
    protected static ?string $pluralModelLabel = 'إشعارات تسويقية';
    protected static ?int    $navigationSort   = 4;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Section::make('محتوى الإشعار')->schema([
                TextInput::make('title')
                    ->label('العنوان')
                    ->required()
                    ->maxLength(100),

                Textarea::make('body')
                    ->label('النص')
                    ->required()
                    ->rows(3)
                    ->maxLength(500)
                    ->columnSpanFull(),
            ]),

            Section::make('لما يضغط العميل على الإشعار')->schema([
                // Not a real column — just picks which screen this opens,
                // then fills `route` (and `image_url` for a product) below.
                // Changing it after already picking a product/category resets
                // those hidden fields so an old selection can't linger.
                Select::make('target_type')
                    ->label('يفتح له')
                    ->options([
                        ''          => 'الرئيسية (بدون وجهة محددة)',
                        'product'   => 'منتج معيّن',
                        'category'  => 'تصنيف معيّن',
                        'tag'       => 'وسم معيّن',
                    ])
                    ->default('')
                    ->live()
                    ->dehydrated(false)
                    ->afterStateUpdated(function ($state, callable $set) {
                        $set('route', '');
                        $set('image_url', null);
                    }),

                Select::make('product_picker')
                    ->label('اختر المنتج')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Product::query()
                        ->where('name', 'like', "%{$search}%")
                        ->limit(30)
                        ->pluck('name', 'id'))
                    ->getOptionLabelUsing(fn ($value) => Product::find($value)?->name)
                    ->live()
                    ->dehydrated(false)
                    ->visible(fn (callable $get) => $get('target_type') === 'product')
                    ->required(fn (callable $get) => $get('target_type') === 'product')
                    ->afterStateUpdated(function ($state, callable $set) {
                        if (!$state) return;
                        $product = Product::find($state);
                        if (!$product) return;
                        $set('route', "/product/{$product->id}");
                        $set('image_url', $product->main_image_url);
                    }),

                Select::make('category_picker')
                    ->label('اختر التصنيف')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Category::query()
                        ->where('name', 'like', "%{$search}%")
                        ->limit(30)
                        ->pluck('name', 'id'))
                    ->getOptionLabelUsing(fn ($value) => Category::find($value)?->name)
                    ->live()
                    ->dehydrated(false)
                    ->visible(fn (callable $get) => $get('target_type') === 'category')
                    ->required(fn (callable $get) => $get('target_type') === 'category')
                    ->afterStateUpdated(function ($state, callable $set) {
                        if (!$state) return;
                        $category = Category::find($state);
                        if (!$category) return;
                        $set('route', "/browse?category={$category->id}");
                        $set('image_url', $category->image_path
                            ? Storage::disk('public')->url($category->image_path)
                            : null);
                    }),

                Select::make('tag_picker')
                    ->label('اختر الوسم')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Tag::query()
                        ->where('name', 'like', "%{$search}%")
                        ->limit(30)
                        ->pluck('name', 'id'))
                    ->getOptionLabelUsing(fn ($value) => Tag::find($value)?->name)
                    ->live()
                    ->dehydrated(false)
                    ->visible(fn (callable $get) => $get('target_type') === 'tag')
                    ->required(fn (callable $get) => $get('target_type') === 'tag')
                    ->afterStateUpdated(function ($state, callable $set) {
                        if (!$state) return;
                        $tag = Tag::find($state);
                        if (!$tag) return;
                        $set('route', "/tag/{$tag->id}");
                    }),

                TextInput::make('image_url')
                    ->label('رابط صورة الإشعار (تلقائي للمنتج، أو حطه يدوي)')
                    ->url()
                    ->maxLength(500)
                    ->helperText('يظهر مع الإشعار بأندرويد (الآيفون لسى ما يدعم صورة الإشعار بهذا الإصدار). يملى تلقائي لما تختار منتج.'),

                Hidden::make('route'),
            ])->columns(2),

            Section::make('الجمهور')->schema([
                Select::make('audience')
                    ->label('يرسل لـ')
                    ->options([
                        'all'         => 'كل العملاء (عندهم التطبيق مثبت)',
                        'has_ordered' => 'العملاء اللي سبق طلبوا بس',
                    ])
                    ->default('all')
                    ->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('العنوان')
                    ->searchable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('body')
                    ->label('النص')
                    ->limit(60),

                Tables\Columns\TextColumn::make('audience')
                    ->label('الجمهور')
                    ->formatStateUsing(fn ($state) => $state === 'has_ordered' ? 'طلبوا سابقاً' : 'الكل')
                    ->badge(),

                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'pending' => 'بالانتظار',
                        'sending' => 'جاري الإرسال...',
                        'sent'    => 'تم الإرسال',
                        'failed'  => 'فشل',
                        default   => $state,
                    })
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'sent'    => 'success',
                        'sending' => 'warning',
                        'failed'  => 'danger',
                        default   => 'gray',
                    }),

                Tables\Columns\TextColumn::make('recipients_count')
                    ->label('عدد المستلمين')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('sent_at')
                    ->label('وقت الإرسال')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('أُنشئ في')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListMarketingNotifications::route('/'),
            'create' => Pages\CreateMarketingNotification::route('/create'),
        ];
    }
}
