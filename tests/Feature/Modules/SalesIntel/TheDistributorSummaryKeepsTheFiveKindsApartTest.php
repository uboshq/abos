<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TargetPlan;
use App\Modules\SalesIntel\Services\DistributorBook;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ ডিস্ট্রিবিউটর সারাংশ — নমুনা v4-এর পর্দা ১৫ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * হাতে মেলানো (নমুনার অঙ্ক, ডিসেম্বর ২০২৬; রহমানের নভেম্বরে আরও লিফটিং ১০,০০০ আর ব্যাংকে মেলা আদায় ৫,০০০):
 *   রহমান  — শুরুর বকেয়া ১,২০,০০০ + ১০,০০০ − ৫,০০০ = ১,২৫,০০০; ডিসেম্বরে লিফটিং ১,১৬,৬৫৯.২০, আদায় ৪০,০০০
 *            → বকেয়া এখন ১,২৫,০০০ + ১,১৬,৬৫৯.২০ − ৪০,০০০ = ২,০১,৬৫৯.২০
 *   মদিনা  — শুরুর বকেয়া ৬০,০০০; লিফটিং ৭২,০০০; আদায়ের দাবি ৩৫,০০০ মেলেনি → বকেয়া ১,৩২,০০০, "৩৫,০০০ অপেক্ষায়"
 *   মোট বকেয়া ৩,৩৩,৬৫৯.২০; লক্ষ্য অর্জন রহমান ১,১৬,৬৫৯.২০ ÷ ২৪,৮২,১১০ = ৪.৭%
 */
final class TheDistributorSummaryKeepsTheFiveKindsApartTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $rahman;

    private Distributor $madina;

    private GeoUnit $mirpur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-05 11:00:00');

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $this->mirpur = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $uttara = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'UTT', 'name_bn' => 'উত্তরা']);
        $t1 = GeoUnit::query()->create(['parent_id' => $this->mirpur->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $t2 = GeoUnit::query()->create(['parent_id' => $uttara->id, 'level' => 'territory', 'code' => 'UTT-1', 'name_bn' => 'উত্তরা-১']);
        $this->rahman = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $t1->id, 'opening_due' => '120000']);
        $this->madina = Distributor::query()->create(['code' => 'D-0218', 'name' => 'নিউ মদিনা স্টোর', 'territory_id' => $t2->id, 'opening_due' => '60000']);

        // ⓘ নভেম্বর — শুরুর বকেয়ায় যায়
        $this->book($this->rahman, 'primary', '2026-11-20', '10000');
        $this->book($this->rahman, 'collection', '2026-11-25', '5000', match: 'matched');
        // ⓘ ডিসেম্বর — নমুনার অঙ্ক
        $this->book($this->rahman, 'primary', '2026-12-01', '100000');
        $this->book($this->rahman, 'primary', '2026-12-03', '16659.20');
        $this->book($this->rahman, 'secondary', '2026-12-02', '46500');
        $this->book($this->rahman, 'delivery', '2026-12-02', '9150');
        $this->book($this->rahman, 'return', '2026-12-04', '1260');
        $this->book($this->rahman, 'collection', '2026-12-01', '40000', match: 'matched');
        $this->book($this->madina, 'primary', '2026-12-02', '72000');
        $this->book($this->madina, 'secondary', '2026-12-03', '31200');
        $this->book($this->madina, 'delivery', '2026-12-03', '6400');
        $this->book($this->madina, 'collection', '2026-12-01', '35000', status: 'submitted', match: 'claimed');
        // ⛔ গোনা নয়: খসড়া, বাতিল, অনুমোদিত-কিন্তু-ব্যাংকে-মেলেনি আদায়
        $this->book($this->rahman, 'primary', '2026-12-04', '99999', status: 'draft');
        $this->book($this->rahman, 'secondary', '2026-12-04', '88888', status: 'rejected');
        $this->book($this->madina, 'collection', '2026-12-02', '7777', status: 'rejected', match: 'unmatched');

        $plan = TargetPlan::query()->forceCreate(['year' => 2026, 'version' => 1, 'status' => 'approved']);
        $plan->targets()->create(['month' => 12, 'kind' => 'lifting', 'distributor_id' => $this->rahman->id, 'amount' => '2482110']);
        // ⓘ নভেম্বরের লক্ষ্য ডিসেম্বরের অর্জনে নয়; খসড়া সংস্করণের লক্ষ্যও নয়
        $plan->targets()->create(['month' => 11, 'kind' => 'lifting', 'distributor_id' => $this->rahman->id, 'amount' => '1']);
        $draft = TargetPlan::query()->forceCreate(['year' => 2026, 'version' => 2, 'status' => 'draft']);
        $draft->targets()->create(['month' => 12, 'kind' => 'lifting', 'distributor_id' => $this->rahman->id, 'amount' => '1']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_month_matches_the_hand_case(): void
    {
        $rows = app(DistributorBook::class)->query(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-05'))->get()->keyBy('id');

        $r = $rows[$this->rahman->id];
        $this->assertSame(0, bccomp((string) $r->getAttribute('opening'), '125000', 4), '⛔ শুরুর বকেয়ায় আগের মাসের লিফটিং/আদায় নেই: '.$r->getAttribute('opening'));
        $this->assertSame(0, bccomp((string) $r->getAttribute('primary_total'), '116659.20', 4), '⛔ খসড়া লিফটিং গোনা হলো: '.$r->getAttribute('primary_total'));
        $this->assertSame(0, bccomp((string) $r->getAttribute('secondary_total'), '46500', 4), '⛔ বাতিল সেকেন্ডারি গোনা হলো।');
        $this->assertSame(0, bccomp((string) $r->getAttribute('delivery_total'), '9150', 4));
        $this->assertSame(0, bccomp((string) $r->getAttribute('return_total'), '1260', 4));
        $this->assertSame(0, bccomp((string) $r->getAttribute('collected'), '40000', 4));
        $this->assertSame(0, bccomp((string) $r->getAttribute('due'), '201659.20', 4), '⛔ বকেয়া = শুরুর + লিফটিং − মেলা আদায় নয়: '.$r->getAttribute('due'));
        $this->assertSame(0, bccomp((string) $r->getAttribute('target'), '2482110', 4), '⛔ লক্ষ্যে অন্য মাস বা খসড়া সংস্করণ ঢুকেছে: '.$r->getAttribute('target'));

        $m = $rows[$this->madina->id];
        $this->assertSame(0, bccomp((string) $m->getAttribute('collected'), '0', 4), '⛔ ব্যাংকে না-মেলা দাবি আদায়ে গোনা হলো।');
        $this->assertSame(0, bccomp((string) $m->getAttribute('pending'), '35000', 4), '⛔ অপেক্ষার দাবি দেখা যায় না (বা বাতিলটা গোনা হলো)।');
        $this->assertSame(0, bccomp((string) $m->getAttribute('due'), '132000', 4), '⛔ না-মেলা দাবি বকেয়া কমাল।');

        $totals = app(DistributorBook::class)->totals(app(DistributorBook::class)->query(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-05')));
        $this->assertSame(0, bccomp($totals['due'], '333659.20', 4), 'মোট বকেয়া: '.$totals['due']);
        $this->assertSame(0, bccomp($totals['primary_total'], '188659.20', 4));
        $this->assertSame(0, bccomp($totals['opening'], '185000', 4));
    }

    public function test_the_screen_shows_the_month_and_the_last_month_rolls_into_the_opening(): void
    {
        $page = $this->get(route('sales_intel.summary.index'))->assertOk()
            ->assertSee('৳1,16,659.20')->assertSee('৳2,01,659.20')->assertSee('4.7%')->assertSee('3,33,659.20');
        $this->assertSame(0, bccomp($page->viewData('totals')['due'], '333659.20', 4));

        // ⓘ নভেম্বর: শুরুর বকেয়া মাস্টারের, লিফটিং ১০,০০০, আদায় ৫,০০০ → বকেয়া ১,২৫,০০০ — ডিসেম্বরের শুরুর বকেয়ার সমান
        $nov = collect($this->get(route('sales_intel.summary.index', ['tab' => 'last']))->assertOk()->viewData('rows')->items())->keyBy('id');
        $this->assertSame(0, bccomp((string) $nov[$this->rahman->id]->getAttribute('opening'), '120000', 4));
        $this->assertSame(0, bccomp((string) $nov[$this->rahman->id]->getAttribute('due'), '125000', 4), '⛔ গত মাসের শেষ বকেয়া এ মাসের শুরুর বকেয়ার সমান নয়।');

        // ⭐ যেকোনো মাস বাছলে সেই মাসেরই হিসাব, ট্যাব যা-ই থাক (৩১ ডিসেম্বর ২০২৬)
        $picked = collect($this->get(route('sales_intel.summary.index', ['month' => '2026-11', 'tab' => 'year']))->assertOk()->viewData('rows')->items())->keyBy('id');
        $this->assertSame(0, bccomp((string) $picked[$this->rahman->id]->getAttribute('due'), '125000', 4), '⛔ বাছা মাসের হিসাব নয়।');

        // ⓘ বছর: ১ জানুয়ারি থেকে — শুরুর বকেয়া মাস্টারেরটাই, লক্ষ্য নভেম্বর+ডিসেম্বর
        $year = collect($this->get(route('sales_intel.summary.index', ['tab' => 'year']))->assertOk()->viewData('rows')->items())->keyBy('id');
        $this->assertSame(0, bccomp((string) $year[$this->rahman->id]->getAttribute('primary_total'), '126659.20', 4));
        $this->assertSame(0, bccomp((string) $year[$this->rahman->id]->getAttribute('due'), '201659.20', 4));
    }

    public function test_every_figure_opens_entries_that_add_up_to_it_and_the_area_filter_narrows(): void
    {
        $page = $this->get(route('sales_intel.summary.index'))->assertOk();
        $row = collect($page->viewData('rows')->items())->firstWhere('id', $this->rahman->id);
        foreach (['primary' => 'primary_total', 'secondary' => 'secondary_total', 'delivery' => 'delivery_total', 'return' => 'return_total', 'collection' => 'collected'] as $kind => $key) {
            $url = route('sales_intel.report.show', ['slug' => 'entries', 'si_kind' => $kind, 'from' => '2026-12-01', 'to' => '2026-12-05', 'si_distributor_id' => $this->rahman->id]);
            $page->assertSee(e($url), false);
            $listed = Money::sumOf($this->get($url)->assertOk()->viewData('result')->rows, fn ($r) => (string) ((array) $r)['amount']);
            $this->assertSame(0, bccomp($listed, (string) $row->{$key}, 4), "⛔ {$kind}: ঘরে {$row->{$key}}, খোলা তালিকার মোট {$listed}");
        }

        $narrow = collect($this->get(route('sales_intel.summary.index', ['area' => $this->mirpur->id]))->assertOk()->viewData('rows')->items())->pluck('id');
        $this->assertSame([$this->rahman->id], $narrow->all(), '⛔ এলাকার ছাঁকনি অন্য এলাকার ডিস্ট্রিবিউটর রাখল।');

        $byDue = collect($this->get(route('sales_intel.summary.index'))->viewData('rows')->items())->pluck('id')->all();
        $this->assertSame([$this->rahman->id, $this->madina->id], $byDue, 'ডিফল্ট সাজানো বকেয়া বেশি আগে।');
    }

    private function book(Distributor $d, string $kind, string $date, string $amount, string $status = 'approved', ?string $match = null): Entry
    {
        $e = new Entry(['kind' => $kind, 'mode' => 'value', 'entry_date' => $date, 'distributor_id' => $d->id, 'source' => 'office']);
        $e->forceFill(['status' => $status, 'gross_amount' => $amount, 'net_amount' => $amount, 'match_status' => $match])->save();

        return $e;
    }
}
