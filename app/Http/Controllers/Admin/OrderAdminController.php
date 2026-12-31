<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Delivery, Inventory, Order, Payment};
use App\Services\{OrderFlow, Payments};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderAdminController extends Controller
{
    const GROUPS = ['pending' => ['received', 'payment_confirmed'], 'kitchen' => ['baking', 'packing'], 'ready' => ['ready', 'driver_assigned'], 'out' => ['picked_up', 'on_the_way', 'arriving'], 'done' => ['delivered'], 'cancelled' => ['cancelled'], 'unpaid' => ['pending_payment']];

    public function dashboard()
    {
        $real = fn () => Order::whereNotNull('placed_at')->where('status', '!=', 'cancelled'); $today = $real()->where('placed_at', '>=', today());
        $count = fn (string $g) => Order::whereIn('status', self::GROUPS[$g])->count();
        $days = $real()->where('placed_at', '>=', today()->subDays(13))->selectRaw('date(placed_at) as d, sum(total_cents) as total, count(*) as n')->groupBy('d')->get()->keyBy('d');
        return [
            'today' => ['revenue' => (int) (clone $today)->sum('total_cents'), 'orders' => (clone $today)->count(), 'average' => (int) (clone $today)->avg('total_cents'), 'delivered' => Order::where('delivered_at', '>=', today())->count()],
            'now' => ['pending' => $count('pending'), 'kitchen' => $count('kitchen'), 'ready' => $count('ready'), 'out' => $count('out'), 'unassigned' => Delivery::where('status', 'waiting')->whereHas('order', fn ($q) => $q->whereIn('status', ['packing', 'ready']))->count()],
            'days' => collect(range(13, 0))->map(fn ($i) => today()->subDays($i)->toDateString())->map(fn ($d) => ['date' => $d, 'revenue' => (int) ($days[$d]->total ?? 0), 'orders' => (int) ($days[$d]->n ?? 0)]),
            'best' => DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->whereNotNull('o.placed_at')->where('o.status', '!=', 'cancelled')->where('o.placed_at', '>=', now()->subDays(30))->selectRaw('i.name, sum(i.quantity) as sold, sum(i.line_total_cents) as revenue')->groupBy('i.name')->orderByDesc('revenue')->limit(6)->get(),
            'low' => Inventory::join('products as p', 'p.id', '=', 'inventory.product_id')->whereNull('p.deleted_at')->where('p.is_active', true)->whereColumn('inventory.quantity', '<=', 'inventory.low_stock_at')->orderBy('inventory.quantity')->get(['p.id', 'p.name', 'inventory.quantity']),
        ];
    }

    public function index(Request $r)
    {
        $f = $r->validate(['q' => 'nullable|string|max:80', 'group' => 'nullable|in:'.implode(',', array_keys(self::GROUPS)), 'page' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date']);
        $q = Order::with('items', 'delivery.driver')->latest('id');
        if ($g = $f['group'] ?? null) $q->whereIn('status', self::GROUPS[$g]); else $q->where('status', '!=', 'pending_payment');
        if ($s = $f['q'] ?? null) { $l = '%'.addcslashes($s, '%_\\').'%'; $q->where(fn ($w) => $w->where('number', 'like', $l)->orWhere('customer_name', 'like', $l)->orWhere('email', 'like', $l)->orWhere('phone', 'like', $l)); }
        if ($f['from'] ?? null) $q->where('created_at', '>=', $f['from']); if ($f['to'] ?? null) $q->where('created_at', '<', \Carbon\Carbon::parse($f['to'])->addDay());
        $p = $q->paginate(30);
        return ['orders' => collect($p->items())->map(fn ($o) => $o->summary() + ['driver' => $o->delivery?->driver?->name, 'problem' => $o->delivery?->problem]), 'pages' => $p->lastPage(), 'total' => $p->total()];
    }

    public function show(Order $order)
    {
        $o = $order->load('items.contents.product.images', 'history', 'delivery.driver', 'payment.transactions', 'gift');
        return $o->summary() + ['email' => $o->email, 'phone' => $o->phone, 'address' => trim($o->line1.($o->unit ? ", unit {$o->unit}" : '').", {$o->city}, {$o->province} {$o->postal_code}"), 'instructions' => $o->instructions, 'user_id' => $o->user_id, 'lines' => $o->lines(), 'totals' => $o->totals(), 'gift' => $o->gift,
            'history' => $o->history->map(fn ($h) => ['status' => $h->status, 'note' => $h->note, 'at' => $h->created_at->toIso8601String()]), 'track' => "/track/{$o->number}?t={$o->tracking_token}",
            'payment' => $o->payment ? ['provider' => $o->payment->provider, 'status' => $o->payment->status, 'amount' => $o->payment->amount_cents, 'refunded' => $o->payment->refunded_cents, 'paid' => (bool) $o->payment->paid_at, 'intent' => $o->payment->intent_id, 'transactions' => $o->payment->transactions->map(fn ($t) => ['type' => $t->type, 'amount' => $t->amount_cents, 'at' => $t->created_at->toIso8601String(), 'reason' => $t->payload['reason'] ?? null])] : null,
            'delivery' => $o->delivery ? ['id' => $o->delivery->id, 'status' => $o->delivery->status, 'driver' => $o->delivery->driver?->only('id', 'name'), 'problem' => $o->delivery->problem, 'distance_m' => $o->delivery->distance_m] : null];
    }

    public function step(Request $r, Order $order, OrderFlow $flow)
    {
        $to = $r->validate(['status' => 'required|in:baking,packing,ready'])['status']; $flow->kitchen($order, $to); AuditLog::record('order.step', $order->number, ['to' => $to]);
        return $this->show($order->refresh());
    }

    /** Cancels, and refunds a card payment in full unless told not to. */
    public function cancel(Request $r, Order $order, OrderFlow $flow, Payments $pay)
    {
        $d = $r->validate(['reason' => 'required|string|max:300', 'refund' => 'boolean']);
        abort_if(in_array($order->status, ['delivered', 'cancelled']), 422, 'This order is already closed.');
        if ($order->status === 'pending_payment') $pay->abandon($order, $d['reason']);
        else {
            $flow->cancel($order, $d['reason']);
            if (($d['refund'] ?? true) && $order->payment?->paid_at && ($left = $order->payment->amount_cents - $order->payment->refunded_cents) > 0) $pay->refund($order, $left, $d['reason']);
        }
        AuditLog::record('order.cancel', $order->number, $d);
        return $this->show($order->refresh());
    }

    public function refund(Request $r, Order $order, Payments $pay)
    {
        $d = $r->validate(['amount' => 'required|integer|min:1', 'reason' => 'required|string|max:300']); $pay->refund($order, $d['amount'], $d['reason']);
        return $this->show($order->refresh());
    }
}
