<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BackbarUse;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\PrepaidSale;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Review;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Beauty\Models\Wallet;
use App\Modules\Beauty\Reports\BeautyReports;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ বিউটি B5 — রিপোর্ট ([[BeautyReports]], [[\App\Modules\Beauty\Http\Controllers\ReportController]]):
 * - আয় সেবা আর পণ্য আলাদা, কেবল পাকা বিল, ভ্যাট বাদে; প্যাকেজ থেকে স্বীকৃত আলাদা ঘরে;
 * - ব্যস্ততা = বুকিং-মিনিট ÷ শিফট-মিনিট (বিরতি বাদে); আবার-বুকিং, ৯০ দিনে ফেরা, নতুন/পুরনো, না-আসা, অনলাইনের ভাগ;
 * - কর্মী ধরে (পণ্যের অনুপাত, গড় তারা), সেবা ধরে (ব্যাকবারের খরচ, সেবাপ্রতি লাভ), প্যাকেজ/ওয়ালেটের দায় আর breakage;
 * - শাখার দেয়াল: এক-শাখার কর্মী অন্য শাখা চাইতে পারেন না, আর তাঁর অঙ্কে অন্য শাখা নেই; Excel আর ছাপা একই টেবিল।
 */
final class TheSalonReportAddsUpFromTheBooksBehindTheBranchWallTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $away;

    private User $owner;

    private Service $service;

    private Professional $pro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        $this->away = (int) Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->whereKeyNot($this->branch)->orderBy('id')->value('id');
        CompanyContext::set($company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('beauty.enabled', true);

        $product = Product::query()->create(['code' => 'BW-CUT-RPT', 'name_en' => 'Haircut RPT', 'is_service' => true, 'sale_price' => '800',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT-RPT', 'name_en' => 'Haircut RPT',
            'duration_min' => 60, 'price' => '800', 'product_id' => $product->id]);
        $this->pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Mina RPT', 'home_branch_id' => $this->branch]);

        // ⓘ আজ ১০টা–৬টা, এক ঘণ্টা বিরতি = ৪২০ মিনিট
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $this->pro->id, 'branch_id' => $this->branch,
            'date' => CarbonImmutable::today()->toDateString(), 'start' => '10:00:00', 'end' => '18:00:00', 'breaks' => json_encode([['13:00', '14:00']])]);
    }

    private function guest(string $phone, string $name, ?int $branch = null): Customer
    {
        return Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), $phone, $name, $branch ?? $this->branch));
    }

    private function visit(Customer $guest, CarbonImmutable $at, int $minutes, string $state, string $channel = 'desk', ?int $pro = null, ?int $branch = null): Appointment
    {
        $at = $at->utc(); // ⓘ বুকিংয়ের সময় UTC-তে রাখা, যেমন বুকিংয়ের দোকান রাখে ([[BeautyBookingStore]])
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $branch ?? $this->branch, 'channel' => $channel, 'state' => $state,
            'customer_id' => $guest->id, 'starts_at' => $at, 'ends_at' => $at->addMinutes($minutes),
        ]);
        AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'professional_id' => $pro, 'starts_at' => $at, 'ends_at' => $at->addMinutes($minutes), 'price' => '800']);

        return $booking;
    }

    /** ⓘ ক্যাশিয়ার রাখা বিল নিলেন — রিপোর্ট কেবল পাকা বিল পড়ে */
    private function cashierTakes(int $invoiceId): void
    {
        DB::table('sal_invoices')->where('id', $invoiceId)->update(['status' => DocumentStatus::CONFIRMED, 'parked_at' => null]);
    }

    /** @return array{booking: Appointment, line: AppointmentLine} */
    private function aDay(): array
    {
        $today = CarbonImmutable::today();
        $g1 = $this->guest('01719000441', 'Rima RPT');
        $g2 = $this->guest('01719000442', 'Lina RPT');
        $g3 = $this->guest('01719000443', 'Tania RPT');

        // ⓘ Rima: আজ ১১টায় এক ঘণ্টা, Mina করলেন, সঙ্গে ২০০ টাকার শ্যাম্পু; বিলের দিনেই পরের বুকিং
        $first = $this->visit($g1, $today->setTime(11, 0), 60, BookingFlow::IN_SERVICE, 'desk', $this->pro->id);
        $retail = Product::query()->create(['code' => 'BW-SHAMPOO-RPT', 'name_en' => 'Shampoo RPT', 'sale_price' => '200',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $bill = app(BeautyCheckout::class)->billBooking((int) $first->id, (int) Warehouse::query()->where('is_default', true)->value('id'),
            [['product_id' => $retail->id, 'qty' => '1', 'rate' => '200', 'professional_id' => $this->pro->id]]);
        $this->cashierTakes((int) $bill['invoice']->id);
        $this->visit($g1, $today->addDays(20)->setTime(11, 0), 60, BookingFlow::CONFIRMED);

        // ⓘ Lina: ৪০ দিন আগে এসেছিলেন (সময়ের বাইরে), ২০ দিন আগে (কর্মী ছাড়া), আজ ৩টায় অনলাইনে আধা ঘণ্টা — বিল এখনো রাখা
        $this->visit($g2, $today->subDays(40)->setTime(12, 0), 30, BookingFlow::COMPLETED);
        $this->visit($g2, $today->subDays(20)->setTime(12, 0), 30, BookingFlow::COMPLETED);
        $this->visit($g2, $today->setTime(15, 0), 30, BookingFlow::COMPLETED, 'web', $this->pro->id);

        // ⓘ Tania: অনলাইনে বুক করে আসেননি
        $this->visit($g3, $today->setTime(16, 0), 30, BookingFlow::NO_SHOW, 'web', $this->pro->id);

        $line = AppointmentLine::query()->where('appointment_id', $first->id)->sole();
        Review::query()->create(['branch_id' => $this->branch, 'customer_id' => $g1->id, 'appointment_id' => $first->id,
            'token_hash' => hash('sha256', str_repeat('r', 40)), 'asked_at' => now(), 'answered_at' => now(), 'rating' => 4]);

        return ['booking' => $first, 'line' => $line];
    }

    private function range(): array
    {
        return [CarbonImmutable::today()->subDays(29)->startOfDay(), CarbonImmutable::today()->endOfDay()];
    }

    public function test_the_dashboard_keeps_service_and_retail_apart_and_counts_every_rate(): void
    {
        $this->aDay();
        [$from, $to] = $this->range();
        $kpi = app(BeautyReports::class)->overview($from, $to, null);

        $this->assertSame('800.0000', $kpi['service'], 'only the bill the cashier took — the parked one waits');
        $this->assertSame('200.0000', $kpi['product']);
        $this->assertSame('1000.0000', $kpi['revenue']);
        $this->assertSame(1, $kpi['bills']);
        $this->assertSame('1000.0000', $kpi['average_bill']);
        $this->assertSame(420, $kpi['shift_minutes'], 'eight hours less the hour break');
        $this->assertSame(90, $kpi['busy_minutes'], 'Rima 60 + Lina 30; the no-show takes no chair time');
        $this->assertSame('21.4', $kpi['utilisation']);
        $this->assertSame('33.3', $kpi['rebook_rate'], 'of three served visits only Rima booked again that day');
        $this->assertSame(2, $kpi['guests']);
        $this->assertSame(1, $kpi['new_guests'], 'Rima is new; Lina came before the period');
        $this->assertSame(1, $kpi['returning_guests']);
        $this->assertSame('50.0', $kpi['retention_rate'], 'Lina came back within 90 days of her visit 20 days ago');
        $this->assertSame('25.0', $kpi['no_show_rate'], 'one of four bookings');
        $this->assertSame('50.0', $kpi['online_share'], 'two of four were made online');

        $this->get(route('beauty.report.index'))->assertOk()
            ->assertSee('data-report-kpis', false)->assertSee('data-report-charts', false);
    }

    public function test_staff_and_service_tables_carry_retail_ratio_stars_backbar_and_profit(): void
    {
        $day = $this->aDay();
        [$from, $to] = $this->range();

        BackbarUse::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'appointment_id' => $day['booking']->id,
            'appointment_line_id' => $day['line']->id, 'product_id' => $this->service->product_id, 'qty' => '2', 'unit_cost' => '50',
            'source' => 'recipe', 'state' => BackbarUse::USED]);
        PrepaidUse::query()->forceCreate(['company_id' => CompanyContext::id(), 'holding_kind' => 'package', 'holding_id' => 1, 'reason' => 'use',
            'customer_id' => $day['booking']->customer_id, 'branch_id' => $this->branch, 'revenue_branch_id' => $this->branch,
            'service_id' => $this->service->id, 'units' => 1, 'value' => '400', 'idempotency_key' => 'rpt-use-1']);

        $staff = app(BeautyReports::class)->staff($from, $to, null);
        $this->assertCount(1, $staff);
        $this->assertSame('Mina RPT', $staff[0]['name']);
        $this->assertSame('800.0000', $staff[0]['service']);
        $this->assertSame('200.0000', $staff[0]['product']);
        $this->assertSame(2, $staff[0]['services'], 'Rima and Lina today; the no-show is not a service');
        $this->assertSame('20.0', $staff[0]['retail_ratio']);
        $this->assertSame('21.4', $staff[0]['utilisation']);
        $this->assertSame('4.0', $staff[0]['stars']);

        $services = app(BeautyReports::class)->services($from, $to, null);
        $this->assertCount(1, $services);
        $this->assertSame(3, $services[0]['done']);
        $this->assertSame('1200.0000', $services[0]['revenue'], 'the bill plus the session taken from a package');
        $this->assertSame('100.0000', $services[0]['cost'], 'two tubes at 50');
        $this->assertSame('1100.0000', $services[0]['profit']);
        $this->assertSame('366.6666', $services[0]['profit_each']);

        $this->get(route('beauty.report.index', ['tab' => 'staff']))->assertOk()->assertSee('Mina RPT')->assertSee('data-report-table="staff"', false);
        $this->get(route('beauty.report.index', ['tab' => 'services']))->assertOk()->assertSee('Haircut RPT');

        $csv = (string) $this->get(route('beauty.report.index', ['tab' => 'staff', 'export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString('Mina RPT', $csv, 'Excel takes the open table');
        $this->assertStringNotContainsString('<html', $csv);
        // ⓘ ছাপা এখন ঘরের কাগজ — PDF (লেখা চাপা, তাই নাম খোঁজা নয়; কাগজটা আসে কিনা)
        $paper = $this->get(route('beauty.report.index', ['tab' => 'services', 'export' => 'print']))->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $paper->getContent());
    }

    public function test_a_walk_in_bill_counts_under_unknown_staff_and_the_bill_discount_is_spread_over_the_lines(): void
    {
        // ⓘ ওয়াক-ইন টোকেন, কর্মী বাছা নেই: ৬০০ টাকার সেবা আর ৪০০ টাকার পণ্য, বিলের মাথায় ১০০ টাকা ছাড়
        $ticket = QueueTicket::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch,
            'day' => CarbonImmutable::today()->toDateString(), 'number' => 1, 'name' => 'Walk RPT', 'state' => QueueTicket::SERVING]);
        $retail = Product::query()->create(['code' => 'BW-OIL-RPT', 'name_en' => 'Hair oil RPT', 'sale_price' => '400',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $bill = app(BeautyCheckout::class)->bill($ticket, (int) Warehouse::query()->where('is_default', true)->value('id'),
            [['product_id' => $this->service->product_id, 'rate' => '600']], [['product_id' => $retail->id, 'qty' => '1', 'rate' => '400']]);
        $this->cashierTakes((int) $bill['invoice']->id);
        DB::table('sal_invoices')->where('id', $bill['invoice']->id)->update(['bill_discount' => '100']);

        [$from, $to] = $this->range();
        $kpi = app(BeautyReports::class)->overview($from, $to, null);
        $this->assertSame(1, $kpi['bills'], 'the walk-in bill is a salon bill too');
        $this->assertSame('540.0000', $kpi['service'], '600 less its 60 of the 100 discount');
        $this->assertSame('360.0000', $kpi['product'], '400 less the 40 left of the discount');

        // ⓘ Mina-র শিফট আছে বলে তাঁর সারিও আসে, শূন্য আয়ে
        $staff = collect(app(BeautyReports::class)->staff($from, $to, null))->keyBy('id');
        $this->assertTrue($staff->has(0), 'no professional on the lines — the unknown row');
        $this->assertSame(__('beauty::report.unknown_staff'), $staff[0]['name']);
        $this->assertSame('900.0000', $staff[0]['revenue']);
        $this->assertSame('0.0000', $staff[$this->pro->id]['revenue']);
        $this->assertSame('900.0000', $staff->reduce(fn (string $sum, array $r): string => bcadd($sum, $r['revenue'], 4), '0'), 'the staff rows add up to the whole revenue');

        $services = collect(app(BeautyReports::class)->services($from, $to, null))->keyBy('id');
        $this->assertSame('540.0000', $services[$this->service->id]['revenue']);
    }

    public function test_the_prepaid_tab_shows_what_is_still_owed_and_what_expired(): void
    {
        $guest = $this->guest('01719000451', 'Puja RPT');
        $plan = PackagePlan::query()->forceCreate(['company_id' => CompanyContext::id(), 'name_en' => 'Five cuts RPT', 'price' => '3000', 'lines' => json_encode([])]);
        $base = ['company_id' => CompanyContext::id(), 'plan_id' => $plan->id, 'customer_id' => $guest->id, 'sold_branch_id' => $this->branch,
            'units_total' => 5, 'lines' => json_encode([]), 'starts_on' => CarbonImmutable::today()->subDays(10)->toDateString()];
        Package::query()->forceCreate([...$base, 'price' => '3000', 'released' => '1000', 'units_left' => 3, 'state' => 'active']);
        $gone = Package::query()->forceCreate([...$base, 'price' => '1000', 'released' => '500', 'units_left' => 0, 'state' => 'expired']);
        Wallet::query()->forceCreate(['company_id' => CompanyContext::id(), 'customer_id' => $guest->id, 'sold_branch_id' => $this->branch,
            'loaded' => '1000', 'released' => '0', 'state' => 'active']);
        PrepaidSale::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'kind' => 'wallet', 'holding_id' => 1,
            'customer_id' => $guest->id, 'net' => '1000', 'vat' => '0', 'total' => '1000', 'source_type' => 'bw_desk_receipt', 'source_id' => 1,
            'idempotency_key' => 'rpt-sale-1']);
        PrepaidUse::query()->forceCreate(['company_id' => CompanyContext::id(), 'holding_kind' => 'package', 'holding_id' => $gone->id, 'reason' => 'breakage',
            'customer_id' => $guest->id, 'branch_id' => $this->branch, 'revenue_branch_id' => $this->branch, 'units' => 0, 'value' => '500',
            'idempotency_key' => 'breakage:package:'.$gone->id]);

        [$from, $to] = $this->range();
        $rows = collect(app(BeautyReports::class)->prepaid($from, $to, null))->keyBy('kind');
        $this->assertSame('2000.0000', $rows['package']['balance'], 'only the active package is still owed');
        $this->assertSame(1, $rows['package']['holdings']);
        $this->assertSame('500.0000', $rows['package']['breakage']);
        $this->assertSame('1000.0000', $rows['wallet']['balance']);
        $this->assertSame('1000.0000', $rows['wallet']['sold']);
        $this->assertSame('0.0000', $rows['membership']['balance']);

        $this->get(route('beauty.report.index', ['tab' => 'prepaid']))->assertOk()
            ->assertSee('data-report-liability', false)->assertSee('3,000.00')->assertSee('500.00');
    }

    public function test_a_one_branch_clerk_sees_only_her_branch_and_cannot_ask_for_another(): void
    {
        $this->aDay();
        $far = $this->guest('01719000461', 'Away RPT', $this->away);
        $this->visit($far, CarbonImmutable::today()->setTime(12, 0), 30, BookingFlow::COMPLETED, 'desk', null, $this->away);

        [$from, $to] = $this->range();
        $this->assertSame(3, app(BeautyReports::class)->overview($from, $to, null)['guests'], 'the whole company');
        $this->assertSame(2, app(BeautyReports::class)->overview($from, $to, [$this->branch])['guests'], 'one branch');

        $company = CompanyContext::id();
        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        UserDataScope::query()->create(['company_id' => $company, 'user_id' => $clerk->id, 'scope_type' => UserDataScope::BRANCH, 'scope_id' => $this->branch]);
        app(DataScope::class)->forget();
        foreach (['beauty.view', 'beauty.report.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['beauty.view', 'beauty.report.view']);

        $this->actingAs($clerk)->get(route('beauty.report.index'))->assertOk()->assertViewHas('kpi', fn (array $k): bool => $k['guests'] === 2);
        $this->actingAs($clerk)->get(route('beauty.report.index', ['branch' => $this->away]))->assertSessionHasErrors('branch');

        $nobody = User::factory()->create(['current_company_id' => $company]);
        $nobody->companies()->attach($company, ['is_active' => true]);
        $nobody->givePermissionTo('beauty.view');
        $this->actingAs($nobody)->get(route('beauty.report.index'))->assertForbidden();
    }
}
