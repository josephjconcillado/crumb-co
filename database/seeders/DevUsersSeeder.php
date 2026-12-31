<?php

namespace Database\Seeders;

use App\Models\{CustomerProfile, DeliveryZone, DriverProfile, LoyaltyAccount, Role, User};
use Illuminate\Database\Seeder;

/** Local test logins. All use the password "cookies-local". */
class DevUsersSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::pluck('id', 'name'); $make = fn ($r, $n, $e) => User::firstOrCreate(['email' => $e], ['role_id' => $role[$r], 'name' => $n, 'phone' => '416-555-0100', 'password' => 'cookies-local', 'email_verified_at' => now()]);
        $make('admin', 'Test Admin', 'admin@crumb.test');
        $c = $make('customer', 'Test Customer', 'customer@crumb.test'); CustomerProfile::firstOrCreate(['user_id' => $c->id], ['referral_code' => 'TESTCODE']); LoyaltyAccount::firstOrCreate(['user_id' => $c->id], ['points' => 1200, 'lifetime_points' => 1200]);
        foreach ([['Test Driver', 'driver@crumb.test', 'Green cargo bike', 'Downtown'], ['Second Driver', 'driver2@crumb.test', 'White hatchback', 'Midtown and west end']] as [$n, $e, $v, $z]) { $d = $make('driver', $n, $e); DriverProfile::firstOrCreate(['user_id' => $d->id], ['approval' => 'approved', 'vehicle_description' => $v, 'plate' => 'TEST 001', 'home_zone_id' => DeliveryZone::where('name', $z)->value('id')]); }
    }
}
