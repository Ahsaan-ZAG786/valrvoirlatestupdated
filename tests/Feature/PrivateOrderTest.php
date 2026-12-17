<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PrivateOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => random_bytes(32), 'app.customer_index_key' => random_bytes(32)]);
    }

    public function test_private_guest_order(): void
    {
        $product = DB::table('products')->insertGetId(['title' => 'Sample', 'handle' => 'sample', 'status' => 'ACTIVE']);
        $variant = DB::table('variants')->insertGetId(['product_id' => $product, 'title' => 'Small', 'stock' => 10, 'price_pence' => 200]);
        $payload = [
            'name' => 'Sample Guest', 'email' => 'guest@example.test',
            'shipping' => ['line1' => 'Example Lane', 'city' => 'London', 'postcode' => 'SW1A 1AA'],
            'items' => [['variantId' => $variant, 'quantity' => 2]],
            'cvv' => 'REJECTED_DATA', 'pan' => 'REJECTED_DATA', 'pin' => 'REJECTED_DATA',
        ];
        foreach (['guest-one', 'guest-two'] as $key) {
            $this->postJson('/api/store/checkout', $payload + ['idempotencyKey' => $key])
                ->assertCreated()->assertDontSee('Example Lane')->assertDontSee('REJECTED_DATA');
        }
        [$a, $b] = Order::all();
        $this->assertEquals(400, $a->subtotal_pence);
        $this->assertNotSame($a->shipping_address['sealed'], $b->shipping_address['sealed']);
        foreach (['Example Lane', 'guest@example.test', 'REJECTED_DATA'] as $text) {
            $this->assertStringNotContainsString($text, json_encode($a->getAttributes()));
        }
        $a->customer->update(['first_name' => 'Changed']);
        $url = '/admin/orders/'.$a->id;
        $this->getJson($url)->assertUnauthorized();
        $user = AdminUser::create(['name' => 'Test', 'email' => 'staff@example.test', 'role' => 'STAFF', 'active' => true, 'password' => bcrypt(bin2hex(random_bytes(24)))]);
        $this->actingAs($user, 'admin')->get($url)->assertForbidden();
        $user->update(['role' => 'ADMIN']);
        $this->actingAs($user, 'admin')->get('/admin/orders')->assertOk()->assertDontSee('Example Lane')->assertDontSee('guest@example.test');
        foreach (['PENDING', 'FAILED', 'CANCELLED', 'REFUNDED', 'COMPLETED'] as $state) {
            $a->update(['status' => $state]);
            $response = $this->get($url)->assertOk()->assertSee($state)->assertSee('Delivery Address')
                ->assertSee('Sample Guest')->assertSee('Example Lane')->assertSee('Not available')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        }
        $a->update(['shipping_address' => ['v' => 1, 'sealed' => 'invalid']]);
        $this->get($url)->assertStatus(503);
        $user->update(['role' => 'STAFF']);
        $this->actingAs($user, 'admin')->get($url)->assertForbidden();
    }
}
