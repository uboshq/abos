<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\PrepaidSale;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Reports\BeautyReports;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesReturn;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ পরিকল্পনার সারি ৭৯ — অতিথির জীবনভর মূল্য ([[BeautyReports::guests()]]):
 * - মূল্য = পাকা বিল (ভ্যাট বাদে) − পাকা ফেরত + প্যাকেজ/ওয়ালেট কেনা; রাখা বিল আর অন্য কোম্পানির কিছু গোনা নয়;
 * - আসা = সেবা হওয়া বুকিং + শেষ হওয়া ওয়াক-ইন টোকেন; প্রথম/শেষ আসা, প্রতি আসায় গড়; বেশি যিনি দিয়েছেন তিনি আগে;
 * - রিপোর্টের "অতিথি" ভাগ আর গ্রাহক-পাতার লাইন একই অঙ্ক; এক-শাখার কর্মী অন্য শাখার টাকা দেখেন না।
 */
final class AGuestsLifetimeValueCountsEveryTakaOnceTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $away;

    private User $owner;

    private Service $service;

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

        $product = Product::query()->create(['code' => 'BW-CUT-CLV', 'name_en' => 'Haircut CLV', 'is_service' => true, 'sale_price' => '800',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT-CLV', 'name_en' => 'Haircut CLV',
            'duration_min' => 60, 'price' => '800', 'product_id' => $product->id]);
    }

    private function guest(string $phone, string $name): Customer
    {
        return Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), $phone, $name, $this->branch));
    }

    private function visit(Customer $guest, CarbonImmutable $at, string $state, ?int $branch = null): Appointment
    {
        $at = $at->utc();
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $branch ?? $this->branch, 'channel' => 'desk', 'state' => $state,
            'customer_id' => $guest->id, 'starts_at' => $at, 'ends_at' => $at->addMinutes(60),
        ]);
        AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->addMinutes(60), 'price' => '800']);

        return $booking;
    }

    /** ⓘ বিল কাটা আর ক্যাশিয়ারের নেওয়া — ১০০০ টাকা (৮০০ সেবা + ২০০ শ্যাম্পু), ভ্যাট নেই */
    private function billed(Appointment $booking, bool $taken = true): int
    {
        DB::table('bw_appointments')->where('id', $booking->id)->update(['state' => BookingFlow::IN_SERVICE]);
        $retail = Product::query()->firstOrCreate(['code' => 'BW-SHAMPOO-CLV'], ['name_en' => 'Shampoo CLV', 'sale_price' => '200',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $bill = app(BeautyCheckout::class)->billBooking((int) $booking->id, (int) Warehouse::query()->where('is_default', true)->value('id'),
            [['product_id' => $retail->id, 'qty' => '1', 'rate' => '200']]);
        $id = (int) $bill['invoice']->id;
        if ($taken) {
            DB::table('sal_invoices')->where('id', $id)->update(['status' => DocumentStatus::CONFIRMED, 'parked_at' => null]);
        }
        DB::table('bw_appointments')->where('id', $booking->id)->update(['state' => BookingFlow::COMPLETED]);

        return $id;
    }

    private function sold(Customer $guest, string $net, int $branch, string $key): void
    {
        PrepaidSale::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $branch, 'kind' => 'wallet', 'holding_id' => 1,
            'customer_id' => $guest->id, 'net' => $net, 'vat' => '0', 'total' => $net, 'source_type' => 'bw_desk_receipt', 'source_id' => 1,
            'idempotency_key' => $key]);
    }

    public function test_bills_less_returns_plus_prepaid_make_the_value_and_the_best_guest_comes_first(): void
    {
        $today = CarbonImmutable::today();
        $rima = $this->guest('01719000551', 'Rima CLV');
        $lina = $this->guest('01719000552', 'Lina CLV');

        // ⓘ Rima: ৩০ দিন আগে আর আজ — দুই বিল ২০০০; একটায় ২০০ ফেরত; ওয়ালেটে ১০০০; একবার ওয়াক-ইন
        $old = $this->visit($rima, $today->subDays(30)->setTime(11, 0), BookingFlow::IN_SERVICE);
        $oldBill = $this->billed($old);
        // ⓘ বিল সেই আসার দিনের — আজ বিল করলে তারিখ আজ হত, আর "গতকাল পর্যন্ত"-তে টাকা পড়ত না
        DB::table('sal_invoices')->where('id', $oldBill)->update(['trx_date' => $today->subDays(30)->toDateString()]);
        $this->billed($this->visit($rima, $today->setTime(11, 0), BookingFlow::IN_SERVICE));
        SalesReturn::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'document_no' => 'SR-CLV-1',
            'customer_id' => $rima->id, 'warehouse_id' => (int) Warehouse::query()->where('is_default', true)->value('id'),
            'sales_invoice_id' => $oldBill, 'trx_date' => $today->toDateString(), 'subtotal' => '200', 'tax' => '0', 'total' => '200',
            'status' => DocumentStatus::CONFIRMED]);
        $this->sold($rima, '1000', $this->branch, 'clv-1');
        QueueTicket::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'day' => $today->subDays(45)->toDateString(),
            'number' => 1, 'customer_id' => $rima->id, 'state' => QueueTicket::DONE]);
        // ⓘ আসেননি আর বাতিল — গোনা নয়
        $this->visit($rima, $today->subDays(10)->setTime(11, 0), BookingFlow::NO_SHOW);

        // ⓘ Lina: একটা বিল এখনো রাখা (ক্যাশিয়ার নেননি) — টাকায় নেই, তবে সেবা হয়েছে, তাই আসা ১
        $this->billed($this->visit($lina, $today->setTime(15, 0), BookingFlow::IN_SERVICE), false);
        $this->sold($lina, '500', $this->branch, 'clv-2');

        $rows = collect(app(BeautyReports::class)->guests($today->endOfDay(), null))->keyBy('customer_id');

        $r = $rows[$rima->id];
        $this->assertSame('2000.0000', $r['bills']);
        $this->assertSame('200.0000', $r['returns']);
        $this->assertSame('1000.0000', $r['prepaid']);
        $this->assertSame('2800.0000', $r['value'], '2000 billed − 200 returned + 1000 into the wallet');
        $this->assertSame(3, $r['visits'], 'two served bookings and one walk-in; the no-show is not a visit');
        $this->assertSame($today->subDays(45)->toDateString(), $r['first'], 'the walk-in came first');
        $this->assertSame($today->toDateString(), $r['last']);
        $this->assertSame('933.3333', $r['average']);

        $l = $rows[$lina->id];
        $this->assertSame('0.0000', $l['bills'], 'a parked bill is not money yet');
        $this->assertSame('500.0000', $l['value']);
        $this->assertSame(1, $l['visits']);

        $this->assertSame($rima->id, array_key_first($rows->all()), 'the guest who gave most comes first');

        // ⓘ গতকাল পর্যন্ত — আজকের বিল, ফেরত আর আজকের আসা বাদ
        $yesterday = collect(app(BeautyReports::class)->guests($today->subDay()->endOfDay(), null))->keyBy('customer_id');
        $this->assertSame('1000.0000', $yesterday[$rima->id]['bills']);
        $this->assertSame('0.0000', $yesterday[$rima->id]['returns']);
        $this->assertSame(2, $yesterday[$rima->id]['visits']);

        // ⓘ রিপোর্টের পাতা আর গ্রাহক-পাতা — একই অঙ্ক
        $page = $this->get(route('beauty.report.index', ['tab' => 'guests']));
        $page->assertOk()->assertSee('data-report-table="guests"', false)->assertSee('Rima CLV')
            ->assertSee(\App\Core\Support\Money::format('2800.0000'));

        $this->get(route('beauty.customer.show', $rima->public_id))->assertOk()
            ->assertSee('data-guest-lifetime', false)->assertSee(\App\Core\Support\Money::format('2800.0000'));
    }

    public function test_a_one_branch_clerk_sees_only_their_branchs_money_and_no_line_without_the_report_key(): void
    {
        $today = CarbonImmutable::today();
        $rima = $this->guest('01719000561', 'Rima CLV2');
        $this->billed($this->visit($rima, $today->setTime(11, 0), BookingFlow::IN_SERVICE));
        $this->sold($rima, '700', $this->away, 'clv-away');

        $company = CompanyContext::id();
        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        UserDataScope::query()->create(['company_id' => $company, 'user_id' => $clerk->id, 'scope_type' => UserDataScope::BRANCH, 'scope_id' => $this->branch]);
        app(\App\Core\Services\DataScope::class)->forget();
        foreach (['beauty.view', 'beauty.report.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['beauty.view', 'beauty.report.view']);
        $this->actingAs($clerk);

        $this->get(route('beauty.customer.show', $rima->public_id))->assertOk()
            ->assertSee(\App\Core\Support\Money::format('1000.0000'))->assertDontSee(\App\Core\Support\Money::format('1700.0000'));

        $all = collect(app(BeautyReports::class)->guests($today->endOfDay(), null))->keyBy('customer_id');
        $this->assertSame('1700.0000', $all[$rima->id]['value'], 'the whole company sees both branches');

        $clerk->revokePermissionTo('beauty.report.view');
        $this->actingAs($clerk->fresh());
        $this->get(route('beauty.customer.show', $rima->public_id))->assertOk()->assertDontSee('data-guest-lifetime', false);
    }
}
