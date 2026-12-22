<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Demo\BeautyDemoSeeder;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Resource;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটির নমুনা সালন ([[BeautyDemoSeeder]], `beauty:demo`): কেবল `--demo` আর নমুনার কোডে; ১২ সেবা, ৬ কর্মী, ২ সপ্তাহের রোস্টার, চেয়ার-রুম,
 *   ৩ প্যাকেজ + ১ সদস্যপদ, ২০ গ্রাহক, সামনে ৩০ বুকিং (ইঞ্জিন দিয়ে), আগের দিনের বিল কাউন্টারে টাকা নিয়ে পাকা — কমিশন বসে, চেয়ারে বেচা
 *   শ্যাম্পুর বিক্রেতা বিলের লাইনে থেকে যায় (কাউন্টার লাইন নতুন করে লিখলেও); আবার চালালে কিছুই বাড়ে না।
 */
final class TheDemoSalonFillsOnlyADemoCompanyOnceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        config(['abos.beauty_demo_companies' => ['TDEPOT']]);
        // ⓘ নমুনার সালনে বিউটি চালু — ডেমোর আসল অবস্থা; বন্ধ থাকলে কমান্ড নিজেই থামে (নিচের টেস্ট)
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
    }

    public function test_it_refuses_a_company_where_beauty_is_switched_off(): void
    {
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', false);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])
            ->expectsOutputToContain('Beauty is switched off')->assertExitCode(1);
        $this->assertSame(0, Service::query()->where('code', 'like', 'BWD-%')->count(), 'nothing is made before the refusal');
        $this->assertFalse(filled(app(\App\Core\Services\SettingsService::class)->get(BeautyDemoSeeder::MARK)));
    }

    public function test_it_refuses_without_the_flag_and_outside_a_demo_company(): void
    {
        $this->artisan('beauty:demo', ['company' => 'TDEPOT'])->assertExitCode(1);
        $this->artisan('beauty:demo', ['company' => 'FMART', '--demo' => true])->assertExitCode(1);
        $this->assertSame(0, Service::query()->where('code', 'like', 'BWD-%')->count());
    }

    public function test_one_run_fills_the_salon_books_through_the_engine_and_bills_through_the_counter_and_a_second_run_adds_nothing(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);

        $this->assertSame(13, Service::query()->where('code', 'like', 'BWD-%')->count(), '১২টা সেবা আর ক্লাসের যোগব্যায়াম');
        $this->assertSame(0, \App\Modules\Inventory\Models\Product::query()->where('is_service', true)->where('code', 'like', 'BWD-%')->whereNull('name_bn')->count(),
            'every service product has its Bengali name - the bill and the counter show it');
        $this->assertSame(6, Professional::query()->whereIn('display_name', ['রুমানা', 'মিতু', 'শিলা', 'দীপা', 'তানিয়া', 'নুসরাত'])->count());
        $this->assertEqualsCanonicalizing(['staff', 'freelance', 'chair_rental'], Professional::query()->distinct()->pluck('engagement')->all());
        $this->assertGreaterThanOrEqual(11, Resource::query()->count());
        $this->assertSame(3, PackagePlan::query()->whereIn('name_en', ['Haircut x5', 'Facial x4', 'Bridal glow'])->count());
        $this->assertSame(1, MembershipPlan::query()->where('name_en', 'Glow club')->count());
        $this->assertGreaterThanOrEqual(6 * 11, Shift::query()->count(), 'রোস্টার: ৬ জন × ১৪ দিন − সাপ্তাহিক ছুটি');

        // ⓘ আগের ৩০টা সামনের বুকিং আর ২০ জন গ্রাহক — বাকি তালিকার স্পা-দিন আর হারানো গ্রাহক নিজেদের চাবিতে ([[DemoExtras]])
        $core = fn () => Appointment::query()->where('notes', 'demo')->where('idempotency_key', 'not like', 'bwdemo:journey:%')->where('idempotency_key', 'not like', 'bwdemo:lapsed:%')
            ->where('idempotency_key', 'not like', 'bwdemo:batch:%')
            ->where('idempotency_key', 'not like', 'bwdemo:prepaid:%')->where('idempotency_key', 'not like', 'bwdemo:web:%')
            ->where('idempotency_key', 'not like', 'bwdemo:group:%'); // ⓘ দলের দুই বুকিং (DemoFrontDesk, ১৯ ডিসেম্বর) — নিজের চাবিতে, সামনের দিনে
        $ahead = $core()->where('starts_at', '>=', CarbonImmutable::today())->get();
        $this->assertCount(30, $ahead);
        $this->assertSame(20, $core()->whereNotNull('customer_id')->distinct()->count('customer_id'));

        $paid = $core()->where('state', BookingFlow::COMPLETED)->whereNotNull('sales_invoice_id')->get();
        $this->assertCount(6, $paid);
        foreach ($paid as $booking) {
            $invoice = SalesInvoice::query()->findOrFail($booking->sales_invoice_id);
            $this->assertSame(DocumentStatus::CONFIRMED, $invoice->status, 'ক্যাশিয়ার টাকা নিয়ে পাকা');
            $this->assertNull($invoice->parked_at);
        }
        $this->assertGreaterThanOrEqual(6, CommissionLine::query()->whereIn('source', ['service', 'freelance'])->count(), 'প্রতিটা পাকা বিলে কমিশনের সারি');
        $this->assertGreaterThan(0, CommissionLine::query()->where('source', 'product')->count(), 'চেয়ারে বেচা শ্যাম্পুর ভাগ');
        // ⓘ কাউন্টার লাইন নতুন করে লিখলেও চেয়ারে বেচা শ্যাম্পুর বিক্রেতা থাকে (abos-64-এর আবার-বাঁধা; CO ১৯ ডিসেম্বর)
        $shampoo = (int) \App\Modules\Inventory\Models\Product::query()->where('code', 'BWD-SHAMPOO')->value('id');
        $sold = BillLine::query()->where('kind', BillLine::PRODUCT)->whereNotNull('professional_id')->whereNotNull('sales_invoice_line_id')
            ->whereIn('sales_invoice_id', $paid->pluck('sales_invoice_id'))->count();
        $this->assertSame(3, $sold, 'তিন দিনের প্রথম বিলে শ্যাম্পু — বিক্রেতা বাঁধা');
        $this->assertGreaterThan(0, $shampoo);

        // ⭐ ডেমোর খালি তালিকাগুলো (CO, ২০ ডিসেম্বর ২০২৬) — প্রতিটায় নমুনা, পর্দার নিজের পথে
        $this->assertSame(3, \App\Modules\Beauty\Models\ShopFloor\ShopChecklist::query()->where('name', 'like', 'নমুনা —%')->count(), 'checklists in Bengali — the owner reads Bengali');
        $this->assertGreaterThanOrEqual(4, \App\Modules\Beauty\Models\ShopFloor\ShopCheck::query()->count());
        $this->assertSame(4, \App\Modules\Beauty\Models\ShopFloor\Incident::query()->count());
        $this->assertGreaterThan(0, \App\Modules\Beauty\Models\Linen\LinenMove::query()->count());
        $this->assertSame(4, \App\Modules\Beauty\Models\Academy\Enrolment::query()->count());
        $this->assertSame(2, \App\Modules\Beauty\Models\Franchise\Inspection::query()->count());
        $this->assertSame(4, \App\Modules\Beauty\Models\QueueTicket::query()->where('state', 'left')->count(), 'দুই শাখায় দুজন করে চলে গেলেন — হারানো ওয়াক-ইন');
        $this->assertGreaterThan(0, \App\Modules\Beauty\Models\Consent::query()->whereNotNull('signed_at')->count());
        $this->assertGreaterThan(0, \App\Modules\Beauty\Models\Review::query()->whereNotNull('answered_at')->count());
        $this->assertGreaterThan(0, \App\Modules\Beauty\Models\BackbarUseBatch::query()->count(), 'the peel solution left the shelf by lot — batch trace');
        // ⓘ ডেস্কের যে তালিকা ডেমোতে খালি ছিল (abos-64-এর mgo হাঁটা, ২০ ডিসেম্বর ২০২৬) — [[DemoFrontDesk]]
        $this->assertSame(3, \App\Modules\Beauty\Models\WaitlistEntry::query()->where('note', 'like', 'নমুনা —%')->count(), 'three guests on the waitlist');
        $this->assertGreaterThan(0, \App\Modules\Beauty\Models\ProfessionalBlock::query()->where('reason', 'like', 'নমুনা —%')->count(), 'staff busy times');
        $brand = \App\Modules\Beauty\Models\Brand::query()->where('booking_slug', 'demo-tdepot')->first();
        $this->assertNotNull($brand, 'the online booking brand');
        $this->assertGreaterThan(0, \App\Modules\Beauty\Models\BranchProfile::query()->where('brand_id', $brand->id)->count(), 'the branches sit under the brand');
        $this->assertSame(1, \App\Modules\Beauty\Models\CorporateAccount::query()->count(), 'one company account');
        $this->assertSame(3, \App\Modules\Beauty\Models\CorporateMember::query()->where('is_active', true)->count(), 'its three members');

        $counts = fn (): array => [Appointment::query()->count(), \App\Modules\Beauty\Models\ShopFloor\ShopCheck::query()->count(),
            \App\Modules\Beauty\Models\Linen\LinenMove::query()->count(), \App\Modules\Beauty\Models\QueueTicket::query()->count(),
            \App\Modules\Beauty\Models\Academy\Enrolment::query()->count(), \App\Modules\Beauty\Models\Consent::query()->count(), \App\Modules\Beauty\Models\Review::query()->count()];
        $before = $counts();
        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);
        $this->assertSame($before, $counts(), 'আবার চালালে কিছুই বাড়ে না — বাকি তালিকাতেও');
        $this->assertNotNull(app(\App\Core\Services\SettingsService::class)->get(BeautyDemoSeeder::MARK));
    }

    /**
     * CO's walk of Demo Salon (19 Dec 2026) found no cash customer, no bill paid from a package or a membership, and no online
     * booking. One run now leaves each: a package session and a member's free session taken at a paid bill, and online
     * bookings confirmed; a second run adds none of them again.
     */
    public function test_the_salon_gets_a_cash_customer_a_package_bill_a_member_bill_and_online_bookings_once(): void
    {
        $settings = app(\App\Core\Services\SettingsService::class);
        $settings->set('sales.walkin_customer_id', 0);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);

        $walkIn = (int) $settings->get('sales.walkin_customer_id', 0);
        $this->assertGreaterThan(0, $walkIn);
        $this->assertNotNull(\App\Modules\Customer\Models\Customer::query()->find($walkIn));

        $prepaid = Appointment::query()->where('idempotency_key', 'like', 'bwdemo:prepaid:%')->get();
        $this->assertCount(2, $prepaid);
        foreach ($prepaid as $booking) {
            $this->assertSame(BookingFlow::COMPLETED, $booking->state);
            $this->assertSame(DocumentStatus::CONFIRMED, SalesInvoice::query()->findOrFail($booking->sales_invoice_id)->status, 'the cashier took the money');
        }
        $package = \App\Modules\Beauty\Models\Package::query()->where('plan_id', PackagePlan::query()->where('name_en', 'Haircut x5')->value('id'))->firstOrFail();
        $this->assertSame(1, (int) \App\Modules\Beauty\Models\PrepaidUse::query()->where('holding_kind', 'package')->where('holding_id', $package->id)->sum('units'), 'one haircut from the package');
        $this->assertSame(1, \App\Modules\Beauty\Models\MembershipBenefitUse::query()->where('kind', 'free')->count(), "the member's free blow-dry");

        $web = Appointment::query()->where('channel', 'web')->where('idempotency_key', 'like', 'bwdemo:web:%')->get();
        $this->assertCount(4, $web);
        $this->assertSame([BookingFlow::CONFIRMED], $web->pluck('state')->unique()->values()->all());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('sms_outbox')->where('source', 'beauty_booking_code')->count(), 'no code texted to a demo number');

        $counts = fn (): array => [Appointment::query()->count(), \App\Modules\Beauty\Models\PrepaidSale::query()->count(), \App\Modules\Beauty\Models\PrepaidUse::query()->count(),
            \App\Modules\Beauty\Models\MembershipBenefitUse::query()->count(), SalesInvoice::query()->count()];
        $before = $counts();
        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);
        $this->assertSame($before, $counts());
        // the summary says what this run added: nothing the second time
        $again = app(BeautyDemoSeeder::class)->run(\App\Models\Company::query()->findOrFail(CompanyContext::id()), $owner->id)['extras'];
        $this->assertSame(['package_bill' => 0, 'membership_bill' => 0, 'online' => 0, 'waitlist' => 0, 'groups' => 0, 'blocks' => 0, 'brand' => 0, 'corporate' => 0],
            array_intersect_key($again, ['package_bill' => 1, 'membership_bill' => 1, 'online' => 1, 'waitlist' => 1, 'groups' => 1, 'blocks' => 1, 'brand' => 1, 'corporate' => 1]));
        $this->assertSame($before, $counts());
        $this->assertSame($walkIn, (int) $settings->get('sales.walkin_customer_id', 0));
    }

    /**
     * A paid salon bill cancelled by its cancellation paper turns back its commission in full and puts its back-bar goods
     * on the shelf, each once (InvoiceCancelled; Abos CO, 19 Dec 2026 - before, only a return did).
     */
    public function test_a_cancelled_salon_bill_turns_back_its_commission_and_its_back_bar_goods_once(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);

        // a paid bill whose service used back-bar goods (root colour, keratin, facial, gel)
        $use = \App\Modules\Beauty\Models\BackbarUse::query()->where('state', \App\Modules\Beauty\Models\BackbarUse::USED)->whereNotNull('appointment_line_id')->firstOrFail();
        $invoiceId = (int) \App\Modules\Beauty\Models\AppointmentLine::query()->whereKey($use->appointment_line_id)->value('sales_invoice_id')
            ?: (int) Appointment::query()->whereKey($use->appointment_id)->value('sales_invoice_id');
        $invoice = SalesInvoice::query()->findOrFail($invoiceId);
        $this->assertSame(DocumentStatus::CONFIRMED, $invoice->status);
        $refs = $invoice->lines()->pluck('id')->map(fn ($id): string => \App\Modules\Beauty\Commission\BeautyCommissionFeed::ref((int) $id))->all();
        $earned = fn (): string => bcadd((string) CommissionLine::query()->where(fn ($q) => $q->whereIn('source_ref', $refs)
            ->orWhere(fn ($q) => collect($refs)->each(fn ($r) => $q->orWhere('source_ref', 'like', '%@'.$r))))->sum('amount'), '0', 2);
        $this->assertSame(1, bccomp($earned(), '0', 2), 'the bill earned commission');

        app(\App\Modules\Sales\Services\SalesInvoiceCancellationService::class)->request($invoice->fresh(), $owner, 'wrong guest');
        $this->assertSame(DocumentStatus::CANCELLED, $invoice->fresh()->status);
        $this->assertSame('0.00', $earned(), 'commission turned back in full');
        $this->assertSame(\App\Modules\Beauty\Models\BackbarUse::RETURNED, $use->fresh()->state, 'the goods went back on the shelf');

        $this->assertSame(0, app(\App\Modules\Beauty\Commission\BeautyCommissionFeed::class)->cancelled($invoiceId, now()->format('Y-m')), 'heard twice, turned back once');
        $this->assertSame('0.00', $earned());
    }

    public function test_the_mark_is_not_a_box_on_the_settings_page(): void
    {
        $this->get(route('system_admin.settings'))->assertOk()->assertDontSee('settings[beauty.demo_seeded_at]', false);
        $this->get(route('system_admin.control-panel'))->assertOk()->assertDontSee('settings[beauty.demo_seeded_at]', false);
    }

    /** ⓘ সিস্টেম অ্যাডমিনে খোলা নতুন কোম্পানি — গুদাম নেই (abos ডেমোর DEMOSALON, CO 19 ডিসেম্বর) */
    private function bareDemoCompany(User $owner): Company
    {
        $company = app(\App\Core\Services\CompanyProvisioner::class)->create(
            ['code' => 'DEMOSALON', 'name_en' => 'Sample salon'],
            ['code' => 'MAIN', 'name_en' => 'Main', 'is_default' => true],
            \App\Core\Services\CompanyProvisioner::currentBangladeshiYear(),
        );
        app(\App\Core\Services\CompanyProvisioner::class)->grantAccess($company, $owner);
        \App\Modules\Inventory\Models\Warehouse::query()->withoutGlobalScopes()->where('company_id', $company->id)->delete();
        // ⓘ সালনের কোম্পানিতে বিউটি চালু — ডেমোর DEMOSALON-এর মতো। বন্ধ থাকলে বিক্রির দাম-নিয়ম বিউটিকে জিজ্ঞেস করে না
        //   ([[PricedBillsBook::members()]]), আর নতুন কোম্পানির "0%" নিয়মে প্যাকেজের ০ দামের সারি আটকাত (Mac রান bq3 #11)
        CompanyContext::forCompany((int) $company->id, fn () => app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true));

        return $company;
    }

    /** @param  \Closure(): mixed  $read */
    private function in(Company $company, \Closure $read): mixed
    {
        return CompanyContext::forCompany((int) $company->id, function () use ($company, $read): mixed {
            CompanyContext::set((int) $company->id, $company->defaultBranch()?->id);

            return $read();
        });
    }

    public function test_a_company_without_a_store_gets_one_from_inventory_and_its_bills_are_paid(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $company = $this->bareDemoCompany($owner);
        $this->assertSame(0, \App\Modules\Inventory\Models\Warehouse::query()->withoutGlobalScopes()->where('company_id', $company->id)->count());

        $this->artisan('beauty:demo', ['company' => 'DEMOSALON', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);

        $this->in($company, function (): void {
            $store = \App\Modules\Inventory\Models\Warehouse::query()->withoutGlobalScopes(['user-warehouse', \App\Modules\Inventory\Models\Warehouse::VIEWED_BRANCH])->get();
            $this->assertEqualsCanonicalizing(['WH-SALON', 'WH-SALON-2', 'WH-BACKBAR-1', 'WH-BACKBAR-2'], $store->pluck('code')->all(),
                'a store and a backbar shelf in each salon branch, made through the Inventory service');
            $this->assertSame(2, $store->where('is_default', true)->count(), 'each the main store of its branch');
            $paid = Appointment::query()->where('notes', 'demo')->where('idempotency_key', 'like', 'bwdemo:past:%')->where('state', BookingFlow::COMPLETED)->whereNotNull('sales_invoice_id')->get();
            $this->assertCount(6, $paid);
            foreach ($paid as $booking) {
                // ⓘ গুলশানের গ্রাহকের বিল গুলশানে — প্রধান শাখায় খাতা নিত না (abos ডেমো 19 ডিসেম্বর)
                $this->assertSame((int) $booking->branch_id, (int) SalesInvoice::query()->whereKey($booking->sales_invoice_id)->value('branch_id'));
            }
            $this->assertSame(6, SalesInvoice::query()->whereIn('id', $paid->pluck('sales_invoice_id'))->where('status', DocumentStatus::CONFIRMED)->count());
            $this->assertNotNull(app(\App\Core\Services\SettingsService::class)->get(BeautyDemoSeeder::MARK));
        });
    }

    public function test_a_second_run_with_the_mark_gone_adds_nothing_and_pays_nothing_twice(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);
        $count = fn (): array => [Appointment::query()->count(), SalesInvoice::query()->count(), Service::query()->count(), Professional::query()->count(),
            \App\Modules\Inventory\Models\StockMovement::query()->count(), CommissionLine::query()->count()];
        $before = $count();

        app(\App\Core\Services\SettingsService::class)->set(BeautyDemoSeeder::MARK, '');
        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);

        $this->assertSame($before, $count(), 'bookings, bills, services, staff, stock moves and commission all as they were');
    }

    public function test_a_run_that_breaks_half_way_leaves_nothing_and_the_next_run_fills_it(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $break = true;
        \Illuminate\Support\Facades\Event::listen('eloquent.creating: '.Appointment::class, function () use (&$break): void {
            if ($break) {
                throw new \RuntimeException('stopped half way');
            }
        });

        try {
            $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->run();
        } catch (\RuntimeException) {
            // ⓘ থেমে গেল — নিচে দেখা হচ্ছে কিছু থাকল কি না
        }
        $this->assertSame(0, Service::query()->where('code', 'like', 'BWD-%')->count(), 'one transaction: nothing of the half run stays');
        $this->assertSame(0, Appointment::query()->where('notes', 'demo')->count());
        $this->assertFalse(filled(app(\App\Core\Services\SettingsService::class)->get(BeautyDemoSeeder::MARK)), 'the mark only after the end');

        $break = false;
        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);
        $this->assertSame(13, Service::query()->where('code', 'like', 'BWD-%')->count(), '১২টা সেবা আর ক্লাসের যোগব্যায়াম');
        $this->assertCount(6, Appointment::query()->where('notes', 'demo')->where('idempotency_key', 'like', 'bwdemo:past:%')->where('state', BookingFlow::COMPLETED)->whereNotNull('sales_invoice_id')->get());
    }
}
