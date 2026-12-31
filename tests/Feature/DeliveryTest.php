<?php

namespace Tests\Feature;

use App\Models\{Delivery, DriverLocation, Order};
use App\Services\Dispatch;
use Tests\TestCase;

class DeliveryTest extends TestCase
{
    private function driver(string $n = 'driver') { $u = $this->user($n); $u->driver->update(['is_online' => true]); return $u; }
    private function step(Delivery $d, string $s, array $x = [], string $who = 'driver') { return $this->actingAs($this->user($who))->postJson("/api/driver/deliveries/{$d->id}/step", ['status' => $s] + $x); }
    private function track(Order $o, ?string $t = null) { return $this->getJson("/api/track/{$o->number}", ['X-Track-Token' => $t ?? $o->tracking_token]); }

    public function test_full_delivery(): void
    {
        $c = $this->user('customer'); $this->actingAs($c); $o = $this->order(); $d = $this->ready($o); $u = $this->driver();
        $this->actingAs($u)->getJson('/api/driver')->assertJsonPath('available.0.number', $o->number)->assertJsonMissing(['address' => '100 Queen St W']);
        $this->postJson("/api/driver/deliveries/{$d->id}/accept")->assertOk()->assertJsonPath('active.0.number', $o->number); $this->assertSame('driver_assigned', $o->refresh()->status);
        $this->step($d, 'delivered', ['pin' => $o->delivery_pin])->assertStatus(422); $this->step($d, 'at_pickup')->assertOk();
        $loc = fn ($lat, $lng) => $this->actingAs($u)->postJson("/api/driver/deliveries/{$d->id}/location", compact('lat', 'lng'));
        $loc(43.6547, -79.4005)->assertOk(); $this->track($o)->assertJsonPath('live.position', null); // hidden until the driver has the box
        $this->step($d, 'picked_up')->assertOk(); $this->step($d, 'on_the_way')->assertOk(); $loc(43.654, -79.395)->assertOk();
        $this->track($o)->assertJsonPath('live.position.lat', 43.654)->assertJsonPath('live.driver.name', 'Test')->assertJsonPath('status', 'on_the_way');
        $loc(43.6535, -79.3850)->assertJsonPath('status', 'arriving');
        $this->step($d, 'delivered', ['pin' => $o->delivery_pin])->assertOk()->assertJsonPath('earnings.today', 700);
        $o->refresh(); $this->assertSame(['delivered', 'paid'], [$o->status, $o->payment_status]); $this->track($o)->assertJsonPath('pin', null)->assertJsonPath('live.position', null)->assertJsonPath('live.driver', null);
        $this->assertSame(1200 + 190, $c->loyalty->refresh()->points); $loc(43.6, -79.4)->assertStatus(409);
        $this->actingAs($c)->getJson('/api/account')->assertJsonPath('passport.cookies', 4)->assertJsonPath('passport.tasted', 1)->assertJsonPath('passport.badges.0.earned', true);
    }

    public function test_only_one_driver_wins(): void { $d = $this->ready($this->order()); $a = $this->driver(); $b = $this->driver('driver2'); $this->actingAs($a)->postJson("/api/driver/deliveries/{$d->id}/accept")->assertOk(); $this->actingAs($b)->postJson("/api/driver/deliveries/{$d->id}/accept")->assertStatus(422); $this->step($d, 'at_pickup', [], 'driver2')->assertNotFound(); $this->postJson("/api/driver/deliveries/{$d->id}/location", ['lat' => 43, 'lng' => -79])->assertNotFound(); }

    public function test_wrong_pins_are_counted_and_lock(): void
    {
        $o = $this->order(); $d = $this->ready($o); app(Dispatch::class)->assign($d, $this->driver()); $this->step($d, 'picked_up'); $this->step($d, 'on_the_way'); $bad = $o->delivery_pin === '0000' ? '1111' : '0000';
        for ($i = 0; $i < 5; $i++) $this->step($d, 'delivered', ['pin' => $bad])->assertStatus(422); $this->assertSame(5, $d->refresh()->pin_attempts); $this->step($d, 'delivered', ['pin' => $o->delivery_pin])->assertStatus(422);
        $this->actingAs($this->user('admin'))->postJson("/api/admin/deliveries/{$d->id}/resolve")->assertOk(); $this->step($d, 'delivered', ['pin' => $o->delivery_pin])->assertOk();
    }

    public function test_order_must_be_ready_before_collection(): void { $o = $this->order(); $this->actingAs($this->user('admin'))->postJson("/api/admin/orders/{$o->id}/step", ['status' => 'baking']); $d = $o->delivery()->first(); app(Dispatch::class)->assign($d, $this->driver()); $this->step($d, 'picked_up')->assertStatus(422); $this->assertSame('baking', $o->refresh()->status); }

    public function test_admin_assigns_reassigns_and_unassigns(): void
    {
        $o = $this->order(); $d = $this->ready($o); $a = $this->driver(); $b = $this->driver('driver2'); $this->actingAs($this->user('admin'));
        $s = $this->getJson("/api/admin/deliveries/{$d->id}/suggestions")->json('drivers'); $this->assertSame($a->id, $s[0]['driver_id']);
        $this->postJson("/api/admin/deliveries/{$d->id}/assign", ['driver_id' => $a->id])->assertOk(); $this->postJson("/api/admin/deliveries/{$d->id}/assign", ['driver_id' => $b->id])->assertOk(); $this->assertSame($b->id, $d->refresh()->driver_id);
        $this->postJson("/api/admin/deliveries/{$d->id}/unassign")->assertOk(); $this->assertSame(['waiting', 'ready'], [$d->refresh()->status, $o->refresh()->status]); $this->assertDatabaseHas('audit_logs', ['action' => 'delivery.unassign']);
    }

    public function test_tracking_needs_the_token(): void { $o = $this->order(); $this->track($o, 'x')->assertNotFound(); $this->getJson("/api/track/{$o->number}")->assertNotFound(); $this->track($o)->assertOk()->assertJsonPath('pin', $o->delivery_pin); $m = $this->postJson('/api/track/resend', ['number' => $o->number, 'email' => 'other@example.com'])->json('message'); $this->assertSame($m, $this->postJson('/api/track/resend', ['number' => $o->number, 'email' => $o->email])->json('message')); }

    public function test_old_gps_points_are_deleted(): void { $d = $this->ready($this->order()); DriverLocation::create(['delivery_id' => $d->id, 'driver_id' => $this->user('driver')->id, 'lat' => 43, 'lng' => -79, 'recorded_at' => now()->subHours(49)]); DriverLocation::create(['delivery_id' => $d->id, 'driver_id' => $this->user('driver')->id, 'lat' => 43, 'lng' => -79, 'recorded_at' => now()]); $this->artisan('schedule:test', ['--name' => 'purge-gps']); $this->assertSame(1, DriverLocation::count()); }
}
