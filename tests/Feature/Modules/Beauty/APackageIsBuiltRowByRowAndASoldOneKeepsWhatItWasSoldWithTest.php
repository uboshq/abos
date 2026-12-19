<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ প্যাকেজ আর সদস্যপদ বানানোর আসল পাতা (মালিক, CO ২০ ডিসেম্বর ২০২৬: "৩টা লাইনে প্যাকেজ হবে না, লাইন/সারি অ্যাড করার ব্যবস্থা
 *   রাখতে হবে … মেম্বারশিপ অ্যাড করার ব্যবস্থা") — [[\App\Modules\Beauty\Http\Controllers\Plans\PackagePlanController]],
 *   [[\App\Modules\Beauty\Http\Controllers\Plans\MembershipPlanController]], [[\App\Modules\Beauty\Prepaid\PlanBuilder]]।
 *
 * ⓘ বারো সারির প্যাকেজ বানানো, বিক্রি, তারপর সম্পাদনায় তিন সারি — বিক্রি হওয়াটা বারো সারি, নিজের দাম আর প্রতি-সেশন মূল্যেই থাকে।
 * ⓘ সদস্যপদ: ফ্রি সেশনের সারি, সেবা/পণ্যে আলাদা ছাড়, ভর্তি ফি কেবল প্রথমবার; সুবিধা বিক্রির দিনের snapshot।
 */
final class APackageIsBuiltRowByRowAndASoldOneKeepsWhatItWasSoldWithTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private Customer $guest;

    /** @var list<Service> */
    private array $services = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);

        $this->guest = Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), '01719000771', 'Rumi PLB', $this->branch));
        for ($i = 1; $i <= 12; $i++) {
            $product = Product::query()->create(['code' => 'BW-PLB-'.$i, 'name_en' => 'Service PLB '.$i, 'is_service' => true, 'sale_price' => '1000',
                'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
            $this->services[] = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'PLB-'.$i, 'name_en' => 'Service PLB '.$i,
                'duration_min' => 30, 'price' => '1000', 'product_id' => $product->id]);
        }
    }

    /** @return list<array<string, string>> */
    private function rows(int $count): array
    {
        $rows = [];
        foreach (array_slice($this->services, 0, $count) as $i => $s) {
            // ⓘ প্রথম সারিতে সংখ্যা ২ — মূল্যমান = ২ × একক দাম (CO, ডেমো ২০ ডিসেম্বর ২০২৬: "Body scrub × 2 দেখায় 3,000")
            $rows[] = ['type' => 'service', 'id' => (string) $s->id, 'qty' => $i === 0 ? '2' : '1', 'unit' => '1000',
                'value' => '1000']; // ⛔ পর্দার পাঠানো value-তে ভরসা নেই — সার্ভার নিজে গোনে
        }
        // ⓘ পর্দার শেষ খালি সারি ("— বাছুন —", সংখ্যা ১) — ফেলে দেওয়া হয়, ভুল নয়
        $rows[] = ['type' => 'service', 'id' => '', 'qty' => '1', 'unit' => ''];

        return $rows;
    }

    public function test_a_twelve_row_package_is_built_sold_edited_and_the_sold_one_keeps_its_twelve_rows(): void
    {
        $this->get(route('beauty.package_plan.index'))->assertOk()
            ->assertSee('id="list-form"', false)->assertSee(route('beauty.package_plan.create'), false);
        $this->get(route('beauty.package_plan.create'))->assertOk()->assertSee('planLines(', false);

        $this->post(route('beauty.package_plan.store'), ['name_en' => 'Twelve PLB', 'price' => '10000', 'validity_days' => '90',
            'sell_online' => '1', 'items' => $this->rows(12)])->assertSessionHasNoErrors();
        $plan = PackagePlan::query()->where('name_en', 'Twelve PLB')->sole();
        $this->assertCount(12, $plan->items);
        $this->assertCount(12, $plan->lines);
        $this->assertTrue((bool) $plan->is_active);
        $this->assertSame('2000.0000', $plan->items[0]['value'], 'qty 2 x unit 1000');
        $this->assertSame('13000.0000', \App\Modules\Beauty\Prepaid\PlanBuilder::totalValue($plan->items));
        $this->assertSame(13, array_sum($plan->lines));

        // ⓘ মোট মূল্যমান ১৩,০০০, দাম ১০,০০০ → সাশ্রয় ২৩.০%
        $this->get(route('beauty.package_plan.show', $plan))->assertOk()->assertSee(\App\Core\Support\Money::format('13000.0000'))
            ->assertSee('23.0%')->assertSee('Service PLB 12');
        $this->get(route('beauty.package_plan.index'))->assertOk()->assertSee('23.0%');
        $this->get(route('beauty.package_plan.index'))->assertOk()->assertSee('Twelve PLB');

        $engine = app(PrepaidEngine::class);
        $quote = $engine->quote(Holding::PACKAGE, (int) $plan->id, $this->branch, null, (int) $this->guest->id);
        $soldId = $engine->issue(Holding::PACKAGE, (int) $plan->id, (int) $this->guest->id, $this->branch, $quote['total'], 'bw_test', 1, 'plb:1');
        $sold = Package::query()->findOrFail($soldId);
        $this->assertSame(13, (int) $sold->units_total);
        $this->assertCount(12, (array) $sold->unit_values, 'each row carries its own per-session share from the sale day');
        // ⓘ ভাগ ঠিক মূল্যমানে: ১০,০০০ × ২,০০০ ÷ ১৩,০০০ ÷ ২ = ৭৬৯.২৩ (প্রতি সেশন)
        $this->assertSame('769.2300', $sold->unit_values[(string) $this->services[0]->id]);
        $before = ['lines' => $sold->lines, 'unit_values' => $sold->unit_values, 'price' => bcadd((string) $sold->price, '0', 4)];

        $this->get(route('beauty.package_plan.edit', $plan))->assertOk()->assertSee('Twelve PLB');
        $this->put(route('beauty.package_plan.update', $plan), ['name_en' => 'Three PLB', 'price' => '2500', 'is_active' => '1',
            'items' => $this->rows(3)])->assertSessionHasNoErrors();
        $plan->refresh();
        $this->assertSame('Three PLB', $plan->name_en);
        $this->assertCount(3, $plan->lines);

        $sold->refresh();
        $this->assertSame($before['lines'], $sold->lines, 'the sold package keeps its twelve rows');
        $this->assertSame($before['unit_values'], $sold->unit_values);
        $this->assertSame($before['price'], bcadd((string) $sold->price, '0', 4));
        $this->assertSame(13, (int) $sold->units_left);

        $this->get(route('beauty.package_plan.history', $plan))->assertOk();
        $this->post(route('beauty.package_plan.copy', $plan))->assertSessionHasNoErrors();
        $copy = PackagePlan::query()->where('name_en', 'like', 'Three PLB %')->sole();
        $this->assertFalse((bool) $copy->is_active, 'a copy starts off');
        $this->post(route('beauty.package_plan.toggle', $plan))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $plan->fresh()->is_active);
    }

    public function test_a_package_needs_a_real_row_and_the_old_plans_page_leads_to_the_new_list(): void
    {
        $this->post(route('beauty.package_plan.store'), ['name_en' => 'Empty PLB', 'price' => '100', 'items' => $this->rows(0)])
            ->assertSessionHasErrors('items');
        $this->post(route('beauty.package_plan.store'), ['name_en' => 'Bad PLB', 'price' => '100',
            'items' => [['type' => 'service', 'id' => '999999', 'qty' => '1', 'unit' => '10']]])->assertSessionHasErrors('items.0.id');
        $this->assertSame(0, PackagePlan::query()->whereIn('name_en', ['Empty PLB', 'Bad PLB'])->count());

        $this->get(route('beauty.prepaid.plans'))->assertRedirect(route('beauty.package_plan.index'));

        // ⓘ পুরনো/সিড প্যাকেজ (কেবল `lines`, সারির মূল্যমান নেই) — তালিকা সেবার এখনকার দাম × সেশন ধরে দেখায় (CO, ডেমো ২০ ডিসেম্বর ২০২৬)
        PackagePlan::query()->create(['name_en' => 'Old PLB', 'price' => '2700', 'lines' => [(string) $this->services[0]->id => 3], 'is_active' => true]);
        $this->get(route('beauty.package_plan.index'))->assertOk()->assertSee('Old PLB')
            ->assertSee(\App\Core\Support\Money::format('3000.0000'))->assertSee('10.0%');
    }

    public function test_a_membership_is_built_with_free_rows_and_split_discounts_and_a_member_keeps_the_sale_day_benefits(): void
    {
        $this->get(route('beauty.membership_plan.index'))->assertOk()->assertSee('id="list-form"', false);
        $this->get(route('beauty.membership_plan.create'))->assertOk();

        $free = [];
        foreach (array_slice($this->services, 0, 5) as $s) {
            $free[] = ['type' => 'service', 'id' => (string) $s->id, 'qty' => '2'];
        }
        $free[] = ['type' => 'service', 'id' => '', 'qty' => '1'];
        $this->post(route('beauty.membership_plan.store'), ['name_en' => 'Gold PLB', 'period' => 'month', 'price' => '3000', 'joining_fee' => '500',
            'auto_renew' => '1', 'freeze_max_days' => '14', 'discount_percent' => '10', 'product_discount_percent' => '5', 'free' => $free])
            ->assertSessionHasNoErrors();
        $plan = MembershipPlan::query()->where('name_en', 'Gold PLB')->sole();
        $this->assertCount(5, $plan->benefits['free']);
        $this->assertSame('10.00', $plan->benefits['discount_percent']);
        $this->assertSame('5.00', $plan->benefits['product_discount_percent']);
        $this->assertTrue((bool) $plan->auto_renew);
        $this->get(route('beauty.membership_plan.show', $plan))->assertOk()->assertSee('Service PLB 5');

        $engine = app(PrepaidEngine::class);
        $first = $engine->quote(Holding::MEMBERSHIP, (int) $plan->id, $this->branch, null, (int) $this->guest->id);
        $this->assertSame('3500.0000', bcadd($first['net'], $first['vat'], 4), 'the joining fee comes on the first membership');
        $id = $engine->issue(Holding::MEMBERSHIP, (int) $plan->id, (int) $this->guest->id, $this->branch, $first['total'], 'bw_test', 2, 'plb:2');
        $again = $engine->quote(Holding::MEMBERSHIP, (int) $plan->id, $this->branch, null, (int) $this->guest->id);
        $this->assertSame('3000.0000', bcadd($again['net'], $again['vat'], 4), 'and not again');

        $this->put(route('beauty.membership_plan.update', $plan), ['name_en' => 'Gold PLB', 'period' => 'month', 'price' => '3000',
            'discount_percent' => '20', 'is_active' => '1', 'free' => [['type' => 'service', 'id' => '', 'qty' => '1']]])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('free', (array) $plan->fresh()->benefits);

        $member = Membership::query()->findOrFail($id);
        $this->assertSame('10.00', $member->benefits['discount_percent'], 'the member keeps the sale-day benefits');
        $this->assertCount(5, $member->benefits['free']);
        $this->assertTrue((bool) $member->auto_renew);
    }
}
