<?php

namespace App\Services;

use App\Models\{CustomerProfile, LoyaltyAccount, LoyaltyTransaction, Order, User};
use Illuminate\Support\Facades\DB;

class Loyalty
{
    public function __construct(private Settings $settings) {}

    public function tier(int $lifetime): array
    {
        $t = collect($this->settings->get('loyalty.tiers'))->sortBy('from');
        return ['current' => $t->where('from', '<=', $lifetime)->last(), 'next' => $t->where('from', '>', $lifetime)->first()];
    }

    public static function pointsFor(int $cents, int $perDollar, float $multiplier = 1): int { return (int) floor(intdiv($cents, 100) * $perDollar * $multiplier); }

    /** Adds or removes points. The unique key makes repeats harmless. Returns false on a repeat. */
    public function move(User $u, int $points, string $type, ?string $note = null, ?string $key = null, ?int $orderId = null): bool
    {
        return DB::transaction(function () use ($u, $points, $type, $note, $key, $orderId) {
            LoyaltyAccount::firstOrCreate(['user_id' => $u->id]);
            $a = LoyaltyAccount::where('user_id', $u->id)->lockForUpdate()->first();
            if ($key && LoyaltyTransaction::where('unique_key', $key)->exists()) return false;
            $applied = max($points, -$a->points);
            $a->transactions()->create(['type' => $type, 'points' => $applied, 'note' => $note, 'unique_key' => $key, 'order_id' => $orderId]);
            $a->update(['points' => $a->points + $applied, 'lifetime_points' => $a->lifetime_points + ($applied > 0 && ! in_array($type, ['returned', 'adjustment']) ? $applied : 0)]);
            return true;
        });
    }

    public function earn(Order $o): void
    {
        if (! $u = $o->user) return;
        $rule = $this->settings->get('loyalty'); $m = $this->tier($u->loyalty?->lifetime_points ?? 0)['current']['multiplier'] ?? 1;
        $this->move($u, self::pointsFor($o->subtotal_cents - $o->discount_cents - $o->points_discount_cents, $rule['points_per_dollar'], $m), 'earned', "Order {$o->number}", "earn:{$o->id}", $o->id);
        if (($by = $u->profile?->referred_by) && ($friend = User::find($by)) && $rule['referral_points'] > 0) {
            if ($this->move($u, $rule['referral_points'], 'referral', 'Welcome from a friend', "referred:{$u->id}")) $this->move($friend, $rule['referral_points'], 'referral', 'A friend placed their first order', "referrer:{$u->id}");
        }
    }

    public function returnPoints(Order $o): void
    {
        if ($o->user && $o->points_redeemed) $this->move($o->user, $o->points_redeemed, 'returned', "Order {$o->number} cancelled", "return:{$o->id}", $o->id);
    }

    public function birthdays(): int
    {
        $n = 0; $p = (int) $this->settings->get('loyalty.birthday_points');
        if ($p < 1) return 0;
        foreach (CustomerProfile::with('user')->whereMonth('birthday', now()->month)->whereDay('birthday', now()->day)->get() as $c) {
            if ($c->user && $this->move($c->user, $p, 'birthday', 'Happy birthday', "birthday:{$c->user_id}:".now()->year)) $n++;
        }
        return $n;
    }

    /** Stamps and badges, worked out from delivered orders. */
    public function passport(User $u): array
    {
        $ids = $u->orders()->where('status', 'delivered')->pluck('id');
        $loose = DB::table('order_items')->whereIn('order_id', $ids)->whereNotNull('product_id')->selectRaw('product_id, sum(quantity * pieces) as n')->groupBy('product_id');
        $boxed = DB::table('cookie_box_items as c')->join('order_items as i', 'i.id', '=', 'c.order_item_id')->whereIn('i.order_id', $ids)->selectRaw('c.product_id, sum(c.quantity * i.quantity) as n')->groupBy('c.product_id');
        $eaten = DB::query()->fromSub($loose->unionAll($boxed), 'x')->selectRaw('product_id, sum(n) as n')->groupBy('product_id')->pluck('n', 'product_id')->map(fn ($n) => (int) $n);
        $flavours = \App\Models\Product::where('is_box_eligible', true)->with('images')->orderBy('id')->get();
        $orders = $ids->count(); $gifts = $u->orders()->whereIn('id', $ids)->where('is_gift', true)->count(); $boxes = DB::table('order_items')->whereIn('order_id', $ids)->whereNotNull('cookie_box_id')->count();
        $tasted = $flavours->filter(fn ($p) => ($eaten[$p->id] ?? 0) > 0)->count();
        $badge = fn ($name, $how, $have, $need) => compact('name', 'how') + ['progress' => min($have, $need), 'goal' => $need, 'earned' => $have >= $need];
        return [
            'cookies' => (int) $eaten->sum(), 'orders' => $orders, 'tasted' => $tasted,
            'stamps' => $flavours->map(fn ($p) => ['id' => $p->id, 'slug' => $p->slug, 'name' => $p->name, 'image' => $p->images->first()?->path, 'count' => $eaten[$p->id] ?? 0])->values(),
            'favourites' => $flavours->filter(fn ($p) => ($eaten[$p->id] ?? 0) > 0)->sortByDesc(fn ($p) => $eaten[$p->id])->take(3)->map(fn ($p) => $p->name)->values(),
            'badges' => [$badge('First bite', 'Receive your first order', $orders, 1), $badge('Curious palate', 'Try 5 different cookies', $tasted, 5), $badge('Full tray', 'Try every cookie on the menu', $tasted, max(1, $flavours->count())), $badge('Box architect', 'Build 3 of your own boxes', $boxes, 3), $badge('Good company', 'Send a gift order', $gifts, 1), $badge('Regular', 'Receive 10 orders', $orders, 10)],
        ];
    }
}
