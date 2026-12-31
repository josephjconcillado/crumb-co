<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DriverProfile extends Model
{
    protected $guarded = [];
    protected $casts = ['is_online' => 'boolean'];

    public function user() { return $this->belongsTo(User::class); }
    public function homeZone() { return $this->belongsTo(DeliveryZone::class, 'home_zone_id'); }
}
