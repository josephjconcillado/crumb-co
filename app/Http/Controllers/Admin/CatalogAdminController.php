<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Inventory, Product, ProductImage, Review};
use App\Services\Images;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogAdminController extends Controller
{
    private function row(Product $p): array
    {
        return $p->only('id', 'slug', 'name', 'tagline', 'description', 'ingredients', 'tone', 'season', 'category_id', 'is_active', 'is_featured', 'is_box_eligible', 'is_surprise', 'box_surcharge_cents') + ['allergens' => $p->allergens ?? [], 'dietary' => $p->dietary ?? [], 'category' => $p->category->name, 'quantity' => $p->available(), 'low_stock_at' => $p->stock?->low_stock_at ?? 12,
            'images' => $p->images->map(fn ($i) => ['id' => $i->id, 'url' => $i->path]), 'variants' => $p->variants->map->only('id', 'name', 'sku', 'price_cents', 'pieces', 'is_active')];
    }

    public function index() { return ['products' => Product::with('category', 'images', 'variants', 'stock')->orderBy('category_id')->orderBy('id')->get()->map(fn ($p) => $this->row($p))]; }

    public function save(Request $r, ?int $id = null)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120', 'category_id' => 'required|exists:product_categories,id', 'tagline' => 'nullable|string|max:190', 'description' => 'nullable|string|max:4000', 'ingredients' => 'nullable|string|max:4000', 'allergens' => 'array', 'allergens.*' => 'string|max:40', 'dietary' => 'array', 'dietary.*' => 'string|max:40',
            'tone' => 'required|in:cream,caramel,strawberry,pistachio,chocolate', 'season' => 'nullable|string|max:40', 'is_active' => 'boolean', 'is_featured' => 'boolean', 'is_box_eligible' => 'boolean', 'is_surprise' => 'boolean', 'box_surcharge_cents' => 'integer|min:0|max:100000',
            'quantity' => 'required|integer|min:0|max:100000', 'low_stock_at' => 'required|integer|min:0|max:10000', 'variants' => 'required|array|min:1|max:12', 'variants.*.id' => 'nullable|integer', 'variants.*.name' => 'required|string|max:80', 'variants.*.price_cents' => 'required|integer|min:0|max:1000000', 'variants.*.pieces' => 'required|integer|between:1,200', 'variants.*.is_active' => 'boolean',
        ]);
        $p = DB::transaction(function () use ($d, $id) {
            $p = $id ? Product::findOrFail($id) : new Product; $attr = collect($d)->except('quantity', 'low_stock_at', 'variants')->all();
            if (! $id) { $slug = $base = Str::slug($d['name']); $n = 2; while (Product::withTrashed()->where('slug', $slug)->exists()) $slug = $base.'-'.$n++; $attr['slug'] = $slug; }
            $p->fill($attr)->save();
            Inventory::updateOrCreate(['product_id' => $p->id], ['quantity' => $d['quantity'], 'low_stock_at' => $d['low_stock_at']]);
            $keep = [];
            foreach ($d['variants'] as $i => $v) {
                $row = ($v['id'] ?? null) ? $p->variants()->findOrFail($v['id']) : $p->variants()->make(['sku' => strtoupper(Str::random(10))]);
                $row->fill(['name' => $v['name'], 'price_cents' => $v['price_cents'], 'pieces' => $v['pieces'], 'is_active' => $v['is_active'] ?? true, 'sort' => $i])->save(); $keep[] = $row->id;
            }
            $p->variants()->whereNotIn('id', $keep)->delete();
            return $p;
        });
        AuditLog::record($id ? 'product.update' : 'product.create', $p->name);
        return ['product' => $this->row($p->fresh(['category', 'images', 'variants', 'stock']))];
    }

    public function destroy(Product $product) { $product->delete(); AuditLog::record('product.delete', $product->name); return ['ok' => true]; }

    public function upload(Request $r, Product $product, Images $images)
    {
        $r->validate(['images' => 'required|array|max:8', 'images.*' => 'image|mimes:jpg,jpeg,png,webp|max:10240']); $n = (int) $product->images()->max('sort');
        foreach ($r->file('images') as $f) $product->images()->create(['path' => $images->store($f, 'products'), 'alt' => $product->name, 'sort' => ++$n]);
        return ['product' => $this->row($product->fresh(['category', 'images', 'variants', 'stock']))];
    }

    public function removeImage(ProductImage $image)
    {
        $image->delete(); $file = public_path(ltrim($image->path, '/'));
        if (str_starts_with($image->path, '/uploads/products/') && is_file($file)) unlink($file);
        return ['ok' => true];
    }

    public function firstImage(ProductImage $image) { $image->update(['sort' => 0]); ProductImage::where('product_id', $image->product_id)->where('id', '!=', $image->id)->increment('sort'); return ['ok' => true]; }

    public function reviews() { return ['reviews' => Review::with('user:id,name,role_id', 'product:id,name')->orderBy('is_approved')->latest()->limit(200)->get()->map(fn ($v) => $v->only('id', 'rating', 'body', 'is_approved') + ['name' => $v->user?->name, 'product' => $v->product?->name, 'at' => $v->created_at->toIso8601String()])]; }

    public function moderate(Request $r, Review $review)
    {
        $a = $r->validate(['action' => 'required|in:approve,hide,delete'])['action']; $a === 'delete' ? $review->delete() : $review->update(['is_approved' => $a === 'approve']); AuditLog::record("review.$a", (string) $review->id);
        return $this->reviews();
    }
}
