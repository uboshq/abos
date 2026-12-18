<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CounterFeatures;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ একই হাতের বিল নম্বর দুই কাউন্টার থেকে — দ্বিতীয়টায় manual.no-র বার্তা, ৫০০ নয় (CO ce36ec4eb, Apollo রিভিউয়ের খ)।
 *
 * ⓘ আসল দৌড়টা (দুই কাউন্টার একই মুহূর্তে) টেস্টে ঘটানো যায় না; তাই exists()-কে পাশ কাটানো হয় অন্য পথে:
 *   প্রথম বিলটা **অন্য শাখার** — এক শাখা দেখা ক্যাশিয়ারের খোঁজে (ScopedToUserBranch) সেটা আসে না, কিন্তু ইউনিক ইনডেক্স
 *   (company_id, manual_no) কোম্পানি-জোড়া, তাই লেখার সময় ধাক্কা লাগে — ঠিক দুই কাউন্টারের দৌড়ের মতো, ধরার পথ একই
 *   (UniqueConstraintViolationException → manual.no)।
 * ⓘ দ্বিতীয় পরীক্ষা সাধারণ পথ (exists()) — একই শাখায় দ্বিতীয়বার।
 */
final class TwoCountersCannotTakeTheSameHandBillNumberTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        $settings = app(SettingsService::class);
        $settings->set('sales.screen_pos', true);
        $settings->set(CounterFeatures::key('manual_bill'), true);

        // ⓘ খুচরা গ্রাহক এই কোম্পানিতে স্পষ্ট বসানো — পাশের [[AHandBillNumberSurvivesARefusedSaleTest]]-এর মতো (Mac tg18b: দ্বিতীয় বিলে কোনো ভুলই আসেনি)
        $walkIn = \App\Modules\Customer\Models\Customer::query()->orderBy('id')->firstOrFail();
        $walkIn->forceFill(['credit_limit' => 0])->save();
        $settings->set('sales.walkin_customer_id', $walkIn->id);
    }

    private function sell(string $no, string $key): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'paid' => '100000',
            'idempotency_key' => $key,
            'lines' => [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
            'manual' => ['no' => $no, 'date' => now()->toDateString()],
        ]);
    }

    public function test_a_number_the_lookup_cannot_see_is_caught_at_the_write_with_a_message(): void
    {
        $this->sell('HB-301', 'tc-1')->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, SalesInvoice::acrossBranches()->withTrashed()->where('manual_no', 'HB-301')->count(), '⛔ প্রথম বিলটাই হাতের নম্বর রাখেনি — দ্বিতীয়টা ধরার কিছু নেই।');

        // ⓘ প্রথম বিল অন্য শাখায় সরানো, আর ক্যাশিয়ার কেবল নিজের শাখা দেখেন — খোঁজায় আসে না, ইনডেক্সে আছে
        $away = Branch::query()->create(['company_id' => $this->company->id, 'code' => 'HB-AWAY', 'name_en' => 'Away branch', 'is_active' => true]);
        SalesInvoice::query()->where('manual_no', 'HB-301')->update(['branch_id' => $away->id]);
        $this->owner->forceFill(['view_all_branches' => false])->save();
        app(DataScope::class)->forget();
        $this->assertFalse(SalesInvoice::query()->withTrashed()->where('manual_no', 'HB-301')->exists(), 'ⓘ সাজানো ভুল: খোঁজা অন্য শাখার বিলটা দেখছে, ইউনিক-ধরার পথে পৌঁছাবে না।');

        $this->sell('HB-301', 'tc-2')->assertSessionHasErrors('manual.no');

        $this->assertSame(1, SalesInvoice::acrossBranches()->withTrashed()->where('manual_no', 'HB-301')->count(), '⛔ একই হাতের নম্বরে দুইটা বিল।');
    }

    public function test_the_plain_second_time_in_the_same_branch_is_refused_too(): void
    {
        $this->sell('HB-302', 'tc-3')->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, SalesInvoice::acrossBranches()->withTrashed()->where('manual_no', 'HB-302')->count(), '⛔ প্রথম বিলটাই হাতের নম্বর রাখেনি — দ্বিতীয়টা ধরার কিছু নেই।');
        $this->sell('HB-302', 'tc-4')->assertSessionHasErrors('manual.no');

        $this->assertSame(1, SalesInvoice::query()->where('manual_no', 'HB-302')->count());
    }
}
