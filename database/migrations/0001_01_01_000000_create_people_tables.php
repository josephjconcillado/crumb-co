<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name', 20)->unique(); });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('role_id')->constrained();
            $t->string('name', 120);
            $t->string('email', 190)->unique();
            $t->string('phone', 30)->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->boolean('is_active')->default(true);
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email', 190)->primary(); $t->string('token'); $t->timestamp('created_at')->nullable();
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary(); $t->foreignId('user_id')->nullable()->index(); $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable(); $t->longText('payload'); $t->integer('last_activity')->index();
        });
        Schema::create('customer_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->date('birthday')->nullable();
            $t->string('referral_code', 12)->unique();
            $t->foreignId('referred_by')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('marketing_opt_in')->default(false);
            $t->timestamps();
        });
        Schema::create('addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('label', 60)->nullable();
            $t->string('recipient_name', 120)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('line1', 190); $t->string('unit', 40)->nullable();
            $t->string('city', 90); $t->string('province', 40); $t->string('postal_code', 12);
            $t->decimal('lat', 10, 7)->nullable(); $t->decimal('lng', 10, 7)->nullable();
            $t->string('instructions', 500)->nullable();
            $t->boolean('is_default')->default(false);
            $t->boolean('is_gift_recipient')->default(false);
            $t->timestamps();
        });
    }
    public function down(): void
    {
        foreach (['addresses', 'customer_profiles', 'sessions', 'password_reset_tokens', 'users', 'roles'] as $x) Schema::dropIfExists($x);
    }
};
