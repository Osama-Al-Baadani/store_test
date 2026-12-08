<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AppConfigController;
use App\Http\Controllers\Api\AppInstallController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\OtpController;
use App\Http\Controllers\Api\AbandonedCartController;
use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\HomeSectionController;
use App\Http\Controllers\Api\BrowseSectionController;
use App\Http\Controllers\Api\HomeDepartmentController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Api\AiAssistantController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use App\Http\Controllers\Api\V2\ProductController as V2ProductController;
use App\Http\Controllers\Api\V2\CategoryController as V2CategoryController;
use App\Http\Controllers\Api\V2\CouponController as V2CouponController;
use App\Http\Controllers\Api\V2\BrandController as V2BrandController;

// ── V2 catalog (local Filament-managed products/categories, API-key protected) ─
// The only catalog API — the old WooCommerce-proxying /products, /categories,
// /brands routes were removed once both the app and website fully moved here.
Route::prefix('v2')->middleware('api.key')->group(function () {
    Route::get('/products', [V2ProductController::class, 'index']);
    // whereNumber: show(int $id)'s strict type hint throws an uncaught
    // TypeError (500) for any non-numeric id instead of a clean 404 —
    // seen once in production from a malformed request. This constraint
    // makes Laravel 404 before the route even matches, so that type hint
    // can never receive anything but a numeric string again.
    Route::get('/products/{id}', [V2ProductController::class, 'show'])->whereNumber('id');
    Route::get('/categories', [V2CategoryController::class, 'index']);
    Route::get('/coupons/validate', [V2CouponController::class, 'validateCode']);
    Route::get('/brands', [V2BrandController::class, 'index']);
});

// ── App Config (banners + offer pages) ───────────────────────────────────────
Route::get('/app-config', [AppConfigController::class, 'index']);

// ── Home Sections (dynamic home screen layout) ────────────────────────────────
Route::get('/home-sections', [HomeSectionController::class, 'index']);

// ── Browse Sections (dynamic browse/categories layout) ───────────────────────
Route::get('/browse-sections', [BrowseSectionController::class, 'index']);

// ── Home Departments (curated icon grid on the home screen) ──────────────────
Route::get('/home-departments', [HomeDepartmentController::class, 'index']);

// ── Auth (phone OTP — fully local, no WooCommerce) ────────────────────────────
// Per-phone limiting already lives inside OtpController::send() (2/minute) —
// this is the second, per-IP layer that was missing entirely: nothing
// stopped one client from requesting OTPs for thousands of different phone
// numbers back to back (SMS-cost abuse) or hammering /verify's 4-digit
// guess space across many fresh codes. Generous enough that a real shared
// office/café IP never trips it under normal use.
Route::post('/otp/send', [OtpController::class, 'send'])->middleware('throttle:10,1');
Route::post('/otp/verify', [OtpController::class, 'verify'])->middleware('throttle:20,1');

// ── Customers ─────────────────────────────────────────────────────────────────
Route::get('/customers/find', [CustomerController::class, 'findByPhone']);
Route::post('/customers', [CustomerController::class, 'createCustomer']);
Route::post('/referral/redeem', [ReferralController::class, 'redeem'])->middleware('throttle:10,1');
Route::put('/customers/{id}', [CustomerController::class, 'updateCustomer']);
Route::get('/customers/{id}', [CustomerController::class, 'getCustomer']);
Route::delete('/customers/{id}', [CustomerController::class, 'deleteCustomer']);

// ── Wallet ────────────────────────────────────────────────────────────────────
Route::get('/wallet/{id}', [CustomerController::class, 'walletBalance']);
// No public /credit route: a customer's own token could otherwise top up
// their own balance by any amount. Credits are admin-only, from the panel.
Route::post('/wallet/{id}/debit', [CustomerController::class, 'walletDebit']);

// ── Legacy order read/edit (WooCommerce-backed) ───────────────────────────────
// Only reachable for the handful of pre-existing orders that already carry a
// woo_order_id from before orders went fully native — no order created from
// now on ever gets one. createOrder/getOrders/validateCoupon were removed
// outright since nothing has called them since the switch to native orders
// (paymob-orders) and the local coupon endpoint (v2/coupons/validate).
Route::get('/orders/{id}', [CustomerController::class, 'getOrder']);
Route::put('/orders/{id}/items', [CustomerController::class, 'updateOrderItems']);
Route::delete('/orders/{id}', [CustomerController::class, 'cancelOrder']);

// ── Welcome Offer ─────────────────────────────────────────────────────────────
Route::get('/welcome-offer', [CustomerController::class, 'welcomeOffer']);
// Guests (no phone yet) can still get a code from the popup — what stops
// farming is that a WELCOME- code only applies to a phone's first order
// (enforced in OrderController::create); this just caps raw generation.
Route::post('/welcome-offer/generate-coupon', [CustomerController::class, 'generateWelcomeCoupon'])->middleware('throttle:5,60');

// ── Orders (PayMob payment flow) ──────────────────────────────────────────────
Route::prefix('paymob-orders')->group(function () {
    Route::post('/create', [OrderController::class, 'create']);
    Route::get('/', [OrderController::class, 'index']);
    Route::get('/{id}/status', [OrderController::class, 'status']);
    Route::post('/{id}/cancel', [OrderController::class, 'cancel']);
    Route::get('/{id}', [OrderController::class, 'show']);
});

// Lets the website (and later the app) check "does this phone's next order
// get free delivery?" before checkout, so the client-side estimate matches
// what resolveDeliveryFee() will actually charge. See OrderController::deliveryEligibility().
Route::get('/delivery-eligibility', [OrderController::class, 'deliveryEligibility'])->middleware('throttle:20,1');

// "اسألني" — مساعد التسوق بالذكاء الاصطناعي (المرحلة الأولى: الموقع، نص فقط).
// throttle محافظ عمداً — كل طلب يكلّف فعلياً (استدعاء Claude)، بخلاف أغلب
// نقاط الـAPI الأخرى هنا.
Route::post('/ai-assistant/message', [AiAssistantController::class, 'message'])->middleware('throttle:15,1');

// ── تطبيق الموصلين (المرحلة الأولى) ──────────────────────────────────────────
// login عام (نفس حساب الموظف بلوحة التحكم، شرط دور "الموصل")، والباقي خلف
// توكن DriverAuthToken — يتحقق منه كل إندبوينت بنفسه عبر AuthorizesDriver.
Route::prefix('driver')->group(function () {
    Route::post('/login', [DriverController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/orders', [DriverController::class, 'myOrders']);
    Route::get('/history', [DriverController::class, 'history']);
    Route::post('/orders/{order}/status', [DriverController::class, 'updateStatus']);
    Route::post('/orders/{order}/pickup-photo', [DriverController::class, 'uploadPickupPhoto']);
    Route::post('/fcm-token', [DriverController::class, 'registerFcmToken']);
});

// ── Webhooks (بدون auth — خارجي يرسل) ────────────────────────────────────────
Route::post('/webhooks/paymob', [PaymentController::class, 'webhook']);
// بوت خدمة العملاء الوارد (Meta WhatsApp Cloud API) — GET للمصافحة الأولية،
// POST لكل رسالة واردة. يوثّق نفسه بتوقيع X-Hub-Signature-256 داخلياً (مو
// middleware)، throttle هنا فقط حماية خام من انفجار طلبات غير متوقع —
// الحارس الحقيقي لتكلفة الذكاء الاصطناعي هو السقف اليومي لكل محادثة
// (WhatsAppConversation::DAILY_AI_REPLY_CAP).
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:60,1');

// ── Customer Addresses ────────────────────────────────────────────────────────
Route::get('/addresses', [AddressController::class, 'index']);
Route::post('/addresses', [AddressController::class, 'store']);
Route::put('/addresses/{id}', [AddressController::class, 'update']);
Route::delete('/addresses/{id}', [AddressController::class, 'destroy']);

// ── FCM Device Tokens ─────────────────────────────────────────────────────────
Route::post('/fcm-token', [CustomerController::class, 'saveFcmToken']);

// ── Abandoned Carts ───────────────────────────────────────────────────────────
Route::post('/abandoned-cart', [AbandonedCartController::class, 'store']);
Route::delete('/abandoned-cart/{phone}', [AbandonedCartController::class, 'destroy']);

// ── App Installs / Active Users (admin analytics) ─────────────────────────────
Route::post('/app-installs', [AppInstallController::class, 'track']);
