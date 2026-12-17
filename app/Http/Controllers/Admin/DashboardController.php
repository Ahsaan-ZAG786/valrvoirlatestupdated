<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Variant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public const RANGES = [
        '7d' => 'Last 7 days',
        '30d' => 'Last 30 days',
        '90d' => 'Last 90 days',
        'today' => 'Today',
    ];

    public function index(Request $request)
    {
        $rangeKey = $request->query('range', '30d');
        $fromStr = $request->query('from');
        $toStr = $request->query('to');

        $end = Carbon::now('UTC')->endOfDay();
        $days = match ($rangeKey) {
            '7d' => 7,
            '90d' => 90,
            'today' => 1,
            default => 30,
        };
        if (!isset(self::RANGES[$rangeKey])) {
            $rangeKey = '30d';
        }
        $start = $end->copy()->subDays($days - 1)->startOfDay();

        if ($fromStr && $toStr && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromStr) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toStr)) {
            $parsedFrom = Carbon::createFromFormat('Y-m-d', $fromStr, 'UTC')->startOfDay();
            $parsedTo = Carbon::createFromFormat('Y-m-d', $toStr, 'UTC')->endOfDay();
            if ($parsedFrom->lte($parsedTo)) {
                $start = $parsedFrom;
                $end = $parsedTo;
                $days = min(366, max(1, (int) $start->diffInDays($end) + 1));
            }
        }

        $liveQuery = Order::whereBetween('created_at', [$start, $end])
            ->whereNotIn('status', ['CANCELLED', 'REFUNDED']);

        $salesPence = (int) (clone $liveQuery)->sum('total_pence');
        $ordersCount = (clone $liveQuery)->count();

        $byStatus = Order::whereBetween('created_at', [$start, $end])
            ->select('status', DB::raw('COUNT(*) as cnt'))
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $pending = (int) ($byStatus['PENDING'] ?? 0);
        $processing = (int) (($byStatus['CONFIRMED'] ?? 0) + ($byStatus['PROCESSING'] ?? 0) + ($byStatus['DISPATCHED'] ?? 0));
        $completed = (int) ($byStatus['DELIVERED'] ?? 0);
        $cancelled = (int) ($byStatus['CANCELLED'] ?? 0);

        $productsCount = Product::count();
        $lowStockCount = Variant::where('track_stock', true)
            ->whereColumn('stock', '<=', 'low_stock_at')
            ->count();

        $recentOrders = Order::orderByDesc('created_at')->limit(8)->get();

        $bestSelling = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.created_at', [$start, $end])
            ->whereNotIn('orders.status', ['CANCELLED', 'REFUNDED'])
            ->select(
                'order_items.title',
                'order_items.sku',
                DB::raw('SUM(order_items.quantity) as qty'),
                DB::raw('SUM(order_items.price_pence * order_items.quantity) as revenue')
            )
            ->groupBy('order_items.title', 'order_items.sku')
            ->orderByDesc('qty')
            ->limit(5)
            ->get();

        $dailyRows = Order::whereBetween('created_at', [$start, $end])
            ->whereNotIn('status', ['CANCELLED', 'REFUNDED'])
            ->select(DB::raw('DATE(created_at) as day'), DB::raw('SUM(total_pence) as total'))
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day');

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $start->copy()->addDays($i)->format('Y-m-d');
            $series[] = [
                'day' => $d,
                'pence' => (int) ($dailyRows[$d] ?? 0),
            ];
        }

        $customers = Customer::withCount('orders')
            ->orderByDesc('created_at')
            ->limit(6)
            ->get();


        return view('admin.overview', [
            'ranges' => self::RANGES,
            'rangeKey' => $rangeKey,
            'from' => $fromStr,
            'to' => $toStr,
            'salesPence' => $salesPence,
            'ordersCount' => $ordersCount,
            'pending' => $pending,
            'processing' => $processing,
            'completed' => $completed,
            'cancelled' => $cancelled,
            'productsCount' => $productsCount,
            'lowStockCount' => $lowStockCount,
            'recentOrders' => $recentOrders,
            'bestSelling' => $bestSelling,
            'series' => $series,
            'customers' => $customers,
        ]);
    }
}
