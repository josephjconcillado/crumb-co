<?php

namespace App\Http\Controllers;

use App\Models\{CookieBox, DiscountCode, ProductVariant};
use App\Services\{CartService, Checkout, Payments};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function __construct(private CartService $carts) {}

    private function out(Request $r) { $c = $this->carts->current($r); return $c ? $this->carts->price($c, $r->user()) : ['items' => [], 'count' => 0, 'code' => null, 'code_error' => null, 'subtotal' => 0, 'discount' => 0, 'points_used' => 0, 'points_discount' => 0, 'packaging' => 0, 'delivery_fee' => null, 'tax' => 0, 'total' => 0]; }

    public function show(Request $r) { return $this->out($r); }

    public function add(Request $r)
    {
        $d = $r->validate(['variant_id' => 'required|integer', 'quantity' => 'required|integer|between:1,50']);
        $v = ProductVariant::where('is_active', true)->whereHas('product', fn ($q) => $q->where('is_active', true))->findOrFail($d['variant_id']);
        $cart = $this->carts->current($r, true);
        DB::transaction(fn () => $this->carts->addVariant($cart, $v, $d['quantity']));
        return $this->carts->price($cart, $r->user());
    }

    public function addBox(Request $r)
    {
        $d = $r->validate(['box_id' => 'required|integer', 'contents' => 'required|array|min:1|max:24', 'contents.*.product_id' => 'required|integer|distinct', 'contents.*.quantity' => 'required|integer|between:1,48', 'gift_note' => 'nullable|string|max:240']);
        $cart = $this->carts->current($r, true);
        $this->carts->addBox($cart, CookieBox::where('is_active', true)->findOrFail($d['box_id']), collect($d['contents'])->pluck('quantity', 'product_id')->all(), $d['gift_note'] ?? null);
        return $this->carts->price($cart, $r->user());
    }

    public function update(Request $r, int $item)
    {
        $q = $r->validate(['quantity' => 'required|integer|between:0,50'])['quantity']; $cart = $this->carts->current($r); abort_unless($cart, 404);
        $i = $cart->items()->findOrFail($item);
        DB::transaction(function () use ($i, $q, $cart) { $before = $i->quantity; $q ? $i->update(['quantity' => $q]) : $i->delete(); if ($q > $before) $this->carts->assertStock($cart); });
        return $this->carts->price($cart, $r->user());
    }

    public function code(Request $r)
    {
        $d = $r->validate(['code' => 'nullable|string|max:40']); $cart = $this->carts->current($r); abort_unless($cart, 404);
        if (! ($d['code'] ?? null)) { $cart->update(['discount_code_id' => null]); return $this->carts->price($cart->refresh(), $r->user()); }
        $c = DiscountCode::where('code', strtoupper(trim($d['code'])))->first();
        $why = $c ? $this->carts->codeProblem($c, $this->carts->price($cart, $r->user())['subtotal'], $r->user()) : 'We do not recognise this code.';
        if ($why) throw ValidationException::withMessages(['code' => $why]);
        $cart->update(['discount_code_id' => $c->id]);
        return $this->carts->price($cart->refresh(), $r->user());
    }

    private const ADDRESS = ['line1' => 'required|string|max:190', 'unit' => 'nullable|string|max:40', 'city' => 'required|string|max:90', 'province' => 'required|string|max:40', 'postal_code' => ['required', 'regex:/^[A-Za-z]\d[A-Za-z][ -]?\d[A-Za-z]\d$/'], 'lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180'];

    /** Delivery area, fee, times and a full price for the checkout screen. */
    public function quote(Request $r, Checkout $checkout)
    {
        $d = $r->validate(self::ADDRESS + ['points' => 'nullable|integer|min:0', 'packaging' => 'nullable|string|max:40'], ['postal_code.regex' => 'Enter a Canadian postal code, like M5T 2C7.']);
        $cart = $this->carts->current($r); abort_unless($cart, 404, 'Your cart is empty.');
        $x = $checkout->delivery($d); $z = $x['zone'] ?? null;
        return ['found' => $x['found'], 'covered' => $x['covered'] ?? false, 'lat' => $x['lat'] ?? null, 'lng' => $x['lng'] ?? null, 'zone' => $z?->name, 'min_order' => $z?->min_order_cents, 'free_over' => $z?->free_over_cents, 'distance_m' => $x['route']['distance_m'] ?? null,
            'asap' => ($x['asap'] ?? null) ? ['start' => $x['asap']['start']->toIso8601String(), 'end' => $x['asap']['end']->toIso8601String()] : null, 'slots' => $x['slots'] ?? [],
            'cart' => $this->carts->price($cart, $r->user(), $z?->fee_cents, $z?->free_over_cents, (int) ($d['points'] ?? 0), $d['packaging'] ?? 'classic')];
    }

    public function checkout(Request $r, Checkout $checkout)
    {
        $s = app(\App\Services\Settings::class);
        $methods = array_filter([config('services.stripe.secret') ? 'card' : null, $s->get('cod_enabled') ? 'cod' : null]);
        $d = $r->validate(self::ADDRESS + [
            'idempotency_key' => 'required|uuid', 'name' => 'required|string|max:120', 'email' => 'required|email:rfc|max:190', 'phone' => ['required', 'regex:/^[0-9+() .-]{10,20}$/'], 'instructions' => 'nullable|string|max:500',
            'slot_id' => 'nullable|integer', 'slot_date' => 'required_with:slot_id|nullable|date_format:Y-m-d', 'payment_method' => 'required|in:'.implode(',', $methods), 'points' => 'nullable|integer|min:0',
            'is_gift' => 'boolean', 'recipient_name' => 'required_if:is_gift,true|nullable|string|max:120', 'gift_message' => 'nullable|string|max:500', 'is_anonymous' => 'boolean', 'packaging' => 'nullable|string|in:'.implode(',', array_column($s->get('packaging'), 'key')),
            'accept_allergens' => 'accepted',
        ], ['accept_allergens.accepted' => 'Confirm that you have read the allergen information.', 'phone.regex' => 'Enter a phone number with area code.', 'postal_code.regex' => 'Enter a Canadian postal code, like M5T 2C7.', 'payment_method.in' => 'Choose one of the payment methods shown.']);
        $cart = $this->carts->current($r); abort_unless($cart, 422, 'Your cart is empty.');
        $res = $checkout->place($cart, ['email' => strtolower($d['email'])] + $d, $r->user());
        $o = $res['order'];
        return ['number' => $o->number, 'track' => "/track/{$o->number}?t={$o->tracking_token}", 'redirect' => $res['redirect']];
    }
}
