<?php

namespace App\Filament\Resources;

use App\Filament\Resources\HomeDepartmentResource\Pages;
use App\Models\Category;
use App\Models\HomeDepartment;
use App\Models\Tag;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class HomeDepartmentResource extends Resource
{
    protected static ?string $model = HomeDepartment::class;

    protected static string|\BackedEnum|null $navigationIcon   = 'heroicon-o-squares-2x2';
    protected static ?string                 $navigationLabel  = 'أيقونات الأقسام';
    protected static \UnitEnum|string|null   $navigationGroup  = 'واجهة التطبيق';
    protected static ?int                    $navigationSort   = 2;
    protected static ?string                 $modelLabel       = 'أيقونة قسم';
    protected static ?string                 $pluralModelLabel = 'أيقونات قسم "الأقسام" بالرئيسية';

    public static function form(Schema $form): Schema
    {
        return $form->components([

            Select::make('source_type')
                ->label('نوع الأيقونة')
                ->options([
                    'category' => 'تصنيف من الكتالوج',
                    'tag'      => 'وسم (Tag)',
                ])
                ->default('category')
                ->required()
                ->live()
                ->helperText('تصنيف يستخدم اسمه وصورته من كتالوج المنتجات تلقائياً — وسم يحتاج عنوان وأيقونة تحددها بنفسك'),

            Select::make('category_id')
                ->label('التصنيف')
                ->required()
                ->searchable()
                ->options(fn () => Category::treeOptions())
                ->visible(fn ($get) => $get('source_type') === 'category')
                ->helperText('اختر أي تصنيف (رئيسي أو حتى فرعي) ليظهر كأيقونة في قسم "الأقسام" بالصفحة الرئيسية'),

            Select::make('category_id')
                ->label('الوسم (Tag)')
                ->required()
                ->searchable()
                ->options(fn () => Tag::pluck('name', 'id'))
                ->visible(fn ($get) => $get('source_type') === 'tag')
                ->helperText('اختر وسم — عند الضغط على الأيقونة بالتطبيق تفتح منتجات هذا الوسم'),

            Grid::make(2)->schema([
                TextInput::make('title')
                    ->label('عنوان الأيقونة')
                    ->required(fn ($get) => $get('source_type') === 'tag')
                    ->maxLength(50)
                    ->visible(fn ($get) => $get('source_type') === 'tag')
                    ->placeholder('مثال: منتجات عضوية')
                    ->helperText('يظهر تحت الأيقونة بالتطبيق'),

                TextInput::make('icon')
                    ->label('أيقونة (Emoji)')
                    ->maxLength(10)
                    ->visible(fn ($get) => $get('source_type') === 'tag')
                    ->placeholder('مثال: 🌿')
                    ->helperText('تُستخدم فقط إذا ما رفعت صورة بالأسفل — اضغط Win + . لفتح لوحة الـ Emoji'),
            ]),

            Grid::make(2)
                ->visible(fn ($get) => $get('source_type') === 'tag')
                ->schema([
                    FileUpload::make('image_path')
                        ->label('ارفع صورة (اختياري)')
                        ->image()
                        ->disk('public')
                        ->directory('home-department-icons')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(1024)
                        ->helperText('صورة مربّعة يفضّل — أقصى حجم 1MB — إذا رفعت صورة تتجاهل الأيقونة (Emoji)'),

                    TextInput::make('external_url')
                        ->label('أو رابط صورة خارجي (اختياري)')
                        ->url()
                        ->placeholder('https://...')
                        ->maxLength(500)
                        ->helperText('إذا رفعت صورة أعلاه اتركه فارغاً'),
                ]),

            Grid::make(2)->schema([
                TextInput::make('sort_order')
                    ->label('ترتيب العرض')
                    ->numeric()
                    ->default(0)
                    ->helperText('الأصغر يظهر أولاً'),

                Toggle::make('visible')
                    ->label('مرئي في التطبيق')
                    ->default(true),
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
                ImageColumn::make('icon_image_url')
                    ->label('')
                    ->circular()
                    ->width(36)
                    ->height(36),
                TextColumn::make('source_type')
                    ->label('النوع')
                    ->formatStateUsing(fn ($state) => $state === 'tag' ? 'وسم' : 'تصنيف')
                    ->badge(),
                TextColumn::make('category_id')
                    ->label('التصنيف / الوسم')
                    ->formatStateUsing(function ($state, $record) {
                        if ($record->source_type === 'tag') {
                            $label = Tag::find($state)?->name ?? "Tag #$state";
                            return ($record->icon ? $record->icon . ' ' : '') . ($record->title ?: $label);
                        }
                        return Category::find($state)?->name ?? "ID: $state";
                    }),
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

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListHomeDepartments::route('/'),
            'create' => Pages\CreateHomeDepartment::route('/create'),
            'edit'   => Pages\EditHomeDepartment::route('/{record}/edit'),
        ];
    }
}
