<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\Variant;
use App\Services\StoreSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OrdersController extends Controller
{
    public const STATUS_LABEL = [
        'PENDING' => 'Pending',
        'CONFIRMED' => 'Confirmed',
        'PROCESSING' => 'Processing',
        'DISPATCHED' => 'Dispatched',
        'DELIVERED' => 'Delivered',
        'CANCELLED' => 'Cancelled',
        'REFUNDED' => 'Refunded',
    ];

    public const PAY_LABEL = [
        'UNPAID' => 'Unpaid',
        'PAID' => 'Paid',
        'PARTIALLY_REFUNDED' => 'Part refunded',
        'REFUNDED' => 'Refunded',
        'FAILED' => 'Failed',
    ];

    public const FUL_LABEL = [
        'UNFULFILLED' => 'Unfulfilled',
        'FULFILLED' => 'Fulfilled',
    ];

    public const NEXT_STATUS = [
        'PENDING' => ['CONFIRMED', 'PROCESSING'],
        'CONFIRMED' => ['PROCESSING', 'DISPATCHED'],
        'PROCESSING' => ['DISPATCHED'],
        'DISPATCHED' => ['DELIVERED'],
        'DELIVERED' => [],
        'CANCELLED' => [],
        'REFUNDED' => [],
    ];

    public const CAN_CANCEL = ['PENDING', 'CONFIRMED', 'PROCESSING'];
    public const CAN_REFUND = ['CONFIRMED', 'PROCESSING', 'DISPATCHED', 'DELIVERED'];
    public const TERMINAL = ['CANCELLED', 'REFUNDED'];

    public function index()
    {
        $orders = Order::latest()->paginate(30, ['id', 'number', 'status', 'payment_status', 'total_pence']);

        return view('admin.orders.index', compact('orders'));
    }

    public function show(Order $order)
    {
        $actor = Auth::guard('admin')->user();
        abort_unless($actor?->active && $actor->canManageMoney(), 403);
        $snapshot = $order->shipping_address;
        $outcome = 'failed';
        try {
            if (array_key_exists('v', $snapshot) || isset($snapshot['sealed'])) {
                abort_unless(($snapshot['v'] ?? null) === 1 && is_string($snapshot['sealed'] ?? null), 503);
                $data = decrypt($snapshot['sealed']);
            } else {
                abort_unless(isset($snapshot['line1']), 503);
                $data = $snapshot + ['email' => $order->email];
            }
            $money = fn ($p) => '£'.number_format($p / 100, 2);
            $sections = [
                'Order Summary' => [
                    'Order ID' => $order->id, 'Reference' => $order->ref(), 'Status' => $order->status,
                    'Payment status' => $order->payment_status, 'Currency' => 'GBP',
                    'Subtotal' => $money($order->subtotal_pence), 'Discount' => $money($order->discount_pence),
                    'Tax' => $money($order->tax_pence), 'Delivery charge' => $money($order->delivery_pence),
                    'Total' => $money($order->total_pence), 'Created' => $order->created_at,
                    'Cancelled' => $order->cancelled_at,
                ],
                'Customer Information' => [
                    'Customer ID' => $order->customer_id, 'Checkout' => 'Guest', 'Name' => $data['name'] ?? null,
                    'Email' => $data['email'] ?? null, 'Phone' => $data['phone'] ?? null,
                ],
                'Delivery Address' => [
                    'Recipient' => $data['name'] ?? null, 'Address line 1' => $data['line1'] ?? null,
                    'Address line 2' => $data['line2'] ?? null, 'City' => $data['city'] ?? null,
                    'County' => $data['county'] ?? null, 'Postcode' => $data['postcode'] ?? null,
                    'Country' => $data['country'] ?? null,
                ],
                'Shipping' => [
                    "Method" => $data["method"] ?? null,
                    'Status' => $order->fulfilment, 'Carrier' => $order->carrier,
                    'Tracking number' => $order->tracking_number, 'Fulfilled' => $order->fulfilled_at,
                ],
                'Payment Method' => ['Method' => null, 'Paid at' => $order->paid_at],
            ];
            foreach ($order->payments()->get(['id', 'provider', 'provider_ref', 'status', 'amount_pence']) as $payment) {
                $sections['Transaction #'.$payment->id] = [
                    'Provider' => $payment->provider, 'Provider reference' => $payment->provider_ref,
                    'Status' => $payment->status, 'Amount' => $money($payment->amount_pence),
                ];
            }
            $items = $order->items()->get(['title', 'quantity', 'price_pence']);
            $outcome = 'success';

            return view('admin.orders.show', compact('sections', 'items', 'money') + [
                'order' => (object) $order->only(['id','status','payment_status','fulfilment','carrier','tracking_number']),
            'canMoney' => $actor->canManageMoney(),
            'statusLabels' => self::STATUS_LABEL,
            'payLabels' => self::PAY_LABEL,
            'fulLabels' => self::FUL_LABEL,
            'nextStatuses' => self::NEXT_STATUS[$order->status] ?? [],
            'canCancel' => in_array($order->status, self::CAN_CANCEL, true),
            'canRefund' => in_array($order->status, self::CAN_REFUND, true) && $order->payment_status === 'PAID',
            'closed' => in_array($order->status, self::TERMINAL, true),
            ]);
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            abort(503, 'Order details unavailable');
        } finally {
            logger()->info('order.sensitive_details.view', [
                'actor_id' => $actor->id, 'order_id' => $order->id, 'outcome' => $outcome,
                'request_id' => (string) \Illuminate\Support\Str::uuid(), 'timestamp' => now()->toISOString(),
            ]);
        }
    }

    public function action(Request $request, Order $order)
    {
        $user = Auth::guard('admin')->user();
        $action = (string) $request->input('action');

        if (in_array($action, ['mark_unpaid', 'refund'], true) && !$user->canManageMoney()) {
            return $this->actionError($request, 'Only an owner or admin can perform that action.', 403);
        }

        try {
            $message = DB::transaction(function () use ($request, $order, $user, $action) {
                $o = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();
                $closed = in_array($o->status, self::TERMINAL, true);

                if ($closed && $action !== 'add_note') {
                    abort(409, 'This order is ' . strtolower(self::STATUS_LABEL[$o->status]) . ' and can only be given notes.');
                }

                $ev = fn (string $type, string $msg) => OrderEvent::create([
                    'order_id' => $o->id,
                    'actor_id' => $user->id,
                    'type' => $type,
                    'message' => $msg,
                ]);

                switch ($action) {
                    case 'set_status':
                        $to = (string) $request->input('status');
                        $allowed = self::NEXT_STATUS[$o->status] ?? [];
                        if (!in_array($to, $allowed, true)) {
                            abort(409, 'Invalid status transition.');
                        }
                        $ful = in_array($to, ['DISPATCHED', 'DELIVERED'], true);
                        $updates = ['status' => $to];
                        if ($ful && $o->fulfilment !== 'FULFILLED') {
                            $updates['fulfilment'] = 'FULFILLED';
                            $updates['fulfilled_at'] = now();
                        }
                        $oldLabel = self::STATUS_LABEL[$o->status];
                        $o->update($updates);
                        $ev('STATUS_CHANGED', "Status changed from {$oldLabel} to " . self::STATUS_LABEL[$to] . '.');
                        return 'Status updated.';

                    case 'mark_paid':
                        if ($o->payment_status === 'PAID') {
                            abort(409, 'This order is already marked as paid.');
                        }
                        Payment::create([
                            'order_id' => $o->id,
                            'provider' => 'manual',
                            'status' => 'PAID',
                            'amount_pence' => $o->total_pence,
                            'test_mode' => false,
                        ]);
                        $updates = ['payment_status' => 'PAID', 'paid_at' => now()];
                        if ($o->status === 'PENDING') {
                            $updates['status'] = 'CONFIRMED';
                        }
                        $o->update($updates);
                        $ev('PAYMENT_MARKED_PAID', 'Marked as paid by an admin.' . (isset($updates['status']) ? ' Order confirmed.' : ''));
                        return 'Marked as paid.';

                    case 'mark_unpaid':
                        if ($o->payment_status !== 'PAID') {
                            abort(409, 'Only paid orders can be marked as unpaid.');
                        }
                        Payment::where('order_id', $o->id)->where('status', 'PAID')->update(['status' => 'UNPAID']);
                        $o->update(['payment_status' => 'UNPAID', 'paid_at' => null]);
                        $ev('PAYMENT_MARKED_UNPAID', 'Marked as unpaid by an admin.');
                        return 'Marked as unpaid.';

                    case 'mark_fulfilled':
                    case 'mark_unfulfilled':
                        $to = $action === 'mark_fulfilled' ? 'FULFILLED' : 'UNFULFILLED';
                        if ($o->fulfilment === $to) {
                            abort(409, 'Order is already ' . strtolower($to) . '.');
                        }
                        $o->update([
                            'fulfilment' => $to,
                            'fulfilled_at' => $to === 'FULFILLED' ? now() : null,
                        ]);
                        $ev('FULFILMENT_CHANGED', 'Marked as ' . strtolower($to) . '.');
                        return 'Fulfilment updated.';

                    case 'cancel':
                        if (!in_array($o->status, self::CAN_CANCEL, true)) {
                            abort(409, "Only orders that haven't been dispatched can be cancelled.");
                        }
                        $units = $this->restockOrder($o, 'ORDER_CANCELLED', "Order {$o->ref()} cancelled");
                        $o->update(['status' => 'CANCELLED', 'cancelled_at' => now()]);
                        $ev('ORDER_CANCELLED', "Order cancelled. {$units} unit" . ($units === 1 ? '' : 's') . ' returned to stock.');
                        return 'Order cancelled.';

                    case 'refund':
                        if (!in_array($o->status, self::CAN_REFUND, true) || $o->payment_status !== 'PAID') {
                            abort(409, 'This order cannot be refunded in its current state.');
                        }
                        Payment::create([
                            'order_id' => $o->id,
                            'provider' => 'manual',
                            'status' => 'REFUNDED',
                            'amount_pence' => $o->total_pence,
                            'test_mode' => false,
                        ]);
                        $restock = filter_var($request->input('restock', false), FILTER_VALIDATE_BOOLEAN);
                        $units = $restock ? $this->restockOrder($o, 'ORDER_REFUNDED', "Order {$o->ref()} refunded") : 0;
                        $o->update(['status' => 'REFUNDED', 'payment_status' => 'REFUNDED']);
                        $ev('ORDER_REFUNDED', 'Marked as refunded.' . ($restock ? " {$units} unit(s) returned to stock." : ' Stock was not changed.'));
                        return 'Order marked as refunded.';

                    case 'set_tracking':
                        $carrier = trim((string) $request->input('carrier', ''));
                        $tracking = trim((string) $request->input('trackingNumber', ''));
                        $o->update([
                            'carrier' => $carrier !== '' ? mb_substr($carrier, 0, 60) : null,
                            'tracking_number' => $tracking !== '' ? mb_substr($tracking, 0, 80) : null,
                        ]);
                        $ev('TRACKING_UPDATED', $tracking !== '' ? "Tracking set: " . trim("{$carrier} {$tracking}") . '.' : 'Tracking removed.');
                        return 'Tracking saved.';

                    case 'add_note':
                        $note = trim((string) $request->input('note', ''));
                        if ($note === '') {
                            abort(422, 'Write a note first.');
                        }
                        $ev('NOTE_ADDED', mb_substr($note, 0, 2000));
                        return 'Note added.';

                    default:
                        abort(422, 'Unknown action.');
                }
            });

            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'message' => $message]);
            }

            return back()->with('toast', $message);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $this->actionError($request, $e->getMessage(), $e->getStatusCode());
        }
    }

    private function restockOrder(Order $order, string $reason, string $note): int
    {
        $sums = InventoryMovement::where('order_id', $order->id)
            ->select('variant_id', DB::raw('SUM(delta) as net'))
            ->groupBy('variant_id')
            ->get();

        $units = 0;
        foreach ($sums as $row) {
            $held = -(int) $row->net;
            if ($held <= 0) {
                continue;
            }
            Variant::where('id', $row->variant_id)->increment('stock', $held);
            InventoryMovement::create([
                'variant_id' => $row->variant_id,
                'delta' => $held,
                'reason' => $reason,
                'order_id' => $order->id,
                'note' => $note,
            ]);
            $units += $held;
        }

        return $units;
    }

    private function actionError(Request $request, string $msg, int $status)
    {
        if ($request->expectsJson()) {
            return response()->json(['error' => $msg], $status);
        }

        return back()->with('toast_err', $msg);
    }
}
