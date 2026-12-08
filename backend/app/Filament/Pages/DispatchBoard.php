<?php

namespace App\Filament\Pages;

use App\Models\Order;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * "تقارير التوصيل" — تطبيق الموصلين (المرحلة الأولى). كان اسمها
 * "لوحة التوصيل" وفيها الإسناد نفسه، لكن الإسناد انتقل لصفحة الطلب
 * نفسها (زر "إسناد مندوب" — OrderResource::assignDriver()) عشان
 * الموظف ما يحتاج يفتح صفحة منفصلة لمجرد الإسناد. هذي الصفحة صارت
 * تقرير بسيط: وقت استلام كل مندوب للطلب ووقت إنهائه (تسليم/فشل)،
 * من سجل تغييرات الحالة الموجود فعلاً (OrderStatusLog) — بدون أي
 * تتبع موقع حي أو بنية تحتية جديدة.
 */
class DispatchBoard extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';
    protected static \UnitEnum|string|null $navigationGroup = 'المبيعات';
    protected static ?string $navigationLabel = 'تقارير التوصيل';
    protected static ?string $title = 'تقارير التوصيل';
    protected static ?int $navigationSort = 3;
    protected string $view = 'filament.pages.dispatch-board';

    public ?int $driverFilter = null;
    public ?string $resultFilter = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:DispatchBoard') ?? false;
    }

    /** قائمة الموصلين لاختيار فلتر منهم. */
    public function getDrivers(): array
    {
        return User::role('الموصل')->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * آخر 200 طلب أُسند لمندوب — لكل واحد التوقيت/المدة من
     * Order::deliveryTimeline()، بالإضافة لروابط صور الاستلام/التسليم
     * (لو موجودة) عشان تظهر كمصغّرات بالجدول مباشرة بدون فتح الطلب.
     *
     * @return Collection<int, object>
     */
    public function getReportRows(): Collection
    {
        $query = Order::whereNotNull('driver_user_id')->with(['driver', 'statusLogs']);

        if ($this->driverFilter) {
            $query->where('driver_user_id', $this->driverFilter);
        }

        $rows = $query->latest('id')->limit(200)->get()->map(function (Order $order) {
            $timeline = $order->deliveryTimeline();

            return (object) [
                'order'              => $order,
                'shipped_at'         => $timeline['shipped_at'],
                'finished_at'        => $timeline['finished_at'],
                'finished_status'    => $timeline['finished_status'],
                'duration_minutes'   => $timeline['duration_minutes'],
                'pickup_photo_url'   => $order->pickup_photo_path ? Storage::disk('public')->url($order->pickup_photo_path) : null,
                'delivery_photo_url' => $order->delivery_photo_path ? Storage::disk('public')->url($order->delivery_photo_path) : null,
            ];
        });

        if ($this->resultFilter) {
            $rows = $rows->filter(function ($row) {
                return match ($this->resultFilter) {
                    'delivered' => $row->finished_status === 'delivered',
                    'failed'    => $row->finished_status === 'delivery_failed',
                    'ongoing'   => $row->finished_status === null,
                    default     => true,
                };
            })->values();
        }

        return $rows;
    }
}
