<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\OrderResource\Pages;
use App\Models\AppSetting;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\OrderStatusLog;
use App\Models\Product;
use App\Models\User;
use App\Services\FcmService;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Schemas\Components\Section;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\RelationManagers\ActivityLogRelationManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-shopping-bag';
    protected static \UnitEnum|string|null $navigationGroup = 'المبيعات';
    protected static ?string $navigationLabel  = 'الطلبات';
    protected static ?string $modelLabel       = 'طلب';
    protected static ?string $pluralModelLabel = 'الطلبات';
    protected static ?int    $navigationSort   = 1;

    // Shows the customer-facing order number (not the raw id) in page
    // titles/breadcrumbs. Global search still matches against real columns
    // — order_number is a computed accessor, not something the DB can filter
    // by directly — but its result is displayed with the same number.
    protected static ?string $recordTitleAttribute = 'order_number';

    public static function getGloballySearchableAttributes(): array
    {
        return ['id', 'customer_name', 'customer_phone'];
    }

    public static function getGlobalSearchResultTitle(\Illuminate\Database\Eloquent\Model $record): string
    {
        return $record->order_number;
    }

    // Used by both CreateOrder (staff entering an order a customer placed
    // over WhatsApp) and EditOrder (correcting any field on an existing
    // order afterward — name/phone/address/products/notes, all logged to
    // the order's activity log via Order::getActivitylogOptions()).
    public static function form(Schema $form): Schema
    {
        return $form->components([
            Section::make('بيانات العميل')->schema([
                TextInput::make('customer_name')->label('اسم العميل')->required()->maxLength(255),
                TextInput::make('customer_phone')->label('رقم الجوال')->required()->tel()->maxLength(30)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        // One-time nudge when the phone is typed/changed —
                        // staff can still override it manually afterward,
                        // this just saves them from forgetting the perk
                        // exists. Only ever lowers it; never raises a value
                        // the staff member already set deliberately.
                        if ($state && Order::qualifiesForFirstOrdersFreeDelivery($state)) {
                            $set('delivery_fee', 0);
                        }
                    }),
                TextInput::make('customer_email')->label('البريد الإلكتروني (اختياري)')->email()->maxLength(255),
                TextInput::make('city')->label('المدينة')->required()->maxLength(100),
                Textarea::make('address')->label('العنوان')->required()->rows(2)->columnSpanFull(),
                TextInput::make('gps_coordinates')->label('إحداثيات GPS (اختياري)')->placeholder('24.7136,46.6753')->maxLength(100),
                Textarea::make('notes')->label('ملاحظة العميل (اختياري)')->rows(2)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),

            // ملاحظة جديدة بنوع واحد مختار من قائمة — بدل 3 حقول منفصلة
            // بالشكل القديم. "داخلية" تُضاف كسطر جديد فوق السجل الحالي
            // (admin_notes أصلاً يتراكم تلقائياً — EditOrder::handleRecordUpdate
            // يضيف له سطر نظام بكل حفظ، فمسحه بالكامل كان يفقد ذاك السجل).
            // "للمندوب"/"بخصوص العميل" تستبدل القيمة الحالية بالكامل، نفس
            // سلوك تعليمات المندوب القديم. التطبيق الفعلي بـOrderResource::
            // applyStaffNote()، يُنادى من CreateOrder/EditOrder.
            Section::make('إضافة ملاحظة')->schema([
                Select::make('note_type')
                    ->label('الملاحظة لمن؟')
                    ->options([
                        'internal' => '🗂️ داخلية (سجل الموظفين)',
                        'driver'   => '🚚 للمندوب (تظهر بتطبيق التوصيل)',
                        'customer' => '👤 بخصوص العميل (تصنيف داخلي، ما توصل له ولا للمندوب)',
                    ])
                    ->default('internal')
                    ->selectablePlaceholder(false)
                    ->live()
                    ->columnSpan(1),
                Textarea::make('note_body')
                    ->label('الوصف')
                    ->placeholder(fn (Get $get) => match ($get('note_type')) {
                        'driver'   => 'مثال: التوصيل بعد الساعة 5، يحتوي على مبرّد، 3 أكياس وكرتون واحد',
                        'customer' => 'مثال: اتصل بالعميل قبل الوصول — ما يرد على الواتساب',
                        default    => 'أي ملاحظة داخلية تهم الفريق بخصوص هذا الطلب',
                    })
                    ->rows(2)
                    ->columnSpan(1),
                Placeholder::make('note_current')
                    ->label('آخر قيمة محفوظة لهذا النوع')
                    ->content(function (Get $get, $record) {
                        if (! $record) return '—';
                        return match ($get('note_type')) {
                            'driver'   => $record->driver_instructions ?: '—',
                            'customer' => $record->customer_handling_note ?: '—',
                            default    => $record->admin_notes ?: '—',
                        };
                    })
                    ->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),

            Section::make('الدفع والتوصيل')->schema([
                Select::make('payment_method')
                    ->label('طريقة الدفع')
                    ->options([
                        'cod'  => '💵 الدفع عند الاستلام',
                        'card' => '✅ مدفوع مسبقاً (تحويل بنكي / آخر)',
                    ])
                    ->default('cod')
                    ->required()
                    ->live(),
                Select::make('status')
                    ->label('حالة الدفع')
                    ->helperText('مستقلة عن "حالة التسليم" (بدء التجهيز/الشحن/التسليم) — هذي فقط هل تم تحصيل المبلغ أو لا')
                    ->options([
                        'pending'   => 'قيد الانتظار',
                        'cod'       => 'دفع عند الاستلام',
                        'paid'      => 'مدفوع',
                        'failed'    => 'فشل',
                        'cancelled' => 'ملغي',
                    ])
                    ->required()
                    // Set automatically on create (CreateOrder::mutateFormDataBeforeCreate)
                    // from the payment method chosen above — only shown (and
                    // only submitted) once there's an actual order to correct,
                    // so a hidden/unfilled field on create can't trip the
                    // `required()` rule above or clobber that auto-set value.
                    ->visible(fn (string $operation): bool => $operation === 'edit')
                    ->dehydrated(fn (string $operation): bool => $operation === 'edit'),
                Select::make('branch_id')
                    ->label('الفرع (اختياري)')
                    ->options(fn () => Branch::where('is_active', true)->pluck('name', 'id'))
                    ->searchable(),
                TextInput::make('delivery_fee')
                    ->label('رسوم التوصيل')
                    ->numeric()->minValue(0)
                    ->default(fn () => AppSetting::current()->delivery_fee ?? 0)
                    ->required()->live()->suffix('ر.س'),
                TextInput::make('cod_fee')
                    ->label('رسوم الدفع عند الاستلام')
                    ->numeric()->minValue(0)
                    ->default(fn () => AppSetting::current()->cod_fee_enabled ? (AppSetting::current()->cod_fee_amount ?? 0) : 0)
                    ->live()
                    ->visible(fn (Get $get) => $get('payment_method') === 'cod' && AppSetting::current()->cod_fee_enabled)
                    ->suffix('ر.س'),
                TextInput::make('discount')
                    ->label('خصم (اختياري)')
                    ->numeric()->minValue(0)->default(0)->live()->suffix('ر.س'),
            ])->columns(2)->columnSpanFull(),

            Section::make('المنتجات')->schema([
                TextInput::make('quick_add_barcode')
                    ->label('إضافة سريعة بالباركود')
                    ->placeholder('امسح الباركود بجهاز خارجي أو اكتبه يدوياً، ثم اضغط +')
                    ->dehydrated(false)
                    ->live()
                    ->suffixAction(
                        Action::make('addByBarcode')
                            ->icon('heroicon-o-plus')
                            ->action(function (Get $get, Set $set) {
                                $code = trim((string) $get('quick_add_barcode'));
                                if ($code === '') {
                                    return;
                                }

                                $product = Product::findByAnyCode($code);
                                if (! $product) {
                                    \Filament\Notifications\Notification::make()
                                        ->title("لا يوجد منتج بهذا الباركود: {$code}")
                                        ->warning()->send();
                                    return;
                                }

                                $price = ($product->sale_price && $product->sale_price < $product->regular_price)
                                    ? $product->sale_price
                                    : $product->regular_price;

                                $newRow = [
                                    'product_id' => $product->id,
                                    'name'       => $product->name,
                                    'price'      => $price,
                                    'quantity'   => 1,
                                    'barcode'    => $product->barcode ?: $product->sku,
                                    'image'      => $product->main_image_url,
                                ];

                                $items = $get('items') ?? [];
                                // minItems(1) scaffolds one blank row on load — fill
                                // that instead of leaving it dangling alongside a new one.
                                $onlyRowIsBlank = count($items) === 1 && empty(reset($items)['name'] ?? null);
                                $items = $onlyRowIsBlank ? [$newRow] : [...$items, $newRow];
                                $set('items', $items);
                                $set('quick_add_barcode', '');

                                \Filament\Notifications\Notification::make()
                                    ->title("تمت إضافة {$product->name}")
                                    ->success()->send();
                            })
                    )
                    ->columnSpanFull(),

                Repeater::make('items')
                    ->label('')
                    ->schema([
                        Placeholder::make('image_preview')
                            ->label('')
                            ->content(fn (Get $get) => new HtmlString($get('image')
                                ? '<img src="' . e($get('image')) . '" style="width:48px;height:48px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb">'
                                : '<div style="width:48px;height:48px;background:#f3f4f6;border-radius:8px;border:1px solid #e5e7eb"></div>'))
                            ->columnSpan(1),
                        Select::make('product_id')
                            ->label('منتج من الكتالوج (اتركه فارغاً لمنتج غير مُدرج)')
                            ->searchable()
                            ->live()
                            ->columnSpan(3)
                            ->getSearchResultsUsing(function (string $search) {
                                // Lets staff paste a full barcode/SKU and still find it.
                                if ($byCode = Product::findByAnyCode($search)) {
                                    return [$byCode->id => $byCode->name];
                                }
                                return Product::query()
                                    ->where('name', 'like', "%{$search}%")
                                    ->orWhere('sku', $search)
                                    ->orWhere('barcode', $search)
                                    ->limit(25)
                                    ->pluck('name', 'id');
                            })
                            ->getOptionLabelUsing(fn ($value) => Product::find($value)?->name)
                            ->afterStateUpdated(function ($state, Set $set) {
                                $product = Product::find($state);
                                $set('name', $product?->name);
                                $set('price', $product
                                    ? (($product->sale_price && $product->sale_price < $product->regular_price)
                                        ? $product->sale_price
                                        : $product->regular_price)
                                    : null);
                                $set('barcode', $product?->barcode ?: $product?->sku);
                                $set('image', $product?->main_image_url);
                            }),
                        TextInput::make('name')->label('اسم المنتج')->required()->maxLength(255)->columnSpan(3),
                        TextInput::make('price')->label('السعر')->numeric()->minValue(0)->required()->live()->suffix('ر.س')->columnSpan(2),
                        TextInput::make('quantity')->label('الكمية')->numeric()->integer()->minValue(1)->default(1)->required()->live()->columnSpan(1),
                        TextInput::make('barcode')
                            ->label('الباركود (اختياري)')
                            ->maxLength(50)
                            ->helperText('لمنتج غير مُدرج — يُطبع كباركود قابل للمسح بورقة التجهيز والفاتورة')
                            ->columnSpan(2),
                        // Display-only, carried alongside the row purely to feed
                        // image_preview above — buildItemsAndTotals() re-derives
                        // the real `image` from the Product itself, never this.
                        TextInput::make('image')->hidden()->dehydrated(false),
                    ])
                    ->columns(12)
                    ->addActionLabel('إضافة منتج')
                    ->reorderable(false)
                    ->minItems(1)
                    ->required()
                    ->live()
                    ->columnSpanFull(),

                Placeholder::make('order_summary')
                    ->label('ملخص الطلب')
                    ->content(function (Get $get) {
                        $items = $get('items') ?? [];
                        $subtotal = collect($items)->sum(fn ($i) => (float) ($i['price'] ?? 0) * (int) ($i['quantity'] ?? 0));
                        $deliveryFee = (float) ($get('delivery_fee') ?? 0);
                        $codFee = $get('payment_method') === 'cod' ? (float) ($get('cod_fee') ?? 0) : 0;
                        $discount = (float) ($get('discount') ?? 0);
                        $total = max(0, $subtotal + $deliveryFee + $codFee - $discount);

                        return new HtmlString(sprintf(
                            '<div style="font-weight:600">المجموع الفرعي: %s ر.س — الإجمالي المتوقع: %s ر.س</div>
                            <div style="font-size:12px;color:#888">هذا عرض تقديري فقط — الإجمالي الفعلي يُحسب من جديد عند الحفظ</div>',
                            number_format($subtotal, 2),
                            number_format($total, 2)
                        ));
                    })
                    ->columnSpanFull(),
            ])->columnSpanFull(),
        ]);
    }

    /**
     * Rebuilds the items Repeater's raw rows into the real `items` JSON
     * shape and recomputes subtotal/total server-side — shared by
     * CreateOrder and EditOrder so the two pages can never drift apart on
     * this math. Never trusts a stale on-screen summary; staff IS the
     * trusted source for price here (unlike the app/website flow, which
     * always re-derives it from the Product), since they're typing what
     * the customer already agreed to over WhatsApp.
     */
    public static function buildItemsAndTotals(array $data): array
    {
        $items = collect($data['items'] ?? [])->map(function (array $row) {
            $product = ! empty($row['product_id']) ? Product::find($row['product_id']) : null;

            return [
                'id'           => $product?->id, // null for an item that isn't in the catalog — intentional
                'name'         => $row['name'],
                'sku'          => $row['barcode'] ?: $product?->sku,
                'image'        => $product?->main_image_url,
                'quantity'     => (int) $row['quantity'],
                'price'        => (float) $row['price'],
                'is_free_gift' => false,
                'is_on_sale'   => $product?->is_on_sale ?? false,
                'bundle_qty'   => $product?->bundle_qty,
            ];
        })->values()->all();

        $subtotal = round(collect($items)->sum(fn ($i) => $i['price'] * $i['quantity']), 2);
        $deliveryFee = (float) ($data['delivery_fee'] ?? 0);
        $codFee = $data['payment_method'] === 'cod' ? (float) ($data['cod_fee'] ?? 0) : 0.0;
        $discount = (float) ($data['discount'] ?? 0);
        $total = max(0, round($subtotal + $deliveryFee + $codFee - $discount, 2));

        $data['items']        = $items;
        $data['subtotal']     = $subtotal;
        $data['delivery_fee'] = $deliveryFee;
        $data['cod_fee']      = $codFee;
        $data['discount']     = $discount;
        $data['total']        = $total;

        return $data;
    }

    /**
     * Folds the form's "note_type"/"note_body" virtual fields (not real
     * Order columns — see the "إضافة ملاحظة" section in form()) into
     * whichever real column that note type targets, then strips both keys
     * so they never reach Order::update()/create()'s mass assignment.
     * "داخلية" appends (admin_notes already accumulates a system log on
     * every edit via EditOrder::handleRecordUpdate — overwriting it here
     * would silently erase that history); "للمندوب"/"بخصوص العميل" replace
     * the current value outright, same as driver_instructions always did.
     */
    public static function applyStaffNote(array $data, ?Order $record): array
    {
        $type = $data['note_type'] ?? null;
        $body = trim((string) ($data['note_body'] ?? ''));
        unset($data['note_type'], $data['note_body']);

        if ($body === '') {
            return $data;
        }

        match ($type) {
            'driver'   => $data['driver_instructions']    = $body,
            'customer' => $data['customer_handling_note'] = $body,
            default    => $data['admin_notes'] = trim(($record?->admin_notes ? $record->admin_notes . "\n" : '') . $body),
        };

        return $data;
    }

    /**
     * Updates the staff-controlled delivery status, logs the change, and best-effort
     * notifies the customer. This never touches the real WooCommerce order — the app
     * API already overrides the status it shows the customer with this local field
     * (see CustomerController::getOrder()).
     */
    public static function applyStatusChange(Order $order, string $newStatus, ?string $note = null): void
    {
        $oldStatus = $order->delivery_status;
        if ($oldStatus === $newStatus) {
            return;
        }

        $order->update(['delivery_status' => $newStatus]);

        OrderStatusLog::create([
            'order_id'    => $order->id,
            'from_status' => $oldStatus,
            'to_status'   => $newStatus,
            'note'        => $note,
            'user_id'     => Auth::id(),
        ]);

        // Customer asked to stop the notification noise from every status hop
        // (confirmed/preparing/etc.) — only "shipped" (جاري التوصيل) and
        // "delivered" (تم تسليم الطلب) are worth interrupting them for.
        if (! in_array($newStatus, ['shipped', 'delivered'], true)) {
            return;
        }

        $label = Order::deliveryStatusOptions()[$newStatus] ?? $newStatus;
        $fcmToken = DB::table('customer_fcm_tokens')->where('phone', $order->customer_phone)->value('fcm_token');
        if ($fcmToken) {
            rescue(fn () => (new FcmService())->sendToDevice(
                $fcmToken,
                'تحديث حالة طلبك #' . ($order->woo_order_id ?? $order->id),
                "حالة طلبك الآن: {$label}",
                ['type' => 'order', 'route' => '/orders'],
            ));
        }
    }

    /**
     * يسند/يعيد إسناد مندوب للطلب من صفحة الطلب نفسها (قائمة أو عرض) —
     * بدل ما يحتاج الموظف يفتح "لوحة التوصيل" لمجرد الإسناد. نفس منطق
     * الإشعار اللي كانت تسويه لوحة التوصيل سابقاً.
     */
    public static function assignDriver(Order $order, ?int $driverId): void
    {
        if ($order->driver_user_id === $driverId) {
            return;
        }

        $order->update(['driver_user_id' => $driverId]);

        if ($driverId === null) {
            return;
        }

        $fcmToken = DB::table('driver_fcm_tokens')->where('user_id', $driverId)->value('fcm_token');
        if ($fcmToken) {
            rescue(fn () => (new FcmService())->sendToDevice(
                $fcmToken,
                'طلب جديد لك',
                'طلب #' . $order->order_number . ' جاهز — افتح التطبيق للتفاصيل',
                ['type' => 'order', 'order_id' => $order->id],
            ));
        }
    }

    public static function infolist(Schema $infolist): Schema
    {
        return $infolist->schema([
            Section::make('بيانات العميل')->schema([
                TextEntry::make('customer_name')->label('الاسم'),
                TextEntry::make('customer_phone')->label('الجوال'),
                TextEntry::make('customer_email')->label('الإيميل')->default('—'),
                TextEntry::make('address')->label('العنوان'),
                TextEntry::make('city')->label('المدينة')->default('—'),
                TextEntry::make('map_url')->label('موقع التوصيل')
                    ->formatStateUsing(fn ($state) => $state ? '📍 عرض على الخريطة' : '—')
                    ->url(fn ($record) => $record->map_url, shouldOpenInNewTab: true)
                    ->color('primary'),
                TextEntry::make('customer_link')->label('حساب العميل')
                    ->state(function ($record) {
                        // woo_customer_id is overloaded: on orders placed through
                        // the native flow (source set) it's a local customers.id;
                        // on older WooCommerce-tracked orders it's a WooCommerce
                        // customer id in a different id space entirely — only
                        // resolve it here when we know it's the native kind.
                        if (!$record->source || !$record->woo_customer_id) return null;
                        $customer = Customer::find($record->woo_customer_id);
                        if (!$customer) return null;
                        return trim("{$customer->first_name} {$customer->last_name}") ?: 'بدون اسم';
                    })
                    ->formatStateUsing(fn ($state) => $state ? "عرض حساب: {$state}" : '—')
                    ->url(fn ($record) => ($record->source && $record->woo_customer_id)
                        ? CustomerResource::getUrl('view', ['record' => $record->woo_customer_id])
                        : null)
                    ->visible(fn ($record) => $record->source && $record->woo_customer_id)
                    ->color('primary'),
            ])->columns(2),

            Section::make('تفاصيل الطلب')->schema([
                TextEntry::make('subtotal')->label('المجموع الفرعي')->money('SAR'),
                TextEntry::make('delivery_fee')->label('رسوم التوصيل')->money('SAR'),
                TextEntry::make('discount')->label('الخصم')->money('SAR'),
                TextEntry::make('wallet_amount')->label('محفظة')->money('SAR')
                    ->visible(fn ($record) => $record->wallet_amount > 0),
                TextEntry::make('total')->label('الإجمالي')->money('SAR')->weight('bold'),
                // Only shown once fulfillment actually changed the price
                // (refund, substitute, added item) — a plain order with no
                // such adjustment has original_total === total, which would
                // just be noise duplicating the field above.
                TextEntry::make('original_total')->label('الإجمالي الأصلي (عند الطلب)')->money('SAR')
                    ->visible(fn ($record) => $record->price_difference != 0),
                TextEntry::make('price_difference')->label('الفارق')
                    ->visible(fn ($record) => $record->price_difference != 0)
                    ->formatStateUsing(fn ($state) => ($state > 0 ? '+' : '') . number_format($state, 2) . ' ر.س'
                        . ' — ' . ($state > 0 ? 'لصالح المتجر' : 'لصالح العميل'))
                    ->color(fn ($state) => $state > 0 ? 'success' : 'danger')
                    ->weight('bold'),
                TextEntry::make('status')->label('الحالة')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'paid', 'shipped', 'delivered', 'confirmed', 'cod' => 'success',
                        'pending'  => 'warning',
                        'failed', 'cancelled' => 'danger',
                        default    => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'paid'       => 'مدفوع',
                        'pending'    => 'قيد الانتظار',
                        'failed'     => 'فشل',
                        'shipped'    => 'تم الشحن',
                        'delivered'  => 'تم التسليم',
                        'confirmed'  => 'مؤكد',
                        'cancelled'  => 'ملغي',
                        'cod'        => 'دفع عند الاستلام',
                        default      => $state,
                    }),
                TextEntry::make('payment_method')->label('طريقة الدفع')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'cod'   => '💵 الدفع عند الاستلام',
                        'card'  => '💳 بطاقة بنكية',
                        default => $state ?? '—',
                    }),
                TextEntry::make('source_label')->label('مصدر الطلب')
                    ->badge()
                    ->color(fn ($record) => match ($record->source) {
                        'app'            => 'info',
                        'whatsapp'       => 'warning',
                        'abandoned_cart' => 'gray',
                        default          => 'purple',
                    }),
                TextEntry::make('delivery_status')->label('حالة التسليم')->badge()
                    ->formatStateUsing(fn ($state) => $state ? (Order::deliveryStatusOptions()[$state] ?? $state) : '—')
                    ->color(fn ($state) => match ($state) {
                        'delivered' => 'success', 'cancelled' => 'danger', 'delivery_failed' => 'danger',
                        'shipped', 'preparing', 'confirmed',
                        'picking', 'qc_review', 'awaiting_customer_approval', 'ready_for_dispatch' => 'info',
                        default => 'gray',
                    }),
                TextEntry::make('driver.name')->label('المندوب المسنَد')->default('— لم يُسند بعد —'),
                TextEntry::make('notes')->label('ملاحظة العميل')->default('—')->columnSpanFull(),
                TextEntry::make('driver_instructions')->label('تعليمات للمندوب')->default('—')->columnSpanFull(),
                TextEntry::make('driver_notes')->label('ملاحظة المندوب')->default('—')->columnSpanFull(),
                TextEntry::make('customer_handling_note')->label('ملاحظة بخصوص العميل (داخلية)')->default('—')->columnSpanFull(),
                TextEntry::make('delivery_failed_reason')->label('سبب فشل التسليم')->default('—')->columnSpanFull()
                    ->visible(fn ($record) => (bool) $record->delivery_failed_reason),
                TextEntry::make('admin_notes')->label('ملاحظات داخلية (للموظفين فقط)')->default('—')->columnSpanFull(),
            ])->columns(2),

            // صور المندوب (استلام/تسليم) — تُرفع من تطبيق التوصيل وتُحفظ
            // بالعمودين pickup_photo_path/delivery_photo_path، لكنها لم تكن
            // تظهر بلوحة التحكم بأي مكان قبل هذا — الموظف ما كان يقدر
            // يشيكها إلا برابط التخزين الخام مباشرة.
            Section::make('صور المندوب')->schema([
                ImageEntry::make('pickup_photo_path')
                    ->label('صورة الاستلام من الفرع')
                    ->disk('public')
                    ->height(200)
                    ->default(null),
                ImageEntry::make('delivery_photo_path')
                    ->label('صورة التسليم للعميل')
                    ->disk('public')
                    ->height(200)
                    ->default(null),
            ])->columns(2)->visible(fn ($record) => $record->pickup_photo_path || $record->delivery_photo_path),

            Section::make('سجل الحالة')->schema([
                RepeatableEntry::make('statusLogs')->label('')->schema([
                    TextEntry::make('to_status')->label('الحالة')
                        ->formatStateUsing(fn ($state) => Order::deliveryStatusOptions()[$state] ?? $state)
                        ->badge(),
                    TextEntry::make('note')->label('ملاحظة')->default('—'),
                    TextEntry::make('user.name')->label('بواسطة')->default('—'),
                    TextEntry::make('created_at')->label('الوقت')->dateTime('d/m/Y H:i'),
                ])->columns(4),
            ])->visible(fn ($record) => $record->statusLogs->isNotEmpty()),

            Section::make('المنتجات')->schema([
                RepeatableEntry::make('effective_items')->label('')->schema([
                    ImageEntry::make('image')
                        ->label('الصورة')
                        ->height(70)
                        ->width(70)
                        ->extraImgAttributes(['style' => 'object-fit:cover;border-radius:6px'])
                        ->defaultImageUrl(fn ($state) => $state ?: null),

                    TextEntry::make('name')
                        ->label('اسم المنتج')
                        ->default('—'),

                    TextEntry::make('bundle_qty')
                        ->label('العرض')
                        ->formatStateUsing(fn ($state) => ($state && $state > 1) ? '1+' . ($state - 1) : '—')
                        ->badge()
                        ->color(fn ($state) => ($state && $state > 1) ? 'success' : 'gray'),

                    TextEntry::make('sku')
                        ->label('SKU')
                        ->default('—')
                        ->copyable()
                        ->formatStateUsing(function ($state, $record) {
                            if (!$state || $state === '—') return '—';
                            $svgId = 'bc-' . preg_replace('/[^a-zA-Z0-9]/', '', $state);
                            return <<<HTML
                                <span style="font-family:monospace;font-size:13px;font-weight:700">{$state}</span><br>
                                <svg id="{$svgId}" data-sku="{$state}" style="margin-top:4px;display:block"></svg>
                            HTML;
                        })
                        ->html(),

                    TextEntry::make('quantity')
                        ->label('الكمية')
                        ->badge()
                        ->color('primary'),

                    TextEntry::make('price')
                        ->label('السعر شامل الضريبة')
                        ->formatStateUsing(fn ($state) => $state ? 'SAR ' . number_format((float) $state, 2) : '—'),
                ])->columns(6),

                // JsBarcode initialization
                TextEntry::make('id')
                    ->label('')
                    ->formatStateUsing(fn () => '')
                    ->html()
                    ->extraAttributes(['class' => 'hidden'])
                    ->helperText(new \Illuminate\Support\HtmlString(
                        '<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>' .
                        '<script>
                        (function initBarcodes() {
                            var svgs = document.querySelectorAll("svg[data-sku]");
                            if (!svgs.length) { setTimeout(initBarcodes, 400); return; }
                            svgs.forEach(function(svg) {
                                var sku = svg.dataset.sku;
                                if (!sku) return;
                                try {
                                    JsBarcode(svg, sku, {
                                        format: (sku.length === 13 && /^\d+$/.test(sku)) ? "EAN13" : "CODE128",
                                        width: 1.4,
                                        height: 40,
                                        displayValue: false,
                                        margin: 2
                                    });
                                } catch(e) {
                                    JsBarcode(svg, sku, { format:"CODE128", width:1.4, height:40, displayValue:false, margin:2 });
                                }
                            });
                        })();
                        </script>'
                    )),
            ]),

            Section::make('بيانات الدفع')->relationship('payment')->schema([
                TextEntry::make('paymob_order_id')->label('PayMob Order ID')->default('—'),
                TextEntry::make('paymob_transaction_id')->label('PayMob Transaction ID')->default('—'),
                TextEntry::make('status')->label('حالة الدفع')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'paid'    => 'success',
                        'pending' => 'warning',
                        'failed'  => 'danger',
                        default   => 'gray',
                    }),
                TextEntry::make('error_message')->label('رسالة الخطأ')->default('—'),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('رقم الطلب')
                    ->formatStateUsing(fn (Order $record) => $record->order_number)
                    ->searchable(query: function ($query, string $search) {
                        $order = is_numeric($search) ? Order::findByOrderNumber($search) : null;
                        $query->where('id', $order?->id ?? 0);
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('customer_name')
                    ->label('العميل')
                    ->searchable(),
                Tables\Columns\TextColumn::make('customer_phone')
                    ->label('الجوال')
                    ->searchable(),
                Tables\Columns\TextColumn::make('total')->label('الإجمالي')->money('SAR')->sortable(),
                // Hidden by default — most orders never get a fulfillment
                // adjustment, so this would just be an empty column for
                // most rows. Staff can toggle it on when they need it.
                Tables\Columns\TextColumn::make('original_total')->label('الإجمالي الأصلي')->money('SAR')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('price_difference')->label('الفارق')
                    ->formatStateUsing(fn ($state) => $state == 0 ? '—' : ($state > 0 ? '+' : '') . number_format($state, 2) . ' ر.س')
                    ->color(fn ($state) => $state == 0 ? 'gray' : ($state > 0 ? 'success' : 'danger'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'paid', 'shipped', 'delivered', 'confirmed' => 'success',
                        'pending'  => 'warning',
                        'failed', 'cancelled' => 'danger',
                        default    => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'paid'       => 'مدفوع',
                        'pending'    => 'قيد الانتظار',
                        'failed'     => 'فشل',
                        'shipped'    => 'تم الشحن',
                        'delivered'  => 'تم التسليم',
                        'confirmed'  => 'مؤكد',
                        'cancelled'  => 'ملغي',
                        'cod'        => 'دفع عند الاستلام',
                        default      => $state,
                    }),
                Tables\Columns\TextColumn::make('payment_method')
                    ->label('طريقة الدفع')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'cod'   => '💵 عند الاستلام',
                        'card'  => '💳 بطاقة',
                        default => $state ?? '—',
                    }),
                // Separate from "الحالة" above (which is the payment/order
                // status — cod orders sit at 'cod' forever, it never
                // reflects fulfillment progress for any order, paid or
                // cod). This is what "تغيير الحالة" actually changes — it
                // just wasn't visible anywhere in the list before, only on
                // each order's own view page.
                Tables\Columns\TextColumn::make('delivery_status')
                    ->label('حالة التسليم')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => $state ? (Order::deliveryStatusOptions()[$state] ?? $state) : '⏳ في الانتظار')
                    ->color(fn (?string $state) => match ($state) {
                        'delivered' => 'success',
                        'cancelled' => 'danger',
                        'delivery_failed' => 'danger',
                        'shipped', 'preparing', 'confirmed',
                        'picking', 'qc_review', 'awaiting_customer_approval', 'ready_for_dispatch' => 'info',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('driver.name')
                    ->label('المندوب')
                    ->default('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('source_label')
                    ->label('المصدر')
                    ->badge()
                    ->color(fn ($record) => match ($record->source) {
                        'app'            => 'info',
                        'whatsapp'       => 'warning',
                        'abandoned_cart' => 'gray',
                        default          => 'purple',
                    }),
                Tables\Columns\TextColumn::make('created_at')->label('التاريخ')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('الحالة')
                    ->options([
                        'pending'   => 'قيد الانتظار',
                        'paid'      => 'مدفوع',
                        'shipped'   => 'تم الشحن',
                        'delivered' => 'تم التسليم',
                        'confirmed' => 'مؤكد',
                        'failed'    => 'فشل',
                        'cancelled' => 'ملغي',
                        'cod'       => 'دفع عند الاستلام',
                    ]),
                Tables\Filters\SelectFilter::make('source')->label('المصدر')
                    ->options(['app' => '📱 تطبيق', 'web' => '🌐 موقع', 'whatsapp' => '💬 واتساب', 'abandoned_cart' => '🔁 سلة مهجورة']),
                Tables\Filters\SelectFilter::make('payment_method')->label('طريقة الدفع')
                    ->options(['cod' => 'عند الاستلام', 'card' => 'بطاقة']),
                Tables\Filters\SelectFilter::make('delivery_status')->label('حالة التسليم')
                    ->options(Order::deliveryStatusOptions()),
                Tables\Filters\SelectFilter::make('driver_user_id')->label('المندوب')
                    ->options(fn () => User::role('الموصل')->orderBy('name')->pluck('name', 'id'))
                    ->searchable(),
                Tables\Filters\Filter::make('created_at')
                    ->label('التاريخ')
                    ->schema([
                        DatePicker::make('from')->label('من'),
                        DatePicker::make('until')->label('إلى'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['until'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->actions([
                ViewAction::make()->label('عرض'),
                Action::make('changeStatus')
                    ->label('تغيير الحالة')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->authorize('Update:Order')
                    ->schema([
                        Select::make('delivery_status')
                            ->label('حالة التسليم')
                            ->options(Order::deliveryStatusOptions())
                            ->required(),
                        Textarea::make('note')->label('ملاحظة (اختياري)')->rows(2),
                    ])
                    ->fillForm(fn (Order $record) => ['delivery_status' => $record->delivery_status])
                    ->action(fn (Order $record, array $data) => static::applyStatusChange($record, $data['delivery_status'], $data['note'] ?? null)),
                Action::make('assignDriver')
                    ->label('إسناد مندوب')
                    ->icon('heroicon-o-truck')
                    ->color('info')
                    ->authorize('Update:Order')
                    ->schema([
                        Select::make('driver_user_id')
                            ->label('المندوب')
                            ->options(fn () => User::role('الموصل')->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->placeholder('بدون إسناد'),
                    ])
                    ->fillForm(fn (Order $record) => ['driver_user_id' => $record->driver_user_id])
                    ->action(fn (Order $record, array $data) => static::assignDriver($record, $data['driver_user_id'] ?? null)),
                Action::make('startPicking')
                    ->label('بدء التجهيز')
                    ->icon('heroicon-o-archive-box-arrow-down')
                    ->color('info')
                    ->authorize('Update:Order')
                    // 'preparing' is the old legacy status staff could still land
                    // an order on via the plain "تغيير الحالة" dropdown — without
                    // this, an order sitting there is invisible to both this
                    // button (needs 'confirmed') and لوحة التجهيز (needs
                    // 'picking'), a real dead end hit live 2026-10-31 (order
                    // #300598).
                    ->visible(fn (Order $record) => in_array($record->delivery_status, ['confirmed', 'preparing'], true))
                    ->action(function (Order $record) {
                        OrderFulfillmentItem::seedForOrder($record);
                        static::applyStatusChange($record, 'picking');
                    }),
                Action::make('pickingSheet')
                    ->label('ورقة التجهيز')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->url(fn (Order $record) => route('orders.picking-sheet', $record->id))
                    ->openUrlInNewTab()
                    ->visible(fn (Order $record) => in_array($record->delivery_status, ['picking', 'qc_review', 'awaiting_customer_approval', 'ready_for_dispatch'], true)),
                Action::make('editNotes')
                    ->label('ملاحظة داخلية')
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->authorize('Update:Order')
                    ->schema([
                        Textarea::make('admin_notes')->label('ملاحظات داخلية (للموظفين فقط)')->rows(3),
                    ])
                    ->fillForm(fn (Order $record) => ['admin_notes' => $record->admin_notes])
                    ->action(fn (Order $record, array $data) => $record->update(['admin_notes' => $data['admin_notes']])),
            ])
            ->bulkActions([
                BulkAction::make('bulkChangeStatus')
                    ->label('تغيير الحالة للمحدد')
                    ->icon('heroicon-o-arrow-path')
                    ->authorize('Update:Order')
                    ->schema([
                        Select::make('delivery_status')
                            ->label('حالة التسليم')
                            ->options(Order::deliveryStatusOptions())
                            ->required(),
                    ])
                    ->action(function (Collection $records, array $data) {
                        $records->each(fn (Order $order) => static::applyStatusChange($order, $data['delivery_status']));
                    })
                    ->deselectRecordsAfterCompletion(),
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
            'index'  => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'view'   => Pages\ViewOrder::route('/{record}'),
            'edit'   => Pages\EditOrder::route('/{record}/edit'),
        ];
    }
}
