<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মজুদের তালিকার ⋮ থেকে খোলা দুই পাতা (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; mgo-তে চোখে দেখে ধরা):
 *  - "মজুদ ধরে রাখা" বিক্রয়ের রুট, তবু বাঁয়ে মজুদের মেনু আর মজুদের সারি জ্বলে (রুটের `_menu_row`, [[MenuBuilder::onThisScreen()]]);
 *  - "দাম সম্পাদনা"-র ঘরে দাম দুই দশমিকে ("61000.0000" নয়) — চার দশমিকে আসল অংশ থাকলে তবেই চার।
 */
final class TheStockRowMenuPagesStayInTheStockMenuTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->product = Product::query()->where('is_active', true)->orderBy('id')->firstOrFail();
    }

    public function test_keeping_stock_opens_under_the_stock_menu_not_sales(): void
    {
        $page = (string) $this->get(route('sales.customer_hold.create', $this->product))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-active-module="inventory"/', $page, 'বাঁয়ের মেনু মজুদের হওয়ার কথা');
        // ⓘ মজুদের সারিটাই "এখানে আছেন" — তার ঠিকানা পাতায় চলতি দাগসহ
        // ⓘ রুটটা দুই মডিউলের মেনুতে — ঠিকানায় `?_via=inventory` যোগ হয় ([[MenuBuilder::keepTheHost()]]; Mac imp2)
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('inventory.stock.index'), '/').'(\?[^"]*)?"[^>]*aria-current="page"/', $page);
    }

    public function test_a_page_with_its_own_row_is_unchanged(): void
    {
        $this->assertDoesNotMatchRegularExpression('/data-active-module="inventory"/',
            (string) $this->get(route('sales.invoice.index'))->assertOk()->getContent());
    }

    public function test_the_price_page_shows_two_decimals_unless_the_price_needs_four(): void
    {
        $this->product->forceFill(['sale_price' => '68500', 'purchase_price' => '61000.1250'])->save();
        $page = (string) $this->get(route('inventory.stock.price', $this->product))->assertOk()->getContent();

        // ⓘ ঘরের কম্পোনেন্ট শেষের শূন্য ছাঁটে ("68500"); Alpine-এর শুরুর মান দুই দশমিকে (Mac imp2)
        $this->assertStringContainsString('value="68500"', $page);
        $this->assertStringContainsString('68500.00&quot;', $page);
        $this->assertStringNotContainsString('68500.0000', $page);
        $this->assertStringContainsString('61000.1250', $page, 'চার দশমিকের আসল অংশ হারায় না');
    }
}
