<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Http\Controllers\LabelController;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * লেবেলের পাতা (মালিক, MRG, ২০ ডিসেম্বর ২০২৬): নিজে থেকে 38×25 স্টিকার (দোকানের সেটিং থাকলে সেটা), উপরে খোঁজা, তার নিচে এক সারিতে
 * ছাপার নিয়ন্ত্রণ, শ্রেণি/ব্র্যান্ডের চিপ; লেবেলে কী থাকবে — পাতার ঘর থেকে, না এলে আগের মতো সব (মালিকের "done" নকশা)।
 * ⓘ খোঁজা, গ্রুপ ধরে বাছা আর গোনার নিয়ম `resources/js/label-picker.test.js`-এ।
 */
final class TheLabelPageStartsOnTheStickerAndFindsWhatToPrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_paper_starts_on_the_38_by_25_sticker_unless_the_shop_chose_another_and_a4_stays_offered(): void
    {
        // ⓘ খালি মান সেটিং নেয় না — দোকান কিছু না বাছলে (সেটিং মুছে দিলে) পাতা ৩৮×২৫ থেকে শুরু
        app(SettingsService::class)->reset('pos.label.paper');
        app(SettingsService::class)->flush();
        $page = (string) $this->get(route('inventory.label.index', ['tab' => 'all']))->assertOk()->getContent();
        $this->assertSame('label-38x25', LabelController::DEFAULT_PAPER);
        $this->assertMatchesRegularExpression('/<option value="label-38x25"\s+selected/', $page);
        $this->assertStringContainsString('value="a4"', $page, 'the A4 sheet can still be chosen');

        app(SettingsService::class)->set('pos.label.paper', 'label-50x30');
        app(SettingsService::class)->flush();
        $page = (string) $this->get(route('inventory.label.index', ['tab' => 'all']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="label-50x30"\s+selected/', $page);
    }

    public function test_the_page_has_the_search_the_print_row_and_a_chip_for_each_brand_of_the_list(): void
    {
        $product = Product::query()->orderBy('id')->firstOrFail();
        $product->forceFill(['brand' => 'Awei LBL', 'brand_id' => null])->save();

        $this->get(route('inventory.label.index', ['tab' => 'all']))->assertOk()
            ->assertSee('data-label-search', false)
            ->assertSee('data-label-print-row', false)
            ->assertSee('data-label-select-row', false)
            ->assertSee('x-data="labelPicker"', false)
            ->assertSee('data-kind="brand" data-value="t:awei lbl"', false)
            ->assertSee(__('inventory::label.select_all'))
            ->assertSee(__('inventory::label.only_chosen'));
    }

    public function test_the_label_fields_come_from_the_page_and_an_old_link_prints_everything_as_before(): void
    {
        $ids = Product::query()->whereNotNull('code')->orderBy('id')->limit(2)->pluck('id')->all();

        // ⓘ পাতা থেকে: দোকান আর নাম বন্ধ, কেবল দাগ আর নম্বর — তবু কাগজ আসে
        $this->post(route('inventory.label.print.post'), ['products' => $ids, 'copies' => 1, 'paper' => 'label-38x25', 'fields' => 1])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // ⓘ পুরনো লিংক (fields ছাড়া) — আগের মতো সব
        $this->get(route('inventory.label.print', ['products' => $ids, 'copies' => 1, 'paper' => 'label-38x25']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
