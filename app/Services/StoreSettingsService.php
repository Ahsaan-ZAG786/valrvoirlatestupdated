<?php

namespace App\Services;

use App\Models\StoreSetting;

class StoreSettingsService
{
    public const DEFAULTS = [
        'store' => [
            'name' => 'VALEVOIR',
            'email' => '',
            'phone' => '',
            'addressLines' => [],
            'taxNumber' => '',
        ],
        'delivery' => [
            'label' => 'UK delivery',
            'flatPence' => 495,
            'freeOverPence' => 7500,
        ],
        'tax' => [
            'enabled' => false,
            'label' => 'VAT',
            'ratePercent' => 0,
            'pricesIncludeTax' => true,
        ],
        'payment' => [
            "instructions" => "Order received. No payment has been taken.",
        ],
    ];

    public static function get(string $key): array
    {
        $default = self::DEFAULTS[$key] ?? [];
        $row = StoreSetting::find($key);

        if (!$row || !is_array($row->value)) {
            return $default;
        }

        return array_merge($default, $row->value);
    }

    public static function set(string $key, array $value): array
    {
        StoreSetting::updateOrCreate(['key' => $key], ['value' => $value]);

        return self::get($key);
    }

    public static function totals(int $subtotalPence, array $delivery, array $tax): array
    {
        $freeOver = $delivery['freeOverPence'] ?? null;
        $del = ($freeOver !== null && $subtotalPence >= (int) $freeOver) ? 0 : (int) ($delivery['flatPence'] ?? 0);
        $base = $subtotalPence + $del;
        $rate = !empty($tax['enabled']) ? (float) ($tax['ratePercent'] ?? 0) : 0.0;
        $inc = !empty($tax['pricesIncludeTax']);

        $taxPence = $rate > 0
            ? (int) round($inc ? ($base * $rate) / (100 + $rate) : ($base * $rate) / 100)
            : 0;

        return [
            'delivery' => $del,
            'tax' => $taxPence,
            'total' => $base + ($rate > 0 && !$inc ? $taxPence : 0),
        ];
    }

    public static function gbp(int $pence): string
    {
        return '£' . number_format($pence / 100, 2);
    }
}
