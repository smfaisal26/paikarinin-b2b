<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HomeCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private function homeNames(): array
    {
        return $this->get('/')->assertOk()->viewData('categories')->pluck('name')->all();
    }

    public function test_admin_can_switch_the_whole_section_off_and_on(): void
    {
        Category::factory()->create(['name' => 'ফুড']);
        $this->get('/')->assertSee('class="home-cats"', false)->assertSee('ফুড');

        Livewire::actingAs(User::factory()->admin()->create());
        Livewire::test(ManageSettings::class)->fillForm(['home_categories_enabled' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse(Settings::get('home_categories_enabled'));
        $this->get('/')->assertOk()->assertDontSee('class="home-cats"', false)->assertDontSee('ফুড');

        Settings::set('home_categories_enabled', true);
        $this->get('/')->assertSee('ফুড');
    }

    public function test_one_category_can_be_hidden_from_home_only(): void
    {
        $food = Category::factory()->create(['name' => 'ফুড', 'sort_order' => 1]);
        $fashion = Category::factory()->create(['name' => 'ফ্যাশন', 'sort_order' => 2]);
        Category::factory()->create(['name' => 'সাব', 'parent_id' => $food->id]);
        $this->assertSame(['ফুড', 'ফ্যাশন'], $this->homeNames());

        Livewire::actingAs(User::factory()->admin()->create());
        Livewire::test(ListCategories::class)->call('updateTableColumnState', 'show_on_home', (string) $fashion->id, false);

        $this->assertSame(['ফুড'], $this->homeNames());
        $this->get('/products?category='.$fashion->slug)->assertOk()->assertSee('ফ্যাশন');
    }

    public function test_tile_uses_own_picture_then_newest_visible_product_photo(): void
    {
        $own = Category::factory()->create(['image' => 'categories/own.jpg', 'sort_order' => 1]);
        $auto = Category::factory()->create(['sort_order' => 2]);
        $none = Category::factory()->create(['sort_order' => 3]);
        Product::factory()->create(['category_id' => $own->id, 'image' => 'products/x.jpg']);
        Product::factory()->create(['category_id' => $auto->id, 'image' => 'products/old.jpg']);
        Product::factory()->create(['category_id' => $auto->id, 'image' => 'products/new.jpg']);
        Product::factory()->create(['category_id' => $auto->id, 'image' => null]);
        Product::factory()->create(['category_id' => $auto->id, 'image' => 'products/hidden.jpg', 'is_active' => false]);

        $cats = $this->get('/')->assertOk()->viewData('categories')->keyBy('id');
        $this->assertStringEndsWith('categories/own.jpg', $cats[$own->id]->imageUrl());
        $this->assertStringEndsWith('products/new.jpg', $cats[$auto->id]->imageUrl());
        $this->assertNull($cats[$none->id]->imageUrl());
    }
}
