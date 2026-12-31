<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    /** A driver is working on the delivery. GPS is accepted only in these states. */
    const ACTIVE = ['assigned', 'at_pickup', 'picked_up', 'on_the_way', 'arriving'];
    /** The customer may see the driver's position only in these states. */
    const VISIBLE = ['picked_up', 'on_the_way', 'arriving'];
    /** Next state => states it may follow. */
    const FLOW = ['at_pickup' => ['assigned'], 'picked_up' => ['assigned', 'at_pickup'], 'on_the_way' => ['picked_up'], 'arriving' => ['on_the_way'], 'delivered' => ['on_the_way', 'arriving']];

    protected $guarded = [];
    protected $casts = ['route' => 'array', 'route_is_estimate' => 'boolean', 'pickup_lat' => 'float', 'pickup_lng' => 'float', 'assigned_at' => 'datetime', 'at_pickup_at' => 'datetime', 'picked_up_at' => 'datetime', 'arrived_at' => 'datetime', 'delivered_at' => 'datetime'];

    public function order() { return $this->belongsTo(Order::class); }
    public function driver() { return $this->belongsTo(User::class, 'driver_id'); }
    public function assignments() { return $this->hasMany(DeliveryAssignment::class); }
    public function lastLocation() { return $this->hasOne(DriverLocation::class)->latestOfMany(); }
}
