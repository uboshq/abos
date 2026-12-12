<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ ক্রেতার ডিসপ্লের সুতো — মালিকের "ওকে", 12 Dec 2026 ([[pos-display.js]], [[display-hook]])।
 *
 * দাবি:
 * - বিক্রি শেষে কাউন্টার "পরিশোধ" পর্দার তথ্য পায়: বিল নম্বর, মোট, কোন পথে কত, ফেরত — পাতায় JSON হিসেবে (কোড নয়)।
 * - ডিসপ্লের ঠিকানা (`pos.display.push`) থাকলে তবেই meta; না থাকলে কাউন্টার আগের মতো।
 * - কাউন্টারের পণ্যের তালিকা রঙের ঘর বয়ে আনে (ডিসপ্লেতে রঙের নাম আর ফিতা)।
 */
final class TheCustomerDisplayHearsTheCounterTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        app(SettingsService::class)->set('sales.screen_pos', true);
    }

    protected function tearDown(): void
    {
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_a_finished_sale_leaves_the_paid_screen_on_the_page(): void
    {
        $this->actingAs($this->owner)->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'paid' => '500',
            'lines' => [['product_id' => $this->product->id, 'qty' => '2', 'rate' => '150']],
        ])->assertSessionHasNoErrors();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $paid = session('display_paid');

        $this->assertIsArray($paid, 'বিক্রি শেষের তথ্য সেশনে নেই।');
        $this->assertSame((string) $invoice->document_no, $paid['bill_no']);
        $this->assertSame('', $paid['customer'], 'খুচরা ক্রেতার নাম ডিসপ্লেতে যাওয়ার কথা নয়।');
        $this->assertSame(0, bccomp((string) $paid['payable'], '300', 4));
        $this->assertSame(0, bccomp((string) $paid['change'], '200', 4));
        $this->assertSame((string) __('sales::field.cash'), $paid['parts'][0]['label']);
        $this->assertSame(2.0, (float) $paid['pieces']);

        $html = $this->withSession(['display_paid' => $paid])->get(route('sales.pos.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<script type="application\/json" id="pos-display-paid">\{[^<]*"bill_no":"'.preg_quote((string) $invoice->document_no, '/').'"/', (string) $html);
    }

    public function test_the_meta_shows_only_when_the_display_door_exists(): void
    {
        $this->actingAs($this->owner);

        $this->assertFalse(Route::has('pos.display.push'), 'দরজাটা এই শাখায় থাকার কথা নয় — দাবিটা অন্য কিছু মাপছে।');
        $this->get(route('sales.pos.index'))->assertOk()->assertDontSee('name="pos-display-push"', false)->assertDontSee('id="pos-display-paid"', false);

        Route::post('/pos-counter/display/push', fn () => response()->noContent())->name('pos.display.push');
        app('router')->getRoutes()->refreshNameLookups();

        $this->get(route('sales.pos.index'))->assertOk()
            ->assertSee('<meta name="pos-display-push" content="'.route('pos.display.push').'">', false);
    }

    public function test_the_counter_catalogue_carries_the_colour_field(): void
    {
        $html = (string) $this->actingAs($this->owner)->get(route('sales.pos.index'))->assertOk()->getContent();

        $this->assertStringContainsString('&quot;colour&quot;:null', $html, 'কাউন্টারের পণ্যে রঙের ঘর নেই — ডিসপ্লে রং দেখাতে পারবে না।');
    }
}
