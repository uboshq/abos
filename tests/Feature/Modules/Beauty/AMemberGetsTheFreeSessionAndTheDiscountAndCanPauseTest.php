<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipBenefitUse;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\MembershipBenefits;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ পরিকল্পনা §৭-১০ (CO, ১৯ ডিসেম্বর ২০২৬; [[MembershipBenefits]]): সদস্যের বিলে —
 * - ফ্রি সেশন: মেয়াদে যতটা, ততবার ০ টাকা; তারপর ছাড়ের দাম; ফেলে দেওয়া বিলের ফ্রি সেশন ফেরে;
 * - ছাড়: পরিকল্পনার % দামেই কমে, লাইনের বর্ণনায় লেখা;
 * - স্থগিত: পরিকল্পনার সীমা পর্যন্ত, মেয়াদ পিছোয়, স্থগিত থাকাকালে সুবিধা নেই; আগে খুললে বাকি দিন ফেরে; দিন শেষে সকালে আবার চালু।
 */
final class AMemberGetsTheFreeSessionAndTheDiscountAndCanPauseTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $customer;

    private int $warehouse;

    private Service $service;

    private Membership $membership;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        // ⛔ বিক্রির দাম-নিয়ম কড়া (নিচে নয়, 0%) — প্যাকেজ/সদস্যের দাম বিউটির ইঞ্জিনের, তবু বিল যায় ([[\App\Core\Contracts\BillPricedElsewhere::pricedLine()]])
        $rule = app(\App\Core\Services\SettingsService::class);
        $rule->set(\App\Modules\Sales\Models\PricingRule::POLICY, \App\Modules\Sales\Models\PricingRule::BLOCK);
        $rule->set(\App\Modules\Sales\Models\PricingRule::BELOW, true);
        $rule->set(\App\Modules\Sales\Models\PricingRule::TOLERANCE, '0');
        $rule->flush();
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = (int) Customer::query()->orderBy('id')->value('id');
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');

        $product = Product::query()->create([
            'code' => 'BW-BLOW-MBR', 'name_en' => 'Blow dry MBR', 'is_service' => true, 'sale_price' => '1000',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->service = Service::query()->forceCreate([
            'company_id' => $company->id, 'code' => 'BLOW-MBR', 'name_en' => 'Blow dry MBR', 'duration_min' => 30, 'price' => '1000',
            'product_id' => $product->id,
        ]);
        $plan = MembershipPlan::query()->create([
            'name_en' => 'Gold MBR', 'period' => 'month', 'price' => '3000', 'is_active' => true, 'freeze_max_days' => 15,
            'benefits' => ['discount_percent' => '10', 'free' => [(string) $this->service->id => 1]],
        ]);
        $this->membership = Membership::query()->create([
            'plan_id' => $plan->id, 'customer_id' => $this->customer, 'sold_branch_id' => $this->branch, 'price' => '3000',
            'starts_on' => CarbonImmutable::today()->subDays(3)->toDateString(), 'ends_on' => CarbonImmutable::today()->addDays(26)->toDateString(),
            'state' => Holding::ACTIVE,
        ]);
    }

    private function billed(): SalesInvoice
    {
        $at = Carbon::today()->setTime(12, 0);
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => BookingFlow::IN_SERVICE,
            'customer_id' => $this->customer, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30),
        ]);
        AppointmentLine::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30), 'price' => '1000',
        ]);
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse])->assertSessionHasNoErrors();

        return SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);
    }

    private function rate(SalesInvoice $invoice): string
    {
        return bcadd((string) $invoice->lines()->orderBy('line_no')->value('rate'), '0', 2);
    }

    public function test_the_free_session_then_the_discount_and_a_dropped_bill_gives_the_free_session_back(): void
    {
        $first = $this->billed();
        $this->assertSame('0.00', $this->rate($first), 'one free blow dry this term');
        $this->assertSame(MembershipBenefitUse::FREE, MembershipBenefitUse::query()->where('sales_invoice_id', $first->id)->value('kind'));

        $second = $this->billed();
        $this->assertSame('900.00', $this->rate($second), 'then 10% off');
        $this->assertStringContainsString('10', (string) $second->lines()->value('narration'));

        // ⓘ প্রথম বিলটা ফেলে দেওয়া — ফ্রি সেশন আবার পাওয়া যায়
        $first->forceFill(['status' => DocumentStatus::CANCELLED])->save();
        $this->assertSame('0.00', $this->rate($this->billed()));
    }

    public function test_a_paused_member_gets_nothing_and_the_end_moves_and_comes_back(): void
    {
        $benefits = app(MembershipBenefits::class);
        $today = CarbonImmutable::today();
        $end = CarbonImmutable::parse($this->membership->ends_on);

        $benefits->freeze($this->membership, 10, auth()->user(), $today);
        $m = $this->membership->fresh();
        $this->assertSame(MembershipBenefits::FROZEN, $m->state);
        $this->assertSame($end->addDays(10)->toDateString(), $m->ends_on->toDateString());
        $this->assertSame('1000.00', $this->rate($this->billed()), 'no benefit while paused');

        try {
            $benefits->unfreeze($m, auth()->user(), $today->addDays(3));
        } catch (ValidationException) {
            $this->fail('resume early');
        }
        $m = $m->fresh();
        $this->assertSame(Holding::ACTIVE, $m->state);
        $this->assertSame(3, (int) $m->freeze_days_used, 'seven unused days came back');
        $this->assertSame($end->addDays(3)->toDateString(), $m->ends_on->toDateString());

        $this->expectException(ValidationException::class);
        $benefits->freeze($m, 13, auth()->user(), $today); // 3 + 13 > 15
    }

    public function test_the_morning_clock_resumes_a_pause_that_ran_out(): void
    {
        $benefits = app(MembershipBenefits::class);
        $benefits->freeze($this->membership, 2, auth()->user(), CarbonImmutable::today()->subDays(5));

        $this->assertSame(1, $benefits->thaw(CarbonImmutable::today()));
        $this->assertSame(Holding::ACTIVE, $this->membership->fresh()->state);
    }

    /** ⭐ CO: বুকিং ছাড়া হাঁটা-সদস্যও — একই বিলে দুটো একই সেবা: প্রথমটা ফ্রি, দ্বিতীয়টা ছাড়ে; পরের বুকিংয়ে ফ্রি আর নেই */
    public function test_a_member_walking_in_gets_the_free_session_and_then_the_discount_on_the_same_bill(): void
    {
        $ticket = \App\Modules\Beauty\Models\QueueTicket::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch,
            'day' => CarbonImmutable::today()->toDateString(), 'number' => 7, 'name' => 'Walk MBR', 'customer_id' => $this->customer,
            'state' => \App\Modules\Beauty\Models\QueueTicket::SERVING]);
        $bill = app(\App\Modules\Beauty\Services\BeautyCheckout::class)->bill($ticket, $this->warehouse,
            [['product_id' => $this->service->product_id, 'rate' => '1000'], ['product_id' => $this->service->product_id, 'rate' => '1000']]);

        $rates = $bill['invoice']->lines()->orderBy('line_no')->pluck('rate')->map(fn ($r) => bcadd((string) $r, '0', 2))->all();
        $this->assertSame(['0.00', '900.00'], $rates);
        $this->assertSame(2, MembershipBenefitUse::query()->where('queue_ticket_id', $ticket->id)->count());
        $this->assertSame('900.00', $this->rate($this->billed()), 'the free session of the term is spent');
    }
}
