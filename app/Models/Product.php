<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $guarded = [];
    protected $casts = ['allergens' => 'array', 'dietary' => 'array', 'is_active' => 'boolean', 'is_featured' => 'boolean', 'is_box_eligible' => 'boolean', 'is_surprise' => 'boolean'];

    public function category() { return $this->belongsTo(ProductCategory::class); }
    public function images() { return $this->hasMany(ProductImage::class)->orderBy('sort')->orderBy('id'); }
    public function variants() { return $this->hasMany(ProductVariant::class)->orderBy('sort'); }
    public function stock() { return $this->hasOne(Inventory::class); }
    public function reviews() { return $this->hasMany(Review::class); }

    /** Everything a product card needs, in a fixed number of queries. */
    public function scopeForCards($q)
    {
        return $q->with(['category', 'images', 'variants', 'stock'])
            ->withAvg(['reviews as rating' => fn ($r) => $r->where('is_approved', true)], 'rating')
            ->withCount(['reviews as reviews_count' => fn ($r) => $r->where('is_approved', true)]);
    }

    public function available(): int { return (int) ($this->stock?->quantity ?? 0); }

    public function card(?WeeklySpecial $special = null): array
    {
        $off = $special && $special->product_id === $this->id ? $special->percent_off : 0;
        return [
            'id' => $this->id, 'slug' => $this->slug, 'name' => $this->name, 'tagline' => $this->tagline, 'tone' => $this->tone,
            'category' => ['slug' => $this->category->slug, 'name' => $this->category->name], 'season' => $this->season,
            'images' => $this->images->map(fn ($i) => ['id' => $i->id, 'url' => $i->path, 'alt' => $i->alt ?: $this->name])->values(),
            'variants' => $this->variants->where('is_active', true)->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'pieces' => $v->pieces, 'full_price' => $v->price_cents, 'price' => self::discounted($v->price_cents, $off)])->values(),
            'available' => $this->available(), 'low_stock' => $this->available() <= ($this->stock?->low_stock_at ?? 0),
            'is_featured' => $this->is_featured, 'is_box_eligible' => $this->is_box_eligible, 'is_surprise' => $this->is_surprise, 'box_surcharge' => $this->box_surcharge_cents,
            'is_new' => $this->created_at?->gt(now()->subDays(30)) ?? false, 'percent_off' => $off,
            'rating' => $this->rating ? round($this->rating, 1) : null, 'reviews_count' => (int) $this->reviews_count,
            'allergens' => $this->allergens ?? [], 'dietary' => $this->dietary ?? [],
        ];
    }

    public static function discounted(int $cents, int $percent): int { return $cents - intdiv($cents * $percent, 100); }
}
