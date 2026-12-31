<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Delivery, DriverProfile, User};
use App\Services\{Dispatch, Settings};
use Illuminate\Http\Request;

class DispatchController extends Controller
{
    public function __construct(private Dispatch $dispatch) {}

    public function board(Settings $s)
    {
        $open = Delivery::with('order', 'driver', 'lastLocation')->whereIn('status', ['waiting', ...Delivery::ACTIVE])->orderBy('id')->get();
        return [
            'bakery' => $s->get('bakery'),
            'deliveries' => $open->map(fn ($d) => ['id' => $d->id, 'order_id' => $d->order_id, 'number' => $d->order->number, 'status' => $d->status, 'order_status' => $d->order->status, 'lat' => $d->order->lat, 'lng' => $d->order->lng, 'address' => "{$d->order->line1}, {$d->order->city}", 'window_end' => $d->order->window_end->toIso8601String(), 'driver' => $d->driver?->only('id', 'name'), 'problem' => $d->problem, 'route' => $d->route, 'pin_locked' => $d->pin_attempts >= 5] + $this->dispatch->progress($d, $d->order)),
            'drivers' => DriverProfile::with('user', 'homeZone')->where('approval', 'approved')->where('is_online', true)->get()->map(fn ($p) => ['id' => $p->user_id, 'name' => $p->user->name, 'vehicle' => $p->vehicle_description, 'zone' => $p->homeZone?->name, 'active' => $open->where('driver_id', $p->user_id)->count()] + $this->dispatch->position($p)),
        ];
    }

    public function suggestions(Delivery $delivery) { return ['drivers' => $this->dispatch->suggest($delivery->load('order'))]; }
    public function assign(Request $r, Delivery $delivery, Settings $s) { $this->dispatch->assign($delivery, User::findOrFail($r->validate(['driver_id' => 'required|integer'])['driver_id']), $r->user()); return $this->board($s); }
    public function unassign(Delivery $delivery, Settings $s) { $this->dispatch->unassign($delivery); return $this->board($s); }

    /** The administrator may move a delivery on without the PIN. It is always recorded. */
    public function status(Request $r, Delivery $delivery, Settings $s)
    {
        $to = $r->validate(['status' => 'required|in:at_pickup,picked_up,on_the_way,arriving,delivered'])['status'];
        $this->dispatch->advance($delivery, $to, null, true); AuditLog::record('delivery.override', $delivery->order->number, ['to' => $to]);
        return $this->board($s);
    }

    public function resolve(Delivery $delivery, Settings $s) { $delivery->update(['problem' => null, 'pin_attempts' => 0]); AuditLog::record('delivery.resolve', $delivery->order->number); return $this->board($s); }

    public function history(Request $r)
    {
        $p = Delivery::with('order', 'driver')->whereIn('status', ['delivered', 'cancelled'])->latest('id')->paginate(40);
        return ['deliveries' => collect($p->items())->map(fn ($d) => ['id' => $d->id, 'order_id' => $d->order_id, 'number' => $d->order->number, 'status' => $d->status, 'driver' => $d->driver?->name, 'distance_m' => $d->distance_m, 'at' => ($d->delivered_at ?? $d->updated_at)->toIso8601String(), 'minutes' => $d->picked_up_at && $d->delivered_at ? (int) $d->picked_up_at->diffInMinutes($d->delivered_at) : null, 'on_time' => $d->delivered_at ? $d->delivered_at->lte($d->order->window_end) : null]), 'pages' => $p->lastPage()];
    }
}
