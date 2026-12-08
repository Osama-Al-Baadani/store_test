<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Order;
use Illuminate\Http\Response;

class PrintOrderController extends Controller
{
    public function __invoke(int $id): Response
    {
        $order    = Order::findOrFail($id);
        $settings = AppSetting::current();
        $html     = view('orders.print', compact('order', 'settings'))->render();

        return response($html)->header('Content-Type', 'text/html; charset=utf-8');
    }
}
