<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Delivery, DriverProfile, Role, User};
use App\Services\{Dispatch, Loyalty};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as Strong;

class PeopleController extends Controller
{
    public function customers(Request $r, Loyalty $l)
    {
        $q = User::where('role_id', Role::where('name', 'customer')->value('id'))->with('loyalty')->withCount(['orders as orders_count' => fn ($o) => $o->whereNotNull('placed_at')])->withSum(['orders as spent' => fn ($o) => $o->whereNotNull('placed_at')->where('status', '!=', 'cancelled')], 'total_cents')->latest();
        if ($s = $r->string('q')->limit(80, '')->toString()) { $k = '%'.addcslashes($s, '%_\\').'%'; $q->where(fn ($w) => $w->where('name', 'like', $k)->orWhere('email', 'like', $k)); }
        $p = $q->paginate(40);
        return ['customers' => collect($p->items())->map(fn ($u) => $u->only('id', 'name', 'email', 'phone', 'is_active', 'orders_count') + ['spent' => (int) $u->spent, 'points' => $u->loyalty?->points ?? 0, 'tier' => $l->tier($u->loyalty?->lifetime_points ?? 0)['current']['name'] ?? '', 'since' => $u->created_at->toIso8601String()]), 'pages' => $p->lastPage()];
    }

    private function customerOnly(User $u): void { abort_unless($u->is('customer'), 404); }

    public function customer(User $user)
    {
        $this->customerOnly($user);
        return ['customer' => $user->only('id', 'name', 'email', 'phone', 'is_active') + ['points' => $user->loyalty?->points ?? 0], 'orders' => $user->orders()->with('items')->whereNotNull('placed_at')->latest()->limit(50)->get()->map->summary(), 'transactions' => $user->loyalty ? $user->loyalty->transactions()->latest('id')->limit(30)->get(['id', 'type', 'points', 'note', 'created_at']) : []];
    }

    public function updateCustomer(Request $r, User $user)
    {
        $this->customerOnly($user); $on = $r->validate(['is_active' => 'required|boolean'])['is_active']; $user->update(['is_active' => $on]);
        if (! $on) DB::table('sessions')->where('user_id', $user->id)->delete();
        AuditLog::record($on ? 'customer.activate' : 'customer.deactivate', $user->email); return $this->customer($user);
    }

    public function points(Request $r, User $user, Loyalty $l)
    {
        $this->customerOnly($user); $d = $r->validate(['points' => 'required|integer|between:-100000,100000', 'note' => 'required|string|max:190']); $l->move($user, $d['points'], 'adjustment', $d['note']); AuditLog::record('loyalty.adjust', $user->email, $d); return $this->customer($user->refresh());
    }

    public function drivers()
    {
        return ['drivers' => DriverProfile::with('user', 'homeZone')->get()->map(function ($p) {
            $done = Delivery::where('deliveries.driver_id', $p->user_id)->where('deliveries.status', 'delivered'); $n = (clone $done)->count();
            $onTime = (clone $done)->join('orders', 'orders.id', '=', 'deliveries.order_id')->whereColumn('deliveries.delivered_at', '<=', 'orders.window_end')->count();
            return ['id' => $p->user_id, 'name' => $p->user->name, 'email' => $p->user->email, 'phone' => $p->user->phone, 'is_active' => $p->user->is_active, 'approval' => $p->approval, 'is_online' => $p->is_online, 'photo' => $p->photo_path, 'vehicle_type' => $p->vehicle_type, 'vehicle_description' => $p->vehicle_description, 'plate' => $p->plate, 'home_zone_id' => $p->home_zone_id, 'zone' => $p->homeZone?->name,
                'delivered' => $n, 'on_time' => $n ? round($onTime / $n * 100) : null, 'minutes' => $n ? round((clone $done)->whereNotNull('picked_up_at')->selectRaw('avg(timestampdiff(minute, picked_up_at, delivered_at)) as m')->value('m')) : null, 'earned' => (int) (clone $done)->sum('pay_cents'), 'active' => Delivery::where('driver_id', $p->user_id)->whereIn('status', Delivery::ACTIVE)->count()];
        })];
    }

    public function saveDriver(Request $r, ?int $id = null)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($id)], 'phone' => 'nullable|string|max:30', 'password' => [$id ? 'nullable' : 'required', Strong::min(10)], 'is_active' => 'boolean', 'approval' => 'required|in:pending,approved,suspended', 'vehicle_type' => 'nullable|string|max:40', 'vehicle_description' => 'nullable|string|max:120', 'plate' => 'nullable|string|max:20', 'home_zone_id' => 'nullable|exists:delivery_zones,id']);
        DB::transaction(function () use ($d, $id) {
            $u = $id ? User::whereHas('driver')->findOrFail($id) : new User(['role_id' => Role::where('name', 'driver')->value('id'), 'email_verified_at' => now()]);
            $u->fill(['name' => $d['name'], 'email' => strtolower($d['email']), 'phone' => $d['phone'] ?? null, 'is_active' => $d['is_active'] ?? true] + (($d['password'] ?? null) ? ['password' => $d['password']] : []))->save();
            $off = $d['approval'] !== 'approved' || ! $u->is_active;
            DriverProfile::updateOrCreate(['user_id' => $u->id], collect($d)->only('approval', 'vehicle_type', 'vehicle_description', 'plate', 'home_zone_id')->all() + ($off ? ['is_online' => false] : []));
            if (! $u->is_active) DB::table('sessions')->where('user_id', $u->id)->delete();
        });
        AuditLog::record($id ? 'driver.update' : 'driver.create', $d['email'], ['approval' => $d['approval']]);
        return $this->drivers();
    }
}
