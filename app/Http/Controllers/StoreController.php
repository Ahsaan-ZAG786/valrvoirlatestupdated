<?php

namespace App\Http\Controllers;

use App\Services\CheckoutService;
use App\Services\StorefrontCatalogService;
use App\Services\StoreSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class StoreController extends Controller
{
    public function index()
    {
        $path = public_path('storefront/index.html');
        abort_unless(file_exists($path), 404);

        return response(file_get_contents($path), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function catalog(StorefrontCatalogService $catalogService): JsonResponse
    {
        return response()
            ->json($catalogService->catalog())
            ->header('Cache-Control', 'no-store');
    }

    public function product(string $handle, StorefrontCatalogService $catalogService): JsonResponse
    {
        $product = $catalogService->product($handle);
        if (!$product) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        return response()
            ->json($product)
            ->header('Cache-Control', 'no-store');
    }

    public function config(): JsonResponse
    {
        $store = StoreSettingsService::get('store');
        $delivery = StoreSettingsService::get('delivery');
        $tax = StoreSettingsService::get('tax');
        $payment = StoreSettingsService::get('payment');

        return response()
            ->json([
                'storeName' => $store['name'] ?? 'VALEVOIR',
                'delivery' => $delivery,
                'tax' => $tax,
                'paymentInstructions' => $payment['instructions'] ?? '',
                'demoPayments' => false,
                'separatePaymentPage' => true,
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function checkout(Request $request, CheckoutService $checkoutService): JsonResponse
    {
        $key = 'checkout:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, (int) env('CHECKOUT_RATE_LIMIT', 30))) {
            return response()->json([
                'error' => 'Too many orders from this connection. Please try again later.',
            ], 429);
        }

        $body = $request->all();
        if (!empty($body['company'])) {
            return response()->json(['ok' => true]);
        }

        $validator = Validator::make($body, [
            'email' => ['required', 'string', 'email', 'max:254'],
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+() \-]*$/'],
            'shipping' => ['required', 'array'],
            'shipping.line1' => ['required', 'string', 'min:1', 'max:100'],
            'shipping.line2' => ['nullable', 'string', 'max:100'],
            'shipping.city' => ['required', 'string', 'min:1', 'max:60'],
            'shipping.county' => ['nullable', 'string', 'max:60'],
            'shipping.postcode' => ['required', 'string', 'regex:' . CheckoutService::UK_POSTCODE_REGEX],
            'marketingOptIn' => ['nullable', 'boolean'],
            'idempotencyKey' => ['required', 'string', 'min:8', 'max:80'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.variantId' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
        ], [
            'email.email' => 'Enter a valid email address.',
            'name.required' => 'Enter your name.',
            'shipping.postcode.regex' => 'Enter a valid UK postcode (e.g. SW1A 1AA).',
            'items.min' => 'Your basket is empty.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => $validator->errors()->first(),
                'fields' => $validator->errors()->toArray(),
            ], 422);
        }

        try {
            $result = $checkoutService->placeOrder($validator->validated());
            if (!$result['repeat']) {
                RateLimiter::hit($key, 3600);
            }

            $payment = StoreSettingsService::get('payment');

            return response()->json([
                'ref' => $result['ref'],
                'number' => $result['number'],
                'totalPence' => $result['totalPence'],
                'paymentStatus' => $result['order']->payment_status,
                'message' => $payment['instructions'] ?? '',
            ], $result['repeat'] ? 200 : 201);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => collect($e->errors())->flatten()->first() ?? 'Could not place order.',
            ], 409);
        }
    }
}
