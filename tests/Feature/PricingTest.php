<?php

namespace Tests\Feature;

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\User;
use App\Services\PricingService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use RefreshDatabase;

    private PricingService $pricing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pricing = app(PricingService::class);
    }

    public function test_guest_cannot_see_price(): void
    {
        $q = $this->pricing->quote(Product::factory()->create(), null);

        $this->assertFalse($q['price_visible']);
        $this->assertArrayNotHasKey('unit_price', $q);
        $this->assertSame('guest', $q['hidden_reason']);
    }

    public function test_unverified_customer_cannot_see_price(): void
    {
        $q = $this->pricing->quote(Product::factory()->create(), User::factory()->unverified()->create());

        $this->assertFalse($q['price_visible']);
        $this->assertSame('unverified', $q['hidden_reason']);
    }

    public function test_verified_customer_sees_base_price(): void
    {
        $q = $this->pricing->quote(Product::factory()->create(['base_price' => 100]), User::factory()->create(), 1);

        $this->assertTrue($q['price_visible']);
        $this->assertEquals(100, $q['unit_price']);
    }

    public function test_inactive_customer_cannot_see_price(): void
    {
        $q = $this->pricing->quote(Product::factory()->create(), User::factory()->create(['is_active' => false]));

        $this->assertFalse($q['price_visible']);
    }

    public function test_admin_approval_setting_is_respected(): void
    {
        Settings::set('customer_approval_required', true);
        $product = Product::factory()->create();

        $this->assertFalse($this->pricing->quote($product, User::factory()->create())['price_visible']);
        $this->assertTrue($this->pricing->quote($product, User::factory()->create(['approved_at' => now()]))['price_visible']);
    }

    public function test_group_discount_and_fixed_group_price(): void
    {
        $silver = CustomerGroup::factory()->create(['discount_percent' => 10]);
        $gold = CustomerGroup::factory()->create(['discount_percent' => 10]);
        $product = Product::factory()->create(['base_price' => 200]);
        $product->groupPrices()->create(['customer_group_id' => $gold->id, 'price' => 150]);

        $this->assertEquals(180, $this->pricing->unitPrice($product->fresh(), $silver, 1));
        $this->assertEquals(150, $this->pricing->unitPrice($product->fresh(), $gold, 1));
    }

    public function test_quantity_tiers_lower_the_price(): void
    {
        $group = CustomerGroup::factory()->create(['discount_percent' => 0]);
        $vip = CustomerGroup::factory()->create(['discount_percent' => 10]);
        $product = Product::factory()->create(['base_price' => 100]);
        $product->priceTiers()->createMany([
            ['min_qty' => 50, 'price' => 90],
            ['min_qty' => 100, 'price' => 80],
            ['min_qty' => 100, 'price' => 70, 'customer_group_id' => $vip->id],
        ]);
        $product = $product->fresh();

        $this->assertEquals(100, $this->pricing->unitPrice($product, $group, 49));
        $this->assertEquals(90, $this->pricing->unitPrice($product, $group, 50));
        $this->assertEquals(80, $this->pricing->unitPrice($product, $group, 150));
        // VIP: general 50+ tier minus 10% = 81; own 100+ tier = 70
        $this->assertEquals(81, $this->pricing->unitPrice($product, $vip, 60));
        $this->assertEquals(70, $this->pricing->unitPrice($product, $vip, 100));

        $this->assertSame([50, 100], array_column(
            array_slice($this->pricing->tierTable($product, $group), 1), 'min_qty'
        ));
    }

    public function test_moq_step_and_stock_validation(): void
    {
        Settings::set('allow_backorder', false); // these checks need the stock limit on
        $product = Product::factory()->create(['moq' => 10, 'order_step' => 5, 'stock_qty' => 20]);

        $this->assertCount(2, $this->pricing->validateQuantity($product, 7)); // below MOQ + not a multiple
        $this->assertSame([], $this->pricing->validateQuantity($product, 15));
        $this->assertCount(1, $this->pricing->validateQuantity($product, 25)); // over stock
    }

    public function test_customer_without_group_uses_default_group(): void
    {
        CustomerGroup::factory()->create(['discount_percent' => 5, 'is_default' => true]);
        $q = $this->pricing->quote(Product::factory()->create(['base_price' => 100]), User::factory()->create(), 1);

        $this->assertEquals(95, $q['unit_price']);
    }
}
