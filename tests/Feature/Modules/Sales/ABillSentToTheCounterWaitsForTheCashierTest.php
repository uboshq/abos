<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\BranchSettings;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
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
use Tests\TestCase;

/**
 * ⭐ কাউন্টারে পাঠান (অ্যাপোলোর To Counter, মালিক ১৮ ডিসেম্বর ২০২৬) — রাখা বিলই, সাথে কে আর কখন পাঠালেন; ক্যাশিয়ারের F6 তালিকায় আগে।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - পাঠানোর চিহ্ন না লিখলে — প্রথম পরীক্ষা লাল।
 * - সাধারণ "বিল রাখুন"-এও চিহ্ন বসালে — দ্বিতীয় পরীক্ষা লাল।
 * - সুইচ বন্ধেও চিহ্ন বসালে — তৃতীয় পরীক্ষা লাল।
 */
final class ABillSentToTheCounterWaitsForTheCashierTest extends TestCase
{
    use RefreshDatabase;
    use OpensTheCounter;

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
        app(SettingsService::class)->set('sales.screen_pos', true);
    }

    private function park(bool $toCounter): SalesInvoice
    {
        $product = Product::query()->firstOrFail();
        $this->post(route('sales.pos.park'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'lines' => [['product_id' => $product->id, 'qty' => '1', 'rate' => '100']],
            ...($toCounter ? ['to_counter' => '1'] : []),
        ])->assertSessionHasNoErrors()->assertRedirect();

        return SalesInvoice::query()->whereNotNull('parked_at')->latest('id')->firstOrFail();
    }

    public function test_a_bill_sent_to_the_counter_names_who_sent_it_and_comes_first(): void
    {
        $this->park(false);
        $sent = $this->park(true);

        $this->assertNotNull($sent->to_counter_at);
        $this->assertSame($this->owner->id, (int) $sent->to_counter_by);

        $first = collect($this->counterPage()->assertOk()->viewData('parked'))->first();
        $this->assertSame($sent->id, $first->id, 'ⓘ কাউন্টারে পাঠানো বিল তালিকায় আগে');
        $this->assertTrue($first->to_counter);
    }

    public function test_a_plain_hold_is_not_marked(): void
    {
        $this->assertNull($this->park(false)->to_counter_at);
    }

    public function test_the_switch_off_keeps_it_a_plain_hold(): void
    {
        app(BranchSettings::class)->set(CounterFeatures::key('to_counter'), (int) $this->company->defaultBranch()?->id, false);

        $this->assertNull($this->park(true)->to_counter_at);
    }
}
