<?php

namespace Database\Seeders;

use App\Models\{DiscountCode, Inventory, Product, ProductCategory, WeeklySpecial};
use Illuminate\Database\Seeder;

/** Sample menu. Recipes, allergens and prices are examples: check every one before selling. */
class MenuSeeder extends Seeder
{
    public function run(): void
    {
        $cat = ProductCategory::pluck('id', 'slug'); $base = ['Wheat', 'Milk', 'Egg'];
        $dough = 'Wheat flour, butter, brown sugar, cane sugar, eggs, vanilla, baking soda, sea salt';
        $menu = [
            ['brown-butter-classic', 'Brown Butter Classic', 'classic', 'cream', 'Dark chocolate puddles, toffee edges, flaky salt.', 'We cook the butter until it smells like hazelnuts, then rest the dough for two days. The edges go crisp. The middle never quite sets.', "$dough, dark chocolate (cocoa mass, sugar, cocoa butter, soy lecithin)", [...$base, 'Soy'], 1, 0, null],
            ['salted-maple-oat', 'Salted Maple Oat', 'classic', 'caramel', 'Rolled oats, dark maple syrup, a pinch of salt.', 'The chewy one. Rolled oats soak in dark maple syrup overnight, so every bite tastes of breakfast at a cabin.', "$dough, rolled oats, maple syrup, walnuts", [...$base, 'Oats', 'Tree nuts'], 0, 0, null],
            ['midnight-fudge', 'Midnight Fudge', 'chocolate', 'strawberry', 'Black cocoa dough with a brownie middle.', 'Black cocoa, melted dark chocolate and just enough flour to hold it together. Eat it slowly.', "$dough, black cocoa, dark chocolate (soy lecithin)", [...$base, 'Soy'], 1, 0, null],
            ['triple-chip', 'Triple Chip Riot', 'chocolate', 'pistachio', 'Dark, milk and white chips in every bite.', 'Three chocolates, no restraint. We fold them in by hand so no corner is left plain.', "$dough, dark, milk and white chocolate chips (soy lecithin)", [...$base, 'Soy'], 1, 0, null],
            ['hazelnut-core', 'Hazelnut Core', 'stuffed', 'cream', 'Splits open on a pool of hazelnut chocolate.', 'A frozen disc of hazelnut spread goes in the centre before baking. It melts on the way to you.', "$dough, hazelnuts, cocoa, dark chocolate (soy lecithin)", [...$base, 'Soy', 'Hazelnuts'], 1, 75, null],
            ['strawberry-cheesecake', 'Strawberry Cheesecake', 'stuffed', 'strawberry', 'Cream cheese middle, roasted strawberries, biscuit crumbs.', 'Vanilla dough wrapped around cold cream cheese, topped with strawberries we roast until they turn jammy.', "$dough, cream cheese, strawberries, biscuit crumbs", $base, 1, 75, null],
            ['pistachio-rose', 'Pistachio Rose', 'signature', 'pistachio', 'Ground pistachio dough, rose petals, white glaze.', 'Pistachios in the dough, on the dough and ground into the glaze. The rose is quiet. You will notice it after.', "$dough, pistachios, rose petals, white chocolate (soy lecithin)", [...$base, 'Soy', 'Pistachios'], 1, 100, null],
            ['earl-grey-glaze', 'Earl Grey Glaze', 'signature', 'chocolate', 'Shortbread, bergamot icing, cornflower petals.', 'Butter shortbread steeped with loose Earl Grey and finished with bergamot icing. Made for four in the afternoon.', 'Wheat flour, butter, cane sugar, Earl Grey tea, icing sugar, milk, cornflower petals, sea salt', ['Wheat', 'Milk'], 0, 50, null],
            ['caramel-pecan', 'Burnt Caramel Pecan', 'signature', 'caramel', 'Whole pecans and caramel taken nearly too far.', 'We cook the caramel to the second before it burns. Whole toasted pecans keep it honest.', "$dough, pecans, cream, burnt caramel", [...$base, 'Pecans'], 1, 75, null],
            ['lemon-crackle', 'Lemon Crackle', 'classic', 'cream', 'Sharp lemon under a crust of icing sugar.', 'Lemon zest rubbed into sugar, then rolled in more sugar. It cracks open in the oven like a dry riverbed.', "$dough, lemon zest, lemon juice, icing sugar", $base, 0, 0, null],
            ['ginger-crackle', 'Winter Ginger Crackle', 'limited', 'pistachio', 'Molasses, three gingers, sugared top.', 'Fresh, ground and candied ginger with dark molasses. Baked from the first frost until the snow goes.', "$dough, molasses, fresh ginger, candied ginger, spices", $base, 0, 0, 'Winter'],
            ['red-velvet', 'Red Velvet Snowdrift', 'limited', 'strawberry', 'Cocoa buttermilk dough, white chocolate chunks.', 'Tangy, barely chocolate, and very red. White chocolate chunks stand in for the snow.', "$dough, buttermilk, cocoa, beet colour, white chocolate (soy lecithin)", [...$base, 'Soy'], 1, 50, 'Winter'],
        ];
        foreach ($menu as $i => [$slug, $name, $c, $tone, $tag, $desc, $ing, $all, $feat, $extra, $season]) {
            $p = $this->product($slug, $cat[$c], $name, $tone, $tag, $desc, $ing, $all, ['is_featured' => (bool) $feat, 'is_box_eligible' => true, 'box_surcharge_cents' => $extra, 'season' => $season], [$slug, "$slug-bite"], $i < 3 ? 60 : 48);
            $one = 475 + $extra; foreach ([['Single', 1, $one], ['Half dozen', 6, (int) round($one * 5.6 / 5) * 5], ['Dozen', 12, (int) round($one * 10.6 / 5) * 5]] as $k => [$vn, $pc, $price]) $this->variant($p, $vn, $pc, $price, $k);
        }
        $p = $this->product('mini-brown-butter', $cat['mini'], 'Mini Brown Butter', 'caramel', 'Our classic in two bites.', 'The Brown Butter Classic, shrunk. More edge per cookie, which some of us prefer.', "$dough, dark chocolate (soy lecithin)", [...$base, 'Soy'], [], ['brown-butter-classic', 'brown-butter-classic-bite'], 240);
        $this->variant($p, 'Bag of 10', 10, 1400, 0); $this->variant($p, 'Bag of 20', 20, 2600, 1);
        $p = $this->product('mini-midnight', $cat['mini'], 'Mini Midnight', 'pistachio', 'Little black cocoa buttons.', 'Bite-sized Midnight Fudge. Good with coffee, better straight from the freezer.', "$dough, black cocoa, dark chocolate (soy lecithin)", [...$base, 'Soy'], [], ['midnight-fudge', 'midnight-fudge-bite'], 240);
        $this->variant($p, 'Bag of 10', 10, 1400, 0); $this->variant($p, 'Bag of 20', 20, 2600, 1);
        $p = $this->product('surprise-six', $cat['boxes'], 'Surprise Six', 'strawberry', 'Six cookies. We choose, you find out.', 'The bakers pick six from whatever came out best that morning. No two boxes match. Any cookie on our menu can turn up, so this box is not safe for anyone with an allergy.', 'Any cookie from our current menu', ['Wheat', 'Milk', 'Egg', 'Soy', 'Oats', 'Tree nuts', 'Hazelnuts', 'Pistachios', 'Pecans'], ['is_surprise' => true, 'is_featured' => true], ['red-velvet', 'lemon-crackle', 'pistachio-rose'], 20);
        $this->variant($p, 'Box of 6', 1, 2400, 0);
        $w = Product::where('slug', 'red-velvet')->first(); WeeklySpecial::firstOrCreate(['product_id' => $w->id], ['headline' => 'Red Velvet Snowdrift, while the snow lasts', 'percent_off' => 15, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(6)->setTime(21, 0)]);
        DiscountCode::firstOrCreate(['code' => 'FIRSTBITE'], ['type' => 'percent', 'value' => 10, 'min_subtotal_cents' => 1500, 'per_customer_limit' => 1]);
    }

    private function product($slug, $cat, $name, $tone, $tag, $desc, $ing, $all, $more, $imgs, $stock): Product
    {
        $p = Product::firstOrCreate(['slug' => $slug], ['category_id' => $cat, 'name' => $name, 'tone' => $tone, 'tagline' => $tag, 'description' => $desc, 'ingredients' => $ing, 'allergens' => $all, 'dietary' => []] + $more);
        if ($p->wasRecentlyCreated) { foreach ($imgs as $i => $f) $p->images()->create(['path' => "/img/cookies/$f.webp", 'alt' => $name, 'sort' => $i]); Inventory::create(['product_id' => $p->id, 'quantity' => $stock, 'low_stock_at' => 12]); }
        return $p;
    }

    private function variant(Product $p, string $n, int $pieces, int $price, int $sort): void { $p->variants()->firstOrCreate(['name' => $n], ['sku' => strtoupper(substr($p->slug, 0, 40).'-'.$pieces), 'pieces' => $pieces, 'price_cents' => $price, 'sort' => $sort]); }
}
