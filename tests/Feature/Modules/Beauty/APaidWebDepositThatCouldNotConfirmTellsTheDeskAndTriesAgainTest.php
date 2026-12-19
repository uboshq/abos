<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Beauty\Models\SlotHold;
use App\Modules\Beauty\Models\WebPayment;
use App\Modules\Beauty\Services\Digital\PayLinks;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty digital review fixes (Tab4, 19 Dec 2026), the gateway side:
 * - a deposit paid after the booking's hold ran out keeps the money, leaves the booking requested, writes why on the paid try,
 *   shows it on the desk's day list; the next IPN of the same try asks again and confirms once (the reason then clears);
 * - a gateway that says "paid" without its own number (null or empty) is not taken for a duplicate of another try.
 */
final class APaidWebDepositThatCouldNotConfirmTellsTheDeskAndTriesAgainTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Service $cut;

    private CarbonImmutable $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        // the company's default branch - the one the desk's day list opens on for the owner
        $this->branch = Branch::query()->whereKey((int) $company->defaultBranch()?->id)->firstOrFail();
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
                return [['id' => 7, 'gateway' => 'sslcommerz']];
            }

            public function start(int $gatewayId, array $attempt, array $buyer, array $urls): array
            {
                return ['redirect' => 'https://gateway.test/pay/'.$attempt['tran_id'], 'session_ref' => 'S-'.$attempt['tran_id']];
            }

            public function verify(int $gatewayId, array $attempt, array $input): array
            {
                $ok = ($input['status'] ?? '') === 'VALID';
                // val_id NONE = the gateway gave no number at all (null); EMPTY = an empty one
                $ref = match ($input['val_id'] ?? null) {
                    'NONE' => null,
                    'EMPTY' => '',
                    default => isset($input['val_id']) ? (string) $input['val_id'] : null,
                };

                return ['ok' => $ok, 'gateway_ref' => $ok ? $ref : null, 'amount' => isset($input['amount']) ? (string) $input['amount'] : null,
                    'currency' => (string) ($input['currency'] ?? ''), 'reason' => $ok ? null : 'not_valid', 'raw' => ['status' => $input['status'] ?? null]];
            }

            public function moneyAccount(int $gatewayId): ?array
            {
                return null;
            }
        });
    }

    public function test_a_deposit_paid_after_the_hold_ran_out_is_kept_shown_at_the_desk_and_confirms_on_the_next_ipn(): void
    {
        [$booking, $token] = $this->bookAndProve('01719800031');
        $try = $this->startTry($token);

        // the hold ran out before the money came
        SlotHold::query()->update(['expires_at' => now()->utc()->subMinute()]);
        $paid = ['tran_id' => $try->tran_id, 'status' => 'VALID', 'val_id' => 'V-31', 'amount' => '200.00', 'currency' => 'BDT'];
        $this->post(route('api.beauty.pay.ipn', $try->tran_id), $paid)->assertOk();

        $this->assertSame(WebPayment::PAID, $try->fresh()?->status, 'the money is kept');
        $this->assertSame('200.0000', (string) $booking->fresh()?->deposit_paid);
        $this->assertSame('requested', $booking->fresh()?->state, 'not confirmed: the time may be someone else\'s');
        $this->assertSame(PayLinks::HOLD_LAPSED, $try->fresh()?->confirm_failed_reason, 'why is written on the paid try');
        $this->assertSame(PayLinks::HOLD_LAPSED, app(PayLinks::class)->confirmTrouble((int) $booking->id));

        // the desk's day list says so
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->get(route('beauty.today', ['day' => $this->day->toDateString()]))->assertOk()
            ->assertSee('data-deposit-not-confirmed="'.$booking->id.'"', false)->assertSee(__('beauty::pay.desk.hold_lapsed'));

        // the time is free again (staff kept it); the gateway sends the IPN again: confirmed once, the reason clears
        SlotHold::query()->update(['expires_at' => now()->utc()->addMinutes(30)]);
        $this->post(route('api.beauty.pay.ipn', $try->tran_id), $paid)->assertOk();
        $this->post(route('api.beauty.pay.ipn', $try->tran_id), $paid)->assertOk();

        $this->assertSame('confirmed', $booking->fresh()?->state);
        $this->assertNull($try->fresh()?->confirm_failed_reason);
        $this->assertNull(app(PayLinks::class)->confirmTrouble((int) $booking->id));
        $this->assertSame('200.0000', (string) $booking->fresh()?->deposit_paid, 'still counted once');
        $this->assertSame(1, WebPayment::query()->where('status', WebPayment::PAID)->count());
    }

    public function test_a_deposit_paid_after_another_guest_took_the_lapsed_time_says_so_and_never_confirms(): void
    {
        [$first, $token] = $this->bookAndProve('01719800034');
        $try = $this->startTry($token);

        // the hold ran out, and another guest booked the same time (the engine swept the lapsed cells)
        SlotHold::query()->update(['expires_at' => now()->utc()->subMinute()]);
        [$second] = $this->bookAndProve('01719800035');
        $this->assertSame($first->getRawOriginal('starts_at'), $second->getRawOriginal('starts_at'), 'the lapsed time was offered and taken again');
        $this->assertFalse(SlotHold::query()->whereIn('appointment_line_id', AppointmentLine::query()->where('appointment_id', $first->id)->select('id'))->exists(), 'the old cells are gone');

        $paid = ['tran_id' => $try->tran_id, 'status' => 'VALID', 'val_id' => 'V-34', 'amount' => '200.00', 'currency' => 'BDT'];
        $this->post(route('api.beauty.pay.ipn', $try->tran_id), $paid)->assertOk();
        $this->post(route('api.beauty.pay.ipn', $try->tran_id), $paid)->assertOk();

        $this->assertSame(WebPayment::PAID, $try->fresh()?->status, 'the money is kept for staff to refund');
        $this->assertSame('requested', $first->fresh()?->state, 'never confirmed onto a taken chair');
        $this->assertSame(PayLinks::HOLD_LAPSED, $try->fresh()?->confirm_failed_reason, 'the desk is told the time went, not a raw error');
        $this->assertSame('requested', $second->fresh()?->state, 'the new guest keeps the time');
    }

    public function test_a_paid_answer_without_a_gateway_number_is_not_a_duplicate_of_another_try(): void
    {
        // a failed try keeps no gateway number (null) - a later paid try without one must not match it
        [$booking, $token] = $this->bookAndProve('01719800032');
        $failed = $this->startTry($token);
        $this->post(route('api.beauty.pay.ipn', $failed->tran_id), ['status' => 'VALID', 'val_id' => 'NONE', 'amount' => '150.00', 'currency' => 'BDT'])->assertOk();
        $this->assertSame(WebPayment::FAILED, $failed->fresh()?->status);
        $this->assertNull($failed->fresh()?->gateway_ref);

        $try = $this->startTry($token);
        $this->post(route('api.beauty.pay.ipn', $try->tran_id), ['status' => 'VALID', 'val_id' => 'NONE', 'amount' => '200.00', 'currency' => 'BDT'])->assertOk();
        $this->assertSame(WebPayment::PAID, $try->fresh()?->status, 'real money: not "duplicate_gateway_ref"');
        // the only note is the books one (this fake gateway names no money account), never a duplicate
        $this->assertSame('books: '.__('beauty::pay.refuse.no_money_account'), $try->fresh()?->failed_reason);
        $this->assertSame('confirmed', $booking->fresh()?->state);

        // an empty number is kept as none, and a second booking paid the same way is not a duplicate either
        [$other, $otherToken] = $this->bookAndProve('01719800033');
        $second = $this->startTry($otherToken);
        $this->post(route('api.beauty.pay.ipn', $second->tran_id), ['status' => 'VALID', 'val_id' => 'EMPTY', 'amount' => '200.00', 'currency' => 'BDT'])->assertOk();
        $this->assertSame(WebPayment::PAID, $second->fresh()?->status);
        $this->assertNull($second->fresh()?->gateway_ref);
        $this->assertSame('confirmed', $other->fresh()?->state);
    }

    /** @return array{0: Appointment, 1: string} the booking and its deposit link token */
    private function bookAndProve(string $phone): array
    {
        $this->flushSession();
        $html = (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))->assertOk()->getContent();
        $this->assertGreaterThan(0, (int) preg_match_all('/name="starts" value="([^"]+)"/', $html, $m));
        // a different time for every booking: the last offered one
        $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => '', 'starts' => html_entity_decode(end($m[1])), 'name' => 'Sadia', 'phone' => $phone, 'policy' => '1',
        ])->assertRedirect();
        $booking = Appointment::query()->latest('id')->firstOrFail();
        $page = route('beauty.public.book.booking', ['glow', $this->branch->public_id, $booking->public_id]);

        $body = (string) SmsOutbox::query()->where('source', 'beauty_booking_code')->where('source_id', $booking->id)->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $c));
        $this->post($page, ['code' => $c[1]])->assertRedirect($page);
        $this->assertSame('requested', $booking->fresh()?->state, 'a deposit is owed');

        $html = (string) $this->get($page)->assertOk()->getContent();
        $this->assertSame(1, preg_match('#/book-pay/([A-Za-z0-9]{40})#', $html, $t), 'the pay link is on the booking page');

        return [$booking->fresh() ?? $booking, $t[1]];
    }

    private function startTry(string $token): WebPayment
    {
        $before = (int) WebPayment::query()->max('id');
        $this->post(route('beauty.public.pay.start', $token), ['gateway' => 7])->assertRedirect();

        return WebPayment::query()->where('id', '>', $before)->firstOrFail();
    }
}
