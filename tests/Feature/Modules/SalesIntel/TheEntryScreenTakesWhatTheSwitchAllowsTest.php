<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * সেকেন্ডারি/প্রাইমারি এন্ট্রির পর্দা — নমুনা v2-এর পর্দা ২ ও ৩ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - পর্দা খোলে; সুইচ চালু থাকলে "শুধু মোট টাকায়" ট্যাব নিষ্ক্রিয় আর সার্ভারও মোট টাকা ফেরায়।
 * - পণ্য ধরে জমা দিলে সার্ভার নিজে হিসাব করে (পর্দার যোগফল বিশ্বাস করে না) আর এন্ট্রি "অপেক্ষায়"।
 * - অন্য কোম্পানির ডিস্ট্রিবিউটরে এন্ট্রি হয় না।
 */
final class TheEntryScreenTakesWhatTheSwitchAllowsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Distributor $distributor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->distributor = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
    }

    public function test_both_screens_open(): void
    {
        $this->get(route('sales_intel.entries.create', 'secondary'))->assertOk()->assertSee('পণ্য ধরে')->assertSee('শুধু মোট টাকায়')->assertSee('রহমান ট্রেডার্স');
        $this->get(route('sales_intel.entries.create', 'primary'))->assertOk()->assertSee('কোম্পানির ইনভয়েস নম্বর');
        $this->get(route('sales_intel.entries.create', 'delivery'))->assertOk()->assertSee('পৌঁছানো')->assertSee('কম পৌঁছানো');
        $this->get(route('sales_intel.entries.create', 'return'))->assertOk()->assertSee('কারণ বাছুন…');
        $this->get('/sales-intel/entries/collection/create')->assertNotFound();
    }

    public function test_product_lines_are_counted_again_on_the_server_and_the_entry_waits(): void
    {
        $product = Product::query()->firstOrFail();

        $this->post(route('sales_intel.entries.store', 'secondary'), [
            'mode' => 'product', 'entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id, 'submit' => '1',
            // ⓘ পর্দা মিথ্যা মোট পাঠালেও সার্ভার সারি থেকে হিসাব করে
            'gross' => '999999',
            'lines' => [['product_id' => $product->id, 'qty' => '240', 'qty_returned' => '12', 'qty_free' => '12', 'rate' => '45']],
        ])->assertRedirect(route('sales_intel.entries.create', 'secondary'));

        $entry = Entry::query()->firstOrFail();
        $this->assertSame('10260.0000', $entry->net_amount, '⛔ পর্দার পাঠানো মোট বিশ্বাস করা হল');
        $this->assertSame('submitted', $entry->status);
    }

    public function test_the_switch_closes_the_value_tab_and_the_server_refuses_a_total(): void
    {
        app(SettingsService::class)->set('sales_intel.secondary_product_required', true);

        $this->get(route('sales_intel.entries.create', 'secondary'))->assertOk()->assertSee('"modes":["product"]', false);

        $this->post(route('sales_intel.entries.store', 'secondary'), [
            'mode' => 'value', 'entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id, 'gross' => '47760', 'return' => '1260',
        ])->assertSessionHasErrors('mode');

        $this->assertSame(0, Entry::query()->count());
    }

    /**
     * ⛔ মাইনাস দর বা মাইনাস ফ্রি দিয়ে বিক্রি "বাড়ানো" যায় না — ফোনের পথ আগে থেকেই আটকাত, পর্দা আটকাত না
     * (চূড়ান্ত নিরীক্ষা, ২৪ ডিসেম্বর ২০২৬)।
     */
    public function test_the_screen_takes_no_minus_figure_just_like_the_phone(): void
    {
        $product = Product::query()->firstOrFail();

        $this->post(route('sales_intel.entries.store', 'secondary'), [
            'mode' => 'product', 'entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id, 'submit' => '1',
            'lines' => [['product_id' => $product->id, 'qty' => '10', 'qty_returned' => '-5', 'qty_free' => '-2', 'rate' => '-45']],
        ])->assertSessionHasErrors(['lines.0.rate', 'lines.0.qty_returned', 'lines.0.qty_free']);

        $this->post(route('sales_intel.entries.store', 'secondary'), [
            'mode' => 'value', 'entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id, 'gross' => '1000', 'return' => '-300', 'discount' => '-50',
        ])->assertSessionHasErrors(['return', 'discount']);

        $this->assertSame(0, Entry::query()->count());
    }

    public function test_another_companys_distributor_takes_no_entry(): void
    {
        $other = Company::query()->where('id', '!=', $this->company->id)->firstOrFail();
        $foreign = CompanyContext::forCompany($other->id, function () {
            $t = GeoUnit::query()->create(['level' => 'territory', 'code' => 'OT', 'name_bn' => 'অন্য']);

            return Distributor::query()->create(['code' => 'D-X', 'name' => 'অন্যের ডিস্ট্রিবিউটর', 'territory_id' => $t->id]);
        });

        $this->post(route('sales_intel.entries.store', 'secondary'), [
            'mode' => 'value', 'entry_date' => '2026-12-01', 'distributor_id' => $foreign->id, 'gross' => '100',
        ])->assertNotFound();

        $this->assertSame(0, Entry::query()->count());
    }
}
