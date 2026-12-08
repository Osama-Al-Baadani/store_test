<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AbandonedCartResource\Pages;
use App\Models\AbandonedCart;
use App\Models\Product;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;

class AbandonedCartResource extends Resource
{
    protected static ?string $model = AbandonedCart::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-archive-box-x-mark';
    protected static \UnitEnum|string|null   $navigationGroup = 'المبيعات';
    protected static ?string $navigationLabel = 'السلال المهجورة';
    protected static ?string $pluralModelLabel = 'السلال المهجورة';
    protected static ?string $modelLabel       = 'سلة مهجورة';
    protected static ?int    $navigationSort   = 3;

    public static function infolist(Schema $infolist): Schema
    {
        return $infolist->schema([
            Section::make('بيانات العميل')->schema([
                TextEntry::make('name')->label('الاسم')->default('—'),
                TextEntry::make('phone')->label('الجوال')->copyable()->copyMessage('تم نسخ الرقم'),
                TextEntry::make('total')
                    ->label('إجمالي السلة')
                    ->formatStateUsing(fn ($state) => number_format((float)$state, 2) . ' ر.س'),
                TextEntry::make('created_at')->label('منذ')->since(),
                TextEntry::make('abandon_reason')->label('سبب التوقف')->columnSpanFull()
                    ->color(fn ($state) => str_contains($state, 'فشل') ? 'danger' : 'warning')
                    ->badge(),
            ])->columns(2),

            Section::make('المنتجات')->schema([
                RepeatableEntry::make('cart_items')->label('')->schema([
                    TextEntry::make('name')->label('المنتج')->default('—'),
                    TextEntry::make('qty')->label('الكمية')->default('1'),
                    TextEntry::make('price')
                        ->label('السعر')
                        ->formatStateUsing(fn ($state) => $state ? number_format((float)$state, 2) . ' ر.س' : '—'),
                ])->columns(3),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->default('غير معروف'),

                TextColumn::make('phone')
                    ->label('الجوال')
                    ->searchable()
                    ->copyable()
                    ->copyMessage('تم نسخ الرقم'),

                TextColumn::make('total')
                    ->label('إجمالي السلة')
                    ->formatStateUsing(fn ($state) => number_format($state, 2) . ' ر.س')
                    ->sortable(),

                TextColumn::make('cart_items')
                    ->label('المنتجات')
                    ->formatStateUsing(function ($state) {
                        $items = is_array($state) ? $state : json_decode($state, true);
                        if (empty($items)) return '—';
                        $lines = array_map(
                            fn($i) => ($i['qty'] ?? 1) . '× ' . ($i['name'] ?? ''),
                            array_slice($items, 0, 3)
                        );
                        $more = count($items) > 3 ? ' (+' . (count($items) - 3) . ')' : '';
                        return implode("\n", $lines) . $more;
                    })
                    ->wrap(),

                TextColumn::make('abandon_reason')
                    ->label('سبب التوقف')
                    ->wrap()
                    ->badge()
                    ->color(fn ($state) => str_contains($state, 'فشل') ? 'danger' : 'warning'),

                TextColumn::make('created_at')
                    ->label('منذ')
                    ->since()
                    ->sortable(),
            ])
            ->actions([
                ViewAction::make()->label('عرض'),
                Action::make('whatsapp')
                    ->label('واتساب')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->color('success')
                    ->url(function (AbandonedCart $record) {
                        $phone = preg_replace('/^0/', '966', $record->phone);
                        $items = is_array($record->cart_items)
                            ? $record->cart_items
                            : json_decode($record->cart_items, true);
                        $itemList = implode('، ', array_map(
                            fn($i) => ($i['name'] ?? '') . ' ×' . ($i['qty'] ?? 1),
                            $items ?? []
                        ));
                        $msg = "مرحباً {$record->name}،\n"
                            . "لاحظنا أنك أضفت منتجات لسلتك بقيمة "
                            . number_format($record->total, 2) . " ر.س ولم تكمل الطلب.\n"
                            . ($itemList ? "المنتجات: {$itemList}\n" : '')
                            . "هل يمكنني مساعدتك في إتمام الطلب؟ 😊";
                        return 'https://wa.me/' . $phone . '?text=' . rawurlencode($msg);
                    })
                    ->openUrlInNewTab(),

                Action::make('convertToOrder')
                    ->label('تحويل إلى طلب')
                    ->icon('heroicon-o-shopping-bag')
                    ->color('primary')
                    // This creates a real order — same permission gate as
                    // every order-mutating action on OrderResource itself,
                    // not just whatever lets staff view abandoned carts.
                    ->authorize('Create:Order')
                    ->requiresConfirmation()
                    ->modalHeading('تحويل السلة إلى طلب')
                    ->modalDescription('ينقلك لنموذج "طلب جديد" نفسه المستخدم للطلبات الخارجية (واتساب)، معبّى مسبقاً ببيانات العميل والمنتجات بسعرها الحالي — راجع العنوان وطريقة الدفع واحفظ.')
                    ->action(fn (AbandonedCart $record) => static::redirectToOrderCreationFor($record)),

                DeleteAction::make()->label('حذف'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('حذف المحدد'),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('لا توجد سلال مهجورة')
            ->emptyStateDescription('ستظهر هنا سلات العملاء الذين لم يكملوا الطلب')
            ->emptyStateIcon('heroicon-o-shopping-cart');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAbandonedCarts::route('/'),
            'view'  => Pages\ViewAbandonedCart::route('/{record}'),
        ];
    }

    /**
     * Staff follows up over WhatsApp, customer still wants it — rather than
     * building the order from scratch (duplicating OrderResource's own
     * item/total math and stock handling), this hands off to the exact
     * same "طلب جديد" form already used for WhatsApp/phone-placed manual
     * orders (OrderResource\Pages\CreateOrder), just pre-filled. Staff
     * reviews address/payment method themselves there — nothing here
     * assumes either. The only thing re-priced before handoff is the
     * items list: never trust the price captured when the cart was
     * abandoned (same "never trust the client for money" rule everywhere
     * else), always the live Product price right now.
     */
    // No return type hint — inside a Livewire action, the global redirect()
    // helper returns Livewire's own Redirector (so the browser gets a
    // client-side navigation instead of a raw HTTP redirect an AJAX call
    // can't follow), not a plain Illuminate\Http\RedirectResponse.
    private static function redirectToOrderCreationFor(AbandonedCart $record)
    {
        $cartItems = is_array($record->cart_items) ? $record->cart_items : (json_decode((string) $record->cart_items, true) ?: []);
        $productIds = collect($cartItems)->pluck('product_id')->filter();
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        $items = [];
        foreach ($cartItems as $cartItem) {
            $product = $products->get($cartItem['product_id'] ?? null);
            if (! $product) {
                continue; // deleted since the cart was saved — nothing to prefill it with
            }
            $price = ($product->sale_price !== null && $product->sale_price < $product->regular_price)
                ? $product->sale_price
                : $product->regular_price;

            $items[] = [
                'product_id' => $product->id,
                'name'       => $product->name,
                'price'      => (float) $price,
                'quantity'   => (int) ($cartItem['qty'] ?? 1),
                'barcode'    => $product->barcode ?: $product->sku,
                'image'      => $product->main_image_url,
            ];
        }

        if (empty($items)) {
            Notification::make()->title('كل منتجات هذي السلة محذوفة الآن — ما فيه شي يتحوّل لطلب')->danger()->send();
            return redirect(static::getUrl('index'));
        }

        // Pulled (and cleared) by CreateOrder::fillForm() the moment that
        // page loads — one-time handoff, never stale on a later visit.
        session(['order_create_prefill' => [
            'abandoned_cart_id' => $record->id,
            'data' => [
                'customer_name'  => $record->name,
                'customer_phone' => $record->phone,
                'items'          => $items,
            ],
        ]]);

        return redirect(OrderResource::getUrl('create'));
    }
}
