<?php

namespace Database\Seeders;

use App\Models\{CookieBox, DeliverySlot, DeliveryZone, ProductCategory, Role};
use App\Services\Settings;
use Illuminate\Database\Seeder;

class BaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['customer', 'driver', 'admin'] as $r) Role::firstOrCreate(['name' => $r]);
        $b = app(Settings::class)->get('bakery');
        foreach ([['Downtown', 4, 499, 4500, 1500, 700, 1], ['Midtown and west end', 9, 799, 7000, 2500, 950, 2], ['Greater Toronto', 20, 1299, 12000, 4000, 1500, 3]] as [$n, $km, $fee, $free, $min, $pay, $p]) DeliveryZone::firstOrCreate(['name' => $n], ['center_lat' => $b['lat'], 'center_lng' => $b['lng'], 'radius_km' => $km, 'fee_cents' => $fee, 'free_over_cents' => $free, 'min_order_cents' => $min, 'driver_pay_cents' => $pay, 'priority' => $p]);
        foreach ([0, 2, 3, 4, 5, 6] as $d) foreach (['11:00', '13:00', '15:00', '17:00'] as $s) DeliverySlot::firstOrCreate(['weekday' => $d, 'starts_at' => "$s:00"], ['ends_at' => sprintf('%02d:00:00', (int) $s + 2), 'capacity' => 8]);
        foreach ([['Four', 4, 1800], ['Half dozen', 6, 2600], ['Dozen', 12, 4900], ['Party tray', 24, 9200]] as [$n, $s, $c]) CookieBox::firstOrCreate(['size' => $s], ['name' => $n, 'price_cents' => $c]);
        foreach ([['classic', 'Classic Cookies', 'The ones you grew up with, done properly.'], ['chocolate', 'Chocolate Lovers', 'Dark, milk, white, and all three at once.'], ['stuffed', 'Stuffed Cookies', 'A soft middle hiding inside.'], ['signature', 'Premium Signature', 'Flavours you will only find here.'], ['mini', 'Mini Cookies', 'Two bites each, sold by the bag.'], ['boxes', 'Cookie Boxes', 'Ready to give, no decisions needed.'], ['limited', 'Limited Edition', 'Here for the season, then gone.']] as $i => [$s, $n, $d]) ProductCategory::firstOrCreate(['slug' => $s], ['name' => $n, 'description' => $d, 'sort' => $i]);
    }
}
