<?php

namespace App\Filament\Pages;

use App\Models\Order;
use App\Models\User;
use Filament\Pages\Page;

/**
 * "خريطة الطلبات" — خريطة ثابتة (مو تتبع حي) لمواقع الطلبات، كل دبوس
 * بلون حسب حالة التسليم، بفلاتر (يوم/مندوب/حالة)، وبوب-أب عند الضغط
 * يعرض تفاصيل الطلب. من إحداثيات الطلب المخزّنة فعلاً (gps_coordinates)
 * — بدون أي بنية تتبع موقع جديدة (نفس روح "تقارير التوصيل": استخدام
 * بيانات موجودة فعلاً بدل بناء بنية تحتية جديدة).
 */
class OrdersMap extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map';
    protected static \UnitEnum|string|null $navigationGroup = 'المبيعات';
    protected static ?string $navigationLabel = 'خريطة الطلبات';
    protected static ?string $title = 'خريطة الطلبات';
    protected static ?int $navigationSort = 5;
    protected string $view = 'filament.pages.orders-map';

    public ?string $dateFilter = null;
    public ?int $driverFilter = null;
    public ?string $statusFilter = null;

    public function mount(): void
    {
        $this->dateFilter = now()->toDateString();
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:OrdersMap') ?? false;
    }

    public function getDrivers(): array
    {
        return User::role('الموصل')->orderBy('name')->pluck('name', 'id')->all();
    }

    public function getStatusOptions(): array
    {
        return Order::deliveryStatusOptions();
    }

    /** إحداثيات الطلبات المطابقة للفلاتر، بشكل جاهز للخريطة (JSON). */
    public function getMarkersData(): array
    {
        $query = Order::whereNotNull('gps_coordinates')->with('driver');

        if ($this->dateFilter) {
            $query->whereDate('created_at', $this->dateFilter);
        }
        if ($this->driverFilter) {
            $query->where('driver_user_id', $this->driverFilter);
        }
        if ($this->statusFilter) {
            $query->where('delivery_status', $this->statusFilter);
        }

        return $query->limit(500)->get()
            ->map(function (Order $order) {
                $coords = $this->parseGps($order->gps_coordinates);
                if (! $coords) {
                    return null;
                }

                return [
                    'id' => $order->id,
                    'lat' => $coords[0],
                    'lng' => $coords[1],
                    'color' => $this->colorFor($order->delivery_status),
                    'order_number' => $order->order_number,
                    'customer_name' => $order->customer_name,
                    'address' => $order->address,
                    'status_label' => $order->delivery_status
                        ? (Order::deliveryStatusOptions()[$order->delivery_status] ?? $order->delivery_status)
                        : '⏳ في الانتظار',
                    'payment_label' => $order->payment_method === 'cod' ? '💵 عند الاستلام' : '💳 بطاقة',
                    'total' => number_format((float) $order->total, 2),
                    'driver_name' => $order->driver?->name,
                    'created_at' => optional($order->created_at)->format('d/m/Y H:i'),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    private function colorFor(?string $status): string
    {
        return match ($status) {
            'delivered' => '#16A34A',
            'delivery_failed' => '#EF4444',
            'cancelled' => '#6B7280',
            'shipped' => '#1B75BB',
            'ready_for_dispatch', 'confirmed', 'picking', 'qc_review', 'awaiting_customer_approval', 'preparing' => '#F59E0B',
            default => '#9CA3AF',
        };
    }

    private function parseGps(?string $gps): ?array
    {
        if (! $gps || ! str_contains($gps, ',')) {
            return null;
        }
        [$lat, $lng] = array_map('trim', explode(',', $gps, 2));
        return is_numeric($lat) && is_numeric($lng) ? [(float) $lat, (float) $lng] : null;
    }

    public function updatedDateFilter(): void
    {
        $this->refreshMap();
    }

    public function updatedDriverFilter(): void
    {
        $this->refreshMap();
    }

    public function updatedStatusFilter(): void
    {
        $this->refreshMap();
    }

    private function refreshMap(): void
    {
        $this->dispatch('orders-map-updated', markers: $this->getMarkersData());
    }
}
