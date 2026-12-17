<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\StoreSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SettingsController extends Controller
{
    public function index()
    {
        $user = Auth::guard('admin')->user();

        return view('admin.settings', [
            'settings' => [
                'store' => StoreSettingsService::get('store'),
                'delivery' => StoreSettingsService::get('delivery'),
                'tax' => StoreSettingsService::get('tax'),
                'payment' => StoreSettingsService::get('payment'),
            ],
            'canEdit' => $user->canManageMoney(),
        ]);
    }

    public function update(Request $request, string $key): JsonResponse
    {
        if (!Auth::guard('admin')->user()->canManageMoney()) {
            return response()->json(['error' => 'Only an owner or admin can change settings.'], 403);
        }

        if (!in_array($key, ['store', 'delivery', 'tax', 'payment'], true)) {
            return response()->json(['error' => 'Unknown setting key.'], 404);
        }

        $validated = match ($key) {
            'store' => $request->validate([
                'name' => ['required', 'string', 'max:100'],
                'email' => ['nullable', 'email'],
                'phone' => ['nullable', 'string', 'max:40'],
                'addressLines' => ['nullable', 'array', 'max:6'],
                'taxNumber' => ['nullable', 'string', 'max:40'],
            ]),
            'delivery' => $request->validate([
                'label' => ['required', 'string', 'max:60'],
                'flatPence' => ['required', 'integer', 'min:0', 'max:100000'],
                'freeOverPence' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            ]),
            'tax' => $request->validate([
                'enabled' => ['required', 'boolean'],
                'label' => ['required', 'string', 'max:20'],
                'ratePercent' => ['required', 'numeric', 'min:0', 'max:100'],
                'pricesIncludeTax' => ['required', 'boolean'],
            ]),
            'payment' => $request->validate([
                'instructions' => ['nullable', 'string', 'max:1000'],
            ]),
        };

        $saved = StoreSettingsService::set($key, $validated);

        return response()->json($saved);
    }
}
