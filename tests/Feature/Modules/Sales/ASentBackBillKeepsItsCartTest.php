<?php

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভার বিল ফেরালে কাউন্টারের পাতা আগের বিলের চাবি (idempotency_key) পায় — তা দিয়েই pos.js এই ট্যাবের কার্টের ছবি ফেরায়
 *   ([[pos.js]] saveCartBack/takeCartBack; Abos CO, ১৮ ডিসেম্বর ২০২৬: ডেমোতে walk-in না থাকায় বিল ফিরল, কার্ট মুছে গেল)।
 * ⓘ ভুলটা ওপরে লাল, তার নিচে "কার্ট ফিরেছে" লাইন; ভুল ছাড়া পাতায় চাবি যায় না (বিক্রি শেষ বা নতুন বিল — ছবি মুছে যায়)।
 */
class ASentBackBillKeepsItsCartTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = '7c1d2e3f-0000-4000-8000-00000000abcd';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $till = app(CashTillService::class)->create(['name_en' => 'Counter CB', 'name_bn' => 'কাউন্টার CB', 'holder_id' => $owner->id]);
        app(ShiftService::class)->open($till, '0');
    }

    public function test_a_bill_the_server_sends_back_brings_its_key_to_the_counter(): void
    {
        $counter = route('sales.pos.index', ['counter' => 1]);
        // ⓘ ডেমোর আসল কারণ (walk-in নেই) ২১ ডিসেম্বর থেকে আর বিল ফেরায় না — walk-in নিজেই তৈরি হয়।
        //   তাই অন্য এক আসল ফেরত: "বাসায় পৌঁছানো" বাছা, ঠিকানা নেই (required_if) — ক্যাশিয়ার রোজ এটায় পড়েন।
        $product = Product::query()->where('track_serial', false)->firstOrFail();
        $bills = \App\Modules\Sales\Models\SalesInvoice::query()->count();

        // ⓘ ফেরত পাঠানোর পরের পাতা একই অনুরোধ-ধারায় (followingRedirects) — আলাদা get()-এ পরীক্ষার সেশন ফ্ল্যাশ হারায়
        //   (Mac fa21-এ ধরা, ১৮ ডিসেম্বর: আসল ব্রাউজারে ফেরার পথ এটাই)
        $page = (string) $this->followingRedirects()->from($counter)->post(route('sales.pos.checkout', ['counter' => 1]), [
            'idempotency_key' => self::KEY,
            'customer_id' => '',
            'lines' => [['product_id' => $product->id, 'qty' => '1', 'rate' => '100']],
            'paid' => '100',
            'fulfilment' => 'delivery',
            'delivery_address' => '',
        ])->assertOk()->assertViewIs('sales::pos.counter')->getContent();

        $this->assertStringContainsString(self::KEY, $page);
        $this->assertStringContainsString('data-pos-cart-back', $page);
        $this->assertStringContainsString(e(__('sales::counter.cart_back')), $page);
        $this->assertSame($bills, \App\Modules\Sales\Models\SalesInvoice::query()->count(), 'ফেরা বিল কোনো বিল রাখে না');
    }

    public function test_a_page_without_an_error_carries_no_old_key(): void
    {
        $page = (string) $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->getContent();

        $this->assertStringNotContainsString(self::KEY, $page);
        $this->assertStringNotContainsString('data-pos-cart-back', $page);
    }
}
