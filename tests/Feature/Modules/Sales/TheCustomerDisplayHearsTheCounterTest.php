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
    use OpensTheCounter;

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
        // ⓘ দর আসে দর তালিকা থেকে, লেখা `rate` থেকে নয় (কাউন্টার নিজে দাম বসায় না) — তাই বিলের নিজের মোটটাই মাপ, ৩০০ ধরে নেওয়া নয়
        $total = (string) $invoice->total;
        $this->assertSame(1, bccomp($total, '0', 4), 'বিলের মোট শূন্য।');
        $this->assertSame(0, bccomp((string) $paid['payable'], $total, 4), 'ডিসপ্লের "দেনা" বিলের মোট নয়।');
        $this->assertSame(0, bccomp((string) $paid['change'], bcsub('500', $total, 4), 4), 'ফেরত = দেওয়া − মোট নয়।');
        $this->assertSame((string) __('sales::field.cash'), $paid['parts'][0]['label']);
        $this->assertSame(2.0, (float) $paid['pieces']);

        $this->withSession(['display_paid' => $paid]);
        $html = $this->counterPage()->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<script type="application\/json" id="pos-display-paid"[^>]*>\{[^<]*"bill_no":"'.preg_quote((string) $invoice->document_no, '/').'"/', (string) $html);
    }

    /**
     * ⓘ গ্রাহকের ডিসপ্লের দরজা (`pos.display.push`) এখন এই কোডেই আছে (মালিকের ok, ১২ ডিসেম্বর ২০২৬, 986f3f839) — আগে দাবিটা
     * দরজা না থাকা ধরে শুরু হত। এখন: দরজা আছে, তাই কাউন্টার পাতায় meta বসে; বিক্রি শেষের JSON কেবল বিক্রি শেষ হলে।
     */
    public function test_the_meta_shows_only_when_the_display_door_exists(): void
    {
        $this->actingAs($this->owner);

        $this->assertTrue(Route::has('pos.display.push'), 'গ্রাহকের ডিসপ্লের দরজা নেই।');
        $this->counterPage()->assertOk()
            ->assertSee('<meta name="pos-display-push" content="'.route('pos.display.push').'">', false)
            ->assertDontSee('id="pos-display-paid"', false);
    }

    public function test_the_counter_catalogue_carries_the_colour_field(): void
    {
        $this->actingAs($this->owner);
        $html = (string) $this->counterPage()->assertOk()->getContent();

        $this->assertStringContainsString('&quot;colour&quot;:null', $html, 'কাউন্টারের পণ্যে রঙের ঘর নেই — ডিসপ্লে রং দেখাতে পারবে না।');
    }
}
