<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Commission\BeautyCommissionFeed;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Commission\CommissionPlan;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipBenefitUse;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * A member's free session (Abos CO, 19 Dec 2026): the bill shows nothing, but the person did the work - the commission is on
 * what the membership gave (the service's price), like a package session. A plan may say "prepaid_sessions: zero". A row
 * written at nothing before this change is filled by `beauty:commission-free-sessions --apply`, open rows only, once.
 */
final class AStylistIsPaidOnAMembersFreeSessionTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $customer;

    private int $warehouse;

    private Company $company;

    private Service $service;

    private Professional $pro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = (int) Customer::query()->orderBy('id')->value('id');
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');

        $product = Product::query()->create([
            'code' => 'BW-BLOW-FREE', 'name_en' => 'Blow dry FREE', 'is_service' => true, 'sale_price' => '1000',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->service = Service::query()->forceCreate([
            'company_id' => $this->company->id, 'code' => 'BLOW-FREE', 'name_en' => 'Blow dry FREE', 'duration_min' => 30, 'price' => '1000',
            'product_id' => $product->id,
        ]);
        $plan = MembershipPlan::query()->create([
            'name_en' => 'Glow FREE', 'period' => 'month', 'price' => '3000', 'is_active' => true,
            'benefits' => ['free' => [(string) $this->service->id => 2]],
        ]);
        Membership::query()->create([
            'plan_id' => $plan->id, 'customer_id' => $this->customer, 'sold_branch_id' => $this->branch, 'price' => '3000',
            'starts_on' => CarbonImmutable::today()->subDays(3)->toDateString(), 'ends_on' => CarbonImmutable::today()->addDays(26)->toDateString(),
            'state' => Holding::ACTIVE,
        ]);
        $this->pro = Professional::query()->forceCreate(['company_id' => $this->company->id, 'display_name' => 'Rina FREE', 'engagement' => 'freelance']);
        PayTerm::query()->create(['professional_id' => $this->pro->id, 'freelance_percent' => '40']);
    }

    /** a booked free blow dry, billed at the desk and finished on the counter (nothing to pay) */
    private function freeSessionBilled(): SalesInvoice
    {
        $at = Carbon::today()->setTime(12, 0);
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => BookingFlow::IN_SERVICE,
            'customer_id' => $this->customer, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30),
        ]);
        AppointmentLine::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'professional_id' => $this->pro->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30), 'price' => '1000',
        ]);
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);
        $this->assertSame(MembershipBenefitUse::FREE, MembershipBenefitUse::query()->where('sales_invoice_id', $invoice->id)->value('kind'));

        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);
        $resumed = app(\App\Modules\Sales\Services\PosService::class)->resume($invoice->fresh());
        $lines = $resumed->lines->map(fn ($l): array => ['product_id' => $l->product_id, 'qty' => (string) $l->qty, 'rate' => (string) $l->rate,
            'discount' => (string) ($l->discount ?? '0')])->values()->all();
        $this->post(route('sales.pos.checkout'), ['resumed_invoice_id' => $invoice->id, 'warehouse_id' => $this->warehouse, 'lines' => $lines])
            ->assertSessionHasNoErrors();
        $this->assertSame(DocumentStatus::CONFIRMED, $invoice->fresh()->status);

        return $invoice->fresh();
    }

    private function row(SalesInvoice $invoice): CommissionLine
    {
        return CommissionLine::query()->where('source_ref', BeautyCommissionFeed::ref((int) $invoice->lines()->value('id')))->firstOrFail();
    }

    public function test_the_free_session_pays_the_stylist_on_the_service_price(): void
    {
        $row = $this->row($this->freeSessionBilled());

        $this->assertSame('freelance', $row->source);
        $this->assertSame('1000.0000', bcadd((string) $row->base, '0', 4), 'base = what the membership gave');
        $this->assertSame('400.0000', bcadd((string) $row->amount, '0', 4));
    }

    public function test_a_plan_that_says_zero_pays_nothing_on_a_free_session(): void
    {
        $plan = CommissionPlan::query()->create(['name' => 'No free FREE', 'rules' => ['service' => ['type' => 'percent', 'value' => '40'], 'prepaid_sessions' => 'zero'], 'active' => true]);
        PayTerm::query()->where('professional_id', $this->pro->id)->update(['plan_id' => $plan->id]);

        $row = $this->row($this->freeSessionBilled());

        $this->assertSame('0.0000', bcadd((string) $row->amount, '0', 4));
        $this->assertSame('0.0000', bcadd((string) $row->base, '0', 4));
    }

    public function test_the_plan_form_keeps_the_choice_and_says_it_in_words(): void
    {
        $this->post(route('beauty.commission.plans.store'), ['name' => 'Form FREE', 'service_type' => 'percent', 'service_value' => '30',
            'product_type' => 'percent', 'material_mode' => 'recipe', 'prepaid_sessions' => 'zero'])->assertSessionHasNoErrors();
        $this->assertSame('zero', CommissionPlan::query()->where('name', 'Form FREE')->firstOrFail()->rules['prepaid_sessions'] ?? null);

        $this->post(route('beauty.commission.plans.store'), ['name' => 'Form PRICE', 'service_type' => 'percent', 'service_value' => '30',
            'product_type' => 'percent', 'material_mode' => 'recipe', 'prepaid_sessions' => 'price'])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('prepaid_sessions', CommissionPlan::query()->where('name', 'Form PRICE')->firstOrFail()->rules, 'the default is not written');

        $this->get(route('beauty.commission.plans'))->assertOk()->assertSee('data-prepaid-sessions', false)
            ->assertSee(__('beauty::commission.prepaid_sessions.price'));
    }

    public function test_an_old_row_written_at_nothing_is_corrected_once_and_an_approved_one_never(): void
    {
        $invoice = $this->freeSessionBilled();
        $row = $this->row($invoice);
        $row->forceFill(['base' => '0', 'amount' => '0'])->save(); // the row as it was written before this change (bill 52 on the demo)
        $code = (string) $this->company->code;

        $this->artisan('beauty:commission-free-sessions', ['company' => $code])->assertSuccessful();
        $this->assertSame('0.0000', bcadd((string) $row->fresh()->amount, '0', 4), 'without --apply nothing is written');

        $this->artisan('beauty:commission-free-sessions', ['company' => $code, '--apply' => true])->assertSuccessful();
        $this->assertSame('400.0000', bcadd((string) $row->fresh()->amount, '0', 4));
        $this->assertSame('1000.0000', bcadd((string) $row->fresh()->base, '0', 4));
        $this->assertSame(1, CommissionLine::query()->where('source_ref', $row->source_ref)->count(), 'corrected in place, nothing added');

        $this->artisan('beauty:commission-free-sessions', ['company' => $code, '--apply' => true])->assertSuccessful();
        $this->assertSame('400.0000', bcadd((string) $row->fresh()->amount, '0', 4), 'a second run changes nothing');

        // the row read again: the copy in hand still holds 0 from above, so a forceFill of 0 on it is no change and only the
        // state would be written
        $row = $row->fresh();
        $row->forceFill(['base' => '0', 'amount' => '0', 'state' => 'approved'])->save();
        $this->assertSame(0, app(BeautyCommissionFeed::class)->invoice($invoice->fresh(), true), 'an approved row is never touched');
        $this->assertSame('0.0000', bcadd((string) $row->fresh()->amount, '0', 4));
    }
}
