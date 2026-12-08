<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('طلب يدوي جديد')
                ->icon('heroicon-o-plus-circle'),
            Action::make('sync_woo')
                ->label('مزامنة من WooCommerce')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->requiresConfirmation()
                ->modalHeading('مزامنة الطلبات من WooCommerce')
                ->modalDescription('سيتم جلب آخر 50 طلب من WooCommerce وحفظها في لوحة التحكم. قد يستغرق ذلك بضع ثوانٍ.')
                ->modalSubmitActionLabel('مزامنة الآن')
                ->action(function () {
                    $consumerKey    = config('services.woocommerce.key');
                    $consumerSecret = config('services.woocommerce.secret');
                    $storeUrl       = config('services.woocommerce.url');

                    try {
                        $response = Http::withBasicAuth($consumerKey, $consumerSecret)
                            ->timeout(30)
                            ->get("{$storeUrl}/wp-json/wc/v3/orders", [
                                'per_page' => 50,
                                'orderby'  => 'date',
                                'order'    => 'desc',
                            ]);

                        if (!$response->successful()) {
                            Notification::make()
                                ->title('فشل الاتصال بـ WooCommerce')
                                ->body('كود الخطأ: ' . $response->status())
                                ->danger()
                                ->send();
                            return;
                        }

                        $orders  = $response->json();
                        $imported = 0;

                        foreach ($orders as $data) {
                            $wooId   = $data['id'] ?? null;
                            if (!$wooId) continue;

                            $billing = $data['billing'] ?? [];
                            $name    = trim(($billing['first_name'] ?? '') . ' ' . ($billing['last_name'] ?? ''));

                            $lineItems = array_map(fn($item) => [
                                'id'       => $item['product_id'] ?? 0,
                                'name'     => $item['name'] ?? '',
                                'quantity' => $item['quantity'] ?? 1,
                                'price'    => (float) ($item['price'] ?? 0),
                                'sku'      => $item['sku'] ?? '',
                                'image'    => $item['image']['src'] ?? '',
                            ], $data['line_items'] ?? []);

                            $wooStatus  = $data['status'] ?? 'pending';
                            $localStatus = match ($wooStatus) {
                                'processing'  => 'pending',
                                'completed'   => 'shipped',
                                'cancelled'   => 'cancelled',
                                'refunded'    => 'cancelled',
                                'on-hold'     => 'pending',
                                default       => 'pending',
                            };

                            Order::updateOrCreate(
                                ['woo_order_id' => (string) $wooId],
                                [
                                    'customer_name'  => $name ?: 'غير محدد',
                                    'customer_phone' => $billing['phone'] ?? '',
                                    'customer_email' => $billing['email'] ?? '',
                                    'address'        => $billing['address_1'] ?? '',
                                    'city'           => $billing['city'] ?? '',
                                    'subtotal'       => (float) ($data['subtotal'] ?? $data['total'] ?? 0),
                                    'delivery_fee'   => (float) ($data['shipping_total'] ?? 0),
                                    'discount'       => (float) ($data['discount_total'] ?? 0),
                                    'wallet_amount'  => 0,
                                    'total'          => (float) ($data['total'] ?? 0),
                                    'status'         => $localStatus,
                                    'notes'          => $data['customer_note'] ?? '',
                                    'items'          => $lineItems,
                                ]
                            );
                            $imported++;
                        }

                        Log::info('[WooSync] Imported orders', ['count' => $imported]);

                        Notification::make()
                            ->title('تمت المزامنة بنجاح')
                            ->body("تم استيراد {$imported} طلب من WooCommerce.")
                            ->success()
                            ->send();

                    } catch (\Throwable $e) {
                        Log::error('[WooSync] Error', ['error' => $e->getMessage()]);
                        Notification::make()
                            ->title('خطأ في المزامنة')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('dispatchSheet')
                ->label('ورقة التسليم')
                ->icon('heroicon-o-truck')
                ->color('gray')
                ->url(route('orders.dispatch-sheet'))
                ->openUrlInNewTab()
                ->visible(fn () => auth()->user()?->can('Update:Order') ?? false),
        ];
    }
}
