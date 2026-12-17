<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Variant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public const UK_POSTCODE_REGEX = '/^[A-Z]{1,2}\d[A-Z\d]? ?\d[A-Z]{2}$/i';

    public static function normalisePostcode(string $postcode): string
    {
        $s = strtoupper(preg_replace('/\s+/', '', trim($postcode)));

        return substr($s, 0, -3) . ' ' . substr($s, -3);
    }

    public function placeOrder(array $data): array
    {
        $data["idempotencyKey"] = hash("sha256", $data["idempotencyKey"]);
        $delivery = StoreSettingsService::get('delivery');
        $tax = StoreSettingsService::get('tax');

        return DB::transaction(function () use ($data, $delivery, $tax) {
            // Serialize allocation and the idempotency check in the same transaction.
            $counter = DB::table('order_number_counters')->where('id', 1);
            $last = (clone $counter)->lockForUpdate()->value('last_number');
            abort_if($last === null, 503);
            $existing = Order::where('idempotency_key', $data['idempotencyKey'])->first();
            if ($existing) {
                return [
                    'order' => $existing,
                    'number' => $existing->number,
                    'ref' => $existing->ref(),
                    'refDigits' => $existing->refDigits(),
                    'totalPence' => $existing->total_pence,
                    'repeat' => true,
                ];
            }

            $wanted = [];
            foreach ($data['items'] as $item) {
                $vid = (int) $item['variantId'];
                $wanted[$vid] = ($wanted[$vid] ?? 0) + (int) $item['quantity'];
            }

            $variants = Variant::with('product:id,title,status')
                ->whereIn('id', array_keys($wanted))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lines = [];
            foreach ($wanted as $vid => $qty) {
                $v = $variants->get($vid);
                if (!$v || !$v->enabled || !$v->product || $v->product->status !== 'ACTIVE') {
                    throw ValidationException::withMessages([
                        'items' => ['An item in your basket is no longer available. Please refresh the page and check your basket.'],
                    ]);
                }

                $name = $v->product->title . (preg_match('/^default/i', $v->title) ? '' : " ({$v->title})");

                if ($v->track_stock) {
                    if (!$v->allow_backorder && $v->stock < $qty) {
                        $left = max(0, (int) $v->stock);
                        $msg = $left > 0
                            ? "Only {$left} of “{$name}” left in stock."
                            : "“{$name}” is out of stock.";
                        throw ValidationException::withMessages(['items' => [$msg]]);
                    }
                    $v->decrement('stock', $qty);
                }

                $lines[] = [
                    'variant' => $v,
                    'qty' => $qty,
                    'name' => $name,
                ];
            }

            $subtotal = array_reduce($lines, fn ($acc, $l) => $acc + ($l['variant']->price_pence * $l['qty']), 0);
            $totals = StoreSettingsService::totals($subtotal, $delivery, $tax);

            $email = strtolower(trim($data['email']));
            $fullName = trim($data['name']);
            $parts = preg_split('/\s+/', $fullName, 2);
            $firstName = $parts[0] ?? $fullName;
            $lastName = $parts[1] ?? null;
            $phone = trim((string) ($data['phone'] ?? ''));

            $key = config("app.customer_index_key");
            abort_unless(is_string($key) && strlen($key) >= 32, 503);
            $index = hash_hmac("sha256", $email, $key);
            $customer = Customer::firstOrCreate(["email" => $index], [
                "identity_ciphertext" => encrypt(compact("email", "firstName", "lastName", "phone")),
                "marketing_opt_in" => !empty($data["marketingOptIn"]),
            ]);

            $ship = [
                "method" => $delivery["label"] ?? null,
                'name' => $fullName,
                'phone' => $phone,
                'line1' => trim($data['shipping']['line1']),
                'line2' => trim((string) ($data['shipping']['line2'] ?? '')),
                'city' => trim($data['shipping']['city']),
                'county' => trim((string) ($data['shipping']['county'] ?? '')),
                'postcode' => self::normalisePostcode($data['shipping']['postcode']),
                'country' => 'GB',
            ];


            $nextNumber = (int) $last + 1;
            $counter->update(['last_number' => $nextNumber]);

            $order = Order::create([
                'number' => $nextNumber,
                'customer_id' => $customer->id,
                'email' => $index,
                'status' => 'PENDING',
                'payment_status' => 'UNPAID',
                'fulfilment' => 'UNFULFILLED',
                'subtotal_pence' => $subtotal,
                'delivery_pence' => $totals['delivery'],
                'tax_pence' => $totals['tax'],
                'total_pence' => $totals['total'],
                'shipping_address' => ["v" => 1, "sealed" => encrypt($ship + compact("email"))],
                'billing_address' => null,
                'idempotency_key' => $data['idempotencyKey'],
            ]);

            foreach ($lines as $l) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'variant_id' => $l['variant']->id,
                    'title' => $l['name'],
                    'sku' => $l['variant']->sku ?? '',
                    'price_pence' => $l['variant']->price_pence,
                    'quantity' => $l['qty'],
                ]);

                if ($l['variant']->track_stock) {
                    InventoryMovement::create([
                        'variant_id' => $l['variant']->id,
                        'delta' => -$l['qty'],
                        'reason' => 'ORDER_PLACED',
                        'order_id' => $order->id,
                        'note' => 'Order ' . $order->ref(),
                    ]);
                }
            }

            OrderEvent::create([
                'order_id' => $order->id,
                'type' => 'ORDER_PLACED',
                'message' => 'Order placed on the storefront.',
            ]);

            return [
                'order' => $order,
                'number' => $order->number,
                'ref' => $order->ref(),
                'refDigits' => $order->refDigits(),
                'totalPence' => $order->total_pence,
                'repeat' => false,
            ];
        }, 3);
    }
}
