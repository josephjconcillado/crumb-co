<?php

namespace App\Http\Controllers;

use App\Models\{Delivery, Order};
use App\Notifications\TrackingLink;
use App\Services\{Dispatch, Payments, Settings};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

class TrackController extends Controller
{
    private function find(Request $r, string $number): Order
    {
        $o = Order::where('number', $number)->first(); $t = (string) $r->header('X-Track-Token');
        abort_unless($o && $t !== '' && hash_equals($o->tracking_token, $t), 404, 'This tracking link is not valid. Use the link in your confirmation email.');
        return $o;
    }

    /** Full page data. The driver's position is present only between collection and delivery. */
    public function show(Request $r, string $number, Settings $s, Dispatch $dispatch, Payments $pay)
    {
        $o = $this->find($r, $number);
        if ($o->status === 'pending_payment') { $pay->sync($o); $o->refresh(); }
        $o->load('items.contents.product.images', 'history', 'delivery.driver.driver', 'delivery.lastLocation', 'gift');
        $d = $o->delivery; $b = $s->get('bakery'); $times = $o->history->pluck('created_at', 'status');
        $steps = collect(Order::STEPS)->map(fn ($k) => ['key' => $k, 'at' => ($times[$k] ?? null)?->toIso8601String()]);
        return $o->summary() + [
            'steps' => $steps, 'lines' => $o->lines(), 'totals' => $o->totals(), 'currency' => $o->currency,
            'pin' => $o->isOpen() ? $o->delivery_pin : null, 'address' => trim("{$o->line1}, {$o->city}"), 'gift' => $o->gift ? ['recipient' => $o->gift->recipient_name, 'message' => $o->gift->message] : null,
            'bakery' => ['lat' => $b['lat'], 'lng' => $b['lng'], 'address' => $b['address']], 'destination' => ['lat' => $o->lat, 'lng' => $o->lng],
            'route' => $d?->route, 'route_is_estimate' => $d?->route_is_estimate, 'live' => $this->liveData($o, $d, $dispatch),
        ];
    }

    /** The small response the tracking page asks for every few seconds. */
    public function live(Request $r, string $number, Dispatch $dispatch)
    {
        $o = $this->find($r, $number)->load('delivery.driver.driver', 'delivery.lastLocation');
        return ['status' => $o->status, 'live' => $this->liveData($o, $o->delivery, $dispatch)];
    }

    private function liveData(Order $o, ?Delivery $d, Dispatch $dispatch): ?array
    {
        if (! $d) return null;
        $p = $dispatch->progress($d, $o); $show = in_array($d->status, Delivery::VISIBLE); $l = $show ? $d->lastLocation : null; $u = $d->driver;
        return ['delivery_status' => $d->status, 'distance_m' => $p['distance_m'], 'eta' => $p['eta'],
            'driver' => $u && ($show || in_array($d->status, ['assigned', 'at_pickup'])) ? ['name' => explode(' ', $u->name)[0], 'photo' => $u->driver?->photo_path, 'vehicle' => trim(($u->driver?->vehicle_description ?? '')), 'plate' => $u->driver?->plate] : null,
            'position' => $l ? ['lat' => $l->lat, 'lng' => $l->lng, 'heading' => $l->heading, 'at' => $l->recorded_at->toIso8601String()] : null];
    }

    /** Emails the secure link again. The answer never says whether the order exists. */
    public function resend(Request $r)
    {
        $d = $r->validate(['number' => 'required|string|max:30', 'email' => 'required|email|max:190']);
        $o = Order::where('number', strtoupper(trim($d['number'])))->where('email', strtolower($d['email']))->first();
        if ($o) Notification::route('mail', $o->email)->notify(new TrackingLink($o));
        return ['message' => 'If those details match an order, the tracking link is on its way to your inbox.'];
    }
}
