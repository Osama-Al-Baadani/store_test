<?php

namespace App\Filament\Resources\ProductResource\RelationManagers;

use App\Filament\Resources\MediaLibraryResource;
use App\Models\AttributeValue;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class VariationsRelationManager extends RelationManager
{
    protected static string $relationship = 'variations';

    protected static ?string $title = 'المتغيرات';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->type === 'variable';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Placeholder::make('label')
                ->label('التركيبة')
                ->content(fn (?Model $record) => $record?->label ?: '—')
                ->columnSpanFull(),

            TextInput::make('sku')->label('SKU')->maxLength(100),

            TextInput::make('regular_price')
                ->label('السعر الأساسي (ر.س)')
                ->numeric()
                ->minValue(0)
                ->required(),

            TextInput::make('sale_price')
                ->label('سعر العرض (اختياري)')
                ->numeric()
                ->minValue(0),

            Select::make('stock_status')
                ->label('حالة المخزون')
                ->options([
                    'instock' => 'متوفر',
                    'outofstock' => 'غير متوفر',
                    'onbackorder' => 'متوفر عند الطلب',
                ])
                ->default('instock')
                ->required(),

            TextInput::make('stock_quantity')
                ->label('الكمية بالمخزون')
                ->numeric()
                ->minValue(0),

            FileUpload::make('image_path')
                ->label('صورة (اختياري، ترث صورة المنتج إن تُركت فارغة)')
                ->image()
                ->disk('public')
                ->directory('products/variations')
                ->hintAction(MediaLibraryResource::pickerAction('image_path', multiple: false))
                ->columnSpanFull(),

            Toggle::make('is_active')->label('مفعّل')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('sku')
            ->columns([
                Tables\Columns\TextColumn::make('label')->label('التركيبة'),
                Tables\Columns\TextColumn::make('sku')->label('SKU')->default('—'),
                Tables\Columns\TextColumn::make('regular_price')->label('السعر')->money('SAR'),
                Tables\Columns\TextColumn::make('stock_status')
                    ->label('المخزون')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'instock' => 'متوفر',
                        'outofstock' => 'غير متوفر',
                        default => 'عند الطلب',
                    })
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'instock' => 'success',
                        'outofstock' => 'danger',
                        default => 'warning',
                    }),
                Tables\Columns\IconColumn::make('is_active')->label('مفعّل')->boolean(),
            ])
            ->headerActions([
                Action::make('generateVariations')
                    ->label('توليد المتغيرات تلقائياً')
                    ->icon('heroicon-o-sparkles')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('سيتم إنشاء متغير لكل تركيبة ممكنة من السمات المختارة للمنتج (بدون تكرار أي تركيبة موجودة مسبقاً).')
                    ->action(fn () => $this->generateVariations()),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('حذف المحدد'),
                ]),
            ]);
    }

    protected function generateVariations(): void
    {
        /** @var Product $product */
        $product = $this->getOwnerRecord();

        $groups = $product->selectedAttributeValueIdsByAttribute();

        if (empty($groups)) {
            Notification::make()
                ->title('اختر السمات وقيمها أولاً من فورم المنتج (قسم "السمات")')
                ->warning()
                ->send();
            return;
        }

        $combinations = $this->cartesianProduct(array_values($groups));

        $existingCombos = $product->variations()
            ->with('attributeValues:id')
            ->get()
            ->map(fn ($variation) => $variation->attributeValues->pluck('id')->sort()->values()->all())
            ->all();

        $created = 0;
        foreach ($combinations as $combo) {
            sort($combo);
            $alreadyExists = collect($existingCombos)->contains(fn ($existing) => $existing === $combo);
            if ($alreadyExists) {
                continue;
            }

            $variation = $product->variations()->create([
                'regular_price' => $product->regular_price,
                'stock_status' => 'instock',
                'is_active' => true,
            ]);
            $variation->attributeValues()->sync($combo);
            $created++;
        }

        Notification::make()
            ->title($created > 0 ? "تم إنشاء {$created} متغير جديد" : 'كل التركيبات موجودة مسبقاً')
            ->success()
            ->send();
    }

    /** @param array<int, array<int>> $sets */
    protected function cartesianProduct(array $sets): array
    {
        $result = [[]];
        foreach ($sets as $set) {
            $append = [];
            foreach ($result as $combo) {
                foreach ($set as $value) {
                    $append[] = [...$combo, $value];
                }
            }
            $result = $append;
        }
        return $result;
    }
}
