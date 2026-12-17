<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Variant;
use App\Services\StoreSettingsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public const COLLECTIONS = [
        ['tiered', 'Tiered (Tower) Heated Airers', 'Multi-tier rails for bigger family loads.'],
        ['winged', 'Winged (Foldable) Heated Airers', 'Lightweight, foldable and budget-friendly.'],
        ['slimline', 'Compact / Slimline Airers', 'Small footprint for flats and one or two people.'],
        ['pods', 'Heated Drying Pods', 'A cover with warm air circulating around hung clothes.'],
        ['conversion', 'Pod Conversion Kits', 'Turn an ordinary clothes horse into a heated drying space.'],
        ['accessories', 'Airer Covers & Accessories', 'Covers and extras to get more from a heated airer.'],
        ['compressor', 'Compressor Dehumidifiers', 'The most common type in UK homes, best in heated rooms.'],
        ['desiccant', 'Desiccant Dehumidifiers', 'Built for cold rooms, garages and conservatories.'],
        ['mini', 'Mini / Peltier Dehumidifiers', 'Small, quiet units for bedrooms and light damp.'],
        ['traps', 'Moisture Traps / Absorber Bags', 'Low-cost moisture control for wardrobes, windowsills and small rooms.'],
    ];

    public const DEMOS = [
        ['handle' => 'demo-three-tier-heated-airer', 'title' => 'Demo Three-Tier Heated Airer', 'col' => 'tiered', 'type' => 'Heated airer', 'price' => 14900, 'was' => 18900, 'stock' => 12, 'opts' => ['Colour', ['Silver', 'White']]],
        ['handle' => 'demo-winged-heated-airer', 'title' => 'Demo Winged Heated Airer', 'col' => 'winged', 'type' => 'Heated airer', 'price' => 4900, 'was' => 6000, 'stock' => 25],
        ['handle' => 'demo-slimline-heated-airer', 'title' => 'Demo Slimline Heated Airer', 'col' => 'slimline', 'type' => 'Heated airer', 'price' => 5900, 'stock' => 8],
        ['handle' => 'demo-heated-drying-pod', 'title' => 'Demo Heated Drying Pod', 'col' => 'pods', 'type' => 'Drying pod', 'price' => 7900, 'was' => 9900, 'stock' => 2],
        ['handle' => 'demo-pod-conversion-kit', 'title' => 'Demo Pod Conversion Kit', 'col' => 'conversion', 'type' => 'Conversion kit', 'price' => 5900, 'stock' => 0],
        ['handle' => 'demo-airer-cover', 'title' => 'Demo Airer Cover', 'col' => 'accessories', 'type' => 'Accessory', 'price' => 4500, 'stock' => 30, 'opts' => ['Size', ['Standard', 'Large']]],
        ['handle' => 'demo-compressor-dehumidifier', 'title' => 'Demo Compressor Dehumidifier', 'col' => 'compressor', 'type' => 'Dehumidifier', 'price' => 18900, 'was' => 22900, 'stock' => 6, 'opts' => ['Capacity', ['12L', '20L']]],
        ['handle' => 'demo-desiccant-dehumidifier', 'title' => 'Demo Desiccant Dehumidifier', 'col' => 'desiccant', 'type' => 'Dehumidifier', 'price' => 19900, 'stock' => 5],
        ['handle' => 'demo-mini-dehumidifier', 'title' => 'Demo Mini Dehumidifier', 'col' => 'mini', 'type' => 'Dehumidifier', 'price' => 3900, 'stock' => 15],
        ['handle' => 'demo-moisture-trap', 'title' => 'Demo Moisture Trap', 'col' => 'traps', 'type' => 'Moisture trap', 'price' => 1200, 'stock' => 80, 'opts' => ['Pack', ['Single', 'Pack of 3']]],
        ['handle' => 'demo-unfinished-draft-product', 'title' => 'Demo Draft Product (hidden)', 'col' => 'tiered', 'status' => 'DRAFT', 'type' => 'Heated airer', 'price' => 9900, 'stock' => 3],
        ['handle' => 'demo-archived-product', 'title' => 'Demo Archived Product (hidden)', 'col' => 'winged', 'status' => 'ARCHIVED', 'type' => 'Heated airer', 'price' => 3900, 'stock' => 1],
    ];

    public function run(): void
    {

        // Owner Admin Account
        $email = env("ADMIN_SEED_EMAIL");
        $password = env("ADMIN_SEED_PASSWORD");
        if (!$email || !$password) { throw new \RuntimeException("Admin setup required"); }

        AdminUser::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Owner',
                'password' => Hash::make($password),
                'role' => 'OWNER',
                'active' => true,
            ]
        );

        // Default Store Settings
        foreach (StoreSettingsService::DEFAULTS as $key => $val) {
            if (!\App\Models\StoreSetting::find($key)) {
                StoreSettingsService::set($key, $val);
            }
        }

        // 10 VALEVOIR Collections
        $colsByHandle = [];
        foreach (self::COLLECTIONS as $i => [$handle, $title, $description]) {
            $col = Collection::firstOrCreate(
                ['handle' => $handle],
                [
                    'title' => $title,
                    'description' => $description,
                    'position' => $i,
                    'status' => 'PUBLISHED',
                ]
            );
            $colsByHandle[$handle] = $col;
        }

        // Demo Products
        foreach (self::DEMOS as $k => $d) {
            if (Product::where('handle', $d['handle'])->exists()) {
                continue;
            }

            $opts = $d['opts'] ?? null;
            $combos = $opts
                ? array_map(fn ($v) => ['title' => $v, 'option_values' => [$opts[0] => $v]], $opts[1])
                : [['title' => 'Default', 'option_values' => []]];

            $product = Product::create([
                'handle' => $d['handle'],
                'title' => $d['title'],
                'status' => $d['status'] ?? 'ACTIVE',
                'vendor' => 'VALEVOIR demo',
                'product_type' => $d['type'],
                'tags' => ['demo'],
                'description' => '<p>Demonstration product. Replace this with your own product details. It is not real inventory.</p>',
                'options' => $opts ? [['name' => $opts[0], 'values' => $opts[1]]] : [],
            ]);

            if (isset($colsByHandle[$d['col']])) {
                $product->collections()->attach($colsByHandle[$d['col']]->id, ['position' => 0]);
            }

            foreach ($combos as $i => $combo) {
                $sku = 'DEMO-' . strtoupper($d['col']) . '-' . ($k + 1) . (count($combos) > 1 ? '-' . ($i + 1) : '');
                Variant::create([
                    'product_id' => $product->id,
                    'title' => $combo['title'],
                    'option_values' => $combo['option_values'],
                    'position' => $i,
                    'sku' => $sku,
                    'price_pence' => $d['price'] + ($i * 500),
                    'compare_pence' => $d['was'] ?? null,
                    'stock' => $d['stock'],
                    'low_stock_at' => 3,
                    'track_stock' => true,
                    'enabled' => true,
                ]);
            }
        }
    }
}
