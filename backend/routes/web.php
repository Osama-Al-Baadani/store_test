<?php

use App\Http\Controllers\DeliveryReportController;
use App\Http\Controllers\DispatchSheetController;
use App\Http\Controllers\GoogleMerchantFeedController;
use App\Http\Controllers\ImageThumbController;
use App\Http\Controllers\PickingSheetController;
use App\Http\Controllers\PrintOrderController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SubstituteApprovalController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/orders/{id}/print', PrintOrderController::class)->name('orders.print');
// Same auth posture as orders.print above (none — pre-existing gap, not
// introduced here) since it needs the order's own numeric id either way.
Route::get('/orders/{id}/picking-sheet', PickingSheetController::class)->name('orders.picking-sheet');

// Unlike the two routes above, this exposes internal staff notes and the
// driver's pickup/delivery photos — real auth required (guarded inside the
// controller via abort_unless, same reasoning as orders.dispatch-sheet
// below: no route named 'login' here for the 'auth' middleware to redirect to).
Route::get('/orders/{id}/delivery-report', DeliveryReportController::class)->name('orders.delivery-report');

// Public, no-login — reached from a WhatsApp link, so it must work for a
// guest with no session. Scoped to one substitute decision via its own
// one-shot token, not the order's access_key (see SubstituteApprovalController).
Route::get('/substitute-approval/{token}', [SubstituteApprovalController::class, 'show'])->name('substitute-approval.show');
Route::post('/substitute-approval/{token}', [SubstituteApprovalController::class, 'respond'])->name('substitute-approval.respond');

// Resized product/category/banner images, generated once and cached on
// disk from then on — see ImageThumbController's doc comment.
Route::get('/thumb/{width}/{path}', [ImageThumbController::class, 'show'])
    ->where('width', '[0-9]+')
    ->where('path', '.*');

// Public — registered as-is in Google Merchant Center's "feed URL" setting,
// no auth header Google's crawler could even send.
Route::get('/feed/google-merchant.xml', GoogleMerchantFeedController::class)
    ->name('feed.google-merchant');

Route::middleware('auth')->group(function () {
    Route::post('/push-subscribe', [PushSubscriptionController::class, 'store'])->name('push-subscribe.store');
    Route::delete('/push-subscribe', [PushSubscriptionController::class, 'destroy'])->name('push-subscribe.destroy');
});

// Unlike the single-order print/picking-sheet routes above (which need the
// specific numeric order id to view anything), this aggregates every ready
// order's name/phone/address on one screen — must not be guessable/public.
// Deliberately NOT wrapped in the 'auth' middleware group above: this app
// has no route named 'login', so that middleware's guest redirect 500s
// instead of redirecting (a pre-existing gap — those routes are only ever
// called via JS from inside an already-authenticated panel session, so it
// was never hit). Guarded directly in the controller instead.
Route::get('/orders/dispatch-sheet', DispatchSheetController::class)->name('orders.dispatch-sheet');
