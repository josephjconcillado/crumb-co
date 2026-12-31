<?php

namespace App\Http\Controllers;

use App\Models\{Favorite, Order, Product, ProductVariant};
use App\Services\{CartService, Loyalty, Settings};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as Strong;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function overview(Request $r, Loyalty $loyalty, Settings $s)
    {
        $u = $r->user(); $a = $u->loyalty;
        return [
            'orders' => $u->orders()->with('items.contents.product.images')->where('status', '!=', 'pending_payment')->latest()->limit(50)->get()->map(fn ($o) => $o->summary() + ['lines' => $o->lines(), 'track' => "/track/{$o->number}?t={$o->tracking_token}"]),
            'addresses' => $u->addresses()->orderByDesc('is_default')->get(),
            'favorites' => Product::forCards()->where('is_active', true)->whereIn('id', Favorite::where('user_id', $u->id)->pluck('product_id'))->get()->map(fn ($p) => $p->card()),
            'passport' => $loyalty->passport($u),
            'loyalty' => ['points' => $a?->points ?? 0, 'lifetime' => $a?->lifetime_points ?? 0, 'rules' => $s->get('loyalty'), 'referral_code' => $u->profile?->referral_code] + $loyalty->tier($a?->lifetime_points ?? 0) + ['history' => $a ? $a->transactions()->latest('id')->limit(20)->get(['id', 'type', 'points', 'note', 'created_at']) : []],
            'profile' => ['name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'birthday' => $u->profile?->birthday?->toDateString(), 'marketing' => (bool) $u->profile?->marketing_opt_in],
        ];
    }

    public function profile(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'birthday' => 'nullable|date|before:today', 'marketing' => 'boolean']); $u = $r->user();
        $u->update(['name' => $d['name'], 'phone' => $d['phone'] ?? null]);
        // A birthday can be set once, so the birthday reward cannot be claimed twice by changing it.
        $u->profile?->update(['marketing_opt_in' => $d['marketing'] ?? false] + ($u->profile->birthday ? [] : ['birthday' => $d['birthday'] ?? null]));
        return ['message' => 'Profile saved.'];
    }

    public function password(Request $r)
    {
        $d = $r->validate(['current' => 'required|string', 'password' => ['required', Strong::min(10)]]);
        if (! Hash::check($d['current'], $r->user()->password)) throw ValidationException::withMessages(['current' => 'That is not your current password.']);
        $r->user()->update(['password' => $d['password']]);
        \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $r->user()->id)->where('id', '!=', $r->session()->getId())->delete();
        return ['message' => 'Password changed. Other devices have been logged out.'];
    }

    public function saveAddress(Request $r, ?int $id = null)
    {
        $d = $r->validate(['label' => 'nullable|string|max:60', 'recipient_name' => 'nullable|string|max:120', 'phone' => 'nullable|string|max:30', 'line1' => 'required|string|max:190', 'unit' => 'nullable|string|max:40', 'city' => 'required|string|max:90', 'province' => 'required|string|max:40', 'postal_code' => ['required', 'regex:/^[A-Za-z]\d[A-Za-z][ -]?\d[A-Za-z]\d$/'], 'instructions' => 'nullable|string|max:500', 'is_default' => 'boolean', 'is_gift_recipient' => 'boolean']);
        $q = $r->user()->addresses(); $a = $id ? $q->findOrFail($id) : $q->make();
        if ($d['is_default'] ?? false) $r->user()->addresses()->update(['is_default' => false]);
        $a->fill($d + ['lat' => null, 'lng' => null])->save();
        return ['address' => $a];
    }

    public function deleteAddress(Request $r, int $id) { $r->user()->addresses()->findOrFail($id)->delete(); return ['ok' => true]; }

    /** Puts a past order back in the cart, skipping anything no longer sold. */
    public function reorder(Request $r, string $number, CartService $carts)
    {
        $o = Order::where('user_id', $r->user()->id)->where('number', $number)->with('items.contents')->firstOrFail(); $cart = $carts->current($r, true); $skipped = [];
        foreach ($o->items as $i) {
            try {
                if ($i->variant_id && ($v = ProductVariant::where('is_active', true)->whereHas('product', fn ($q) => $q->where('is_active', true))->find($i->variant_id))) \Illuminate\Support\Facades\DB::transaction(fn () => $carts->addVariant($cart, $v, $i->quantity));
                elseif ($i->cookie_box_id && ($b = \App\Models\CookieBox::where('is_active', true)->find($i->cookie_box_id))) $carts->addBox($cart, $b, $i->contents->pluck('quantity', 'product_id')->all(), null);
                else $skipped[] = $i->name;
            } catch (ValidationException) { $skipped[] = $i->name; }
        }
        return ['cart' => $carts->price($cart, $r->user()), 'skipped' => $skipped];
    }

    public function notifications(Request $r) { return ['items' => $r->user()->notifications()->limit(30)->get()->map(fn ($n) => $n->data + ['id' => $n->id, 'read' => (bool) $n->read_at, 'at' => $n->created_at->toIso8601String()]), 'unread' => $r->user()->unreadNotifications()->count()]; }
    public function readNotifications(Request $r) { $r->user()->unreadNotifications()->update(['read_at' => now()]); return ['ok' => true]; }
}
