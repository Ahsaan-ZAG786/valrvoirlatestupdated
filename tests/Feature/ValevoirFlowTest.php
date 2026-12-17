<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ValevoirFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_products_inventory_and_settings(): void
    {
        config(['app.key' => random_bytes(32)]);
        $password = bin2hex(random_bytes(24));
        $_ENV['ADMIN_SEED_EMAIL'] = 'owner@example.test';
        $_ENV['ADMIN_SEED_PASSWORD'] = $password;
        try {
            $this->seed();
        } finally {
            unset($_ENV['ADMIN_SEED_EMAIL'], $_ENV['ADMIN_SEED_PASSWORD']);
        }
        $this->get('/admin')->assertRedirect('/login');
        $this->post('/login', ['email' => 'owner@example.test', 'password' => $password])->assertRedirect('/admin');

        $this->get('/admin/products')->assertOk()->assertSee('Demo Three-Tier Heated Airer');
        $this->get('/admin/products/new')->assertOk()->assertSee('Add product');
        $this->get('/admin/inventory')->assertOk()->assertSee('Inventory');
        $this->get('/admin/settings')->assertOk()->assertSee('Store details');

        $created = $this->postJson('/api/admin/products', [
            'title' => 'Laravel Test Airer',
            'descriptionHtml' => '<p>Test description</p>',
            'status' => 'ACTIVE',
            'variants' => [[
                'title' => 'Default',
                'price' => '99.00',
                'sku' => 'LARAVEL-TEST-1',
                'stock' => 10,
                'enabled' => true,
            ]],
        ]);
        $created->assertStatus(201);
        $pid = $created->json('id');

        $this->get('/admin/products/' . $pid)->assertOk()->assertSee('Laravel Test Airer');

        $this->putJson('/api/admin/settings/delivery', [
            'label' => 'Standard UK',
            'flatPence' => 395,
            'freeOverPence' => 5000,
        ])->assertOk()->assertJson(['flatPence' => 395]);
    }
}
