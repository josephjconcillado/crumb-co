<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeeklySpecial extends Model
{
    protected $guarded = [];
    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function product() { return $this->belongsTo(Product::class); }
    public static function current(): ?self { return static::where('starts_at', '<=', now())->where('ends_at', '>', now())->orderByDesc('starts_at')->first(); }
}
