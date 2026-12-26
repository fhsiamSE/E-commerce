<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Order;
use App\Models\User;
use App\Models\Review;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        /*
        |--------------------------------------------------------------------------
        | BASIC STATISTICS
        |--------------------------------------------------------------------------
        */

        $totalProducts = Product::count();

        $totalUsers = User::count();

        $totalReviews = Review::count();

        $totalOrders = Order::count();


        /*
        |--------------------------------------------------------------------------
        | PRODUCT STATISTICS
        |--------------------------------------------------------------------------
        */

        $lowStockProducts = Product::where('stock', '>', 0)
            ->where('stock', '<=', 5)
            ->count();

        $outOfStockProducts = Product::where('stock', 0)
            ->count();


        /*
        |--------------------------------------------------------------------------
        | ORDER STATISTICS
        |--------------------------------------------------------------------------
        |
        | These assume your orders table has a "status" column.
        |
        */

        $pendingOrders = Order::where('status', 'pending')->count();

        $completedOrders = Order::where('status', 'completed')->count();

        $cancelledOrders = Order::where('status', 'cancelled')->count();


        /*
        |--------------------------------------------------------------------------
        | RECENT ORDERS
        |--------------------------------------------------------------------------
        */

        $recentOrders = Order::with('user')
            ->latest()
            ->take(5)
            ->get();

        $salesYear = now()->year;
        $salesPeriodStart = now()->startOfYear();
        $salesPeriodEnd = $salesPeriodStart->copy()->addYear();

        $deliveredOrdersByMonth = Order::query()
            ->select(['id', 'created_at', 'total'])
            ->withSum('items', 'quantity')
            ->where('status', 'delivered')
            ->where('created_at', '>=', $salesPeriodStart)
            ->where('created_at', '<', $salesPeriodEnd)
            ->get()
            ->groupBy(fn (Order $order) => $order->created_at->format('Y-m'));

        $monthlySales = collect(range(0, 11))
            ->map(function (int $offset) use ($salesPeriodStart, $deliveredOrdersByMonth) {
                $month = $salesPeriodStart->copy()->addMonths($offset);
                $monthKey = $month->format('Y-m');
                $orders = $deliveredOrdersByMonth->get($monthKey, collect());

                return [
                    'month' => $monthKey,
                    'label' => $month->format('M'),
                    'revenue' => (float) $orders->sum('total'),
                    'order_count' => $orders->count(),
                    'units_sold' => (int) $orders->sum('items_sum_quantity'),
                ];
            })
            ->values();


        /*
        |--------------------------------------------------------------------------
        | RESPONSE
        |--------------------------------------------------------------------------
        */

        return response()->json([
            'success' => true,

            'data' => [

                'statistics' => [

                    'total_products' => $totalProducts,

                    'total_users' => $totalUsers,

                    'total_reviews' => $totalReviews,

                    'total_orders' => $totalOrders,

                    'pending_orders' => $pendingOrders,

                    'completed_orders' => $completedOrders,

                    'cancelled_orders' => $cancelledOrders,

                    'low_stock_products' => $lowStockProducts,

                    'out_of_stock_products' => $outOfStockProducts,

                ],

                'recent_orders' => $recentOrders,

                'monthly_sales' => $monthlySales,
                'sales_year' => $salesYear,

            ],
        ]);
    }
}

