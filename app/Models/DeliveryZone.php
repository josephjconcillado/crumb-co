<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryZone extends Model
{
    protected $guarded = [];
    protected $casts = ['center_lat' => 'float', 'center_lng' => 'float', 'radius_km' => 'float', 'is_active' => 'boolean'];
}
