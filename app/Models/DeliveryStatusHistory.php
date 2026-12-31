<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryStatusHistory extends Model
{
    protected $guarded = [];
    protected $casts = ['created_at' => 'datetime'];

    protected $table = 'delivery_status_history';
    public $timestamps = false;
}
