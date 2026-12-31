<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $guarded = [];

    public function contents() { return $this->hasMany(CookieBoxItem::class); }
    public function product() { return $this->belongsTo(Product::class)->withTrashed(); }
}
