<?php

namespace Tests\Unit;

use App\Models\{DiscountCode, Product};
use App\Services\{CartService, Geo, Loyalty};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PricingTest extends TestCase
{
    #[DataProvider('discounts')]
    public function test_discount_codes(string $type, int $value, int $subtotal, int $expected): void { $this->assertSame($expected, CartService::discountFor(new DiscountCode(['type' => $type, 'value' => $value]), $subtotal)); }
    public static function discounts(): array { return [['percent', 10, 1999, 199], ['percent', 100, 1999, 1999], ['percent', 250, 1000, 1000], ['fixed', 500, 1999, 500], ['fixed', 5000, 1999, 1999]]; }
    public function test_product_discount_rounds_in_the_shops_favour(): void { $this->assertSame(447, Product::discounted(525, 15)); $this->assertSame(475, Product::discounted(475, 0)); }
    public function test_free_delivery_threshold(): void { $this->assertTrue(CartService::isFree(4500, 4500)); $this->assertFalse(CartService::isFree(4500, 4499)); $this->assertFalse(CartService::isFree(null, 999999)); }
    public function test_points(): void { $this->assertSame(190, Loyalty::pointsFor(1999, 10)); $this->assertSame(237, Loyalty::pointsFor(1999, 10, 1.25)); $this->assertSame(0, Loyalty::pointsFor(99, 10)); }

    public function test_distance_left_follows_the_route(): void
    {
        $route = [[-79.40, 43.65], [-79.39, 43.65], [-79.39, 43.66]]; $all = Geo::remaining($route, 43.65, -79.40);
        $this->assertEqualsWithDelta(1910, $all, 30); $this->assertEqualsWithDelta(1105, Geo::remaining($route, 43.65, -79.39), 20); $this->assertLessThan(20, Geo::remaining($route, 43.66, -79.39));
        $this->assertGreaterThan(1500, Geo::remaining($route, 43.68, -79.39)); // off the route: straight-line estimate
    }
}
