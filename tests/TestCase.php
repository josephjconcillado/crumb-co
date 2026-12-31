<?php

namespace Tests;

use App\Models\{Cart, Delivery, Order, Product, User};
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\{RefreshDatabase, TestCase as BaseTestCase};
use Illuminate\Support\Facades\{Http, Notification};
use Illuminate\Support\Str;
use Tests\Support\FakeStripe;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;
    protected $seed = true;
    protected FakeStripe $stripe;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-04 12:00:00'); // a Wednesday, during opening hours
        $this->withCredentials(); Notification::fake(); Http::preventStrayRequests();
        \App\Models\WeeklySpecial::query()->update(['starts_at' => now()->subDay(), 'ends_at' => now()->addDays(3)]);
        $this->stripe = new FakeStripe; $this->app->instance(\App\Services\StripeGateway::class, $this->stripe);
    }

    protected function user(string $who): User { return User::where('email', "$who@crumb.test")->firstOrFail(); }
    protected function product(string $slug): Product { return Product::where('slug', $slug)->firstOrFail(); }
    protected function stock(string $slug): int { return (int) $this->product($slug)->stock->quantity; }

    /** Adds to the cart and keeps the guest cookie for later calls. */
    protected function addToCart(string $slug, int $qty = 1, int $variant = 0)
    {
        $r = $this->postJson('/api/cart/items', ['variant_id' => $this->product($slug)->variants[$variant]->id, 'quantity' => $qty]);
        if ($c = $r->getCookie('crumb_cart')) $this->withCookie('crumb_cart', $c->getValue());
        return $r;
    }

    protected function details(array $more = []): array
    {
        return $more + ['idempotency_key' => (string) Str::uuid(), 'name' => 'Ana Reyes', 'email' => 'ana@example.com', 'phone' => '416-555-0199', 'line1' => '100 Queen St W', 'city' => 'Toronto', 'province' => 'ON', 'postal_code' => 'M5H 2N2', 'lat' => 43.6534, 'lng' => -79.3841, 'payment_method' => 'cod', 'accept_allergens' => true];
    }

    protected function order(array $more = [], string $slug = 'brown-butter-classic', int $qty = 4): Order
    {
        $this->addToCart($slug, $qty)->assertOk(); $r = $this->postJson('/api/checkout', $this->details($more))->assertOk();
        return Order::where('number', $r->json('number'))->firstOrFail();
    }

    protected function ready(Order $o): Delivery
    {
        foreach (['baking', 'packing', 'ready'] as $s) $this->actingAs($this->user('admin'))->postJson("/api/admin/orders/{$o->id}/step", ['status' => $s])->assertOk();
        return $o->delivery()->first();
    }
}
