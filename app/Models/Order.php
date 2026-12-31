<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    /** Customer-facing steps, in order. */
    const STEPS = ['received', 'payment_confirmed', 'baking', 'packing', 'ready', 'driver_assigned', 'picked_up', 'on_the_way', 'arriving', 'delivered'];
    /** Steps the kitchen moves by hand. The rest are set by payments and deliveries. */
    const KITCHEN = ['baking', 'packing', 'ready'];

    protected $guarded = [];
    protected $hidden = ['tracking_token', 'delivery_pin', 'idempotency_key'];
    protected $casts = ['window_start' => 'datetime', 'window_end' => 'datetime', 'placed_at' => 'datetime', 'delivered_at' => 'datetime', 'is_scheduled' => 'boolean', 'is_gift' => 'boolean', 'stock_held' => 'boolean', 'lat' => 'float', 'lng' => 'float'];

    public function user() { return $this->belongsTo(User::class); }
    public function items() { return $this->hasMany(OrderItem::class); }
    public function payment() { return $this->hasOne(Payment::class); }
    public function delivery() { return $this->hasOne(Delivery::class); }
    public function gift() { return $this->hasOne(GiftMessage::class); }
    public function history() { return $this->hasMany(DeliveryStatusHistory::class)->orderBy('id'); }

    public function trackingUrl(): string { return url("/track/{$this->number}?t={$this->tracking_token}"); }
    public function isOpen(): bool { return ! in_array($this->status, ['delivered', 'cancelled', 'pending_payment']); }

    public function summary(): array
    {
        return [
            'id' => $this->id, 'number' => $this->number, 'status' => $this->status, 'payment_status' => $this->payment_status, 'payment_method' => $this->payment_method,
            'total' => $this->total_cents, 'created_at' => $this->created_at->toIso8601String(), 'window_start' => $this->window_start->toIso8601String(), 'window_end' => $this->window_end->toIso8601String(),
            'is_scheduled' => $this->is_scheduled, 'is_gift' => $this->is_gift, 'customer_name' => $this->customer_name, 'city' => $this->city,
            'items_count' => (int) $this->items->sum('quantity'),
        ];
    }

    public function lines(): array
    {
        return $this->items->map(fn ($i) => [
            'id' => $i->id, 'name' => $i->name, 'variant' => $i->variant_name, 'image' => $i->image, 'quantity' => $i->quantity, 'unit_price' => $i->unit_price_cents, 'total' => $i->line_total_cents,
            'gift_note' => $i->gift_note, 'product_id' => $i->product_id, 'contents' => $i->contents->map(fn ($c) => ['name' => $c->product->name, 'quantity' => $c->quantity, 'image' => $c->product->images->first()?->path])->values(),
        ])->values()->all();
    }

    public function totals(): array
    {
        return ['subtotal' => $this->subtotal_cents, 'discount' => $this->discount_cents, 'points_discount' => $this->points_discount_cents, 'packaging' => $this->packaging_cents, 'delivery_fee' => $this->delivery_fee_cents, 'tax' => $this->tax_cents, 'total' => $this->total_cents];
    }
}
