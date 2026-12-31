<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyAccount extends Model
{
    protected $guarded = [];

    public function transactions() { return $this->hasMany(LoyaltyTransaction::class); }
    public function user() { return $this->belongsTo(User::class); }
}
