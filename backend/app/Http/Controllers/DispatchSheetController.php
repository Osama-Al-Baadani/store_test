<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Order;
use Illuminate\Http\Response;

/**
 * A simple proximity sort from one reference point (the active branch) —
 * not real route optimization (real road distance, multiple drivers at
 * once). That's a bigger feature for later once there's real volume to
 * optimize against.
 */
class DispatchSheetController extends Controller
{
    public function __invoke(): Response
    {
        abort_unless(auth()->check(), 401);

        $branch = Branch::where('is_active', true)->first();

        $orders = Order::where('delivery_status', 'ready_for_dispatch')->get()
            ->map(function (Order $order) use ($branch) {
                $coords = $this->parseGps($order->gps_coordinates);
                $order->distance_km = ($branch && $coords) ? $branch->distanceKmTo($coords[0], $coords[1]) : null;
                return $order;
            })
            ->sortBy(fn (Order $o) => $o->distance_km ?? PHP_FLOAT_MAX)
            ->values();

        $html = view('orders.dispatch-sheet', compact('orders'))->render();

        return response($html)->header('Content-Type', 'text/html; charset=utf-8');
    }

    /** @return array{0:float,1:float}|null */
    private function parseGps(?string $gps): ?array
    {
        if (! $gps || ! str_contains($gps, ',')) {
            return null;
        }
        [$lat, $lng] = array_map('trim', explode(',', $gps, 2));
        return is_numeric($lat) && is_numeric($lng) ? [(float) $lat, (float) $lng] : null;
    }
}
