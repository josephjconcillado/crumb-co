<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryAssignment extends Model
{
    protected $guarded = [];

    public function driver() { return $this->belongsTo(User::class, 'driver_id'); }
    public function delivery() { return $this->belongsTo(Delivery::class); }
}
