<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, CookieBox, DeliverySlot, DeliveryZone, DiscountCode, ProductCategory, WeeklySpecial};
use App\Services\{Images, Settings};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ShopSettingsController extends Controller
{
    public function show(Settings $s)
    {
        // Secrets are reported as present or missing. Their values never leave the server.
        return ['settings' => $s->all(), 'services' => ['stripe' => (bool) config('services.stripe.secret'), 'stripe_webhook' => (bool) config('services.stripe.webhook_secret'), 'mailer' => config('mail.default'), 'mail_from' => config('mail.from.address'), 'routing' => config('services.maps.routing_driver')]];
    }

    public function update(Request $r, Settings $s)
    {
        $d = $r->validate([
            'business_name' => 'sometimes|required|string|max:80', 'contact' => 'sometimes|array:email,phone,address', 'contact.*' => 'nullable|string|max:190', 'social' => 'sometimes|array:instagram,tiktok,facebook', 'social.*' => 'nullable|url:https|max:190',
            'bakery' => 'sometimes|array:address,lat,lng', 'bakery.address' => 'required_with:bakery|string|max:190', 'bakery.lat' => 'required_with:bakery|numeric|between:-90,90', 'bakery.lng' => 'required_with:bakery|numeric|between:-180,180',
            'hours' => 'sometimes|array|size:7', 'hours.*' => 'nullable|array|size:2', 'hours.*.*' => 'date_format:H:i', 'currency' => 'sometimes|in:CAD,USD', 'tax_name' => 'sometimes|string|max:20', 'tax_rate_bp' => 'sometimes|integer|between:0,3000', 'cod_enabled' => 'sometimes|boolean', 'prep_minutes' => 'sometimes|integer|between:5,600', 'gps_retention_hours' => 'sometimes|integer|between:1,720',
            'announcements' => 'sometimes|array|max:6', 'announcements.*' => 'string|max:140', 'hero' => 'sometimes|array:headline,intro', 'hero.headline' => 'required_with:hero|string|max:90', 'hero.intro' => 'nullable|string|max:300',
            'loyalty' => 'sometimes|array:points_per_dollar,redeem_points,redeem_value_cents,birthday_points,referral_points,tiers', 'loyalty.points_per_dollar' => 'required_with:loyalty|integer|between:0,1000', 'loyalty.redeem_points' => 'required_with:loyalty|integer|between:1,100000', 'loyalty.redeem_value_cents' => 'required_with:loyalty|integer|between:1,100000', 'loyalty.birthday_points' => 'required_with:loyalty|integer|between:0,100000', 'loyalty.referral_points' => 'required_with:loyalty|integer|between:0,100000',
            'loyalty.tiers' => 'required_with:loyalty|array|between:1,6', 'loyalty.tiers.*.name' => 'required|string|max:40', 'loyalty.tiers.*.from' => 'required|integer|min:0', 'loyalty.tiers.*.multiplier' => 'required|numeric|between:1,10',
            'packaging' => 'sometimes|array|between:1,8', 'packaging.*.key' => 'required|alpha_dash|max:40', 'packaging.*.name' => 'required|string|max:60', 'packaging.*.price_cents' => 'required|integer|between:0,100000',
        ]);
        $s->put($d); AuditLog::record('settings.update', implode(', ', array_keys($d)));
        return $this->show($s);
    }

    public function logo(Request $r, Settings $s, Images $i) { $r->validate(['logo' => 'required|image|mimes:png,jpg,jpeg,webp|max:4096']); $s->put(['logo' => $i->store($r->file('logo'), 'brand', 600)]); return $this->show($s); }
    public function audit() { return ['entries' => AuditLog::with('user')->latest('id')->limit(200)->get()->map(fn ($a) => $a->only('id', 'action', 'subject', 'changes', 'ip') + ['who' => $a->user?->name, 'at' => $a->created_at->toIso8601String()])]; }

    /** Small editable lists share one set of endpoints. */
    private function types(?int $id): array
    {
        return [
            'categories' => [ProductCategory::class, 'sort', ['name' => 'required|string|max:80', 'slug' => ['required', 'alpha_dash', 'max:80', Rule::unique('product_categories')->ignore($id)], 'description' => 'nullable|string|max:300', 'sort' => 'required|integer|min:0', 'is_active' => 'boolean']],
            'boxes' => [CookieBox::class, 'size', ['name' => 'required|string|max:80', 'size' => 'required|integer|between:1,48', 'price_cents' => 'required|integer|min:0|max:1000000', 'is_active' => 'boolean']],
            'zones' => [DeliveryZone::class, 'priority', ['name' => 'required|string|max:80', 'center_lat' => 'required|numeric|between:-90,90', 'center_lng' => 'required|numeric|between:-180,180', 'radius_km' => 'required|numeric|between:0.1,200', 'fee_cents' => 'required|integer|min:0', 'free_over_cents' => 'nullable|integer|min:0', 'min_order_cents' => 'required|integer|min:0', 'driver_pay_cents' => 'required|integer|min:0', 'priority' => 'required|integer|min:0', 'is_active' => 'boolean']],
            'slots' => [DeliverySlot::class, 'weekday', ['weekday' => 'required|integer|between:0,6', 'starts_at' => 'required|date_format:H:i', 'ends_at' => 'required|date_format:H:i|after:starts_at', 'capacity' => 'required|integer|between:1,500', 'is_active' => 'boolean']],
            'codes' => [DiscountCode::class, 'id', ['code' => ['required', 'alpha_dash', 'max:40', Rule::unique('discount_codes')->ignore($id)], 'type' => 'required|in:percent,fixed', 'value' => 'required|integer|min:1', 'min_subtotal_cents' => 'integer|min:0', 'usage_limit' => 'nullable|integer|min:1', 'per_customer_limit' => 'nullable|integer|min:1', 'user_id' => 'nullable|exists:users,id', 'starts_at' => 'nullable|date', 'expires_at' => 'nullable|date', 'is_active' => 'boolean']],
            'specials' => [WeeklySpecial::class, 'starts_at', ['product_id' => 'required|exists:products,id', 'headline' => 'required|string|max:160', 'percent_off' => 'required|integer|between:0,90', 'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at']],
        ];
    }

    private function type(string $t, ?int $id = null): array { return $this->types($id)[$t] ?? abort(404); }
    public function list(string $type) { [$m, $sort] = $this->type($type); return ['rows' => $m::orderBy($sort)->orderBy('id')->get()]; }

    public function save(Request $r, string $type, ?int $id = null)
    {
        if ($type === 'codes') $r->merge(['code' => strtoupper((string) $r->input('code'))]);
        if ($type === 'slots') $r->merge(['starts_at' => substr((string) $r->input('starts_at'), 0, 5), 'ends_at' => substr((string) $r->input('ends_at'), 0, 5)]);
        [$m, , $rules] = $this->type($type, $id); $d = $r->validate($rules);
        if ($type === 'codes' && $d['type'] === 'percent' && $d['value'] > 100) abort(422, 'A percentage cannot be more than 100.');
        ($id ? $m::findOrFail($id) : new $m)->fill($d)->save(); AuditLog::record("$type.".($id ? 'update' : 'create'), (string) ($d['name'] ?? $d['code'] ?? $id));
        return $this->list($type);
    }

    public function destroy(string $type, int $id)
    {
        [$m] = $this->type($type);
        try { $m::findOrFail($id)->delete(); } catch (\Illuminate\Database\QueryException) { abort(422, 'This is still in use. Turn it off instead.'); }
        AuditLog::record("$type.delete", (string) $id); return $this->list($type);
    }
}
