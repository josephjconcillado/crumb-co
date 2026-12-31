<?php

namespace App\Models;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use Notifiable;

    protected $guarded = [];
    protected $hidden = ['password', 'remember_token'];
    protected $casts = ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_active' => 'boolean'];
    protected $with = ['role'];

    public function role() { return $this->belongsTo(Role::class); }
    public function profile() { return $this->hasOne(CustomerProfile::class); }
    public function driver() { return $this->hasOne(DriverProfile::class); }
    public function loyalty() { return $this->hasOne(LoyaltyAccount::class); }
    public function addresses() { return $this->hasMany(Address::class); }
    public function orders() { return $this->hasMany(Order::class); }
    public function deliveries() { return $this->hasMany(Delivery::class, 'driver_id'); }

    public function is(mixed $role): bool { return is_string($role) ? $this->role->name === $role : parent::is($role); }

    public function sendPasswordResetNotification($token): void
    {
        ResetPassword::createUrlUsing(fn ($u, $t) => url('/reset-password?token='.$t.'&email='.urlencode($u->email)));
        $this->notify(new ResetPassword($token));
    }
}
