<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Contracts\OnlinePaymentRecheck;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Beauty\Http\Controllers\Digital\BookingPageController;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Beauty\Models\SlotHold;
use App\Modules\Beauty\Models\WebPayment;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty digital D3: with a web deposit (percent above 0 and a gateway), the proved booking stays requested and held longer,
 * a deposit link opens; the gateway's answer counts only when verified with the same amount and currency; return and IPN
 * book it once; the paid deposit confirms the booking. No gateway = no deposit asked. Staff send a balance link by SMS.
 * The gateway itself is the Commerce engine behind a Core contract - faked here (its drivers have their own tests).
 */
final class AWebDepositIsPaidOnceAtTheGatewayAndConfirmsTheBookingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Service $cut;

    private CarbonImmutable $day;

    /** @var list<array{id: int, gateway: string}> */
    public static array $choices = [['id' => 7, 'gateway' => 'sslcommerz']];

    protected function setUp(): void
    {
        parent::setUp();
        self::$choices = [['id' => 7, 'gateway' => 'sslcommerz']];
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);
        app(SettingsService::class)->set('beauty.web_deposit_percent', '20');

        $brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30]);
        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '13:00']);

        $this->app->instance(OnlinePaymentGateways::class, new class implements OnlinePaymentGateways
        {
            public function choices(): array
            {
                return AWebDepositIsPaidOnceAtTheGatewayAndConfirmsTheBookingTest::$choices;
            }

            public function start(int $gatewayId, array $attempt, array $buyer, array $urls): array
            {
                return ['redirect' => 'https://gateway.test/pay/'.$attempt['tran_id'], 'session_ref' => 'S-'.$attempt['tran_id']];
            }

            public function verify(int $gatewayId, array $attempt, array $input): array
            {
                $ok = ($input['status'] ?? '') === 'VALID';

                return ['ok' => $ok, 'gateway_ref' => $ok ? (string) ($input['val_id'] ?? '') : null, 'amount' => isset($input['amount']) ? (string) $input['amount'] : null,
                    'currency' => (string) ($input['currency'] ?? ''), 'reason' => $ok ? null : 'not_valid', 'raw' => ['status' => $input['status'] ?? null]];
            }

            public function moneyAccount(int $gatewayId): ?array
            {
                return null;
            }
        });
    }

    public function test_the_deposit_holds_the_booking_and_the_verified_payment_confirms_it_once(): void
    {
        [$booking, $page] = $this->bookAndProve('01719800011');
        $this->assertSame('requested', $booking->state, 'a deposit is owed: not confirmed yet');
        $this->assertNotNull($booking->customer_id);
        $this->assertSame('200.0000', (string) $booking->deposit_due, '20% of 1000');
        // slot holds keep UTC (BeautyBookingStore); the pay link keeps the app's own zone - both end together
        $this->assertTrue(SlotHold::query()->where('expires_at', '>', now()->utc()->addMinutes(25)->toDateTimeString())->exists(), 'the hold is longer by the pay minutes');

        $link = PayLink::query()->sole();
        $this->assertSame(PayLink::DEPOSIT, $link->purpose);
        $holdEnds = CarbonImmutable::parse((string) SlotHold::query()->min('expires_at'), 'UTC');
        $this->assertTrue($link->expires_at->equalTo($holdEnds), 'the link ends with the hold, not hours later');
        $this->assertSame('200.0000', (string) $link->amount);
        $this->assertNotNull(SmsOutbox::query()->where('source', 'beauty_pay_link')->where('source_id', $booking->id)->value('body'));

        $html = (string) $this->get($page)->assertOk()->assertSee('data-deposit-owed', false)->getContent();
        $this->assertSame(1, preg_match('#/book-pay/([A-Za-z0-9]{40})#', $html, $m), 'the pay link is on the booking page');
        $token = $m[1];

        $this->get(route('beauty.public.pay', $token))->assertOk()->assertSee('data-gateway="sslcommerz"', false)->assertSee('data-pay-amount="200.00"', false);

        // a try whose amount does not match fails; the booking waits
        $first = $this->startTry($token);
        $this->post(route('api.beauty.pay.return', $first->tran_id), ['status' => 'VALID', 'val_id' => 'V-1', 'amount' => '150.00', 'currency' => 'BDT'])
            ->assertRedirect(route('beauty.public.pay.done', $first->tran_id));
        $this->assertSame(WebPayment::FAILED, $first->fresh()?->status);
        $this->assertStringStartsWith('amount_mismatch', (string) $first->fresh()?->failed_reason);
        $this->assertSame('requested', $booking->fresh()?->state);

        // a second try: IPN and return both arrive - booked once
        $second = $this->startTry($token);
        $paid = ['tran_id' => $second->tran_id, 'status' => 'VALID', 'val_id' => 'V-2', 'amount' => '200.00', 'currency' => 'BDT'];
        $this->post(route('api.beauty.pay.ipn', $second->tran_id), $paid)->assertOk();
        $this->post(route('api.beauty.pay.ipn', $second->tran_id), $paid)->assertOk();
        $this->get(route('api.beauty.pay.return', $second->tran_id).'?'.http_build_query($paid))->assertRedirect();

        $this->assertSame(WebPayment::PAID, $second->fresh()?->status);
        $this->assertNotNull($link->fresh()?->paid_at);
        $this->assertSame('200.0000', (string) $booking->fresh()?->deposit_paid, 'counted once');
        $this->assertSame('confirmed', $booking->fresh()?->state, 'the paid deposit confirms the booking');
        $this->get(route('beauty.public.pay.done', $second->tran_id))->assertOk()->assertSee('data-paid', false);

        // the link is paid: no new try
        $this->post(route('beauty.public.pay.start', $token), ['gateway' => 7])->assertSessionHasErrors('gateway');
    }

    public function test_the_same_gateway_transaction_is_not_booked_on_two_tries_and_bad_keys_are_not_found(): void
    {
        [, $page] = $this->bookAndProve('01719800012');
        $html = (string) $this->get($page)->getContent();
        preg_match('#/book-pay/([A-Za-z0-9]{40})#', $html, $m);
        $a = $this->startTry($m[1]);
        $b = $this->startTry($m[1]);

        $this->post(route('api.beauty.pay.ipn', $a->tran_id), ['tran_id' => $a->tran_id, 'status' => 'VALID', 'val_id' => 'SAME', 'amount' => '200.00', 'currency' => 'BDT'])->assertOk();
        $this->post(route('api.beauty.pay.ipn', $b->tran_id), ['tran_id' => $b->tran_id, 'status' => 'VALID', 'val_id' => 'SAME', 'amount' => '200.00', 'currency' => 'BDT'])->assertOk();
        $this->assertSame(WebPayment::PAID, $a->fresh()?->status);
        $this->assertSame(WebPayment::FAILED, $b->fresh()?->status);
        $this->assertSame('duplicate_gateway_ref', $b->fresh()?->failed_reason);

        // an unknown try number or a bad token is not found
        $this->post('/api/beauty/pay/B000000AAAAAAAAAAAAAA/ipn', ['status' => 'VALID'])->assertNotFound();
        $this->get('/book-pay/'.str_repeat('x', 40))->assertNotFound();
        $this->get('/book-pay/short')->assertNotFound();
    }

    public function test_a_guest_who_paid_and_never_came_back_is_found_by_the_sweep_once(): void
    {
        $gateway = new class implements OnlinePaymentGateways, OnlinePaymentRecheck
        {
            public bool $up = false;

            public function choices(): array
            {
                return AWebDepositIsPaidOnceAtTheGatewayAndConfirmsTheBookingTest::$choices;
            }

            public function start(int $gatewayId, array $attempt, array $buyer, array $urls): array
            {
                return ['redirect' => 'https://gateway.test/pay/'.$attempt['tran_id'], 'session_ref' => 'S-'.$attempt['tran_id']];
            }

            public function verify(int $gatewayId, array $attempt, array $input): array
            {
                return $this->recheck($gatewayId, $attempt);
            }

            public function recheck(int $gatewayId, array $attempt): array
            {
                return ['ok' => $this->up, 'gateway_ref' => $this->up ? 'LATE-1' : null, 'amount' => $this->up ? $attempt['amount'] : null,
                    'currency' => $this->up ? $attempt['currency'] : null, 'reason' => $this->up ? null : 'no_answer', 'raw' => [], 'pending' => ! $this->up];
            }

            public function moneyAccount(int $gatewayId): ?array
            {
                return null;
            }
        };
        $this->app->instance(OnlinePaymentGateways::class, $gateway);
        $this->app->instance(OnlinePaymentRecheck::class, $gateway);

        [$booking, $page] = $this->bookAndProve('01719800031');
        preg_match('#/book-pay/([A-Za-z0-9]{40})#', (string) $this->get($page)->getContent(), $m);
        $try = $this->startTry($m[1]);
        $this->get(route('api.beauty.pay.return', $try->tran_id))->assertRedirect();
        $this->assertSame(WebPayment::STARTED, $try->fresh()?->status, 'no answer is not a failure');
        $this->get(route('beauty.public.pay.done', $try->tran_id))->assertOk()->assertSee(__('beauty::pay.waiting_note'));

        $gateway->up = true;
        $this->travel(11)->minutes();
        $this->artisan('payments:recheck')->expectsOutput('asked: 1, paid: 1')->assertSuccessful();
        $this->artisan('payments:recheck')->expectsOutput('asked: 0, paid: 0')->assertSuccessful();

        $this->assertSame(WebPayment::PAID, $try->fresh()?->status);
        $this->assertSame('200.0000', (string) $booking->fresh()?->deposit_paid, 'counted once');
        $this->assertSame('confirmed', $booking->fresh()?->state);
    }

    public function test_no_gateway_means_no_deposit_and_staff_send_a_balance_link(): void
    {
        self::$choices = [];
        [$booking] = $this->bookAndProve('01719800013');
        $this->assertSame('confirmed', $booking->state, 'no gateway: confirmed by the code alone');
        $this->assertSame(0, PayLink::query()->count());

        self::$choices = [['id' => 7, 'gateway' => 'sslcommerz']];
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->post(route('beauty.pay_link.send', $booking->id), ['purpose' => 'balance', 'amount' => '5000'])->assertSessionHasErrors('amount');
        $this->actingAs($owner)->post(route('beauty.pay_link.send', $booking->id), ['purpose' => 'balance'])->assertSessionHasNoErrors()->assertSessionHas('beauty_pay_link');

        $link = PayLink::query()->sole();
        $this->assertSame(PayLink::BALANCE, $link->purpose);
        $this->assertSame('1000.0000', (string) $link->amount, 'the whole balance by default');
        $this->assertStringContainsString('/book-pay/', (string) SmsOutbox::query()->where('source', 'beauty_pay_link')->latest('id')->value('body'));
    }

    public function test_with_new_guests_only_a_served_guest_pays_no_deposit_but_one_who_did_not_come_does(): void
    {
        app(SettingsService::class)->set('beauty.web_deposit_new_only', true);

        // plan §13 row 20 - a new guest pays the deposit
        [$first] = $this->bookAndProve('01719800021');
        $this->assertSame('200.0000', (string) $first->deposit_due);

        // she was served: the next web booking is confirmed by the code alone
        Appointment::query()->whereKey($first->id)->update(['state' => 'completed']);
        [$second] = $this->bookAndProve('01719800021');
        $this->assertSame($first->customer_id, $second->customer_id);
        $this->assertSame('confirmed', $second->state);
        $this->assertSame('0.0000', (string) $second->deposit_due);
        $this->assertSame(1, PayLink::query()->count(), 'no new deposit link');

        // she once did not come: the deposit is asked again
        Appointment::query()->whereKey($second->id)->update(['state' => 'no_show']);
        [$third] = $this->bookAndProve('01719800021');
        $this->assertSame('requested', $third->state);
        $this->assertSame('200.0000', (string) $third->deposit_due);
    }

    /** @return array{0: Appointment, 1: string} */
    private function bookAndProve(string $phone): array
    {
        $html = (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="starts" value="([^"]+)"/', $html, $m));
        $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => '', 'starts' => html_entity_decode($m[1]), 'name' => 'Sadia', 'phone' => $phone, 'policy' => '1',
        ])->assertRedirect();
        $booking = Appointment::query()->latest('id')->firstOrFail();
        $this->assertContains((string) $booking->public_id, (array) session(BookingPageController::MINE));
        $page = route('beauty.public.book.booking', ['glow', $this->branch->public_id, $booking->public_id]);

        $body = (string) SmsOutbox::query()->where('source', 'beauty_booking_code')->where('source_id', $booking->id)->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $c));
        $this->post($page, ['code' => $c[1]])->assertRedirect($page);

        return [$booking->fresh() ?? $booking, $page];
    }

    private function startTry(string $token): WebPayment
    {
        $before = (int) WebPayment::query()->max('id');
        $response = $this->post(route('beauty.public.pay.start', $token), ['gateway' => 7]);
        $try = WebPayment::query()->where('id', '>', $before)->firstOrFail();
        $response->assertRedirect('https://gateway.test/pay/'.$try->tran_id);
        $this->assertSame('200.0000', (string) $try->amount, 'the amount is the link amount');

        return $try;
    }
}
