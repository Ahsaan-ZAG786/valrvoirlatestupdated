<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Variant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $query = Variant::with('product:id,title,status')
            ->join('products', 'products.id', '=', 'variants.product_id')
            ->select('variants.*')
            ->orderBy('products.title')
            ->orderBy('variants.position');

        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($q) {
                $sub->where('variants.sku', 'like', "%{$q}%")
                    ->orWhere('variants.barcode', 'like', "%{$q}%")
                    ->orWhere('variants.title', 'like', "%{$q}%")
                    ->orWhere('products.title', 'like', "%{$q}%");
            });
        }

        if ($state = $request->query('state')) {
            if ($state === 'out') {
                $query->where('variants.track_stock', true)->where('variants.stock', '<=', 0);
            } elseif ($state === 'low') {
                $query->where('variants.track_stock', true)->where('variants.stock', '>', 0)->whereColumn('variants.stock', '<=', 'variants.low_stock_at');
            } elseif ($state === 'in') {
                $query->where(fn ($sub) => $sub->where('variants.track_stock', false)->orWhere('variants.stock', '>', 0));
            }
        }

        $variants = $query->paginate(25)->withQueryString();

        return view('admin.inventory.index', [
            'variants' => $variants,
            'filtered' => filled($request->query('q')) || filled($request->query('state')),
        ]);
    }

    public function adjust(Request $request): JsonResponse
    {
        $data = $request->validate([
            'variantId' => ['required', 'integer'],
            'mode' => ['required', 'in:set,add'],
            'quantity' => ['required', 'integer', 'min:-1000000', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        return DB::transaction(function () use ($data) {
            $v = Variant::where('id', $data['variantId'])->lockForUpdate()->first();
            if (!$v) {
                return response()->json(['error' => 'Variant not found.'], 404);
            }
            if (!$v->track_stock) {
                return response()->json(['error' => 'Inventory tracking is switched off for this product.'], 409);
            }

            $next = $data['mode'] === 'set' ? $data['quantity'] : $v->stock + $data['quantity'];
            if ($next < 0) {
                return response()->json(['error' => "Stock can't go below zero."], 422);
            }
            if ($next === $v->stock) {
                return response()->json(['stock' => $next, 'delta' => 0]);
            }

            $delta = $next - $v->stock;
            $v->update(['stock' => $next]);
            InventoryMovement::create([
                'variant_id' => $v->id,
                'delta' => $delta,
                'reason' => 'MANUAL_ADJUSTMENT',
                'note' => trim((string) ($data['note'] ?? '')) ?: 'Manual adjustment',
            ]);

            return response()->json(['stock' => $next, 'delta' => $delta]);
        });
    }

    public function history(Request $request): JsonResponse
    {
        $variantId = (int) $request->query('variantId');
        $moves = InventoryMovement::where('variant_id', $variantId)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $orders = Order::whereIn('id', $moves->pluck('order_id')->filter()->all())->get()->keyBy('id');

        return response()->json($moves->map(fn ($m) => [
            'id' => (string) $m->id,
            'at' => $m->created_at?->toIso8601String(),
            'delta' => $m->delta,
            'reason' => $m->reason,
            'note' => $m->note ?? '',
            'order' => ($m->order_id && $orders->has($m->order_id)) ? $orders->get($m->order_id)->ref() : null,
        ]));
    }

    public function export()
    {
        $variants = Variant::with('product:id,title,status')
            ->join('products', 'products.id', '=', 'variants.product_id')
            ->select('variants.*')
            ->orderBy('products.title')
            ->orderBy('variants.position')
            ->get();

        return response()->streamDownload(function () use ($variants) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Product', 'Variant', 'SKU', 'Barcode', 'Product status', 'Tracked', 'Stock', 'Low-stock threshold', 'State']);
            foreach ($variants as $v) {
                $state = !$v->track_stock ? 'untracked' : ($v->stock <= 0 ? 'out' : ($v->stock <= $v->low_stock_at ? 'low' : 'in'));
                fputcsv($out, [
                    $v->product->title ?? '',
                    $v->title,
                    $v->sku ?? '',
                    $v->barcode ?? '',
                    $v->product->status ?? '',
                    $v->track_stock ? 'yes' : 'no',
                    $v->stock,
                    $v->low_stock_at,
                    $state,
                ]);
            }
            fclose($out);
        }, 'valevoir-inventory.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
