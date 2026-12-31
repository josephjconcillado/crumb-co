<?php

namespace App\Services;

use App\Models\DeliveryZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Geocoding, routing, zones and distance maths. Routes are lists of [lng, lat]. */
class Geo
{
    const CITY_SPEED = 6.4; // metres per second, about 23 km/h, used only for estimates

    public static function metres(float $aLat, float $aLng, float $bLat, float $bLng): float
    {
        $r = 6371000; $dLat = deg2rad($bLat - $aLat); $dLng = deg2rad($bLng - $aLng);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($aLat)) * cos(deg2rad($bLat)) * sin($dLng / 2) ** 2;
        return 2 * $r * asin(min(1, sqrt($h)));
    }

    /** @return array{lat: float, lng: float}|null */
    public function geocode(array $a): ?array
    {
        $q = implode(', ', array_filter([$a['line1'], $a['city'], $a['province'], $a['postal_code']]));
        $key = 'geo:'.sha1(mb_strtolower($q));
        if ($hit = Cache::get($key)) return $hit;
        try {
            $r = Http::timeout(6)->withUserAgent(config('app.name').' ('.config('app.url').')')
                ->get(config('services.maps.geocoder_url'), array_filter(['q' => $q, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => 'ca', 'email' => config('services.maps.geocoder_email')]));
            if ($r->ok() && ($p = $r->json(0))) {
                $hit = ['lat' => (float) $p['lat'], 'lng' => (float) $p['lon']];
                Cache::put($key, $hit, now()->addDays(60));
                return $hit;
            }
        } catch (\Throwable $e) { Log::warning('Geocoder failed', ['error' => $e->getMessage()]); }
        return null;
    }

    /** @return array{distance_m:int, duration_s:int, route:array, estimate:bool} */
    public function route(float $aLat, float $aLng, float $bLat, float $bLng): array
    {
        $driver = config('services.maps.routing_driver');
        $key = 'route:'.$driver.':'.implode(',', array_map(fn ($v) => round($v, 4), [$aLat, $aLng, $bLat, $bLng]));
        if ($hit = Cache::get($key)) return $hit;
        try {
            $out = match ($driver) { 'ors' => $this->ors($aLat, $aLng, $bLat, $bLng), 'osrm' => $this->osrm($aLat, $aLng, $bLat, $bLng), default => null };
            if ($out) { Cache::put($key, $out, now()->addDays(7)); return $out; }
        } catch (\Throwable $e) { Log::warning('Routing failed, using an estimate', ['error' => $e->getMessage()]); }
        $d = self::metres($aLat, $aLng, $bLat, $bLng) * 1.35;
        return ['distance_m' => (int) $d, 'duration_s' => (int) ($d / self::CITY_SPEED) + 120, 'route' => [[$aLng, $aLat], [$bLng, $bLat]], 'estimate' => true];
    }

    private function ors($aLat, $aLng, $bLat, $bLng): ?array
    {
        $f = Http::timeout(6)->withHeaders(['Authorization' => config('services.maps.ors_key')])
            ->post((config('services.maps.routing_url') ?: 'https://api.openrouteservice.org').'/v2/directions/driving-car/geojson', ['coordinates' => [[$aLng, $aLat], [$bLng, $bLat]]])->throw()->json('features.0');
        return $f ? ['distance_m' => (int) $f['properties']['summary']['distance'], 'duration_s' => (int) $f['properties']['summary']['duration'], 'route' => $f['geometry']['coordinates'], 'estimate' => false] : null;
    }

    private function osrm($aLat, $aLng, $bLat, $bLng): ?array
    {
        $r = Http::timeout(6)->get(rtrim(config('services.maps.routing_url'), '/')."/route/v1/driving/$aLng,$aLat;$bLng,$bLat", ['overview' => 'full', 'geometries' => 'geojson'])->throw()->json('routes.0');
        return $r ? ['distance_m' => (int) $r['distance'], 'duration_s' => (int) $r['duration'], 'route' => $r['geometry']['coordinates'], 'estimate' => false] : null;
    }

    /** The highest-priority active zone that covers the point; the smaller zone wins a tie. */
    public function zoneFor(float $lat, float $lng): ?DeliveryZone
    {
        return DeliveryZone::where('is_active', true)->orderBy('priority')->orderBy('radius_km')->get()
            ->first(fn ($z) => self::metres($lat, $lng, $z->center_lat, $z->center_lng) <= $z->radius_km * 1000);
    }

    /** Metres left along a route from the driver's position. Falls back to an estimate when off the route. */
    public static function remaining(array $route, float $lat, float $lng): int
    {
        $best = INF; $left = 0; $end = end($route); $kx = cos(deg2rad($lat)) * 111320; $ky = 110540;
        $tail = 0; // walk backwards so the length after each segment is known
        for ($i = count($route) - 2; $i >= 0; $i--) {
            [$x1, $y1] = [($route[$i][0] - $lng) * $kx, ($route[$i][1] - $lat) * $ky];
            [$x2, $y2] = [($route[$i + 1][0] - $lng) * $kx, ($route[$i + 1][1] - $lat) * $ky];
            $len2 = ($x2 - $x1) ** 2 + ($y2 - $y1) ** 2; $len = sqrt($len2);
            $t = $len2 > 0 ? max(0, min(1, -($x1 * ($x2 - $x1) + $y1 * ($y2 - $y1)) / $len2)) : 0;
            $off = hypot($x1 + $t * ($x2 - $x1), $y1 + $t * ($y2 - $y1));
            if ($off < $best) { $best = $off; $left = $tail + (1 - $t) * $len; }
            $tail += $len;
        }
        return (int) ($best > 250 ? self::metres($lat, $lng, $end[1], $end[0]) * 1.35 : $left);
    }
}
