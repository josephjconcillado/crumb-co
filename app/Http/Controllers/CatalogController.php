<?php

namespace App\Http\Controllers;

use App\Models\{CookieBox, Favorite, NewsletterSubscriber, OrderItem, Product, ProductCategory, Review, WeeklySpecial};
use App\Services\Settings;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    /** Everything the app needs once at start: settings, categories, the visitor. */
    public function boot(Request $r, Settings $s)
    {
        return ['settings' => $s->public(), 'categories' => ProductCategory::where('is_active', true)->orderBy('sort')->get(['id', 'slug', 'name', 'description']), 'user' => AuthController::me($r)];
    }

    public function home()
    {
        $special = WeeklySpecial::current(); $card = fn ($p) => $p->card($special);
        return [
            'best' => Product::forCards()->where('is_active', true)->where('is_featured', true)->limit(8)->get()->map($card),
            'seasonal' => Product::forCards()->where('is_active', true)->whereNotNull('season')->limit(4)->get()->map($card),
            'special' => $special ? ['headline' => $special->headline, 'ends_at' => $special->ends_at->toIso8601String(), 'product' => Product::forCards()->find($special->product_id)?->card($special)] : null,
            'reviews' => Review::with('user:id,name,role_id', 'product:id,name,slug')->where('is_approved', true)->where('rating', '>=', 4)->whereNotNull('body')->latest()->limit(6)->get()->map(fn ($v) => $this->review($v) + ['product' => $v->product?->name]),
        ];
    }

    public function products(Request $r)
    {
        $f = $r->validate(['q' => 'nullable|string|max:80', 'category' => 'nullable|string|max:80', 'max' => 'nullable|integer|min:0', 'available' => 'nullable|boolean', 'tag' => 'nullable|in:best,new,seasonal', 'sort' => 'nullable|in:featured,price_asc,price_desc,newest,rating']);
        $special = WeeklySpecial::current();
        $q = Product::forCards()->where('is_active', true)->withMin(['variants as from_price' => fn ($v) => $v->where('is_active', true)], 'price_cents');
        if ($f['q'] ?? null) { $like = '%'.addcslashes($f['q'], '%_\\').'%'; $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('tagline', 'like', $like)->orWhere('ingredients', 'like', $like)); }
        if ($f['category'] ?? null) $q->whereHas('category', fn ($c) => $c->where('slug', $f['category']));
        if ($f['max'] ?? null) $q->having('from_price', '<=', $f['max']);
        if ($f['available'] ?? false) $q->whereHas('stock', fn ($s) => $s->where('quantity', '>', 0));
        match ($f['tag'] ?? null) { 'best' => $q->where('is_featured', true), 'new' => $q->where('products.created_at', '>', now()->subDays(30)), 'seasonal' => $q->whereNotNull('season'), default => null };
        match ($f['sort'] ?? 'featured') { 'price_asc' => $q->orderBy('from_price'), 'price_desc' => $q->orderByDesc('from_price'), 'newest' => $q->latest(), 'rating' => $q->orderByDesc('rating'), default => $q->orderByDesc('is_featured')->orderBy('category_id')->orderBy('id') };
        return ['products' => $q->limit(200)->get()->map(fn ($p) => $p->card($special))];
    }

    public function product(Request $r, string $slug)
    {
        $special = WeeklySpecial::current(); $p = Product::forCards()->where('is_active', true)->where('slug', $slug)->firstOrFail();
        return [
            'product' => $p->card($special) + ['description' => $p->description, 'ingredients' => $p->ingredients],
            'reviews' => $p->reviews()->with('user:id,name,role_id')->where('is_approved', true)->latest()->limit(30)->get()->map(fn ($v) => $this->review($v)),
            'related' => Product::forCards()->where('is_active', true)->where('id', '!=', $p->id)->orderByRaw('category_id = ? desc', [$p->category_id])->orderByDesc('is_featured')->limit(4)->get()->map(fn ($x) => $x->card($special)),
            'favorite' => $r->user() ? Favorite::where('user_id', $r->user()->id)->where('product_id', $p->id)->exists() : false,
            'can_review' => $r->user() ? self::bought($r->user()->id, $p->id) : false,
        ];
    }

    private function review(Review $v): array
    {
        $n = explode(' ', trim($v->user?->name ?? 'Customer'));
        return ['id' => $v->id, 'rating' => $v->rating, 'body' => $v->body, 'name' => $n[0].(isset($n[1]) ? ' '.mb_substr(end($n), 0, 1).'.' : ''), 'date' => $v->created_at->toIso8601String()];
    }

    public static function bought(int $user, int $product): bool
    {
        return OrderItem::join('orders', 'orders.id', '=', 'order_items.order_id')->leftJoin('cookie_box_items as c', 'c.order_item_id', '=', 'order_items.id')
            ->where('orders.user_id', $user)->where('orders.status', 'delivered')->where(fn ($q) => $q->where('order_items.product_id', $product)->orWhere('c.product_id', $product))->exists();
    }

    public function writeReview(Request $r, Product $product)
    {
        abort_unless(self::bought($r->user()->id, $product->id), 403, 'You can review a cookie after it has been delivered to you.');
        $d = $r->validate(['rating' => 'required|integer|between:1,5', 'body' => 'nullable|string|max:1000']);
        Review::updateOrCreate(['product_id' => $product->id, 'user_id' => $r->user()->id], $d + ['is_approved' => false]);
        return ['message' => 'Thank you. Your review appears once the shop has read it.'];
    }

    public function favorite(Request $r, Product $product)
    {
        $f = Favorite::firstOrNew(['user_id' => $r->user()->id, 'product_id' => $product->id]);
        $f->exists ? $f->delete() : $f->save();
        return ['favorite' => $f->exists];
    }

    public function boxes()
    {
        return ['boxes' => CookieBox::where('is_active', true)->orderBy('size')->get(['id', 'name', 'size', 'price_cents']), 'cookies' => Product::forCards()->where('is_active', true)->where('is_box_eligible', true)->orderByDesc('is_featured')->orderBy('id')->get()->map(fn ($p) => $p->card())];
    }

    public function subscribe(Request $r)
    {
        NewsletterSubscriber::firstOrCreate(['email' => strtolower($r->validate(['email' => 'required|email:rfc|max:190'])['email'])]);
        return ['message' => 'You are on the list.'];
    }
}
