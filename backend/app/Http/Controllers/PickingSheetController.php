<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use Illuminate\Http\Response;

class PickingSheetController extends Controller
{
    public function __invoke(int $id): Response
    {
        $order = Order::findOrFail($id);
        OrderFulfillmentItem::seedForOrder($order);
        $order->load('fulfillmentItems.product', 'fulfillmentItems.substitutes.substituteProduct');

        // original_total/price_difference live on the Order model itself
        // now (Order::getOriginalTotalAttribute()/getPriceDifferenceAttribute())
        // so the admin Orders list/view can show the same numbers without
        // re-deriving them a second time.
        $html = view('orders.picking-sheet', [
            'order' => $order,
            'originalTotal' => $order->original_total,
            'difference' => $order->price_difference,
        ])->render();

        return response($html)->header('Content-Type', 'text/html; charset=utf-8');
    }
}
