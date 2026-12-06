<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_cannot_access_admin_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    public function test_admin_can_open_every_admin_page(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['category_id' => Category::factory()->create()->id]);
        $customer = User::factory()->create(['customer_group_id' => CustomerGroup::factory()->create()->id]);

        foreach ([
            '/admin', '/admin/products', '/admin/products/create', "/admin/products/{$product->slug}/edit",
            '/admin/categories', '/admin/categories/create', '/admin/customer-groups', '/admin/customer-groups/create',
            '/admin/customers', '/admin/customers/create', "/admin/customers/{$customer->id}/edit",
            '/admin/staff', '/admin/staff/create', '/admin/manage-settings',
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_staff_cannot_open_admin_only_pages(): void
    {
        $staff = User::factory()->staff()->create();

        $this->actingAs($staff)->get('/admin/products')->assertOk();
        $this->actingAs($staff)->get('/admin/customers')->assertOk();
        $this->actingAs($staff)->get('/admin/staff')->assertForbidden();
        $this->actingAs($staff)->get('/admin/customer-groups')->assertForbidden();
        $this->actingAs($staff)->get('/admin/manage-settings')->assertForbidden();
    }

    public function test_admin_can_create_product_with_group_price_and_tiers(): void
    {
        $admin = User::factory()->admin()->create();
        $gold = CustomerGroup::factory()->create();
        $this->actingAs($admin);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'চালের বস্তা', 'sku' => 'RICE-25', 'unit' => 'বস্তা', 'base_price' => 1500, 'moq' => 5,
                'order_step' => 1, 'track_stock' => true, 'stock_qty' => 100, 'is_active' => true,
                'groupPrices' => [['customer_group_id' => $gold->id, 'price' => 1400]],
                'priceTiers' => [['min_qty' => 20, 'price' => 1450, 'customer_group_id' => null]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('sku', 'RICE-25')->firstOrFail();
        $this->assertNotEmpty($product->slug);
        $this->assertEquals(1400, $product->groupPrices->first()->price);
        $this->assertSame(20, $product->priceTiers->first()->min_qty);
    }
}
