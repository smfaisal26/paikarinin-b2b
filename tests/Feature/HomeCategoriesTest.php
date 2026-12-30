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

    private function headings(): array
    {
        return $this->get('/')->assertOk()->viewData('sections')->pluck('heading')->values()->all();
    }

    public function test_admin_can_switch_category_sections_off_and_on(): void
    {
        $food = Category::factory()->create(['name' => 'ফুড']);
        Category::factory()->create(['name' => 'খালি ক্যাটাগরি']);
        Product::factory()->create(['category_id' => $food->id]);
        $this->assertSame(['নতুন পণ্য', 'ফুড'], $this->headings());

        Livewire::actingAs(User::factory()->admin()->create());
        Livewire::test(ManageSettings::class)->fillForm(['home_categories_enabled' => false])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['নতুন পণ্য'], $this->headings());
        $this->get('/')->assertSee('ফুড')->assertSee('খালি ক্যাটাগরি'); // the name list under the banner stays

        Settings::set('home_categories_enabled', true);
        $this->assertSame(['নতুন পণ্য', 'ফুড'], $this->headings());
    }

    public function test_one_category_section_can_be_hidden(): void
    {
        $food = Category::factory()->create(['name' => 'ফুড', 'sort_order' => 1]);
        $fashion = Category::factory()->create(['name' => 'ফ্যাশন', 'sort_order' => 2]);
        Product::factory()->create(['category_id' => $food->id]);
        Product::factory()->create(['category_id' => $fashion->id]);
        $this->assertSame(['নতুন পণ্য', 'ফুড', 'ফ্যাশন'], $this->headings());

        Livewire::actingAs(User::factory()->admin()->create());
        Livewire::test(ListCategories::class)->call('updateTableColumnState', 'show_on_home', (string) $fashion->id, false);

        $this->assertSame(['নতুন পণ্য', 'ফুড'], $this->headings());
        $this->get('/products?category='.$fashion->slug)->assertOk()->assertSee('ফ্যাশন');
    }

    public function test_new_products_section_is_switched_from_the_category_list(): void
    {
        $food = Category::factory()->create(['name' => 'ফুড']);
        Product::factory()->create(['category_id' => $food->id]);

        Livewire::actingAs(User::factory()->admin()->create());
        Livewire::test(ListCategories::class)->callAction('toggleLatest')->assertNotified();
        $this->assertSame(['ফুড'], $this->headings());

        Livewire::test(ListCategories::class)->callAction('toggleLatest');
        $this->assertSame(['নতুন পণ্য', 'ফুড'], $this->headings());
    }

    public function test_each_section_shows_eight_products_and_see_more_opens_the_rest(): void
    {
        $big = Category::factory()->create(['sort_order' => 1]);
        $small = Category::factory()->create(['sort_order' => 2]);
        Product::factory()->count(9)->create(['category_id' => $big->id, 'is_featured' => true]);
        Product::factory()->count(8)->create(['category_id' => $small->id]);
        Product::factory()->create(['category_id' => $small->id, 'is_active' => false]);

        $sections = $this->get('/')->assertOk()->assertSee('আরও দেখুন')->viewData('sections')->values();
        $this->assertSame([8, 8, 8, 8], $sections->map(fn ($s) => $s['products']->count())->all());
        $this->assertSame([true, true, true, false], $sections->pluck('hasMore')->all());

        $this->assertSame(9, $this->get($sections[0]['url'])->assertOk()->assertSee('বিশেষ পণ্য')->viewData('products')->total());
        $this->assertSame(17, $this->get($sections[1]['url'])->viewData('products')->total());
        $this->assertSame(9, $this->get($sections[2]['url'])->viewData('products')->total());
    }
}
