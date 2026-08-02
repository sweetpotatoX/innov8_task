<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Shipment;
use App\Support\DashboardCache;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $data = DashboardCache::remember(function () {
            // Eager load inventory and active reservations for the product
            $products = Product::with(['inventories.warehouse', 'reservations' => function ($query) {
                $query->where('status', 'active')->with(['order', 'warehouse']);
            }])->get();

            // Let's also fetch a quick summary for KPI cards
            $totalProducts = Product::count();
            
            $activeReservationsCount = Reservation::where('status', 'active')->count();

            // Calculate low stock alerts (any inventory record with < 50 available)
            $lowStockCount = 0;
            foreach ($products as $product) {
                foreach ($product->inventories as $inv) {
                    $available = $inv->total_quantity - $inv->reserved_quantity;
                    if ($available < 50 && $available >= 0) {
                        $lowStockCount++;
                    }
                }
            }

            $shipments = Shipment::with('order')->orderBy('created_at', 'desc')->get();

            return [
                'products' => $products->toArray(),
                'shipments' => $shipments->toArray(),
                'kpis' => [
                    'total_products' => $totalProducts,
                    'active_reservations' => $activeReservationsCount,
                    'low_stock_alerts' => $lowStockCount
                ]
            ];
        });

        return response()->json($data);
    }
}
