<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name');
            $table->string('password');
            $table->string('role', 20)->default('STAFF'); // OWNER | ADMIN | STAFF
            $table->boolean('active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('marketing_opt_in')->default(false);
            $table->timestamps();
        });

        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('line1', 120);
            $table->string('line2', 120)->nullable();
            $table->string('city', 80);
            $table->string('county', 80)->nullable();
            $table->string('postcode', 20);
            $table->string('country', 4)->default('GB');
            $table->string('phone', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->string('handle', 120)->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('image_id')->nullable();
            $table->integer('position')->default(0);
            $table->string('status', 20)->default('DRAFT'); // DRAFT | PUBLISHED | SCHEDULED
            $table->string('sort_mode', 20)->default('MANUAL');
            $table->json('rules')->nullable();
            $table->string('seo_title', 120)->nullable();
            $table->text('seo_description')->nullable();
            $table->timestamps();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20); // image | video
            $table->string('provider', 30)->default('local');
            $table->string('public_id')->nullable();
            $table->string('url');
            $table->string('mime_type', 100);
            $table->unsignedInteger('bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('alt', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('handle', 120)->unique();
            $table->string('title', 200);
            $table->longText('description')->nullable();
            $table->string('status', 20)->default('DRAFT'); // ACTIVE | DRAFT | ARCHIVED
            $table->string('product_type', 100)->nullable();
            $table->string('vendor', 100)->nullable();
            $table->string('video_url')->nullable();
            $table->json('tags')->nullable();
            $table->string('seo_title', 120)->nullable();
            $table->text('seo_description')->nullable();
            $table->integer('weight_grams')->nullable();
            $table->integer('width_mm')->nullable();
            $table->integer('height_mm')->nullable();
            $table->integer('depth_mm')->nullable();
            $table->boolean('physical')->default(true);
            $table->string('weight_unit', 10)->default('kg');
            $table->string('dimension_unit', 10)->default('cm');
            $table->json('options')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('sku', 80)->nullable()->unique();
            $table->string('barcode', 80)->nullable();
            $table->string('title', 120);
            $table->json('option_values')->nullable();
            $table->integer('position')->default(0);
            $table->boolean('enabled')->default(true);
            $table->integer('cost_pence')->nullable();
            $table->boolean('allow_backorder')->default(false);
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('colour', 60)->nullable();
            $table->string('size', 60)->nullable();
            $table->integer('price_pence');
            $table->integer('compare_pence')->nullable();
            $table->integer('stock')->default(0);
            $table->integer('low_stock_at')->default(3);
            $table->boolean('track_stock')->default(true);
            $table->timestamps();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('alt', 300)->nullable();
            $table->integer('position')->default(0);
            $table->timestamps();
        });

        Schema::create('collection_product', function (Blueprint $table) {
            $table->foreignId('collection_id')->constrained('collections')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->integer('position')->default(0);
            $table->primary(['collection_id', 'product_id']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('email');
            $table->string('status', 30)->default('PENDING');
            $table->string('payment_status', 30)->default('UNPAID');
            $table->string('fulfilment', 20)->default('UNFULFILLED');
            $table->integer('subtotal_pence');
            $table->integer('discount_pence')->default(0);
            $table->integer('delivery_pence')->default(0);
            $table->integer('tax_pence')->default(0);
            $table->integer('total_pence');
            $table->string('discount_code', 60)->nullable();
            $table->json('shipping_address');
            $table->json('billing_address')->nullable();
            $table->string('tracking_number', 80)->nullable();
            $table->string('carrier', 60)->nullable();
            $table->text('internal_note')->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->string('payment_token', 64)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
            $table->index('status');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('variants')->nullOnDelete();
            $table->string('title');
            $table->string('sku', 80)->default('');
            $table->integer('price_pence');
            $table->integer('quantity');
            $table->timestamps();
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('type', 60);
            $table->text('message');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('provider', 40);
            $table->string('provider_ref', 120)->nullable()->unique();
            $table->string('status', 30);
            $table->integer('amount_pence');
            $table->boolean('test_mode')->default(true);
            $table->timestamps();
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('variants')->cascadeOnDelete();
            $table->integer('delta');
            $table->string('reason', 40);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->timestamps();
        });

        Schema::create('store_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->json('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_settings');
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('collection_product');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('media');
        Schema::dropIfExists('collections');
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('admin_users');
    }
};
