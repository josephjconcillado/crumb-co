<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('driver_profiles', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('photo_path', 255)->nullable(); $t->string('vehicle_type', 40)->nullable(); $t->string('vehicle_description', 120)->nullable(); $t->string('plate', 20)->nullable();
            $t->enum('approval', ['pending', 'approved', 'suspended'])->default('pending'); $t->boolean('is_online')->default(false);
            // An idle driver is placed at the centre of this zone. No GPS is collected without an active delivery.
            $t->foreignId('home_zone_id')->nullable()->constrained('delivery_zones')->nullOnDelete(); $t->timestamps();
            $t->index(['approval', 'is_online']);
        });
        Schema::create('deliveries', function (Blueprint $t) {
            $t->id(); $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete(); $t->string('status', 20)->index();
            $t->decimal('pickup_lat', 10, 7); $t->decimal('pickup_lng', 10, 7);
            $t->unsignedInteger('distance_m'); $t->unsignedInteger('duration_s'); $t->json('route')->nullable(); $t->boolean('route_is_estimate')->default(true);
            $t->unsignedInteger('pay_cents')->default(0); $t->unsignedTinyInteger('pin_attempts')->default(0);
            $t->timestamp('assigned_at')->nullable(); $t->timestamp('at_pickup_at')->nullable(); $t->timestamp('picked_up_at')->nullable(); $t->timestamp('arrived_at')->nullable(); $t->timestamp('delivered_at')->nullable();
            $t->string('problem', 300)->nullable(); $t->timestamps(); $t->index(['driver_id', 'status']);
        });
        Schema::create('delivery_assignments', function (Blueprint $t) {
            $t->id(); $t->foreignId('delivery_id')->constrained()->cascadeOnDelete(); $t->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $t->enum('status', ['accepted', 'declined', 'cancelled', 'reassigned', 'completed']); $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps(); $t->index(['driver_id', 'status']);
        });
        Schema::create('driver_locations', function (Blueprint $t) {
            $t->id(); $t->foreignId('delivery_id')->constrained()->cascadeOnDelete(); $t->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $t->decimal('lat', 10, 7); $t->decimal('lng', 10, 7); $t->unsignedSmallInteger('heading')->nullable(); $t->unsignedInteger('accuracy_m')->nullable();
            $t->timestamp('recorded_at')->index(); $t->index(['delivery_id', 'id']);
        });
        Schema::create('delivery_status_history', function (Blueprint $t) {
            $t->id(); $t->foreignId('order_id')->constrained()->cascadeOnDelete(); $t->string('status', 24); $t->string('note', 300)->nullable();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('created_at')->useCurrent(); $t->index(['order_id', 'id']);
        });
        Schema::create('loyalty_accounts', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete(); $t->unsignedInteger('points')->default(0); $t->unsignedInteger('lifetime_points')->default(0); $t->timestamps();
        });
        Schema::create('loyalty_transactions', function (Blueprint $t) {
            $t->id(); $t->foreignId('loyalty_account_id')->constrained()->cascadeOnDelete(); $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 24); $t->integer('points'); $t->string('note', 190)->nullable(); $t->string('unique_key', 80)->nullable()->unique(); $t->timestamps();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->string('type'); $t->morphs('notifiable'); $t->text('data'); $t->timestamp('read_at')->nullable(); $t->timestamps();
        });
        Schema::create('newsletter_subscribers', function (Blueprint $t) { $t->id(); $t->string('email', 190)->unique(); $t->timestamps(); });
        Schema::create('business_settings', function (Blueprint $t) { $t->string('key', 60)->primary(); $t->json('value'); $t->timestamps(); });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); $t->string('action', 80); $t->string('subject', 120)->nullable();
            $t->json('changes')->nullable(); $t->string('ip', 45)->nullable(); $t->timestamp('created_at')->useCurrent()->index();
        });
    }
    public function down(): void
    {
        foreach (['audit_logs', 'business_settings', 'newsletter_subscribers', 'notifications', 'loyalty_transactions', 'loyalty_accounts', 'delivery_status_history', 'driver_locations', 'delivery_assignments', 'deliveries', 'driver_profiles'] as $x) Schema::dropIfExists($x);
    }
};
