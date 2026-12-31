<?php

namespace App\Services;

use App\Models\{Cart, DiscountCode, Order, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Checkout
{
    public function __construct(private CartService $carts, private Geo $geo, private Schedule $schedule, private Settings $settings, private OrderFlow $flow, private Payments $payments, private Loyalty $loyalty) {}

    /** Resolves an address to a point, a zone and delivery times. A pin placed on the map wins over the geocoder. */
    public function delivery(array $a): array
    {
        $point = isset($a['lat'], $a['lng']) ? ['lat' => (float) $a['lat'], 'lng' => (float) $a['lng']] : $this->geo->geocode($a);
        if (! $point) return ['found' => false];
        $zone = $this->geo->zoneFor($point['lat'], $point['lng']); $b = $this->settings->get('bakery');
        if (! $zone) return ['found' => true, 'covered' => false] + $point;
        $r = $this->geo->route($b['lat'], $b['lng'], $point['lat'], $point['lng']);
        return ['found' => true, 'covered' => true, 'zone' => $zone, 'route' => $r, 'asap' => $this->schedule->asap($r['duration_s']), 'slots' => $this->schedule->slots()] + $point;
    }

    /** @return array{order: Order, redirect: ?string} */
    public function place(Cart $cart, array $in, ?User $user): array
    {
        if ($seen = Order::where('idempotency_key', $in['idempotency_key'])->first()) {   // double click or retry
            if ($seen->cart_id !== $cart->id) throw ValidationException::withMessages(['idempotency_key' => 'Reload the page and try again.']);
            return ['order' => $seen, 'redirect' => $seen->status === 'pending_payment' ? $this->payments->start($seen) : null];
        }
        foreach (Order::where('cart_id', $cart->id)->where('status', 'pending_payment')->get() as $old) {
            if (! $this->payments->abandon($old, 'Replaced by a new checkout')) throw ValidationException::withMessages(['cart' => "Order {$old->number} is already paid. Check your email for the tracking link."]);
        }
        $d = $this->delivery($in);
        if (! $d['found']) throw ValidationException::withMessages(['line1' => 'We could not find this address. Place the pin on the map instead.']);
        if (! $d['covered']) throw ValidationException::withMessages(['line1' => 'We do not deliver to this address yet.']);
        $zone = $d['zone'];
        $when = $in['slot_id'] ?? null ? $this->schedule->find($in['slot_id'], $in['slot_date']) : $d['asap'];
        if (! $when) throw ValidationException::withMessages(['slot_id' => 'That delivery time has just filled up or closed. Choose another one.']);

        $order = DB::transaction(function () use ($cart, $in, $user, $d, $zone, $when) {
            Cart::lockForUpdate()->find($cart->id);
            if ($dup = Order::where('idempotency_key', $in['idempotency_key'])->first()) return $dup;
            if (isset($when['id'])) {           // the slot row is the lock for its remaining places
                \App\Models\DeliverySlot::lockForUpdate()->find($when['id']);
                if (! $this->schedule->find($when['id'], $in['slot_date'])) throw ValidationException::withMessages(['slot_id' => 'That delivery time has just filled up. Choose another one.']);
            }
            $code = $cart->discount_code_id ? DiscountCode::lockForUpdate()->find($cart->discount_code_id) : null;
            $q = $this->carts->price($cart, $user, $zone->fee_cents, $zone->free_over_cents, (int) ($in['points'] ?? 0), ($in['is_gift'] ?? false) ? ($in['packaging'] ?? 'classic') : 'classic');
            if (! $q['items']) throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            if ($q['subtotal'] < $zone->min_order_cents) throw ValidationException::withMessages(['cart' => 'The minimum order for this area is $'.number_format($zone->min_order_cents / 100, 2).'.']);
            if ($code && ($why = $this->carts->codeProblem($code, $q['subtotal'], $user, $in['email']))) throw ValidationException::withMessages(['code' => $why]);
            if ($q['total'] < 50 && $in['payment_method'] === 'card') throw ValidationException::withMessages(['payment_method' => 'Card payments start at $0.50.']);
            $this->flow->holdStock($this->carts->pieces($cart));

            $year = now()->year; DB::table('order_sequences')->insertOrIgnore(['year' => $year, 'last' => 0]);
            $n = DB::table('order_sequences')->where('year', $year)->lockForUpdate()->value('last') + 1; DB::table('order_sequences')->where('year', $year)->update(['last' => $n]);

            $o = Order::create([
                'number' => sprintf('CRUMB-%d-%06d', $year, $n), 'tracking_token' => Str::random(48), 'idempotency_key' => $in['idempotency_key'], 'user_id' => $user?->id, 'cart_id' => $cart->id,
                'status' => 'pending_payment', 'payment_method' => $in['payment_method'], 'payment_status' => 'pending',
                'customer_name' => $in['name'], 'email' => $in['email'], 'phone' => $in['phone'], 'line1' => $in['line1'], 'unit' => $in['unit'] ?? null, 'city' => $in['city'], 'province' => $in['province'], 'postal_code' => strtoupper($in['postal_code']),
                'lat' => $d['lat'], 'lng' => $d['lng'], 'instructions' => $in['instructions'] ?? null, 'is_scheduled' => isset($when['id']), 'window_start' => $when['start'], 'window_end' => $when['end'], 'delivery_slot_id' => $when['id'] ?? null, 'delivery_zone_id' => $zone->id,
                'discount_code_id' => $q['discount'] ? $code?->id : null, 'subtotal_cents' => $q['subtotal'], 'discount_cents' => $q['discount'], 'points_redeemed' => $q['points_used'], 'points_discount_cents' => $q['points_discount'],
                'packaging_cents' => $q['packaging'], 'delivery_fee_cents' => $q['delivery_fee'], 'tax_cents' => $q['tax'], 'total_cents' => $q['total'], 'currency' => $this->settings->get('currency'),
                'delivery_pin' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT), 'is_gift' => (bool) ($in['is_gift'] ?? false),
            ]);
            foreach ($q['items'] as $l) {
                $item = $o->items()->create(['product_id' => $l['product_id'], 'variant_id' => $l['variant_id'], 'cookie_box_id' => $l['cookie_box_id'], 'name' => $l['name'], 'variant_name' => $l['variant'], 'image' => $l['image'], 'unit_price_cents' => $l['unit_price'], 'quantity' => $l['quantity'], 'pieces' => $l['pieces'], 'line_total_cents' => $l['total'], 'gift_note' => $l['gift_note']]);
                foreach ($l['contents'] as $c) $item->contents()->create(['product_id' => $c['product_id'], 'quantity' => $c['quantity']]);
            }
            if ($o->is_gift) $o->gift()->create(['recipient_name' => $in['recipient_name'], 'message' => $in['gift_message'] ?? null, 'is_anonymous' => (bool) ($in['is_anonymous'] ?? false), 'packaging' => $in['packaging'] ?? 'classic']);
            $o->payment()->create(['provider' => $in['payment_method'] === 'card' ? 'stripe' : 'cash', 'status' => 'pending', 'amount_cents' => $q['total']]);
            if ($o->discount_code_id) $code->increment('used_count');
            if ($q['points_used']) $this->loyalty->move($user, -$q['points_used'], 'redeemed', "Order {$o->number}", "redeem:{$o->id}", $o->id);
            return $o;
        });
        if ($order->status !== 'pending_payment') return ['order' => $order, 'redirect' => null];
        if ($order->payment_method === 'cod') { $this->flow->confirm($order); return ['order' => $order, 'redirect' => null]; }
        try { return ['order' => $order, 'redirect' => $this->payments->start($order)]; }
        catch (\Throwable $e) {
            report($e); $this->flow->cancel($order, 'Card payment could not start');
            throw ValidationException::withMessages(['payment_method' => 'Card payment is not available right now. You have not been charged.']);
        }
    }
}
