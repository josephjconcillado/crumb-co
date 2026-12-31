<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerProfile extends Model
{
    protected $guarded = [];
    protected $casts = ['birthday' => 'date', 'marketing_opt_in' => 'boolean'];

    public function user() { return $this->belongsTo(User::class); }
}
