<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Business settings the administrator can edit. Secrets never live here, only in .env. */
class Settings
{
    const DEFAULTS = [
        'business_name' => 'CRUMB & CO.', 'logo' => null,
        'contact' => ['email' => '', 'phone' => '', 'address' => ''],
        'social' => ['instagram' => '', 'tiktok' => '', 'facebook' => ''],
        'bakery' => ['address' => 'Set your bakery address', 'lat' => 43.6547, 'lng' => -79.4005],
        'hours' => [0 => ['10:00', '18:00'], 1 => null, 2 => ['09:00', '20:00'], 3 => ['09:00', '20:00'], 4 => ['09:00', '20:00'], 5 => ['09:00', '21:00'], 6 => ['09:00', '21:00']],
        'currency' => 'CAD', 'tax_name' => 'HST', 'tax_rate_bp' => 1300,
        'cod_enabled' => true, 'prep_minutes' => 35, 'gps_retention_hours' => 48,
        'announcements' => ['Free delivery on orders over $45 downtown', 'New this week: see the Cookie of the Week'],
        'hero' => ['headline' => 'Baked with love. Delivered with delight.', 'intro' => 'Big, soft-centred cookies baked in small batches, packed by hand, and brought to your door while the box is still warm.'],
        'loyalty' => ['points_per_dollar' => 10, 'redeem_points' => 500, 'redeem_value_cents' => 500, 'birthday_points' => 250, 'referral_points' => 300,
            'tiers' => [['name' => 'Crumb', 'from' => 0, 'multiplier' => 1], ['name' => 'Dough', 'from' => 1500, 'multiplier' => 1.25], ['name' => 'Baker\'s Dozen', 'from' => 5000, 'multiplier' => 1.5]]],
        'packaging' => [['key' => 'classic', 'name' => 'Classic box', 'price_cents' => 0], ['key' => 'ribbon', 'name' => 'Ribbon and card', 'price_cents' => 400], ['key' => 'keepsake', 'name' => 'Keepsake tin', 'price_cents' => 1200]],
    ];

    public function all(): array
    {
        $saved = Cache::rememberForever('settings', fn () => DB::table('business_settings')->pluck('value', 'key')->map(fn ($v) => json_decode($v, true))->all());
        return array_merge(self::DEFAULTS, $saved);
    }

    public function get(string $path) { return data_get($this->all(), $path); }

    public function put(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $k => $v) {
            DB::table('business_settings')->updateOrInsert(['key' => $k], ['value' => json_encode($v), 'updated_at' => now(), 'created_at' => now()]);
        }
        Cache::forget('settings');
    }

    public function public(): array
    {
        $s = $this->all();
        unset($s['gps_retention_hours'], $s['bakery']['lat'], $s['bakery']['lng']);
        return $s + ['card_enabled' => (bool) config('services.stripe.secret'), 'map_style' => config('services.maps.style')];
    }
}
