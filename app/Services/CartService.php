<?php

namespace App\Services;

use App\Models\{Cart, CartItem, CookieBox, DiscountCode, Product, ProductVariant, User, WeeklySpecial};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cookie, DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Finds the visitor's cart and works out every price. The browser never sends a price. */
class CartService
{
    const COOKIE = 'crumb_cart';

    public function __construct(private Settings $settings) {}

    public function current(Request $r, bool $create = false): ?Cart
    {
        $token = $r->cookie(self::COOKIE);
        $guest = is_string($token) && strlen($token) === 48 ? Cart::where('token_hash', hash('sha256', $token))->first() : null;
        if ($user = $r->user()) {
            $mine = Cart::where('user_id', $user->id)->first();
            if ($guest && ! $guest->user_id) {            // merge the guest cart after login
                if (! $mine) { $guest->update(['user_id' => $user->id]); return $guest; }
                $guest->items()->update(['cart_id' => $mine->id]);
                if (! $mine->discount_code_id) $mine->update(['discount_code_id' => $guest->discount_code_id]);
                $guest->delete();
            }
            if ($mine || ! $create) return $mine;
            return Cart::create(['token_hash' => hash('sha256', Str::random(48)), 'user_id' => $user->id]);
        }
        if ($guest && ! $guest->user_id) return $guest;
        if (! $create) return null;
        $token = Str::random(48);
        Cookie::queue(cookie(self::COOKIE, $token, 60 * 24 * 60, httpOnly: true, sameSite: 'lax', secure: config('session.secure')));
        return Cart::create(['token_hash' => hash('sha256', $token)]);
    }

    public function addVariant(Cart $cart, ProductVariant $v, int $qty): void
    {
        $item = $cart->items()->firstOrNew(['variant_id' => $v->id]);
        $item->quantity = min(50, ($item->quantity ?? 0) + $qty); $item->save(); $cart->touch();
        $this->assertStock($cart);
    }

    /** @param array<int,int> $contents product id => quantity */
    public function addBox(Cart $cart, CookieBox $box, array $contents, ?string $note): void
    {
        if (array_sum($contents) !== $box->size) throw ValidationException::withMessages(['contents' => "This box holds {$box->size} cookies. Fill every space first."]);
        if (Product::whereKey(array_keys($contents))->where('is_active', true)->where('is_box_eligible', true)->count() !== count($contents)) throw ValidationException::withMessages(['contents' => 'One of these cookies can no longer go in a box.']);
        DB::transaction(function () use ($cart, $box, $contents, $note) {
            $item = $cart->items()->create(['cookie_box_id' => $box->id, 'quantity' => 1, 'gift_note' => $note]);
            foreach ($contents as $pid => $q) $item->contents()->create(['product_id' => $pid, 'quantity' => $q]);
            $this->assertStock($cart); $cart->touch();
        });
    }

    /** Pieces needed per product, across packs and boxes. */
    public function pieces(Cart $cart): array
    {
        $need = [];
        foreach ($cart->items()->with('variant', 'contents')->get() as $i) {
            if ($i->variant) $need[$i->variant->product_id] = ($need[$i->variant->product_id] ?? 0) + $i->quantity * $i->variant->pieces;
            foreach ($i->contents as $c) $need[$c->product_id] = ($need[$c->product_id] ?? 0) + $i->quantity * $c->quantity;
        }
        return $need;
    }

    public function assertStock(Cart $cart): void
    {
        $need = $this->pieces($cart);
        foreach (Product::with('stock')->findMany(array_keys($need)) as $p) {
            if ($p->available() < $need[$p->id]) throw ValidationException::withMessages(['quantity' => $p->available() ? "Only {$p->available()} {$p->name} left today." : "{$p->name} is sold out today."]);
        }
    }

    /**
     * The one place totals are calculated. Used by the cart, the checkout quote and the final order.
     * Tax applies to goods after discounts, packaging and delivery.
     */
    public function price(Cart $cart, ?User $user = null, ?int $deliveryFee = null, ?int $freeOver = null, int $points = 0, string $packaging = 'classic'): array
    {
        $special = WeeklySpecial::current(); $lines = []; $subtotal = 0;
        $items = $cart->items()->with(['variant.product' => fn ($q) => $q->with('images', 'stock'), 'box', 'contents.product.images'])->orderBy('id')->get();
        foreach ($items as $i) {
            if ($i->variant) {
                $p = $i->variant->product;
                if (! $p || ! $p->is_active || ! $i->variant->is_active) { $i->delete(); continue; }
                $unit = Product::discounted($i->variant->price_cents, $special?->product_id === $p->id ? $special->percent_off : 0);
                $line = ['name' => $p->name, 'variant' => $i->variant->name, 'image' => $p->images->first()?->path, 'tone' => $p->tone, 'slug' => $p->slug, 'product_id' => $p->id, 'variant_id' => $i->variant_id, 'cookie_box_id' => null, 'pieces' => $i->variant->pieces, 'contents' => [], 'allergens' => $p->allergens ?? [], 'is_surprise' => $p->is_surprise];
            } else {
                if (! $i->box?->is_active) { $i->delete(); continue; }
                $unit = $i->box->price_cents + $i->contents->sum(fn ($c) => $c->quantity * $c->product->box_surcharge_cents);
                $line = ['name' => $i->box->name, 'variant' => "{$i->box->size} cookies", 'image' => $i->contents->first()?->product->images->first()?->path, 'tone' => 'caramel', 'slug' => null, 'product_id' => null, 'variant_id' => null, 'cookie_box_id' => $i->cookie_box_id, 'pieces' => $i->box->size,
                    'contents' => $i->contents->map(fn ($c) => ['product_id' => $c->product_id, 'name' => $c->product->name, 'quantity' => $c->quantity, 'image' => $c->product->images->first()?->path])->values()->all(),
                    'allergens' => $i->contents->flatMap(fn ($c) => $c->product->allergens ?? [])->unique()->values()->all(), 'is_surprise' => false];
            }
            $subtotal += $unit * $i->quantity;
            $lines[] = $line + ['id' => $i->id, 'quantity' => $i->quantity, 'gift_note' => $i->gift_note, 'unit_price' => $unit, 'total' => $unit * $i->quantity];
        }
        $discount = 0; $codeError = null; $code = $cart->discountCode;
        if ($code) { $codeError = $this->codeProblem($code, $subtotal, $user); $discount = $codeError ? 0 : self::discountFor($code, $subtotal); }

        $rule = $this->settings->get('loyalty'); $pointsUsed = 0; $pointsValue = 0;
        if ($points > 0 && $user && $rule['redeem_points'] > 0) {
            $blocks = intdiv(min($points, $user->loyalty?->points ?? 0), $rule['redeem_points']);
            if ($rule['redeem_value_cents'] > 0) $blocks = min($blocks, intdiv($subtotal - $discount, $rule['redeem_value_cents']));
            $pointsUsed = $blocks * $rule['redeem_points']; $pointsValue = $blocks * $rule['redeem_value_cents'];
        }
        $pack = collect($this->settings->get('packaging'))->firstWhere('key', $packaging)['price_cents'] ?? 0;
        $goods = $subtotal - $discount - $pointsValue;
        $fee = $deliveryFee === null ? null : (self::isFree($freeOver, $subtotal - $discount) ? 0 : $deliveryFee);
        $tax = (int) round(($goods + $pack + ($fee ?? 0)) * $this->settings->get('tax_rate_bp') / 10000);
        return [
            'items' => $lines, 'count' => array_sum(array_column($lines, 'quantity')), 'code' => $code?->code, 'code_error' => $codeError,
            'subtotal' => $subtotal, 'discount' => $discount, 'points_used' => $pointsUsed, 'points_discount' => $pointsValue, 'packaging' => $pack,
            'delivery_fee' => $fee, 'tax' => $tax, 'total' => $goods + $pack + ($fee ?? 0) + $tax,
        ];
    }

    public static function isFree(?int $freeOver, int $goods): bool { return $freeOver !== null && $goods >= $freeOver; }

    public static function discountFor(DiscountCode $c, int $subtotal): int
    {
        return $c->type === 'percent' ? intdiv($subtotal * min(100, $c->value), 100) : min($subtotal, $c->value);
    }

    /** Returns why a code cannot be used, or null when it is fine. */
    public function codeProblem(DiscountCode $c, int $subtotal, ?User $user, ?string $email = null): ?string
    {
        if (! $c->is_active || ($c->starts_at && $c->starts_at->isFuture())) return 'This code is not active.';
        if ($c->expires_at && $c->expires_at->isPast()) return 'This code has expired.';
        if ($c->usage_limit !== null && $c->used_count >= $c->usage_limit) return 'This code has been fully used.';
        if ($c->user_id && $c->user_id !== $user?->id) return 'This code belongs to another account. Log in to use it.';
        if ($subtotal < $c->min_subtotal_cents) return 'Spend $'.number_format($c->min_subtotal_cents / 100, 2).' or more to use this code.';
        $email ??= $user?->email;
        if ($c->per_customer_limit !== null && $email && \App\Models\Order::where('discount_code_id', $c->id)->where('email', $email)->whereNot('status', 'cancelled')->count() >= $c->per_customer_limit) return 'You have already used this code.';
        return null;
    }
}
