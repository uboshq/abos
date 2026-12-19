<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\BillPricedElsewhere;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyPricedBills;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\PricingRule;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\SalesInvoiceService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ Sales-এর দাম-নিয়ম "নিচে নয়, 0%" থাকলেও সেলুনের প্যাকেজ, সদস্যের ফ্রি সেশন আর ছাড়ের বিল কাউন্টারে যায় — দাম বিউটির ইঞ্জিনের,
 *   আর ইঞ্জিন বিল রাখার সময় সার্ভারের ভেতর থেকে সেই সারিগুলো জানায় ([[BillPricedElsewhere::pricedLine()]], [[BeautyPricedBills::vouching()]])।
 *
 * ⛔ ডেমো, 19 Dec 2026: বুকিং 38/39/40-এর তিনটা বিলই "the rate sits more than 0% away from the standard price" বলে ফেরত এসেছিল।
 * ⛔ ঢিল নয়: হাতে বসানো কম দামের বিউটির সারি আর সাধারণ বিক্রির কম দাম আগের মতোই আটকায়; জানানো সারি একবারই খাটে, ডাক শেষে কিছুই থাকে না।
 */
final class ABeautyPricedLinePassesThePriceRuleButAHandLowRateDoesNotTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $customer;

    private int $warehouse;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $settings = app(SettingsService::class);
        $settings->set('beauty.enabled', true);
        $settings->set(PricingRule::POLICY, PricingRule::BLOCK);
        $settings->set(PricingRule::BELOW, true);
        $settings->set(PricingRule::ABOVE, false);
        $settings->set(PricingRule::TOLERANCE, '0');
        $settings->flush();
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = (int) Customer::query()->orderBy('id')->value('id');
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');

        $product = Product::query()->create([
            'code' => 'BW-BLOW-PRC', 'name_en' => 'Blow dry PRC', 'is_service' => true, 'sale_price' => '1000',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->service = Service::query()->forceCreate([
            'company_id' => $company->id, 'code' => 'BLOW-PRC', 'name_en' => 'Blow dry PRC', 'duration_min' => 30, 'price' => '1000',
            'product_id' => $product->id,
        ]);
    }

    /** @return array{0: Appointment, 1: AppointmentLine} */
    private function inTheChair(string $price = '1000', ?string $source = null): array
    {
        $at = Carbon::today()->setTime(12, 0);
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => BookingFlow::IN_SERVICE,
            'customer_id' => $this->customer, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30),
        ]);
        $line = AppointmentLine::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30), 'price' => $price, 'price_source' => $source,
        ]);

        return [$booking, $line];
    }

    private function line(Appointment $booking): object
    {
        $invoice = SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);

        return $invoice->lines()->orderBy('line_no')->firstOrFail();
    }

    private function member(): void
    {
        $plan = MembershipPlan::query()->create([
            'name_en' => 'Gold PRC', 'period' => 'month', 'price' => '3000', 'is_active' => true, 'freeze_max_days' => 15,
            'benefits' => ['discount_percent' => '10', 'free' => [(string) $this->service->id => 1]],
        ]);
        Membership::query()->create([
            'plan_id' => $plan->id, 'customer_id' => $this->customer, 'sold_branch_id' => $this->branch, 'price' => '3000',
            'starts_on' => CarbonImmutable::today()->subDays(3)->toDateString(), 'ends_on' => CarbonImmutable::today()->addDays(26)->toDateString(),
            'state' => Holding::ACTIVE,
        ]);
    }

    public function test_a_package_session_goes_to_the_counter_and_the_line_says_who_priced_it(): void
    {
        [$booking, $line] = $this->inTheChair();
        $lines = [(string) $this->service->id => 3];
        $plan = PackagePlan::query()->create(['name_en' => 'Blow x3 PRC', 'price' => '2500', 'lines' => $lines]);
        $package = Package::query()->create([
            'plan_id' => $plan->id, 'customer_id' => $this->customer, 'sold_branch_id' => $this->branch, 'price' => '2500',
            'units_total' => 3, 'units_left' => 3, 'lines' => $lines,
            'starts_on' => now()->toDateString(), 'expires_on' => now()->addMonth()->toDateString(), 'state' => 'active',
        ]);

        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => 'package:'.$package->id]])
            ->assertSessionHasNoErrors();

        $row = $this->line($booking);
        $this->assertSame('0.00', bcadd((string) $row->rate, '0', 2));
        $this->assertStringContainsString(__('beauty::prepaid.priced_package'), (string) $row->narration);
    }

    public function test_a_member_gets_the_free_session_then_ten_percent_off_past_the_rule(): void
    {
        $this->member();

        [$first] = $this->inTheChair();
        $this->post(route('beauty.checkout.booking.store', $first->public_id), ['warehouse_id' => $this->warehouse])->assertSessionHasNoErrors();
        $this->assertSame('0.00', bcadd((string) $this->line($first)->rate, '0', 2), 'the free session');
        $this->assertStringContainsString(__('beauty::prepaid.priced_member'), (string) $this->line($first)->narration);

        [$second] = $this->inTheChair();
        $this->post(route('beauty.checkout.booking.store', $second->public_id), ['warehouse_id' => $this->warehouse])->assertSessionHasNoErrors();
        $this->assertSame('900.00', bcadd((string) $this->line($second)->rate, '0', 2), 'then 10% off');
    }

    public function test_a_beauty_line_priced_low_by_hand_is_still_refused(): void
    {
        [$booking] = $this->inTheChair('800');

        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse])->assertSessionHasErrors();
        $this->assertNull($booking->fresh()->sales_invoice_id, 'no bill held for a hand-lowered price');
    }

    public function test_a_plain_sale_below_the_price_is_refused_as_before_and_a_vouch_counts_once_for_its_own_line(): void
    {
        $other = Product::query()->whereKeyNot($this->service->product_id)->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
        $mine = (int) $this->service->product_id;
        $sell = fn (int $productId, string $rate) => app(SalesInvoiceService::class)->create(
            ['customer_id' => $this->customer, 'warehouse_id' => $this->warehouse, 'trx_date' => now()->toDateString()],
            [['product_id' => $productId, 'qty' => '1', 'rate' => $rate]],
        );

        try {
            $sell((int) $other->id, bcsub((string) $other->sale_price, '1', 4));
            $this->fail('a plain sale below the price went through');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors(), 'refused by the price rule, not something else');
        }

        // ⓘ বিউটি জানিয়েছে কেবল নিজের সেবা 0-তে — অন্য পণ্যের কম দাম তবু আটকায়
        try {
            BeautyPricedBills::vouching([['product_id' => $mine, 'rate' => '0', 'reason' => 'x']], fn () => $sell((int) $other->id, '0'));
            $this->fail('a vouch for one product let another through');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors(), 'refused by the price rule, not something else');
        }

        // ⓘ একটা জানানো, দুটো সারি — দ্বিতীয়টা আটকায়
        try {
            BeautyPricedBills::vouching([['product_id' => $mine, 'rate' => '0', 'reason' => 'x']], fn () => app(SalesInvoiceService::class)->create(
                ['customer_id' => $this->customer, 'warehouse_id' => $this->warehouse, 'trx_date' => now()->toDateString()],
                [['product_id' => $mine, 'qty' => '1', 'rate' => '0'], ['product_id' => $mine, 'qty' => '1', 'rate' => '0']],
            ));
            $this->fail('one vouch excused two lines');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors(), 'refused by the price rule, not something else');
        }

        // ⓘ ডাক শেষ — কিছুই থাকে না
        $this->assertNull(app(BillPricedElsewhere::class)->pricedLine($mine, '0'));
        $this->expectException(ValidationException::class);
        $sell($mine, '0');
    }

    public function test_the_book_asks_every_module_and_a_module_may_not_bind_the_door_alone(): void
    {
        $mine = (int) $this->service->product_id;
        $heard = BeautyPricedBills::vouching([['product_id' => $mine, 'rate' => '0', 'reason' => 'beauty said so']],
            fn () => app(BillPricedElsewhere::class)->pricedLine($mine, '0.00'));
        $this->assertInstanceOf(\App\Core\Services\PricedBillsBook::class, app(BillPricedElsewhere::class));
        $this->assertSame('beauty said so', $heard, 'the book reaches Beauty through module.php priced_bills');
        $this->assertNull(\App\Core\Services\PricedLines::take('restaurant', $mine, '0'), 'a line Beauty vouched for is not another module\'s');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/priced_bills/");
        \App\Core\Module\ModuleDefinition::fromArray([
            'code' => 'sales', 'name' => ['en' => 'Sales', 'bn' => 'বিক্রয়'], 'nav' => ['section' => 'business', 'order' => 10],
            'bindings' => [BillPricedElsewhere::class => BeautyPricedBills::class],
        ], 'test/module.php', 'App\\Modules\\Sales');
    }

    public function test_a_booking_line_at_the_level_price_goes_but_the_same_price_typed_by_hand_does_not(): void
    {
        [$tier] = $this->inTheChair('800', 'tier');
        $this->post(route('beauty.checkout.booking.store', $tier->public_id), ['warehouse_id' => $this->warehouse])->assertSessionHasNoErrors();
        $this->assertSame('800.00', bcadd((string) $this->line($tier)->rate, '0', 2));
        $this->assertStringContainsString(__('beauty::prepaid.priced_tier'), (string) $this->line($tier)->narration);

        [$manual] = $this->inTheChair('800', 'manual');
        $this->post(route('beauty.checkout.booking.store', $manual->public_id), ['warehouse_id' => $this->warehouse])->assertSessionHasErrors();
        $this->assertNull($manual->fresh()->sales_invoice_id);
    }

    public function test_the_price_source_is_the_list_or_the_level_and_anything_else_is_by_hand(): void
    {
        $prices = app(\App\Modules\Beauty\Booking\StaffTierPrice::class);
        $list = app(\App\Core\Engines\Pricing\PricingEngine::class)->servicePrice((int) $this->service->id, null, null, $this->branch);

        $this->assertSame('list', $prices->sourceOf((int) $this->service->id, null, $this->branch, null, $list));
        $this->assertSame('manual', $prices->sourceOf((int) $this->service->id, null, $this->branch, null, bcsub($list, '123', 4)));
    }
}
