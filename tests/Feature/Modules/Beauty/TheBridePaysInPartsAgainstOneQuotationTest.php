<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Quote\QuoteEngine;
use App\Core\Engines\Quote\QuoteRefused;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\Quote;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ পরিকল্পনা §13 সারি 52 — ব্রাইডাল কোটেশন আর কিস্তিতে জমা ([[QuoteEngine]], [[\App\Modules\Beauty\Quote\BeautyQuoteStore]]):
 * - সমান ভাগের প্রস্তাব: প্রথমটা আজ, শেষটা অনুষ্ঠানের 7 দিন আগে, পয়সার বাকিটা শেষ কিস্তিতে;
 * - কিস্তির যোগফল মোটের সমান, তারিখ ক্রমে আর অনুষ্ঠানের আগে — নইলে থামে;
 * - রাজি হওয়ার আগে লিংক নয়; রাজি হলে কিস্তির অঙ্কে পে-লিংক; টাকা এলে কিস্তি "জমা", আবার লিংক নয়, কাগজ আর বদলায় না;
 * - মেয়াদ পেরোলে "রাজি" নয়; পাতা, কাগজ আর দলের বুকিংয়ের বোতাম খোলে।
 */
final class TheBridePaysInPartsAgainstOneQuotationTest extends TestCase
{
    use RefreshDatabase;

    private Appointment $booking;

    private CarbonImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);

        $customer = Customer::query()->orderBy('id')->firstOrFail();
        $customer->forceFill(['phone' => '01711000052'])->save();
        $service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'BRIDE-52', 'name_en' => 'Bridal makeup', 'duration_min' => 120, 'price' => '10000']);

        $this->today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $at = $this->today->addDays(30)->setTime(10, 0)->utc();
        $this->booking = Appointment::query()->forceCreate([
            'company_id' => $company->id, 'branch_id' => $branch, 'channel' => 'desk', 'state' => BookingFlow::CONFIRMED,
            'customer_id' => $customer->id, 'group_name' => 'Rina wedding', 'starts_at' => $at, 'ends_at' => $at->addHours(2),
        ]);
        AppointmentLine::query()->forceCreate([
            'company_id' => $company->id, 'appointment_id' => $this->booking->id, 'service_id' => $service->id, 'guest_name' => 'Rina',
            'starts_at' => $at, 'ends_at' => $at->addHours(2), 'price' => '10000',
        ]);

        $this->app->instance(OnlinePaymentGateways::class, new class implements OnlinePaymentGateways
        {
            public function choices(): array
            {
                return [['id' => 7, 'gateway' => 'sslcommerz']];
            }

            public function start(int $gatewayId, array $attempt, array $buyer, array $urls): array
            {
                return ['redirect' => 'https://gateway.test/pay/'.$attempt['tran_id'], 'session_ref' => 'S-'.$attempt['tran_id']];
            }

            public function verify(int $gatewayId, array $attempt, array $input): array
            {
                return ['ok' => false, 'gateway_ref' => null, 'amount' => null, 'currency' => '', 'reason' => 'not_valid', 'raw' => []];
            }

            public function moneyAccount(int $gatewayId): ?array
            {
                return null;
            }
        });
    }

    private function engine(): QuoteEngine
    {
        return app(QuoteEngine::class);
    }

    private function refusal(callable $fn): string
    {
        try {
            $fn();
        } catch (QuoteRefused $e) {
            return $e->reason;
        }
        $this->fail('expected a refusal');
    }

    public function test_the_even_split_starts_today_ends_a_week_before_and_puts_the_odd_paisa_last(): void
    {
        $rows = QuoteEngine::suggest('10000', 3, $this->today, $this->today->addDays(30));

        $this->assertSame(['3333.33', '3333.33', '3333.34'], array_column($rows, 'amount'));
        $this->assertSame($this->today->toDateString(), $rows[0]['due_on']);
        $this->assertSame($this->today->addDays(23)->toDateString(), $rows[2]['due_on']);
        $this->assertTrue($rows[0]['due_on'] < $rows[1]['due_on'] && $rows[1]['due_on'] < $rows[2]['due_on']);
    }

    public function test_a_schedule_that_does_not_add_up_or_runs_past_the_event_is_refused(): void
    {
        $id = (int) $this->booking->id;
        $until = $this->today->addDays(7)->toDateString();

        $this->assertSame('sum', $this->refusal(fn () => $this->engine()->draft($id, $until,
            [['due_on' => $this->today->toDateString(), 'amount' => '4000'], ['due_on' => $this->today->addDays(10)->toDateString(), 'amount' => '5000']], null, $this->today, null)));
        $this->assertSame('due_order', $this->refusal(fn () => $this->engine()->draft($id, $until,
            [['due_on' => $this->today->addDays(10)->toDateString(), 'amount' => '5000'], ['due_on' => $this->today->addDays(31)->toDateString(), 'amount' => '5000']], null, $this->today, null)));
        $this->assertSame('valid_until', $this->refusal(fn () => $this->engine()->draft($id, $this->today->addDays(40)->toDateString(),
            [['due_on' => $this->today->toDateString(), 'amount' => '10000']], null, $this->today, null)));
        $this->assertSame(0, Quote::query()->count());
    }

    public function test_links_go_only_after_yes_a_paid_part_is_not_asked_again_and_the_paper_is_then_fixed(): void
    {
        $id = (int) $this->booking->id;
        $quoteId = $this->engine()->draft($id, $this->today->addDays(7)->toDateString(),
            [['due_on' => $this->today->toDateString(), 'amount' => '4000'], ['due_on' => $this->today->addDays(20)->toDateString(), 'amount' => '6000']],
            'Trial on day 10', $this->today, null);
        $quote = Quote::query()->findOrFail($quoteId);
        $this->assertSame('10000.00', bcadd((string) $quote->total, '0', 2));

        $this->assertSame('not_accepted', $this->refusal(fn () => $this->engine()->sendInstallment($quoteId, 1, null)));

        $this->post(route('beauty.quote.accept', $quote->public_id))->assertSessionHasNoErrors();
        $this->post(route('beauty.quote.send', [$quote->public_id, 1]))->assertSessionHasNoErrors();

        $link = PayLink::query()->where('appointment_id', $id)->latest('id')->firstOrFail();
        $this->assertSame('4000.00', bcadd((string) $link->amount, '0', 2));
        $this->assertSame('link_open', $this->refusal(fn () => $this->engine()->sendInstallment($quoteId, 1, null)));

        // ⓘ গেটওয়ে টাকা নিল (D3-এর পথ এখানে পরীক্ষা নয়) — লিংকে টাকা-পাওয়া লেখা
        $link->forceFill(['paid_at' => now()])->save();
        $this->assertSame('already_paid', $this->refusal(fn () => $this->engine()->sendInstallment($quoteId, 1, null)));
        $this->assertSame('has_paid', $this->refusal(fn () => $this->engine()->draft($id, $this->today->addDays(7)->toDateString(),
            [['due_on' => $this->today->toDateString(), 'amount' => '6000']], null, $this->today, null)));

        $this->get(route('beauty.quote.show', $quote->public_id))->assertOk()
            ->assertSee('data-quote-installment="1" data-status="paid"', false)
            ->assertSee('data-quote-send="2"', false);
        $this->get(route('beauty.quote.paper', $quote->public_id))->assertOk()->assertSee($quote->number)->assertDontSee('01711000052');
    }

    public function test_an_expired_quotation_cannot_be_accepted_and_a_new_one_replaces_it(): void
    {
        $id = (int) $this->booking->id;
        $first = $this->engine()->draft($id, $this->today->toDateString(), [['due_on' => $this->today->toDateString(), 'amount' => '10000']], null, $this->today, null);

        $this->assertSame('expired', $this->refusal(fn () => $this->engine()->accept($first, $this->today->addDay(), null)));

        $second = $this->engine()->draft($id, $this->today->addDays(5)->toDateString(), [['due_on' => $this->today->toDateString(), 'amount' => '10000']], null, $this->today, null);
        $this->assertSame(QuoteEngine::REPLACED, Quote::query()->findOrFail($first)->state);
        $this->assertSame(QuoteEngine::OPEN, Quote::query()->findOrFail($second)->state);
        $this->assertNotSame(Quote::query()->findOrFail($first)->number, Quote::query()->findOrFail($second)->number);
    }

    public function test_the_desk_takes_an_installment_without_a_link_and_it_is_not_asked_again(): void
    {
        $id = (int) $this->booking->id;
        $quoteId = $this->engine()->draft($id, $this->today->addDays(7)->toDateString(),
            [['due_on' => $this->today->toDateString(), 'amount' => '4000'], ['due_on' => $this->today->addDays(20)->toDateString(), 'amount' => '6000']], null, $this->today, null);
        $quote = Quote::query()->findOrFail($quoteId);
        $cash = (int) app(\App\Modules\Accounts\Services\VoucherService::class)->moneyAccounts()->first()->id;

        $this->assertSame('not_accepted', $this->refusal(fn () => $this->engine()->takeAtDesk($quoteId, 1, $cash, null)));
        $this->engine()->accept($quoteId, $this->today, null);
        // ⓘ আগে একটা লিংক খোলা — ডেস্কে টাকা নিলে সেটা বন্ধ হয়
        $this->engine()->sendInstallment($quoteId, 1, null);
        $this->post(route('beauty.quote.desk', [$quote->public_id, 1]), ['money_account_id' => $cash])->assertSessionHasNoErrors();

        $row = \App\Modules\Beauty\Models\QuoteInstallment::query()->where('quote_id', $quoteId)->where('seq', 1)->firstOrFail();
        $this->assertNotNull($row->paid_at);
        $this->assertNotNull(PayLink::query()->findOrFail($row->pay_link_id)->cancelled_at);
        $this->assertSame('4000.00', bcadd((string) $this->booking->fresh()->deposit_paid, '0', 2));
        $this->assertSame('already_paid', $this->refusal(fn () => $this->engine()->takeAtDesk($quoteId, 1, $cash, null)));
        $this->assertSame('has_paid', $this->refusal(fn () => $this->engine()->draft($id, $this->today->addDays(7)->toDateString(),
            [['due_on' => $this->today->toDateString(), 'amount' => '6000']], null, $this->today, null)));
        $this->get(route('beauty.quote.show', $quote->public_id))->assertOk()
            ->assertSee('data-quote-installment="1" data-status="paid"', false)->assertSee('data-quote-desk="2"', false);
    }

    public function test_the_create_page_and_the_group_button_open(): void
    {
        $this->get(route('beauty.quote.create', $this->booking->public_id))->assertOk()
            ->assertSee('data-quote-form', false)->assertSee('data-quote-row="3"', false);
        // ⓘ কোটেশন এখন সারির ⋮ মেনুতে (মালিকের আদেশ, 19 ডিসেম্বর 2026)
        $this->get(route('beauty.group.index'))->assertOk()->assertSee(route('beauty.quote.create', $this->booking->public_id), false);
    }
}
