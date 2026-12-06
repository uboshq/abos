<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TargetPlan;
use App\Modules\SalesIntel\Models\TeamMember;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ আজকের কাজ — নমুনা v4-এর পর্দা ১৩ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * হাতে মেলানো (৫ ডিসেম্বর ২০২৬, শনিবার = ISO 6):
 * - আজকের রুট "ক · মিরপুর-২" (শনিবার), ৩টা চালু দোকান; সোমবারের রুট আসে না।
 * - আজকের সেকেন্ডারি খসড়া: দোকান ১-এ 2 × 1,620 = 3,240, দোকান ২-এ 1 × 1,860 = 1,860; দোকান ৩-এ কিছু নেই; ১১টায় গেছেন।
 * - বাকি ২টা (খসড়া IMS আর না-লেখা আদায়); ফেরত ১টা (ডেলিভারি, AM-এর কারণসহ)।
 * - এ মাসে অনুমোদিত সেকেন্ডারি 46,500 (নভেম্বরের 7,777 আর বাতিল 99,999 বাদ) ÷ লক্ষ্য 12,00,000 = 3.875% → 3.9%।
 * - AM: নিচে ২ জন SR — একজন আজ জমা দেননি (খসড়া জমা নয়), অন্যজনের 12,480 অপেক্ষায়; অন্য AM-এর SR-এর 77,777 আসে না।
 */
final class TodayShowsTheSrHisRouteAndTheAmWhoIsMissingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $sr;

    private User $am;

    private Distributor $distributor;

    private TeamMember $srMember;

    private TeamMember $second;

    private TeamMember $elsewhere;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-05 11:40:00');

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->sr = $this->person(['sales_intel.view', 'sales_intel.entry.create'], 'রফিকুল ইসলাম');
        $this->am = $this->person(['sales_intel.view', 'sales_intel.entry.approve'], 'মাহমুদ হাসান');

        $territory = GeoUnit::query()->create(['level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->distributor = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
        $boss = TeamMember::query()->create(['code' => 'T-041', 'name' => 'মাহমুদ হাসান', 'position' => 'am', 'user_id' => $this->am->id]);
        $otherBoss = TeamMember::query()->create(['code' => 'T-042', 'name' => 'অন্য AM', 'position' => 'am']);
        $this->srMember = TeamMember::query()->create(['code' => 'T-101', 'name' => 'রফিকুল ইসলাম', 'position' => 'sr', 'reports_to_id' => $boss->id, 'user_id' => $this->sr->id, 'geo_unit_id' => $territory->id]);
        $this->second = TeamMember::query()->create(['code' => 'T-102', 'name' => 'সাকিব হোসেন', 'position' => 'sr', 'reports_to_id' => $boss->id]);
        $this->elsewhere = TeamMember::query()->create(['code' => 'T-201', 'name' => 'দূরের SR', 'position' => 'sr', 'reports_to_id' => $otherBoss->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_sr_sees_todays_route_what_is_left_and_the_month_against_the_target(): void
    {
        [$o1, $o2, $o3] = $this->route();
        $products = Product::query()->orderBy('id')->limit(2)->get();
        $this->assertCount(2, $products, 'ডেমোতে অন্তত ২টা পণ্য লাগে।');

        $draft = $this->entry($this->srMember, 'draft', '5100', date: '2026-12-05', mode: 'product', count: 11);
        $draft->lines()->create(['product_id' => $products[0]->id, 'outlet_id' => $o1->id, 'rate' => '1620', 'qty' => '2', 'amount' => '3240', 'line_no' => 1]);
        $draft->lines()->create(['product_id' => $products[1]->id, 'outlet_id' => $o2->id, 'rate' => '1860', 'qty' => '1', 'amount' => '1860', 'line_no' => 2]);
        $back = $this->entry($this->srMember, 'returned', '9150', 'delivery', decidedBy: $this->am, note: 'পৌঁছানো 4 কার্টন 22 পিস — বিলে 5 কার্টন, কারণ লিখুন');
        $this->entry($this->srMember, 'approved', '46500', date: '2026-12-02');
        $this->entry($this->srMember, 'approved', '7777', date: '2026-11-28');
        $this->entry($this->srMember, 'rejected', '99999', date: '2026-12-03');

        $plan = TargetPlan::query()->forceCreate(['year' => 2026, 'version' => 1, 'status' => 'approved']);
        $plan->targets()->create(['month' => 12, 'kind' => 'secondary', 'sr_member_id' => $this->srMember->id, 'amount' => '1200000']);

        $page = $this->actingAs($this->sr)->get(route('sales_intel.today.index'))->assertOk();
        $this->assertSame('sr', $page->viewData('tab'));
        $this->assertSame('ক', $page->viewData('route')->code);
        $this->assertSame(3, $page->viewData('route')->outlets_count);

        $tasks = collect($page->viewData('tasks'));
        $this->assertSame(['secondary', 'collection'], $tasks->pluck('kind')->all());
        $this->assertSame($draft->id, $tasks[0]['entry']->id);
        $this->assertNull($tasks[1]['entry'], 'আজ আদায় লেখা হয়নি');

        $this->assertSame([$back->id], $page->viewData('returned')->pluck('id')->all());
        $month = $page->viewData('month');
        $this->assertSame(0, bccomp($month['so_far'], '46500', 4), 'কেবল এ মাসের অনুমোদিত: 46,500');
        $this->assertSame(0, bccomp($month['target'], '1200000', 4));
        $this->assertSame(0, bccomp($month['percent'], '3.875', 4));

        $sales = $page->viewData('sales');
        $this->assertSame(0, bccomp($sales[$o1->id], '3240', 4));
        $this->assertSame(0, bccomp($sales[$o2->id], '1860', 4));
        $this->assertArrayNotHasKey($o3->id, $sales);
        $this->assertSame([$o1->id, $o2->id, $o3->id], collect($page->viewData('outlets')->items())->pluck('id')->all(), 'দোকান রুটের ক্রমে');
        $this->assertSame(11, $page->viewData('visited'));

        $page->assertSee('শনিবার, 05-12-2026 · রাত 10টার মধ্যে জমা')
            ->assertSee('ক · মিরপুর-২')->assertSee('আজ 3টা দোকান · রহমান ট্রেডার্স')
            ->assertSee('আজকের এন্ট্রি বাকি (IMS, আদায়)')->assertSee('৳46,500.00')->assertSee('লক্ষ্যের 3.9%')
            ->assertSee('মাহমুদ হাসান: "পৌঁছানো 4 কার্টন 22 পিস — বিলে 5 কার্টন, কারণ লিখুন"')
            ->assertSee(route('sales_intel.entries.edit', $back->id), false)
            ->assertSee(route('sales_intel.entries.edit', $draft->id), false)
            ->assertSee('3টার 11টায় গেছেন')->assertSee('৳3,240.00')->assertSee('৳1,860.00')
            ->assertDontSee('সোমবারের রুট')
            // ⓘ হাতে: সর্বমোট 3,240 + 1,860 = 5,100 (টেবিলের নিচে, ৳ ছাড়া)
            ->assertSee('data-grand-total-row', false)->assertSee('5,100.00');
    }

    public function test_the_am_sees_who_has_not_sent_and_what_waits_only_for_his_own_team(): void
    {
        $this->entry($this->srMember, 'draft', '5100', date: '2026-12-05');
        $this->entry($this->second, 'submitted', '12480', date: '2026-12-05');
        $this->entry($this->elsewhere, 'submitted', '77777', date: '2026-12-05');

        $page = $this->actingAs($this->am)->get(route('sales_intel.today.index'))->assertOk();
        $this->assertSame('am', $page->viewData('tab'), 'যাচাইয়ের চাবিওয়ালা, SR নন — AM ট্যাবে খোলে');
        $this->assertSame([$this->srMember->id, $this->second->id], collect($page->viewData('rows')->items())->pluck('id')->sort()->values()->all());
        $totals = $page->viewData('teamTotals');
        $this->assertSame(2, $totals['srs']);
        $this->assertSame(1, $totals['missing'], '⛔ খসড়া জমা নয় — রফিকুল আজ দেননি');
        $this->assertSame(1, $totals['waiting']);
        $this->assertSame(0, bccomp($totals['waiting_amount'], '12480', 4));
        $page->assertSee('৳12,480.00')->assertDontSee('77,777')->assertDontSee('দূরের SR')
            // ⓘ সর্বমোট — দলের সবার অপেক্ষা: 1 · ৳12,480
            ->assertSee('data-grand-total-row', false)->assertSee('1 · ৳12,480.00');

        // ⓘ AM নিজের নিচের SR-এর দিন দেখতে পারেন, অন্যের নয়
        $this->get(route('sales_intel.today.index', ['tab' => 'sr', 'sr' => $this->second->id]))->assertOk()->assertSee('সাকিব হোসেন');
        $this->assertNull($this->get(route('sales_intel.today.index', ['tab' => 'sr', 'sr' => $this->elsewhere->id]))->viewData('sr'));
    }

    public function test_an_sr_never_gets_the_am_tab_or_another_srs_day(): void
    {
        $page = $this->actingAs($this->sr)->get(route('sales_intel.today.index', ['tab' => 'am', 'sr' => $this->second->id]))->assertOk();
        $this->assertSame('sr', $page->viewData('tab'));
        $this->assertSame($this->srMember->id, $page->viewData('sr')->id);
        $page->assertDontSee('Area Manager হিসেবে');
    }

    /** @return list<Outlet> */
    private function route(): array
    {
        $today = SalesRoute::query()->create(['distributor_id' => $this->distributor->id, 'sr_member_id' => $this->srMember->id, 'code' => 'ক', 'name' => 'মিরপুর-২', 'weekday' => 6, 'is_active' => true]);
        SalesRoute::query()->create(['distributor_id' => $this->distributor->id, 'sr_member_id' => $this->srMember->id, 'code' => 'খ', 'name' => 'সোমবারের রুট', 'weekday' => 1, 'is_active' => true]);
        $out = [];
        foreach ([[2, 'নিউ মদিনা স্টোর'], [1, 'মায়ের দোয়া স্টোর'], [3, 'স্বপ্ন সুপারশপ']] as [$seq, $name]) {
            $out[$seq] = Outlet::query()->create(['code' => 'O-'.$seq, 'name' => $name, 'kind' => 'grocery', 'distributor_id' => $this->distributor->id, 'route_id' => $today->id, 'route_sequence' => $seq, 'is_active' => true]);
        }
        Outlet::query()->create(['code' => 'O-9', 'name' => 'বন্ধ দোকান', 'kind' => 'grocery', 'distributor_id' => $this->distributor->id, 'route_id' => $today->id, 'route_sequence' => 4, 'is_active' => false]);
        ksort($out);

        return array_values($out);
    }

    private function entry(TeamMember $sr, string $status, string $amount, string $kind = 'secondary', string $date = '2026-12-04', string $mode = 'value', ?int $count = null, ?User $decidedBy = null, ?string $note = null): Entry
    {
        $e = new Entry(['kind' => $kind, 'mode' => $mode, 'entry_date' => $date, 'distributor_id' => $this->distributor->id,
            'sr_member_id' => $sr->id, 'source' => 'sr', 'outlet_count' => $count]);
        $e->forceFill(['status' => $status, 'gross_amount' => $amount, 'net_amount' => $amount, 'created_by' => $sr->user_id ?? $this->sr->id,
            'submitted_at' => $status === 'draft' ? null : $date.' 10:00',
            'decided_by' => $decidedBy?->id, 'decided_at' => $decidedBy ? now() : null, 'decision_note' => $note])->save();

        return $e;
    }

    private function person(array $keys, string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh() ?? $user;
    }
}
