<?php

namespace Tests\Feature;

use App\Models\{CookieBox, DiscountCode, Order};
use Tests\TestCase;

class ShopTest extends TestCase
{
    public function test_catalogue_filters_and_search(): void
    {
        $this->getJson('/api/products')->assertOk()->assertJsonCount(15, 'products');
        $this->getJson('/api/products?category=stuffed')->assertJsonCount(2, 'products'); $this->getJson('/api/products?q=pecan')->assertJsonPath('products.0.slug', 'caramel-pecan');
        $this->getJson('/api/products?max=500')->assertJsonMissing(['slug' => 'surprise-six']); $this->getJson('/api/products/not-a-cookie')->assertNotFound();
        $this->get('/shop/midnight-fudge')->assertOk()->assertSee('Midnight Fudge | CRUMB', false);
    }

    public function test_cart_totals_are_calculated_on_the_server(): void
    {
        $this->addToCart('brown-butter-classic', 2)->assertJsonPath('subtotal', 950)->assertJsonPath('tax', 124)->assertJsonPath('total', 1074);
        $this->addToCart('red-velvet', 1)->assertJsonPath('subtotal', 950 + 447); // 15% off this week
        $id = $this->getJson('/api/cart')->json('items.0.id'); $this->patchJson("/api/cart/items/$id", ['quantity' => 0])->assertJsonPath('subtotal', 447);
    }

    public function test_stock_is_shared_between_sizes_and_boxes(): void
    {
        $p = $this->product('midnight-fudge'); $p->stock->update(['quantity' => 12]);
        $this->addToCart('midnight-fudge', 1, 1)->assertOk();
        $box = CookieBox::where('size', 6)->first();
        $this->postJson('/api/cart/boxes', ['box_id' => $box->id, 'contents' => [['product_id' => $p->id, 'quantity' => 6]]])->assertOk();
        $this->addToCart('midnight-fudge', 1)->assertStatus(422); $this->assertSame(2, count($this->getJson('/api/cart')->json('items')));
    }

    public function test_box_must_be_full_and_charges_extras(): void
    {
        $a = $this->product('brown-butter-classic')->id; $b = $this->product('pistachio-rose')->id; $box = CookieBox::where('size', 4)->first();
        $this->postJson('/api/cart/boxes', ['box_id' => $box->id, 'contents' => [['product_id' => $a, 'quantity' => 3]]])->assertStatus(422);
        $this->postJson('/api/cart/boxes', ['box_id' => $box->id, 'contents' => [['product_id' => $a, 'quantity' => 2], ['product_id' => $b, 'quantity' => 2]], 'gift_note' => 'Hi'])->assertOk()->assertJsonPath('subtotal', 1800 + 200);
        $this->postJson('/api/cart/boxes', ['box_id' => $box->id, 'contents' => [['product_id' => $this->product('surprise-six')->id, 'quantity' => 4]]])->assertStatus(422);
    }

    public function test_guest_cart_joins_the_account_after_login(): void
    {
        $this->addToCart('lemon-crackle', 2); $this->postJson('/api/auth/login', ['email' => 'customer@crumb.test', 'password' => 'cookies-local'])->assertOk();
        $this->getJson('/api/cart')->assertJsonPath('count', 2); $this->assertDatabaseHas('carts', ['user_id' => $this->user('customer')->id]);
    }

    public function test_discount_code_rules(): void
    {
        $this->addToCart('brown-butter-classic', 2); $this->postJson('/api/cart/code', ['code' => 'nope'])->assertStatus(422); $this->postJson('/api/cart/code', ['code' => 'firstbite'])->assertStatus(422); // below the minimum
        $this->addToCart('brown-butter-classic', 2); $this->postJson('/api/cart/code', ['code' => 'firstbite'])->assertOk()->assertJsonPath('discount', 190);
        DiscountCode::query()->update(['expires_at' => now()->subMinute()]); $this->getJson('/api/cart')->assertJsonPath('discount', 0)->assertJsonPath('code_error', 'This code has expired.');
    }

    public function test_code_limit_per_customer_holds_at_checkout(): void
    {
        $this->addToCart('brown-butter-classic', 4); $this->postJson('/api/cart/code', ['code' => 'FIRSTBITE']); $this->postJson('/api/checkout', $this->details())->assertOk();
        $this->addToCart('brown-butter-classic', 4); $this->postJson('/api/cart/code', ['code' => 'FIRSTBITE']); $this->postJson('/api/checkout', $this->details())->assertStatus(422)->assertJsonValidationErrors('code'); $this->assertSame(1, Order::count());
    }
}
