<?php

namespace App\Services;

use App\Models\{AuditLog, Delivery, DeliveryAssignment, DriverLocation, DriverProfile, Order, User};
use App\Notifications\StaffAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Dispatch
{
    const NEARBY_M = 400;

    public function __construct(private OrderFlow $flow, private Geo $geo, private Settings $settings) {}

    /** Gives a delivery to a driver. The row lock means two drivers can never both win it. */
    public function assign(Delivery $delivery, User $driver, ?User $by = null): Delivery
    {
        $old = null;
        $d = DB::transaction(function () use ($delivery, $driver, $by, &$old) {
            $d = Delivery::lockForUpdate()->with('order')->find($delivery->id);
            if ($driver->driver?->approval !== 'approved' || ! $driver->is_active) throw ValidationException::withMessages(['driver' => 'This driver is not approved to deliver.']);
            if (! $by && ($d->driver_id || $d->status !== 'waiting')) throw ValidationException::withMessages(['delivery' => 'Another driver has just taken this delivery.']);
            if (! in_array($d->status, ['waiting', 'assigned', 'at_pickup']) || ! $d->order->isOpen()) throw ValidationException::withMessages(['delivery' => 'This delivery has already left the bakery and cannot be reassigned.']);
            if ($d->driver_id === $driver->id) return $d;
            if ($d->driver_id) { $old = $d->driver; $d->assignments()->where('status', 'accepted')->update(['status' => 'reassigned']); }
            $d->update(['driver_id' => $driver->id, 'status' => 'assigned', 'assigned_at' => now(), 'at_pickup_at' => null]);
            $d->assignments()->create(['driver_id' => $driver->id, 'status' => 'accepted', 'assigned_by' => $by?->id]);
            if (! $old) $this->flow->deliveryStep($d->order, 'driver_assigned', $d->order->status === 'ready');
            return $d;
        });
        $old?->notify(new StaffAlert('assignment_changed', 'Delivery moved to another driver', $d->order->number, '/driver'));
        if ($by) $driver->notify(new StaffAlert('assignment_changed', 'You have a new delivery', $d->order->number, '/driver', true));
        if ($by) AuditLog::record('delivery.assign', $d->order->number, ['driver' => $driver->id]);
        return $d;
    }

    public function decline(Delivery $d, User $driver): void { $d->assignments()->firstOrCreate(['driver_id' => $driver->id, 'status' => 'declined']); }

    public function unassign(Delivery $delivery): void
    {
        $driver = DB::transaction(function () use ($delivery) {
            $d = Delivery::lockForUpdate()->with('order')->find($delivery->id);
            if (! in_array($d->status, ['assigned', 'at_pickup'])) throw ValidationException::withMessages(['delivery' => 'Only a delivery that has not been collected can be unassigned.']);
            $driver = $d->driver; $d->assignments()->where('status', 'accepted')->update(['status' => 'cancelled']);
            $d->update(['driver_id' => null, 'status' => 'waiting', 'assigned_at' => null, 'at_pickup_at' => null]);
            if ($d->order->status === 'driver_assigned') $d->order->update(['status' => 'ready']);
            DB::table('delivery_status_history')->where('order_id', $d->order_id)->where('status', 'driver_assigned')->delete();
            return $driver;
        });
        $driver?->notify(new StaffAlert('assignment_changed', 'A delivery was removed from your list', $delivery->order->number, '/driver'));
        $this->flow->alertAdmins('delivery_unassigned', 'Delivery needs a driver', $delivery->order->number, '/admin/dispatch');
        AuditLog::record('delivery.unassign', $delivery->order->number);
    }

    public function advance(Delivery $delivery, string $to, ?string $pin = null, bool $override = false): Delivery
    {
        $error = null;
        $d = DB::transaction(function () use ($delivery, $to, $pin, $override, &$error) {
            $d = Delivery::lockForUpdate()->with('order.payment', 'order.user')->find($delivery->id); $o = $d->order;
            if (! in_array($d->status, Delivery::FLOW[$to] ?? [])) throw ValidationException::withMessages(['status' => 'This delivery is not ready for that step.']);
            if ($to === 'picked_up' && ! in_array($o->status, ['ready', 'driver_assigned'])) throw ValidationException::withMessages(['status' => 'The kitchen has not marked this order ready yet.']);
            if ($to === 'delivered' && ! $override) {
                if ($d->pin_attempts >= 5) throw ValidationException::withMessages(['pin' => 'Too many wrong PINs. Call the bakery to finish this delivery.']);
                if (! hash_equals($o->delivery_pin, (string) $pin)) { $d->increment('pin_attempts'); $error = 'That PIN does not match. '.max(0, 5 - $d->pin_attempts).' tries left.'; return $d; }
            }
            $stamp = ['at_pickup' => 'at_pickup_at', 'picked_up' => 'picked_up_at', 'arriving' => 'arrived_at', 'delivered' => 'delivered_at'][$to] ?? null;
            $d->update(['status' => $to] + ($stamp ? [$stamp => now()] : []));
            if ($to !== 'at_pickup') $this->flow->deliveryStep($o, $to);
            if ($to === 'delivered') $d->assignments()->where('status', 'accepted')->update(['status' => 'completed']);
            return $d;
        });
        if ($error) throw ValidationException::withMessages(['pin' => $error]); // thrown after commit so the attempt is counted
        return $d;
    }

    /** Stores a GPS point. Refused unless this driver is on this delivery right now. */
    public function locate(Delivery $d, User $driver, array $p): void
    {
        abort_unless($d->driver_id === $driver->id && in_array($d->status, Delivery::ACTIVE), 409, 'Location sharing is off because this delivery is not active.');
        DriverLocation::create(['delivery_id' => $d->id, 'driver_id' => $driver->id, 'lat' => $p['lat'], 'lng' => $p['lng'], 'heading' => isset($p['heading']) ? (int) $p['heading'] : null, 'accuracy_m' => isset($p['accuracy']) ? (int) $p['accuracy'] : null, 'recorded_at' => now()]);
        if ($d->status === 'on_the_way' && Geo::metres($p['lat'], $p['lng'], $d->order->lat, $d->order->lng) <= self::NEARBY_M) $this->advance($d, 'arriving');
    }

    /** Distance left and arrival time. Before pickup this is the promised window. */
    public function progress(Delivery $d, Order $o): array
    {
        $loc = $d->lastLocation;
        if (! in_array($d->status, Delivery::VISIBLE)) return ['distance_m' => $d->distance_m, 'eta' => $o->window_end->toIso8601String(), 'live' => false];
        $left = $loc ? Geo::remaining($d->route, $loc->lat, $loc->lng) : $d->distance_m;
        $speed = max(2, $d->distance_m / max(60, $d->duration_s));
        return ['distance_m' => $left, 'eta' => now()->addSeconds((int) ($left / $speed) + 60)->toIso8601String(), 'live' => $loc !== null];
    }

    /** Where to place a driver on the dispatch map: live while delivering, otherwise their home zone. */
    public function position(DriverProfile $p): array
    {
        $live = Delivery::where('driver_id', $p->user_id)->whereIn('status', Delivery::ACTIVE)->with('lastLocation')->get()->pluck('lastLocation')->filter()->sortByDesc('id')->first();
        if ($live) return ['lat' => $live->lat, 'lng' => $live->lng, 'live' => true];
        $b = $this->settings->get('bakery');
        return $p->homeZone ? ['lat' => $p->homeZone->center_lat, 'lng' => $p->homeZone->center_lng, 'live' => false] : ['lat' => $b['lat'], 'lng' => $b['lng'], 'live' => false];
    }

    /** Ranks online drivers. Lower score is better: kilometres to the bakery, 5 km per open delivery, 3 km for another zone. */
    public function suggest(Delivery $d): array
    {
        return DriverProfile::with('user', 'homeZone')->where('approval', 'approved')->where('is_online', true)->whereHas('user', fn ($q) => $q->where('is_active', true))->get()
            ->reject(fn ($p) => $p->user_id === $d->driver_id)->map(function ($p) use ($d) {
                $at = $this->position($p); $km = Geo::metres($at['lat'], $at['lng'], $d->pickup_lat, $d->pickup_lng) * 1.35 / 1000;
                $busy = Delivery::where('driver_id', $p->user_id)->whereIn('status', Delivery::ACTIVE)->count(); $zone = $p->home_zone_id === $d->order->delivery_zone_id;
                return ['driver_id' => $p->user_id, 'name' => $p->user->name, 'km' => round($km, 1), 'active' => $busy, 'zone_match' => $zone, 'eta_min' => (int) ceil($km * 1000 / Geo::CITY_SPEED / 60 + $busy * 15), 'score' => round($km + $busy * 5 + ($zone ? 0 : 3), 2)];
            })->sortBy('score')->values()->all();
    }
}
