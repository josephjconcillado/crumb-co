<?php

namespace App\Services;

use App\Models\Order;
use Stripe\{Event, StripeClient, Webhook};

/** Thin wrapper around Stripe so tests can replace it. */
class StripeGateway
{
    private function client(): StripeClient { return new StripeClient(config('services.stripe.secret')); }

    /** Hosted Checkout shows cards, Apple Pay and Google Pay automatically when the device supports them. */
    public function createSession(Order $o): array
    {
        $s = $this->client()->checkout->sessions->create([
            'mode' => 'payment', 'customer_email' => $o->email, 'client_reference_id' => $o->number, 'metadata' => ['order_id' => $o->id],
            'payment_intent_data' => ['metadata' => ['order_id' => $o->id], 'description' => "Order {$o->number}"],
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => strtolower($o->currency), 'unit_amount' => $o->total_cents, 'product_data' => ['name' => "CRUMB & CO. order {$o->number}", 'description' => $o->items->map(fn ($i) => "{$i->quantity} x {$i->name}")->implode(', ')]]]],
            'success_url' => $o->trackingUrl().'&paid=1', 'cancel_url' => url('/checkout?cancelled=1'), 'expires_at' => now()->addMinutes(31)->timestamp,
        ], ['idempotency_key' => 'session-'.$o->idempotency_key]);
        return ['id' => $s->id, 'url' => $s->url];
    }

    public function session(string $id): array { $s = $this->client()->checkout->sessions->retrieve($id); return ['id' => $s->id, 'status' => $s->status, 'payment_status' => $s->payment_status, 'payment_intent' => $s->payment_intent, 'amount_total' => $s->amount_total]; }
    public function expire(string $id): void { $this->client()->checkout->sessions->expire($id); }
    public function refund(string $intent, int $cents, string $key): string { return $this->client()->refunds->create(['payment_intent' => $intent, 'amount' => $cents], ['idempotency_key' => $key])->id; }
    public function event(string $payload, string $signature): Event { return Webhook::constructEvent($payload, $signature, config('services.stripe.webhook_secret')); }
}
