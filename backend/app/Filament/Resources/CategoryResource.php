<?php

namespace App\Filament\Resources;

use App\Filament\RelationManagers\ActivityLogRelationManager;
use App\Filament\Resources\CategoryResource\Pages;
use App\Models\Category;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';
    protected static \UnitEnum|string|null $navigationGroup = 'المنتجات';
    protected static ?string $navigationLabel = 'التصنيفات';
    protected static ?string $modelLabel = 'تصنيف';
    protected static ?string $pluralModelLabel = 'التصنيفات';
    protected static ?int $navigationSort = 1;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            Section::make('بيانات التصنيف')->schema([
                TextInput::make('name')
                    ->label('الاسم')
                    ->required()
                    ->maxLength(150)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, callable $set, callable $get, ?Category $record) {
                        if (! $record) {
                            $set('slug', Category::generateUniqueSlug($state ?? ''));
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

                Select::make('parent_id')
                    ->label('التصنيف الأب')
                    ->options(function (?Category $record) {
                        $excludedIds = [];
                        if ($record) {
                            $excludedIds = static::descendantIds($record);
                            $excludedIds[] = $record->id;
                        }
                        return Category::treeOptions($excludedIds);
                    })
                    ->searchable()
                    ->placeholder('— بدون (تصنيف رئيسي) —'),

                Textarea::make('description')
                    ->label('الوصف')
                    ->maxLength(500)
                    ->columnSpanFull(),
            ])->columns(2),

            Section::make('الصورة')->schema([
                FileUpload::make('image_path')
                    ->label('صورة التصنيف')
                    ->image()
                    ->disk('public')
                    ->directory('categories')
                    ->imageResizeMode('cover')
                    ->imageCropAspectRatio('1:1')
                    ->maxSize(2048)
                    ->hintAction(MediaLibraryResource::pickerAction('image_path', multiple: false))
                    ->columnSpanFull(),
            ]),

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

    /** Recursively collect all descendant IDs so a category can't become its own parent/ancestor. */
    protected static function descendantIds(Category $category): array
    {
        $ids = [];
        foreach ($category->children as $child) {
            $ids[] = $child->id;
            $ids = array_merge($ids, static::descendantIds($child));
        }
        return $ids;
    }

    protected static function depth(Category $category): int
    {
        $depth = 0;
        $parent = $category->parent;
        while ($parent) {
            $depth++;
            $parent = $parent->parent;
        }
        return $depth;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('image_path')
                    ->label('الصورة')
                    ->disk('public')
                    ->height(40)
                    ->width(40),

                Tables\Columns\TextColumn::make('name')
                    ->label('الاسم')
                    ->formatStateUsing(fn ($state, Category $record) => str_repeat('— ', static::depth($record)) . $state)
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('parent.name')
                    ->label('التصنيف الأب')
                    ->default('—'),

                Tables\Columns\TextColumn::make('products_count')
                    ->label('عدد المنتجات')
                    ->counts('products'),

                Tables\Columns\TextColumn::make('sort_order')->label('الترتيب')->sortable(),
                Tables\Columns\IconColumn::make('is_active')->label('مفعّل')->boolean(),
                Tables\Columns\TextColumn::make('updated_at')->label('آخر تعديل')->dateTime('d/m/Y H:i')->sortable(),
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
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/create'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}
