<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Reports\BeautyPrepaidReports;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ আগাম বিক্রির দুই রিপোর্ট ([[BeautyPrepaidReports]], CO ১৯ ডিসেম্বর ২০২৬):
 * - দায় = বিক্রি − খরচ, শাখা ধরে; খাতা ২১৫৭ (প্যাকেজ, সদস্যপদ) আর ২১৫১ (ওয়ালেট, গিফট কার্ড) একই অঙ্কে নড়ে — ফারাক বদলায় না;
 * - আগের দিনের শেষে চাইলে পরের বিক্রি নেই;
 * - মেয়াদ: আগামী ৩০ দিনে শেষ হবে এমন প্যাকেজ বাকি মূল্যসহ, ৩০ দিনের পরেরটা নয়; এই মাসে মেয়াদের আয় আলাদা তালিকায়;
 * - নিজের চাবি `beauty.report.prepaid` — কেবল রিপোর্ট দেখার চাবিতে ৪০৩, আর ভাগের বোতামও লুকানো।
 */
final class ThePrepaidLiabilityAgreesWithTheBooksAndTheExpiryListWarnsAheadTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private Service $service;

    private PackagePlan $plan;

    private Customer $guest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);

        $product = Product::query()->create(['code' => 'BW-FACIAL-LIA', 'name_en' => 'Facial LIA', 'is_service' => true, 'sale_price' => '1000',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'FACIAL-LIA', 'name_en' => 'Facial LIA',
            'duration_min' => 60, 'price' => '1000', 'product_id' => $product->id]);
        $this->plan = PackagePlan::query()->create(['name_en' => 'Facial x3 LIA', 'price' => '3000', 'lines' => [(string) $this->service->id => 3],
            'validity_days' => 20, 'is_active' => true]);
        $this->guest = Customer::query()->findOrFail(app(\App\Core\Contracts\CustomerByPhone::class)->forPhone($company->id, '01719000771', 'Rupa LIA', $this->branch));
    }

    /** @return array<string, mixed> */
    private function branchRow(CarbonImmutable $asOf): array
    {
        $rows = collect(app(BeautyPrepaidReports::class)->liability($asOf, null))->keyBy('branch_id');

        return $rows->get($this->branch) ?? ['package' => '0.0000', 'wallet' => '0.0000', 'ledger_packages' => '0.0000', 'ledger_wallets' => '0.0000',
            'diff_packages' => '0.0000', 'diff_wallets' => '0.0000'];
    }

    public function test_the_open_liability_moves_with_the_books_and_an_earlier_day_does_not_see_later_sales(): void
    {
        $engine = app(PrepaidEngine::class);
        $before = $this->branchRow(CarbonImmutable::today());
        $yesterday = $this->branchRow(CarbonImmutable::yesterday());

        $package = $engine->issue(Holding::PACKAGE, (int) $this->plan->id, (int) $this->guest->id, $this->branch, '3000', 'test_desk', 1, 'lia:pkg');
        $wallet = $engine->issue(Holding::WALLET, null, (int) $this->guest->id, $this->branch, '1000', 'test_desk', 2, 'lia:wal');
        $engine->use(Holding::PACKAGE, $package, (int) $this->guest->id, $this->branch, (int) $this->service->id, 'lia:use1');
        $engine->use(Holding::WALLET, $wallet, (int) $this->guest->id, $this->branch, (int) $this->service->id, 'lia:use2', '400');

        $after = $this->branchRow(CarbonImmutable::today());
        $this->assertSame('2000.0000', bcsub($after['package'], $before['package'], 4), 'package: 3000 sold − one session of 1000');
        $this->assertSame('600.0000', bcsub($after['wallet'], $before['wallet'], 4), 'wallet: 1000 loaded − 400 spent');
        $this->assertSame('2000.0000', bcsub($after['ledger_packages'], $before['ledger_packages'], 4), '⛔ the 2157 ledger moved by the same amount');
        $this->assertSame('600.0000', bcsub($after['ledger_wallets'], $before['ledger_wallets'], 4), '⛔ the 2151 ledger moved by the same amount');
        $this->assertSame($before['diff_packages'], $after['diff_packages']);
        $this->assertSame($before['diff_wallets'], $after['diff_wallets']);

        // ⓘ গতকালের শেষে আজকের বিক্রি নেই
        $this->assertSame($yesterday['package'], $this->branchRow(CarbonImmutable::yesterday())['package']);

        $this->get(route('beauty.report.index', ['tab' => 'liability']))->assertOk()
            ->assertSee('data-report-table="liability"', false)
            ->assertSee('data-diff="packages"', false)
            ->assertViewHas('rows', fn (array $rows): bool => collect($rows)->contains('branch_id', $this->branch));

        $this->get(route('beauty.report.index', ['tab' => 'liability', 'export' => 'csv']))->assertOk();
    }

    public function test_the_expiry_list_shows_the_next_thirty_days_and_this_months_breakage(): void
    {
        $engine = app(PrepaidEngine::class);
        $soonId = $engine->issue(Holding::PACKAGE, (int) $this->plan->id, (int) $this->guest->id, $this->branch, '3000', 'test_desk', 11, 'exp:soon');
        $farId = $engine->issue(Holding::PACKAGE, (int) $this->plan->id, (int) $this->guest->id, $this->branch, '3000', 'test_desk', 12, 'exp:far');
        $engine->use(Holding::PACKAGE, $soonId, (int) $this->guest->id, $this->branch, (int) $this->service->id, 'exp:use');
        Package::query()->whereKey($soonId)->update(['expires_on' => CarbonImmutable::today()->addDays(10)->toDateString()]);
        Package::query()->whereKey($farId)->update(['expires_on' => CarbonImmutable::today()->addDays(45)->toDateString()]);

        // ⓘ একটা পেরোনো — মেয়াদের আয় আজ
        $goneId = $engine->issue(Holding::PACKAGE, (int) $this->plan->id, (int) $this->guest->id, $this->branch, '3000', 'test_desk', 13, 'exp:gone');
        Package::query()->whereKey($goneId)->update(['expires_on' => CarbonImmutable::yesterday()->toDateString()]);
        app(SettingsService::class)->set('beauty.breakage', 'on_expiry');
        $engine->expire(CarbonImmutable::today());

        $lists = app(BeautyPrepaidReports::class)->expiry(CarbonImmutable::today(), null);
        $soon = collect($lists['soon'])->keyBy('public_id');
        $this->assertTrue($soon->has((string) Package::query()->findOrFail($soonId)->public_id));
        $this->assertSame('2000.0000', $soon->get((string) Package::query()->findOrFail($soonId)->public_id)['left']);
        $this->assertSame(2, $soon->get((string) Package::query()->findOrFail($soonId)->public_id)['units']);
        $this->assertFalse($soon->has((string) Package::query()->findOrFail($farId)->public_id), 'beyond 30 days is not listed');

        $breakage = PrepaidUse::query()->where('holding_kind', Holding::PACKAGE)->where('holding_id', $goneId)->where('reason', 'breakage')->sole();
        $gone = collect($lists['gone'])->firstWhere('public_id', (string) $breakage->public_id);
        $this->assertNotNull($gone, 'this month\'s breakage is listed');
        $this->assertSame('3000.0000', $gone['left']);
        $this->assertStringContainsString('Rupa LIA', (string) $gone['customer']);

        $this->get(route('beauty.report.index', ['tab' => 'expiry']))->assertOk()
            ->assertSee('data-report-table="expiry-soon"', false)
            ->assertSee('data-report-table="expiry-gone"', false);
        $this->get(route('beauty.report.index', ['tab' => 'expiry', 'export' => 'xlsx']))->assertOk();
    }

    /** the menu offers the two rows to a holder of the prepaid key alone - the route lets them in, and only there */
    public function test_the_prepaid_key_alone_opens_the_two_reports_and_nothing_else(): void
    {
        $company = (int) CompanyContext::id();
        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        foreach (['beauty.view', 'beauty.report.view', 'beauty.report.prepaid'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['beauty.view', 'beauty.report.prepaid']);

        $this->actingAs($clerk)->get(route('beauty.report.index', ['tab' => 'liability']))->assertOk();
        $this->actingAs($clerk)->get(route('beauty.report.index', ['tab' => 'expiry']))->assertOk();
        $this->actingAs($clerk)->get(route('beauty.report.index', ['tab' => 'staff']))->assertForbidden();
        $this->actingAs($clerk)->get(route('beauty.report.index'))->assertForbidden();
    }

    public function test_the_two_reports_need_their_own_key(): void
    {
        $company = (int) CompanyContext::id();
        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        foreach (['beauty.view', 'beauty.report.view', 'beauty.report.prepaid'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['beauty.view', 'beauty.report.view']);

        $this->actingAs($clerk)->get(route('beauty.report.index', ['tab' => 'liability']))->assertForbidden();
        $this->actingAs($clerk)->get(route('beauty.report.index', ['tab' => 'expiry']))->assertForbidden();
        $this->actingAs($clerk)->get(route('beauty.report.index', ['tab' => 'staff']))->assertOk()
            ->assertDontSee((string) __('beauty::report.tab.liability'));

        $clerk->givePermissionTo('beauty.report.prepaid');
        $this->actingAs($clerk->fresh())->get(route('beauty.report.index', ['tab' => 'liability']))->assertOk();
    }
}
