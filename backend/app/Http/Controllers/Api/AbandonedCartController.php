<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AbandonedCart;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AbandonedCartController extends Controller
{
    // Save or update abandoned cart (upsert by phone)
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'         => 'nullable|string|max:120',
            'phone'        => 'required|string|max:20',
            'cart_items'   => 'required|array',
            'total'        => 'required|numeric|min:0',
        ]);

        AbandonedCart::updateOrCreate(
            ['phone' => $data['phone']],
            [
                'name'       => $data['name'] ?? '',
                'cart_items' => $data['cart_items'],
                'total'      => $data['total'],
            ]
        );

        return response()->json(['success' => true]);
    }

    // Delete abandoned cart when order is completed
    public function destroy(string $phone): JsonResponse
    {
        AbandonedCart::where('phone', $phone)->delete();

        return response()->json(['success' => true]);
    }
}
