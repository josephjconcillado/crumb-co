<?php

namespace Tests\Feature;

use App\Models\{Order, Role, User};
use App\Services\Loyalty;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AccountAndAdminTest extends TestCase
{
    public function test_register_login_and_logout(): void
    {
        $this->postJson('/api/auth/register', ['name' => 'Leo', 'email' => 'Leo@Example.com', 'password' => 'short'])->assertJsonValidationErrors('password');
        $this->postJson('/api/auth/register', ['name' => 'Leo', 'email' => 'Leo@Example.com', 'password' => 'long-enough-1', 'referral' => 'TESTCODE', 'role_id' => Role::where('name', 'admin')->value('id')])->assertOk()->assertJsonPath('user.role', 'customer');
        $this->assertSame($this->user('customer')->id, User::where('email', 'leo@example.com')->first()->profile->referred_by);
        $this->postJson('/api/auth/logout')->assertOk(); $this->app['auth']->forgetGuards(); $this->getJson('/api/account')->assertUnauthorized();
        $this->postJson('/api/auth/login', ['email' => 'leo@example.com', 'password' => 'nope-nope-1'])->assertStatus(422); $this->postJson('/api/auth/login', ['email' => 'leo@example.com', 'password' => 'long-enough-1'])->assertOk();
    }
    public function test_disabled_accounts_cannot_log_in(): void { $this->user('customer')->update(['is_active' => false]); $this->postJson('/api/auth/login', ['email' => 'customer@crumb.test', 'password' => 'cookies-local'])->assertStatus(422); }
    public function test_login_is_rate_limited(): void { for ($i = 0; $i < 6; $i++) $this->postJson('/api/auth/login', ['email' => 'customer@crumb.test', 'password' => 'x']); $this->postJson('/api/auth/login', ['email' => 'customer@crumb.test', 'password' => 'x'])->assertStatus(429); }

    public function test_every_admin_and_driver_route_is_closed_to_others(): void
    {
        $o = $this->order(); $n = 0;
        foreach (app('router')->getRoutes() as $r) {
            if (! preg_match('#^api/(admin|driver)(/|$)#', $r->uri(), $m)) continue;
            $url = '/'.preg_replace('/\{[^}]+\}/', '1', $r->uri()); $verb = strtolower($r->methods()[0]).'Json'; $n++;
            $this->app['auth']->forgetGuards(); $this->flushSession(); $this->$verb($url)->assertUnauthorized();
            foreach (array_diff(['customer', 'driver', 'admin'], [$m[1]]) as $who) $this->actingAs($this->user($who))->$verb($url)->assertForbidden();
        }
        $this->assertGreaterThan(40, $n);
    }
    public function test_customers_cannot_touch_each_others_data(): void { $a = $this->user('customer')->addresses()->create(['line1' => 'x', 'city' => 'x', 'province' => 'ON', 'postal_code' => 'M5V1A1']); $this->postJson('/api/auth/register', ['name' => 'Eve', 'email' => 'eve@example.com', 'password' => 'long-enough-1']); $this->deleteJson("/api/account/addresses/{$a->id}")->assertNotFound(); }

    public function test_reviews_need_a_delivered_order_and_approval(): void
    {
        $c = $this->user('customer'); $p = $this->product('brown-butter-classic'); $this->actingAs($c)->postJson("/api/products/{$p->id}/reviews", ['rating' => 5])->assertForbidden();
        $o = $this->order(); $o->update(['status' => 'delivered']); $this->actingAs($c)->postJson("/api/products/{$p->id}/reviews", ['rating' => 5, 'body' => 'Very good'])->assertOk(); $this->getJson("/api/products/{$p->slug}")->assertJsonCount(0, 'reviews');
        $id = \App\Models\Review::first()->id; $this->actingAs($this->user('admin'))->postJson("/api/admin/reviews/$id", ['action' => 'approve']); $this->getJson("/api/products/{$p->slug}")->assertJsonCount(1, 'reviews')->assertJsonPath('product.rating', 5);
    }

    public function test_admin_manages_products_and_images(): void
    {
        $a = $this->actingAs($this->user('admin')); $b = ['name' => 'Rye Toffee', 'category_id' => 1, 'tone' => 'cream', 'quantity' => 10, 'low_stock_at' => 2, 'variants' => [['name' => 'Single', 'price_cents' => 500, 'pieces' => 1]]];
        $id = $a->postJson('/api/admin/products', $b)->assertOk()->json('product.id'); $a->putJson("/api/admin/products/$id", ['quantity' => 3] + $b)->assertOk()->assertJsonPath('product.quantity', 3);
        $url = $a->post("/api/admin/products/$id/images", ['images' => [UploadedFile::fake()->image('c.png', 80, 80)]])->assertOk()->json('product.images.0'); $this->assertFileExists(public_path($url['url'])); $a->deleteJson("/api/admin/images/{$url['id']}")->assertOk(); $this->assertFileDoesNotExist(public_path($url['url']));
        $a->post("/api/admin/products/$id/images", ['images' => [UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;')]], ['Accept' => 'application/json'])->assertStatus(422); $a->deleteJson("/api/admin/products/$id")->assertOk(); $this->getJson('/api/products/rye-toffee')->assertNotFound();
    }

    public function test_admin_settings_and_lists(): void
    {
        $a = $this->actingAs($this->user('admin')); $a->putJson('/api/admin/settings', ['tax_rate_bp' => 500, 'cod_enabled' => false])->assertOk(); $this->addToCart('brown-butter-classic', 2)->assertJsonPath('tax', 48);
        $this->postJson('/api/checkout', $this->details())->assertJsonValidationErrors('payment_method'); $this->assertStringNotContainsString('whsec', $a->getJson('/api/admin/settings')->getContent());
        $a->postJson('/api/admin/lists/codes', ['code' => 'half', 'type' => 'percent', 'value' => 150])->assertStatus(422); $a->postJson('/api/admin/lists/codes', ['code' => 'half', 'type' => 'percent', 'value' => 50, 'min_subtotal_cents' => 0])->assertOk(); $this->postJson('/api/cart/code', ['code' => 'half'])->assertJsonPath('discount', 475);
        foreach (['categories', 'boxes', 'zones', 'slots', 'specials'] as $t) $a->getJson("/api/admin/lists/$t")->assertOk(); $a->deleteJson('/api/admin/lists/categories/1')->assertStatus(422);
    }

    public function test_admin_pages_load(): void
    {
        $o = $this->order(); $this->ready($o); $a = $this->actingAs($this->user('admin'));
        foreach (['dashboard', 'orders', 'orders?q=CRUMB&group=ready', "orders/{$o->id}", 'dispatch', 'deliveries', 'products', 'reviews', 'customers', 'customers/'.$this->user('customer')->id, 'drivers', 'audit'] as $u) $a->getJson("/api/admin/$u")->assertOk();
        $a->getJson('/api/admin/dashboard')->assertJsonPath('today.orders', 1)->assertJsonPath('today.revenue', $o->total_cents);
    }

    public function test_driver_account_needs_approval(): void
    {
        $this->actingAs($this->user('admin'))->postJson('/api/admin/drivers', ['name' => 'New', 'email' => 'new@crumb.test', 'password' => 'long-enough-1', 'approval' => 'pending'])->assertOk(); $n = $this->user('new');
        $this->actingAs($n)->postJson('/api/driver/online', ['online' => true])->assertStatus(422); $n->driver->update(['approval' => 'approved']); $this->actingAs($n->refresh())->postJson('/api/driver/online', ['online' => true])->assertOk();
    }

    public function test_birthday_points_arrive_once_a_year(): void { $this->user('customer')->profile->update(['birthday' => '1990-03-04']); $l = app(Loyalty::class); $this->assertSame(1, $l->birthdays()); $this->assertSame(0, $l->birthdays()); $this->assertSame(1450, $this->user('customer')->loyalty->points); }
    public function test_reorder(): void { $c = $this->user('customer'); $this->actingAs($c); $o = $this->order(); $this->postJson("/api/account/orders/{$o->number}/reorder")->assertOk()->assertJsonPath('cart.count', 4); }
}
