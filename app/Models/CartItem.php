<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CartItem extends Model
{
    protected $guarded = [];

    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function box() { return $this->belongsTo(CookieBox::class, 'cookie_box_id'); }
    public function contents() { return $this->hasMany(CookieBoxItem::class); }
}
