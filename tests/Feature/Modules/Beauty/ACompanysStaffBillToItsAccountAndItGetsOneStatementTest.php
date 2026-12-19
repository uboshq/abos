<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Customers\CorporateAccounts;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\CorporateAccount;
use App\Modules\Beauty\Models\CorporateCharge;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ পরিকল্পনার সারি ৫৭ — কর্পোরেট বাকি ([[CorporateAccounts]]):
 * - প্রতিষ্ঠান একজন গ্রাহক; কর্মী ফোন দিয়ে যোগ হন, এক অতিথি এক প্রতিষ্ঠানেই;
 * - কর্মীর বিল প্রতিষ্ঠানের নামে — বুকিং বা ওয়াক-ইন টোকেন, দুই পথেই; Sales-এর বিলের গ্রাহক প্রতিষ্ঠান, বর্ণনায় কর্মী; কর্মী না হলে বা মাসের সীমা ছাড়ালে বিলই হয় না;
 * - মাসের কাগজ: পাকা বিল, কর্মী ধরে যোগ; কাউন্টারে অপেক্ষার বিল আলাদা করে গোনা; পাতাগুলো কেবল চাবিধারীর।
 */
final class ACompanysStaffBillToItsAccountAndItGetsOneStatementTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);

        $product = Product::query()->create(['code' => 'BW-CUT-CRP', 'name_en' => 'Haircut CRP', 'is_service' => true, 'sale_price' => '800',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT-CRP', 'name_en' => 'Haircut CRP',
            'duration_min' => 60, 'price' => '800', 'product_id' => $product->id]);
    }

    private function guest(string $phone, string $name): Customer
    {
        return Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), $phone, $name, $this->branch));
    }

    private function booking(Customer $guest, int $hour): Appointment
    {
        $at = CarbonImmutable::today()->setTime($hour, 0)->utc();
        $booking = Appointment::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::IN_SERVICE, 'customer_id' => $guest->id, 'starts_at' => $at, 'ends_at' => $at->addMinutes(60)]);
        AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->addMinutes(60), 'price' => '800']);

        return $booking;
    }

    private function warehouse(): int
    {
        return (int) Warehouse::query()->where('is_default', true)->value('id');
    }

    public function test_a_staff_members_bill_goes_to_the_company_within_the_limit_and_lands_on_its_statement(): void
    {
        $corporate = app(CorporateAccounts::class);
        $acme = $this->guest('01719000771', 'Acme Ltd CRP');
        $other = $this->guest('01719000772', 'Other Ltd CRP');
        $account = $corporate->open($acme, '1500', null);
        $otherAccount = $corporate->open($other, null, null);

        $rima = $corporate->addMember($account, '01719000781', 'Rima CRP', null);
        $rimaId = (int) $rima->customer_id;
        try {
            $corporate->addMember($otherAccount, '+8801719000781', null, null);
            $this->fail('a guest is staff of one company only');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }
        try {
            $corporate->open($acme, null, null);
            $this->fail('one account per company');
        } catch (ValidationException) {
        }

        // ⓘ প্রথম বিল — প্রতিষ্ঠানের নামে
        $first = $this->booking(Customer::query()->findOrFail($rimaId), 10);
        $this->get(route('beauty.checkout.booking', $first->public_id))->assertOk()->assertSee('data-checkout-corporate', false)->assertSee('Acme Ltd CRP');
        $bill = app(BeautyCheckout::class)->billBooking((int) $first->id, $this->warehouse(), toCompany: true);
        $invoice = SalesInvoice::query()->findOrFail((int) $bill['invoice']->id);
        $this->assertSame($acme->id, (int) $invoice->customer_id, 'the Sales bill is the company\'s, on its own receivable');
        $this->assertStringContainsString('Rima CRP', (string) $invoice->narration);
        $this->assertSame($rimaId, (int) CorporateCharge::query()->where('sales_invoice_id', $invoice->id)->value('member_customer_id'));

        // ⓘ কাউন্টারে নেওয়ার আগে কাগজে নেই, অপেক্ষায় গোনা
        $statement = $corporate->statement($account, CarbonImmutable::today());
        $this->assertSame([], $statement['rows']);
        $this->assertSame(1, $statement['waiting']);
        DB::table('sal_invoices')->where('id', $invoice->id)->update(['status' => DocumentStatus::CONFIRMED, 'parked_at' => null]);

        // ⓘ দ্বিতীয় বিল — ৮০০ + ৮০০ সীমা ১৫০০ ছাড়ায়: বিলই হয় না
        $second = $this->booking(Customer::query()->findOrFail($rimaId), 13);
        try {
            app(BeautyCheckout::class)->billBooking((int) $second->id, $this->warehouse(), toCompany: true);
            $this->fail('over the monthly limit');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('to_company', $e->errors());
        }
        $this->assertNull($second->fresh()->sales_invoice_id, 'the whole bill rolled back');
        $this->assertSame(1, CorporateCharge::query()->count());

        // ⓘ সীমা তুলে দিলে হয়
        $corporate->update($account, null, true);
        $again = app(BeautyCheckout::class)->billBooking((int) $second->id, $this->warehouse(), toCompany: true);
        DB::table('sal_invoices')->where('id', $again['invoice']->id)->update(['status' => DocumentStatus::CONFIRMED, 'parked_at' => null]);

        $statement = $corporate->statement($account, CarbonImmutable::today());
        $this->assertCount(2, $statement['rows']);
        $this->assertSame(0, $statement['waiting']);
        $this->assertSame(bcadd((string) $invoice->fresh()->total, (string) SalesInvoice::query()->findOrFail((int) $again['invoice']->id)->total, 4), $statement['total']);
        $this->assertSame(['Rima CRP' => $statement['total']], $statement['members']);

        $this->get(route('beauty.corporate.index'))->assertOk()->assertSee('Acme Ltd CRP');
        $this->get(route('beauty.corporate.show', $account->public_id))->assertOk()->assertSee('data-corporate-statement', false)
            ->assertSee(\App\Core\Support\Money::format($statement['total']));
    }

    public function test_a_walk_in_staff_member_bills_the_company_too_and_the_limit_counts_both_roads(): void
    {
        $corporate = app(CorporateAccounts::class);
        $acme = $this->guest('01719000751', 'Acme3 CRP');
        $account = $corporate->open($acme, '1000', null);
        $rimaId = (int) $corporate->addMember($account, '01719000752', 'Rima3 CRP', null)->customer_id;
        $ticket = fn (int $n) => \App\Modules\Beauty\Models\QueueTicket::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch,
            'day' => CarbonImmutable::today()->toDateString(), 'number' => $n, 'name' => 'Rima3 CRP', 'customer_id' => $rimaId,
            'state' => \App\Modules\Beauty\Models\QueueTicket::SERVING]);

        $first = $ticket(31);
        $this->get(route('beauty.checkout.create', $first->public_id))->assertOk()->assertSee('data-checkout-corporate', false);
        $bill = app(BeautyCheckout::class)->bill($first, $this->warehouse(), [['product_id' => $this->service->product_id, 'rate' => '800']], toCompany: true);
        $this->assertSame($acme->id, (int) $bill['invoice']->customer_id);
        $this->assertSame($rimaId, (int) CorporateCharge::query()->where('sales_invoice_id', $bill['invoice']->id)->value('member_customer_id'));

        // ⓘ বুকিংয়ের বিল একই মাসের সীমায় গোনা — ৮০০ + ৮০০ > ১০০০
        $booking = $this->booking(Customer::query()->findOrFail($rimaId), 15);
        try {
            app(BeautyCheckout::class)->billBooking((int) $booking->id, $this->warehouse(), toCompany: true);
            $this->fail('over the limit across both roads');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('to_company', $e->errors());
        }

        // ⓘ ওয়াক-ইন, কর্মী নন — থামে, টোকেন আগের মতো
        $nobody = $this->guest('01719000753', 'Walk3 CRP');
        $other = \App\Modules\Beauty\Models\QueueTicket::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch,
            'day' => CarbonImmutable::today()->toDateString(), 'number' => 32, 'customer_id' => $nobody->id, 'state' => \App\Modules\Beauty\Models\QueueTicket::SERVING]);
        try {
            app(BeautyCheckout::class)->bill($other, $this->warehouse(), [['product_id' => $this->service->product_id, 'rate' => '800']], toCompany: true);
            $this->fail('not staff');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('to_company', $e->errors());
        }
        $this->assertNull($other->fresh()->sales_invoice_id);
    }

    public function test_a_guest_who_is_not_staff_cannot_bill_a_company_and_the_pages_need_the_key(): void
    {
        $corporate = app(CorporateAccounts::class);
        $account = $corporate->open($this->guest('01719000791', 'Acme2 CRP'), null, null);
        $nobody = $this->guest('01719000792', 'Walk CRP');
        $booking = $this->booking($nobody, 11);
        try {
            app(BeautyCheckout::class)->billBooking((int) $booking->id, $this->warehouse(), toCompany: true);
            $this->fail('not staff');
        } catch (ValidationException $e) {
            $this->assertSame(__('beauty::corporate.not_member'), $e->errors()['to_company'][0] ?? null);
        }

        // ⓘ বাদ দেওয়া কর্মী — আর নয়; বন্ধ খাতা — আর নয়
        $member = $corporate->addMember($account, '01719000793', 'Gone CRP', null);
        $corporate->removeMember($member);
        $this->assertNull($corporate->memberOf((int) $member->customer_id));
        $member = $corporate->addMember($account, '01719000793', null, null);
        $this->assertNotNull($corporate->memberOf((int) $member->customer_id), 'added back');
        $corporate->update($account, null, false);
        $this->assertNull($corporate->memberOf((int) $member->customer_id), 'a closed account takes no bills');

        $company = CompanyContext::id();
        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        Permission::findOrCreate('beauty.view', 'web');
        $clerk->givePermissionTo('beauty.view');
        $this->actingAs($clerk)->get(route('beauty.corporate.index'))->assertForbidden();
        $this->actingAs($clerk)->get(route('beauty.corporate.show', $account->public_id))->assertForbidden();
        $this->assertSame(1, CorporateAccount::query()->count());
    }
}
