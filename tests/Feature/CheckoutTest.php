<?php

namespace Tests\Feature;

use App\Models\{DeliverySlot, LoyaltyTransaction, Order, Payment};
use App\Notifications\{OrderUpdate, StaffAlert};
use Illuminate\Support\Facades\{Http, Notification};
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    private function hook(string $type, array $object, ?string $secret = 'whsec_test', string $id = 'evt_1')
    {
        $body = json_encode(['id' => $id, 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]); $t = time(); $sig = "t=$t,v1=".hash_hmac('sha256', "$t.$body", $secret);
        return $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body);
    }
    private function paid(Order $o): array { return ['object' => 'checkout.session', 'payment_status' => 'paid', 'status' => 'complete'] + $this->stripe->sessions['cs_'.$o->id]; }
    private function card(array $more = []): Order { config(['services.stripe.secret' => 'sk_test_x']); return $this->order(['payment_method' => 'card'] + $more); }

    public function test_cash_order_from_start_to_finish(): void
    {
        $before = $this->stock('brown-butter-classic'); $o = $this->order();
        $this->assertMatchesRegularExpression('/^CRUMB-2026-\d{6}$/', $o->number); $this->assertSame('received', $o->status); $this->assertSame('due', $o->payment_status); $this->assertSame($before - 4, $this->stock('brown-butter-classic'));
        $this->assertSame([1900, 499, 312, 2711], [$o->subtotal_cents, $o->delivery_fee_cents, $o->tax_cents, $o->total_cents]);
        $this->getJson('/api/cart')->assertJsonPath('count', 0); Notification::assertSentOnDemand(OrderUpdate::class); Notification::assertSentTo($this->user('admin'), StaffAlert::class);
    }

    public function test_repeating_a_checkout_returns_the_same_order(): void
    {
        $this->addToCart('brown-butter-classic', 4); $d = $this->details(); $a = $this->postJson('/api/checkout', $d)->json('number'); $this->assertSame($a, $this->postJson('/api/checkout', $d)->assertOk()->json('number')); $this->assertSame(1, Order::count());
    }

    public function test_card_order_waits_for_a_signed_webhook(): void
    {
        $o = $this->card(); $this->assertSame('pending_payment', $o->status); $this->assertNull($o->delivery);
        $this->hook('checkout.session.completed', $this->paid($o), 'wrong')->assertStatus(400); $this->assertSame('pending_payment', $o->refresh()->status);
        $this->hook('checkout.session.completed', $this->paid($o))->assertOk(); $o->refresh(); $this->assertSame('payment_confirmed', $o->status); $this->assertSame('paid', $o->payment_status);
        $this->hook('checkout.session.completed', $this->paid($o))->assertOk(); $this->hook('checkout.session.completed', $this->paid($o), 'whsec_test', 'evt_2')->assertOk();
        $this->assertSame(1, $o->payment->transactions()->count()); $this->assertSame(1, $o->delivery()->count());
    }

    public function test_wrong_amount_is_never_accepted(): void { $o = $this->card(); $this->hook('checkout.session.completed', ['amount_total' => 1] + $this->paid($o))->assertOk(); $this->assertSame('pending_payment', $o->refresh()->status); }

    public function test_expired_payment_returns_stock_and_a_late_payment_is_refunded(): void
    {
        $before = $this->stock('brown-butter-classic'); $o = $this->card(); $this->assertSame($before - 4, $this->stock('brown-butter-classic'));
        $this->hook('checkout.session.expired', $this->stripe->sessions['cs_'.$o->id])->assertOk(); $this->assertSame('cancelled', $o->refresh()->status); $this->assertSame($before, $this->stock('brown-butter-classic'));
        $this->hook('checkout.session.completed', $this->paid($o), 'whsec_test', 'evt_late')->assertOk(); $this->assertSame([['pi_'.$o->id, $o->total_cents]], $this->stripe->refunds); $this->assertSame('cancelled', $o->refresh()->status); $this->assertSame($before, $this->stock('brown-butter-classic'));
    }

    public function test_second_checkout_replaces_the_unpaid_one(): void
    {
        $a = $this->card(); $b = $this->postJson('/api/checkout', $this->details(['payment_method' => 'card']))->assertOk()->json('number'); $this->assertNotSame($a->number, $b); $this->assertSame('cancelled', $a->refresh()->status); $this->assertSame(['cs_'.$a->id], $this->stripe->expired);
    }

    public function test_second_checkout_is_refused_when_the_first_was_paid(): void { $a = $this->card(); $this->stripe->sessions['cs_'.$a->id]['payment_status'] = 'paid'; $this->postJson('/api/checkout', $this->details(['payment_method' => 'card']))->assertStatus(422); $this->assertSame('payment_confirmed', $a->refresh()->status); $this->assertSame(1, Order::count()); }

    public function test_stripe_outage_leaves_nothing_behind(): void { $before = $this->stock('brown-butter-classic'); config(['services.stripe.secret' => 'x']); $this->stripe->down = true; $this->addToCart('brown-butter-classic', 4); $this->postJson('/api/checkout', $this->details(['payment_method' => 'card']))->assertStatus(422)->assertJsonValidationErrors('payment_method'); $this->assertSame($before, $this->stock('brown-butter-classic')); $this->getJson('/api/cart')->assertJsonPath('count', 4); }

    public function test_refunds_cannot_exceed_the_payment(): void
    {
        $o = $this->card(); $this->hook('checkout.session.completed', $this->paid($o)); $a = $this->actingAs($this->user('admin'));
        $a->postJson("/api/admin/orders/{$o->id}/refund", ['amount' => 500, 'reason' => 'Broken cookie'])->assertOk()->assertJsonPath('payment_status', 'partially_refunded');
        $a->postJson("/api/admin/orders/{$o->id}/refund", ['amount' => $o->total_cents, 'reason' => 'x'])->assertStatus(422);
        $a->postJson("/api/admin/orders/{$o->id}/cancel", ['reason' => 'Oven down'])->assertOk()->assertJsonPath('payment_status', 'refunded'); $this->assertSame($o->total_cents, array_sum(array_column($this->stripe->refunds, 1)));
    }

    public function test_address_rules(): void
    {
        $this->addToCart('brown-butter-classic', 4);
        $this->postJson('/api/checkout', $this->details(['lat' => 45.42, 'lng' => -75.69]))->assertStatus(422)->assertJsonValidationErrors('line1'); // Ottawa
        $this->postJson('/api/checkout', $this->details(['postal_code' => '90210']))->assertJsonValidationErrors('postal_code'); $this->postJson('/api/checkout', $this->details(['accept_allergens' => false]))->assertJsonValidationErrors('accept_allergens');
        Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()->push([['lat' => '43.6534', 'lon' => '-79.3841']])->push([])]); $d = $this->details(); unset($d['lat'], $d['lng']);
        $this->postJson('/api/checkout/quote', $d)->assertOk()->assertJsonPath('covered', true)->assertJsonPath('zone', 'Downtown')->assertJsonPath('cart.delivery_fee', 499); $this->postJson('/api/checkout/quote', ['line1' => 'Nowhere 1'] + $d)->assertJsonPath('found', false);
    }

    public function test_minimum_order(): void { $this->addToCart('brown-butter-classic', 1); $this->postJson('/api/checkout', $this->details())->assertStatus(422)->assertJsonValidationErrors('cart'); }

    public function test_slots_fill_up_and_asap_closes(): void
    {
        $s = DeliverySlot::where('weekday', 4)->first(); $s->update(['capacity' => 1]); $at = ['slot_id' => $s->id, 'slot_date' => '2026-03-05'];
        $o = $this->order($at); $this->assertTrue($o->is_scheduled); $this->addToCart('brown-butter-classic', 4); $this->postJson('/api/checkout', $this->details($at))->assertJsonValidationErrors('slot_id');
        $this->travelTo('2026-03-04 23:30:00'); $this->postJson('/api/checkout', $this->details())->assertJsonValidationErrors('slot_id');
    }

    public function test_gift_order_with_points(): void
    {
        $c = $this->user('customer'); $this->actingAs($c); $o = $this->order(['points' => 1000, 'is_gift' => true, 'recipient_name' => 'Mina', 'gift_message' => 'Happy birthday', 'packaging' => 'ribbon']);
        $this->assertSame([1000, 1000, 400], [$o->points_redeemed, $o->points_discount_cents, $o->packaging_cents]); $this->assertSame(200, $c->loyalty->refresh()->points); $this->assertSame('Mina', $o->gift->recipient_name);
        $this->actingAs($this->user('admin'))->postJson("/api/admin/orders/{$o->id}/cancel", ['reason' => 'x'])->assertOk(); $this->assertSame(1200, $c->loyalty->refresh()->points); $this->assertSame(1200, $c->loyalty->lifetime_points);
    }
}
