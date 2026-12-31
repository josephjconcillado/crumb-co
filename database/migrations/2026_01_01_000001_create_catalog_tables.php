<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** All money is stored as integer cents. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $t) {
            $t->id(); $t->string('slug', 80)->unique(); $t->string('name', 80); $t->string('description', 300)->nullable();
            $t->unsignedSmallInteger('sort')->default(0); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained('product_categories')->restrictOnDelete();
            $t->string('slug', 120)->unique(); $t->string('name', 120); $t->string('tagline', 190)->nullable();
            $t->text('description')->nullable(); $t->text('ingredients')->nullable();
            $t->json('allergens')->nullable(); $t->json('dietary')->nullable();
            $t->string('tone', 20)->default('cream');
            $t->string('season', 40)->nullable();
            $t->boolean('is_active')->default(true); $t->boolean('is_featured')->default(false);
            $t->boolean('is_box_eligible')->default(false); $t->boolean('is_surprise')->default(false);
            $t->unsignedInteger('box_surcharge_cents')->default(0);
            $t->timestamps(); $t->softDeletes();
            $t->index(['is_active', 'category_id']);
        });
        Schema::create('product_images', function (Blueprint $t) {
            $t->id(); $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('path', 255); $t->string('alt', 190)->nullable(); $t->unsignedSmallInteger('sort')->default(0); $t->timestamps();
        });
        Schema::create('product_variants', function (Blueprint $t) {
            $t->id(); $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80); $t->string('sku', 60)->unique(); $t->unsignedInteger('price_cents');
            $t->unsignedSmallInteger('pieces')->default(1); $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true); $t->timestamps();
        });
        // Stock is counted in pieces per product, shared by every size and by custom boxes.
        Schema::create('inventory', function (Blueprint $t) {
            $t->id(); $t->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $t->unsignedInteger('quantity')->default(0); $t->unsignedInteger('low_stock_at')->default(12); $t->timestamps();
        });
        Schema::create('cookie_boxes', function (Blueprint $t) {
            $t->id(); $t->string('name', 80); $t->unsignedSmallInteger('size'); $t->unsignedInteger('price_cents');
            $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('weekly_specials', function (Blueprint $t) {
            $t->id(); $t->foreignId('product_id')->constrained()->cascadeOnDelete(); $t->string('headline', 160);
            $t->unsignedTinyInteger('percent_off')->default(0); $t->dateTime('starts_at'); $t->dateTime('ends_at'); $t->timestamps();
            $t->index(['starts_at', 'ends_at']);
        });
        Schema::create('favorites', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->timestamps(); $t->unique(['user_id', 'product_id']);
        });
    }
    public function down(): void
    {
        foreach (['favorites', 'weekly_specials', 'cookie_boxes', 'inventory', 'product_variants', 'product_images', 'products', 'product_categories'] as $x) Schema::dropIfExists($x);
    }
};
