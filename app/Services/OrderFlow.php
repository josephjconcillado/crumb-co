<?php

namespace App\Services;

use App\Models\{AuditLog, Delivery, DeliveryStatusHistory, Inventory, Order, Role, User};
use App\Notifications\{OrderUpdate, StaffAlert};
use Illuminate\Support\Facades\{DB, Notification};
use Illuminate\Validation\ValidationException;

/** Every change to an order goes through here, so history, stock and messages stay in step. */
class OrderFlow
{
    public function __construct(private Geo $geo, private Settings $settings, private Loyalty $loyalty) {}

    public function log(Order $o, string $status, ?string $note = null): void
    {
        DeliveryStatusHistory::create(['order_id' => $o->id, 'status' => $status, 'note' => $note, 'actor_id' => auth()->id(), 'created_at' => now()]);
    }

    /** The order is real: paid, or cash on delivery. Safe to call twice. */
    public function confirm(Order $order): void
    {
        $done = DB::transaction(function () use ($order) {
            $o = Order::lockForUpdate()->find($order->id);
            if ($o->placed_at) return false;
            $paid = $o->payment_method === 'card';
            $o->update(['status' => $paid ? 'payment_confirmed' : 'received', 'placed_at' => now(), 'payment_status' => $paid ? 'paid' : 'due']);
            $this->log($o, 'received');
            if ($paid) $this->log($o, 'payment_confirmed');
            $this->createDelivery($o);
            if ($o->cart_id) DB::table('cart_items')->where('cart_id', $o->cart_id)->delete();
            if ($o->cart_id) DB::table('carts')->where('id', $o->cart_id)->update(['discount_code_id' => null]);
            return true;
        });
        $order->refresh();
        if (! $done) return;
        $this->tell($order, 'received');
        $this->alertAdmins('new_order', "New order {$order->number}", $order->customer_name.', $'.number_format($order->total_cents / 100, 2), '/admin/orders/'.$order->id, true);
    }

    private function createDelivery(Order $o): void
    {
        $b = $this->settings->get('bakery'); $r = $this->geo->route($b['lat'], $b['lng'], $o->lat, $o->lng);
        Delivery::create(['order_id' => $o->id, 'status' => 'waiting', 'pickup_lat' => $b['lat'], 'pickup_lng' => $b['lng'], 'distance_m' => $r['distance_m'], 'duration_s' => $r['duration_s'], 'route' => $r['route'], 'route_is_estimate' => $r['estimate'],
            'pay_cents' => \App\Models\DeliveryZone::find($o->delivery_zone_id)?->driver_pay_cents ?? 700]);
    }

    /** Kitchen steps: baking, packing, ready. They only move forward. */
    public function kitchen(Order $order, string $to): void
    {
        $steps = array_flip(Order::STEPS);
        DB::transaction(function () use ($order, $to, $steps) {
            $o = Order::lockForUpdate()->find($order->id);
            if (! in_array($to, Order::KITCHEN) || ! $o->isOpen() || $steps[$to] <= $steps[$o->status]) throw ValidationException::withMessages(['status' => 'This order cannot move to that step from where it is now.']);
            $o->update(['status' => $to]); $this->log($o, $to);
        });
        $order->refresh();
        if ($to === 'baking') { $this->tell($order, 'baking'); $this->offerToDrivers($order); }
        if ($to === 'ready') $this->tell($order, 'ready');
    }

    private function offerToDrivers(Order $o): void
    {
        if (! $o->delivery || $o->delivery->driver_id) return;
        $drivers = User::whereHas('driver', fn ($q) => $q->where('approval', 'approved')->where('is_online', true))->where('is_active', true)->get();
        Notification::send($drivers, new StaffAlert('delivery_request', 'New delivery available', "{$o->number}, {$o->city}, ".round($o->delivery->distance_m / 1000, 1).' km', '/driver'));
        if ($drivers->isEmpty()) $this->alertAdmins('driver_unavailable', 'No drivers are online', "{$o->number} has nobody to deliver it.", '/admin/dispatch');
    }

    /** Called by dispatch as the delivery progresses. */
    public function deliveryStep(Order $o, string $step, bool $moveOrder = true): void
    {
        if ($moveOrder) $o->update(['status' => $step] + ($step === 'delivered' ? ['delivered_at' => now()] : []));
        $this->log($o, $step);
        if ($step === 'delivered') {
            if ($o->payment_method === 'cod') { $o->update(['payment_status' => 'paid']); $o->payment->update(['status' => 'paid', 'paid_at' => now()]); }
            $this->loyalty->earn($o);
        }
        DB::afterCommit(fn () => $this->tell($o, $step));
    }

    public function cancel(Order $order, string $reason): void
    {
        $was = DB::transaction(function () use ($order, $reason) {
            $o = Order::lockForUpdate()->find($order->id); $was = $o->status;
            if (in_array($was, ['cancelled', 'delivered'])) return null;
            $o->update(['status' => 'cancelled']); $this->log($o, 'cancelled', $reason); $this->releaseStock($o);
            if ($o->discount_code_id) DB::table('discount_codes')->where('id', $o->discount_code_id)->where('used_count', '>', 0)->decrement('used_count');
            $this->loyalty->returnPoints($o);
            if ($d = $o->delivery) {
                $d->assignments()->where('status', 'accepted')->update(['status' => 'cancelled']);
                if ($d->driver) $d->driver->notify(new StaffAlert('delivery_cancelled', 'Delivery cancelled', $o->number, '/driver'));
                $d->update(['status' => 'cancelled']);
            }
            return $was;
        });
        $order->refresh();
        if ($was && $was !== 'pending_payment') $this->tell($order, 'cancelled');
    }

    /** Takes pieces out of stock inside the caller's transaction. */
    public function holdStock(array $pieces): void
    {
        ksort($pieces); // a fixed lock order prevents deadlocks
        foreach ($pieces as $productId => $n) {
            $s = Inventory::where('product_id', $productId)->lockForUpdate()->first();
            if (! $s || $s->quantity < $n) throw ValidationException::withMessages(['quantity' => (\App\Models\Product::find($productId)?->name ?? 'A cookie').' sold out while you were checking out. Update your cart to continue.']);
            $s->decrement('quantity', $n);
        }
    }

    private function releaseStock(Order $o): void
    {
        if (! $o->stock_held) return;
        foreach ($o->items()->with('contents')->get() as $i) {
            if ($i->product_id) Inventory::where('product_id', $i->product_id)->increment('quantity', $i->quantity * $i->pieces);
            foreach ($i->contents as $c) Inventory::where('product_id', $c->product_id)->increment('quantity', $i->quantity * $c->quantity);
        }
        $o->update(['stock_held' => false]);
    }

    public function tell(Order $o, string $event): void
    {
        if (! isset(OrderUpdate::COPY[$event])) return;
        $o->user ? $o->user->notify(new OrderUpdate($o, $event)) : Notification::route('mail', $o->email)->notify(new OrderUpdate($o, $event));
    }

    public function alertAdmins(string $kind, string $title, string $body, string $link, bool $mail = false): void
    {
        Notification::send(User::where('role_id', Role::where('name', 'admin')->value('id'))->where('is_active', true)->get(), new StaffAlert($kind, $title, $body, $link, $mail));
    }
}
