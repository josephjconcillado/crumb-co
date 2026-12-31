<?php

namespace App\Http\Controllers;

use App\Models\{Delivery, DeliveryAssignment};
use App\Services\{Dispatch, Images, OrderFlow};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DriverController extends Controller
{
    public function __construct(private Dispatch $dispatch) {}

    private function mine(Request $r, int $id): Delivery { return Delivery::with('order')->where('driver_id', $r->user()->id)->findOrFail($id); }

    public function state(Request $r)
    {
        $u = $r->user(); $p = $u->driver; $b = app(\App\Services\Settings::class)->get('bakery'); $ok = $p?->approval === 'approved';
        $declined = DeliveryAssignment::where('driver_id', $u->id)->where('status', 'declined')->pluck('delivery_id');
        $done = $u->deliveries()->where('status', 'delivered');
        return [
            'profile' => ['name' => $u->name, 'phone' => $u->phone, 'photo' => $p?->photo_path, 'vehicle_type' => $p?->vehicle_type, 'vehicle_description' => $p?->vehicle_description, 'plate' => $p?->plate, 'approval' => $p?->approval, 'online' => (bool) $p?->is_online], 'bakery' => $b,
            'available' => $ok && $p->is_online ? Delivery::with('order')->where('status', 'waiting')->whereNull('driver_id')->whereNotIn('id', $declined)->whereHas('order', fn ($q) => $q->whereIn('status', ['baking', 'packing', 'ready']))->orderBy('id')->limit(20)->get()
                ->map(fn ($d) => ['id' => $d->id, 'number' => $d->order->number, 'neighbourhood' => $d->order->city.', '.substr($d->order->postal_code, 0, 3), 'distance_m' => $d->distance_m, 'duration_s' => $d->duration_s, 'pay' => $d->pay_cents, 'ready' => $d->order->status === 'ready', 'window_end' => $d->order->window_end->toIso8601String()]) : [],
            'active' => $u->deliveries()->with('order.items.contents.product', 'order.gift')->whereIn('status', Delivery::ACTIVE)->orderBy('assigned_at')->get()->map(fn ($d) => $this->full($d)),
            'history' => (clone $done)->with('order')->latest('delivered_at')->limit(30)->get()->map(fn ($d) => ['id' => $d->id, 'number' => $d->order->number, 'at' => $d->delivered_at->toIso8601String(), 'pay' => $d->pay_cents, 'distance_m' => $d->distance_m]),
            'earnings' => ['today' => (int) (clone $done)->whereDate('delivered_at', today())->sum('pay_cents'), 'week' => (int) (clone $done)->where('delivered_at', '>=', now()->startOfWeek())->sum('pay_cents'), 'total' => (int) (clone $done)->sum('pay_cents'), 'count' => (clone $done)->count()],
            'unread' => $u->unreadNotifications()->limit(5)->get()->map(fn ($n) => $n->data + ['id' => $n->id]),
        ];
    }

    private function full(Delivery $d): array
    {
        $o = $d->order;
        return ['id' => $d->id, 'status' => $d->status, 'number' => $o->number, 'order_ready' => in_array($o->status, ['ready', 'driver_assigned']), 'customer' => $o->is_gift ? $o->gift?->recipient_name : $o->customer_name, 'phone' => $o->phone, 'address' => trim($o->line1.($o->unit ? ", unit {$o->unit}" : '').", {$o->city} {$o->postal_code}"), 'instructions' => $o->instructions, 'is_gift' => $o->is_gift,
            'lat' => $o->lat, 'lng' => $o->lng, 'pickup' => ['lat' => $d->pickup_lat, 'lng' => $d->pickup_lng], 'route' => $d->route, 'distance_m' => $d->distance_m, 'duration_s' => $d->duration_s, 'pay' => $d->pay_cents, 'collect_cash' => $o->payment_method === 'cod' ? $o->total_cents : null, 'items' => $o->items->map(fn ($i) => "{$i->quantity} x {$i->name}".($i->variant_name ? " ({$i->variant_name})" : '')), 'window_end' => $o->window_end->toIso8601String()];
    }

    public function online(Request $r)
    {
        $on = $r->validate(['online' => 'required|boolean'])['online']; $p = $r->user()->driver;
        if ($on && $p?->approval !== 'approved') throw ValidationException::withMessages(['online' => 'The shop needs to approve your account first.']);
        if (! $on && $r->user()->deliveries()->whereIn('status', Delivery::ACTIVE)->exists()) throw ValidationException::withMessages(['online' => 'Finish your current delivery before going offline.']);
        $p->update(['is_online' => $on]);
        return $this->state($r);
    }

    public function accept(Request $r, int $id)
    {
        if (! $r->user()->driver?->is_online) throw ValidationException::withMessages(['delivery' => 'Go online to accept deliveries.']);
        $this->dispatch->assign(Delivery::findOrFail($id), $r->user()); return $this->state($r);
    }
    public function decline(Request $r, int $id) { $this->dispatch->decline(Delivery::where('status', 'waiting')->findOrFail($id), $r->user()); return $this->state($r); }

    public function step(Request $r, int $id)
    {
        $d = $r->validate(['status' => 'required|in:at_pickup,picked_up,on_the_way,arriving,delivered', 'pin' => 'required_if:status,delivered|nullable|digits:4']);
        $this->dispatch->advance($this->mine($r, $id), $d['status'], $d['pin'] ?? null); return $this->state($r);
    }

    public function location(Request $r, int $id)
    {
        $p = $r->validate(['lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180', 'heading' => 'nullable|numeric|between:0,360', 'accuracy' => 'nullable|numeric|min:0']);
        $d = $this->mine($r, $id); $this->dispatch->locate($d, $r->user(), $p); return ['status' => $d->refresh()->status];
    }

    public function problem(Request $r, int $id, OrderFlow $flow)
    {
        $d = $this->mine($r, $id); $d->update(['problem' => $r->validate(['problem' => 'required|string|max:300'])['problem']]);
        $flow->alertAdmins('delivery_problem', "Problem with {$d->order->number}", $d->problem, '/admin/orders/'.$d->order_id, true);
        return $this->state($r);
    }

    public function profile(Request $r, Images $images)
    {
        $d = $r->validate(['phone' => 'nullable|string|max:30', 'vehicle_type' => 'nullable|string|max:40', 'vehicle_description' => 'nullable|string|max:120', 'plate' => 'nullable|string|max:20', 'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:6144']);
        $r->user()->update(['phone' => $d['phone'] ?? null]); unset($d['phone'], $d['photo']);
        if ($r->hasFile('photo')) $d['photo_path'] = $images->store($r->file('photo'), 'drivers', 400);
        $r->user()->driver->update($d); return $this->state($r);
    }
}
