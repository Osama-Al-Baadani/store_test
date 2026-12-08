<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MediaLibraryResource\Pages;
use App\Models\MediaLibraryItem;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class MediaLibraryResource extends Resource
{
    protected static ?string $model = MediaLibraryItem::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-photo';
    protected static \UnitEnum|string|null $navigationGroup = 'المنتجات';
    protected static ?string $navigationLabel  = 'مكتبة الصور';
    protected static ?string $modelLabel       = 'صورة';
    protected static ?string $pluralModelLabel = 'مكتبة الصور';
    protected static ?int    $navigationSort   = 4;

    public static function form(Schema $form): Schema
    {
        return $form->components([]);
    }

    /**
     * A reusable "اختر من مكتبة الصور" hint action for any FileUpload field
     * elsewhere in the panel (Category/Brand/Banner/Product image fields, etc.).
     * $multiple should match the target field's own ->multiple() setting.
     */
    public static function pickerAction(string $fieldName, bool $multiple = true): Action
    {
        return Action::make('pickFromLibrary_' . $fieldName)
            ->label('اختر من مكتبة الصور')
            ->icon('heroicon-o-photo')
            ->schema([
                Select::make('picked')
                    ->label('الصور')
                    ->options(fn () => MediaLibraryItem::orderByDesc('id')
                        ->get()
                        ->mapWithKeys(fn ($m) => [
                            $m->path => ($m->title ?: $m->filename) . ($m->product_id ? " (مرتبطة بـ: {$m->product?->name})" : ''),
                        ]))
                    ->multiple($multiple)
                    ->searchable()
                    ->required(),
            ])
            ->action(function (array $data, Set $set, Get $get, \Livewire\Component $livewire) use ($fieldName, $multiple) {
                if ($multiple) {
                    $current = $get($fieldName) ?? [];
                    $set($fieldName, array_values(array_unique([...$current, ...$data['picked']])));
                } else {
                    $set($fieldName, $data['picked']);
                }

                // The FileUpload field's JS (FilePond) only learns a file's
                // size during its own mount/upload flow — setting the path
                // directly like above leaves it stuck showing "Loading /
                // Waiting for size" forever, even though the value is
                // correctly saved. A full Livewire refresh re-mounts the
                // field from scratch so FilePond picks up the new path like
                // it would on a normal page load.
                $livewire->dispatch('$refresh');
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('url')
                    ->label('الصورة')
                    ->height(60)
                    ->width(60),

                Tables\Columns\TextColumn::make('title')
                    ->label('العنوان')
                    ->searchable()
                    ->default(fn ($record) => $record->filename),

                Tables\Columns\TextColumn::make('filename')
                    ->label('اسم الملف')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('matched_sku')
                    ->label('SKU المستخرج من الاسم')
                    ->default('—')
                    ->fontFamily('mono'),

                Tables\Columns\TextColumn::make('product.name')
                    ->label('المنتج المرتبط')
                    ->badge()
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->default('غير مرتبط'),

                Tables\Columns\TextColumn::make('dimensions')
                    ->label('الأبعاد')
                    ->state(fn ($record) => $record->width && $record->height ? "{$record->width} × {$record->height}" : '—'),

                Tables\Columns\TextColumn::make('size')
                    ->label('الحجم')
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 1024, 0) . ' KB' : '—'),

                Tables\Columns\TextColumn::make('uploadedBy.name')
                    ->label('رفعها')
                    ->default('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاريخ الرفع')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\TernaryFilter::make('linked')
                    ->label('حالة الربط')
                    ->placeholder('الكل')
                    ->trueLabel('مرتبطة بمنتج')
                    ->falseLabel('غير مرتبطة')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('product_id'),
                        false: fn ($query) => $query->whereNull('product_id'),
                    ),
            ])
            ->headerActions([
                Action::make('bulkUpload')
                    ->label('رفع صور بالجملة')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('success')
                    ->schema([
                        FileUpload::make('files')
                            ->label('اختر كل صور المنتجات')
                            ->multiple()
                            ->image()
                            ->disk('public')
                            ->directory('media-library')
                            ->maxSize(4096)
                            // Filament's default storage name is a random ULID —
                            // keeping the file's own original name here instead is
                            // what makes the SKU auto-match below possible at all,
                            // since makeFromUploadedPath() reads the SKU straight
                            // off the stored filename.
                            ->getUploadedFileNameForStorageUsing(
                                fn ($file) => $file->getClientOriginalName(),
                            )
                            ->helperText('سمّ كل صورة برقم SKU للمنتج بالضبط (مثال: 33200197645.jpg) عشان تترابط تلقائياً بالمنتج المطابق.')
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        $matched = 0;
                        $total = count($data['files']);
                        foreach ($data['files'] as $path) {
                            $item = MediaLibraryItem::makeFromUploadedPath($path);
                            if ($item->product_id) {
                                $matched++;
                            }
                        }
                        Notification::make()
                            ->title("تم رفع {$total} صورة — ارتبط منها {$matched} تلقائياً بمنتجات")
                            ->success()
                            ->send();
                    }),

                Action::make('rematch')
                    ->label('إعادة مطابقة الصور غير المرتبطة')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('تُعيد المحاولة لكل صورة غير مرتبطة بمنتج — مفيدة لو رفعت الصور قبل استيراد المنتجات بإكسل.')
                    ->action(function () {
                        $items = MediaLibraryItem::whereNull('product_id')->get();
                        $matched = 0;
                        foreach ($items as $item) {
                            if ($item->attemptSkuMatch()) {
                                $matched++;
                            }
                        }
                        Notification::make()
                            ->title($matched > 0
                                ? "ارتبطت {$matched} صورة بمنتجات من أصل {$items->count()} غير مرتبطة"
                                : 'ما فيه صور جديدة ارتبطت — تأكد إن اسم الملف يطابق SKU المنتج بالضبط')
                            ->success()
                            ->send();
                    }),
            ])
            ->actions([
                Action::make('details')
                    ->label('تفاصيل')
                    ->icon('heroicon-o-eye')
                    ->modalHeading('تفاصيل المرفق')
                    ->modalWidth('2xl')
                    ->schema(fn (MediaLibraryItem $record) => [
                        Placeholder::make('preview')
                            ->hiddenLabel()
                            ->content(fn () => new HtmlString(
                                '<img src="' . e($record->url) . '" style="max-height:280px;border-radius:8px;margin:auto;display:block" />'
                            )),
                        Placeholder::make('info')
                            ->hiddenLabel()
                            ->content(fn () => new HtmlString(
                                '<div style="font-size:13px;line-height:1.9">' .
                                '<b>رُفعت في:</b> ' . $record->created_at->format('d/m/Y H:i') . '<br>' .
                                '<b>رفعها:</b> ' . ($record->uploadedBy?->name ?? '—') . '<br>' .
                                ($record->product ? '<b>مرتبطة بـ:</b> ' . e($record->product->name) . '<br>' : '') .
                                '<b>اسم الملف:</b> ' . e($record->filename) . '<br>' .
                                '<b>النوع:</b> ' . e($record->mime_type ?? '—') . ' &mdash; ' .
                                '<b>الحجم:</b> ' . ($record->size ? number_format($record->size / 1024, 0) . ' KB' : '—') .
                                ($record->width ? " &mdash; <b>الأبعاد:</b> {$record->width}×{$record->height}" : '') . '<br>' .
                                '<b>الرابط:</b> <span style="font-family:monospace;font-size:11px;user-select:all">' . e($record->url) . '</span>' .
                                '</div>'
                            )),
                        TextInput::make('title')->label('العنوان')->maxLength(200),
                        TextInput::make('alt_text')->label('النص البديل (Alt)')->maxLength(200)
                            ->helperText('يظهر بدل الصورة لو ما تحمّلت — مهم لمحركات البحث'),
                        Textarea::make('caption')->label('كلمات توضيحية')->rows(2),
                        Textarea::make('description')->label('الوصف')->rows(3),
                    ])
                    ->fillForm(fn (MediaLibraryItem $record) => $record->only(['title', 'alt_text', 'caption', 'description']))
                    ->action(fn (MediaLibraryItem $record, array $data) => $record->update([
                        'title' => $data['title'],
                        'alt_text' => $data['alt_text'],
                        'caption' => $data['caption'],
                        'description' => $data['description'],
                    ])),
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
            'index' => Pages\ListMediaLibraryItems::route('/'),
        ];
    }
}
