<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $t) {
            $t->id(); $t->string('name', 80);
            $t->decimal('center_lat', 10, 7); $t->decimal('center_lng', 10, 7); $t->decimal('radius_km', 6, 2);
            $t->unsignedInteger('fee_cents'); $t->unsignedInteger('free_over_cents')->nullable(); $t->unsignedInteger('min_order_cents')->default(0);
            $t->unsignedInteger('driver_pay_cents')->default(700);
            $t->unsignedSmallInteger('priority')->default(10); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('delivery_slots', function (Blueprint $t) {
            $t->id(); $t->unsignedTinyInteger('weekday'); $t->time('starts_at'); $t->time('ends_at');
            $t->unsignedSmallInteger('capacity')->default(8); $t->boolean('is_active')->default(true); $t->timestamps();
            $t->unique(['weekday', 'starts_at']);
        });
        Schema::create('discount_codes', function (Blueprint $t) {
            $t->id(); $t->string('code', 40)->unique(); $t->enum('type', ['percent', 'fixed']); $t->unsignedInteger('value');
            $t->unsignedInteger('min_subtotal_cents')->default(0); $t->unsignedInteger('usage_limit')->nullable(); $t->unsignedInteger('per_customer_limit')->nullable();
            $t->unsignedInteger('used_count')->default(0); $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->dateTime('starts_at')->nullable(); $t->dateTime('expires_at')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('carts', function (Blueprint $t) {
            $t->id(); $t->char('token_hash', 64)->unique(); $t->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('discount_code_id')->nullable()->constrained()->nullOnDelete(); $t->timestamps(); $t->index('updated_at');
        });
        Schema::create('cart_items', function (Blueprint $t) {
            $t->id(); $t->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $t->foreignId('cookie_box_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('quantity'); $t->string('gift_note', 240)->nullable(); $t->timestamps();
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->char('tracking_token', 48)->unique();
            $t->uuid('idempotency_key')->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cart_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 24)->index();
            $t->string('payment_method', 12); $t->string('payment_status', 24)->index();
            $t->string('customer_name', 120); $t->string('email', 190)->index(); $t->string('phone', 30);
            $t->string('line1', 190); $t->string('unit', 40)->nullable(); $t->string('city', 90); $t->string('province', 40); $t->string('postal_code', 12);
            $t->decimal('lat', 10, 7); $t->decimal('lng', 10, 7); $t->string('instructions', 500)->nullable();
            $t->boolean('is_scheduled')->default(false); $t->dateTime('window_start'); $t->dateTime('window_end');
            $t->foreignId('delivery_slot_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('delivery_zone_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('discount_code_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('subtotal_cents'); $t->unsignedInteger('discount_cents')->default(0);
            $t->unsignedInteger('points_redeemed')->default(0); $t->unsignedInteger('points_discount_cents')->default(0);
            $t->unsignedInteger('packaging_cents')->default(0); $t->unsignedInteger('delivery_fee_cents'); $t->unsignedInteger('tax_cents'); $t->unsignedInteger('total_cents');
            $t->char('currency', 3); $t->char('delivery_pin', 4);
            $t->boolean('is_gift')->default(false); $t->boolean('stock_held')->default(true);
            $t->timestamp('placed_at')->nullable(); $t->timestamp('delivered_at')->nullable(); $t->timestamps();
            $t->index(['created_at', 'status']); $t->index(['delivery_slot_id', 'window_start']);
        });
        Schema::create('order_sequences', function (Blueprint $t) { $t->unsignedSmallInteger('year')->primary(); $t->unsignedInteger('last')->default(0); });
        Schema::create('order_items', function (Blueprint $t) {
            $t->id(); $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->foreignId('cookie_box_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 160); $t->string('variant_name', 80)->nullable(); $t->string('image', 255)->nullable();
            $t->unsignedInteger('unit_price_cents'); $t->unsignedSmallInteger('quantity'); $t->unsignedSmallInteger('pieces')->default(1);
            $t->unsignedInteger('line_total_cents'); $t->string('gift_note', 240)->nullable(); $t->timestamps();
        });
        // Contents of a custom box, attached to a cart line and copied to the order line at checkout.
        Schema::create('cookie_box_items', function (Blueprint $t) {
            $t->id(); $t->foreignId('cart_item_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('order_item_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete(); $t->unsignedSmallInteger('quantity');
        });
        Schema::create('gift_messages', function (Blueprint $t) {
            $t->id(); $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete(); $t->string('recipient_name', 120);
            $t->string('message', 500)->nullable(); $t->boolean('is_anonymous')->default(false); $t->string('packaging', 40)->default('classic'); $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id(); $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete(); $t->string('provider', 12); $t->string('status', 24);
            $t->unsignedInteger('amount_cents'); $t->unsignedInteger('refunded_cents')->default(0);
            $t->string('session_id', 190)->nullable()->unique(); $t->string('intent_id', 190)->nullable()->unique(); $t->timestamp('paid_at')->nullable(); $t->timestamps();
        });
        Schema::create('payment_transactions', function (Blueprint $t) {
            $t->id(); $t->foreignId('payment_id')->nullable()->constrained()->cascadeOnDelete(); $t->string('type', 60);
            $t->string('provider_ref', 190)->unique(); $t->integer('amount_cents')->default(0); $t->json('payload')->nullable(); $t->timestamps();
        });
        Schema::create('reviews', function (Blueprint $t) {
            $t->id(); $t->foreignId('product_id')->constrained()->cascadeOnDelete(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete(); $t->unsignedTinyInteger('rating'); $t->string('body', 1000)->nullable();
            $t->boolean('is_approved')->default(false); $t->timestamps(); $t->unique(['product_id', 'user_id']); $t->index(['product_id', 'is_approved']);
        });
    }
    public function down(): void
    {
        foreach (['reviews', 'payment_transactions', 'payments', 'gift_messages', 'cookie_box_items', 'order_items', 'order_sequences', 'orders', 'cart_items', 'carts', 'discount_codes', 'delivery_slots', 'delivery_zones'] as $x) Schema::dropIfExists($x);
    }
};
