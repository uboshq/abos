<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\MembershipRenewal;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\WebOrder;
use App\Modules\Beauty\Models\WebPayment;
use App\Modules\Beauty\Services\Digital\PayLinks;
use App\Modules\Beauty\Services\MembershipRenewals;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ সদস্যপদের নবায়ন ([[MembershipRenewals]], CO ১৯ ডিসেম্বর ২০২৬):
 * - ডিফল্ট বন্ধ; চালু হলে মেয়াদের X দিন আগে ওয়েব-অর্ডার + পে-লিংক (purpose `membership`) + SMS — এক মেয়াদে একবার;
 * - টাকা এলে ইঞ্জিনের issue() দিয়ে পরের মেয়াদ, পুরোনোটার পরের দিন থেকে; দুটো IPN-এও একটাই;
 * - না এলে মেয়াদ শেষে থামে, grace-এ লিংক চলে (তখন দিলে আজ থেকে), grace-এর পরে নবায়ন বন্ধ আর লিংক বাতিল;
 * - ডেস্কের তালিকা: বাকি, grace-এ, থেমে গেছে; অনলাইনে টাকা নেওয়ার পথ না থাকলে কিছুই লেখা হয় না; নিজের চাবি।
 */
final class AMembershipIsRenewedByLinkOrStopsAfterItsGraceTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private User $owner;

    private MembershipPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('beauty.enabled', true);
        $this->plan = MembershipPlan::query()->create(['name_en' => 'Glow Monthly RNW', 'period' => 'month', 'price' => '1500', 'is_active' => true]);
    }

    private function gateway(): void
    {
        $this->app->instance(OnlinePaymentGateways::class, new class implements OnlinePaymentGateways
        {
            public function choices(): array
            {
                return [['id' => 7, 'gateway' => 'nagad']];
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

    private function member(string $phone, string $name, int $endsInDays): Membership
    {
        $customer = Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), $phone, $name, $this->branch));
        $id = app(PrepaidEngine::class)->issue(Holding::MEMBERSHIP, (int) $this->plan->id, (int) $customer->id, $this->branch, '1500', 'test_desk', (int) $customer->id, 'rnw:'.$phone);
        Membership::query()->whereKey($id)->update(['ends_on' => CarbonImmutable::today()->addDays($endsInDays)->toDateString()]);

        return Membership::query()->findOrFail($id);
    }

    private function pay(MembershipRenewal $renewal, string $ref): WebPayment
    {
        $link = PayLink::query()->findOrFail($renewal->pay_link_id);
        $slot = 'https://salon.test/'.PayLinks::TRAN_SLOT;
        app(PayLinks::class)->start($link, 7, ['success' => $slot, 'fail' => $slot, 'cancel' => $slot, 'ipn' => $slot]);
        $try = WebPayment::query()->where('pay_link_id', $link->id)->latest('id')->firstOrFail();
        $paid = ['status' => 'VALID', 'val_id' => $ref, 'amount' => bcadd((string) $link->amount, '0', 2), 'currency' => (string) $link->currency];
        app(PayLinks::class)->complete($try, $paid);
        app(PayLinks::class)->complete($try->fresh(), $paid);

        return $try->fresh();
    }

    public function test_a_paid_link_starts_the_next_period_the_day_after_the_old_one_once(): void
    {
        $this->gateway();
        $old = $this->member('01719000611', 'Lima RNW', 5);
        $renewals = app(MembershipRenewals::class);

        $this->assertSame(['asked' => 0, 'lapsed' => 0], $renewals->run(), 'off by default — no SMS');
        $this->assertSame(0, SmsOutbox::query()->where('source', 'beauty_renewal')->count());

        app(SettingsService::class)->set('beauty.renewal.on', true);
        $this->assertSame(['asked' => 1, 'lapsed' => 0], $renewals->run());
        $this->assertSame(['asked' => 0, 'lapsed' => 0], $renewals->run(), 'once per period');

        $renewal = MembershipRenewal::query()->sole();
        $link = PayLink::query()->findOrFail($renewal->pay_link_id);
        $this->assertSame(PayLink::MEMBERSHIP, $link->purpose);
        $this->assertSame('1500.0000', (string) $link->amount);
        $this->assertSame(CarbonImmutable::today()->addDays(5 + 7)->toDateString(), $link->expires_at?->toDateString(), 'open through the grace days');
        $order = WebOrder::query()->findOrFail($renewal->web_order_id);
        $this->assertSame(WebOrder::MEMBERSHIP, $order->kind);
        $sms = (string) SmsOutbox::query()->where('source', 'beauty_renewal')->sole()->body;
        $this->assertSame(1, preg_match('#/([A-Za-z0-9]{40})$#', $sms), 'the SMS carries the pay link');

        $this->get(route('beauty.renewal.index'))->assertOk()->assertSee('data-renewal-row="'.$old->public_id.'"', false);

        $this->pay($renewal, 'NG-RNW-1');
        $next = Membership::query()->where('customer_id', $old->customer_id)->whereKeyNot($old->id)->sole();
        $this->assertSame(CarbonImmutable::today()->addDays(6)->toDateString(), $next->starts_on->toDateString(), 'starts the day after the old one');
        $this->assertSame(CarbonImmutable::today()->addDays(6)->addMonthsNoOverflow(1)->subDay()->toDateString(), $next->ends_on->toDateString());
        $renewal->refresh();
        $this->assertSame(MembershipRenewal::RENEWED, $renewal->state);
        $this->assertSame((int) $next->id, (int) $renewal->renewed_membership_id);
        $this->assertSame(2, Membership::query()->where('customer_id', $old->customer_id)->count(), 'two IPNs — one new period');

        $this->get(route('beauty.renewal.index'))->assertOk()->assertDontSee('data-renewal-row="'.$old->public_id.'"', false);
    }

    public function test_unpaid_it_stops_at_the_end_the_link_works_in_grace_and_then_it_is_closed(): void
    {
        $this->gateway();
        app(SettingsService::class)->set('beauty.renewal.on', true);
        $a = $this->member('01719000621', 'Asha RNW', 2);
        $b = $this->member('01719000622', 'Bina RNW', 2);
        $renewals = app(MembershipRenewals::class);
        $this->assertSame(['asked' => 2, 'lapsed' => 0], $renewals->run());

        // ⓘ মেয়াদ শেষের ৩ দিন পরে — রাতের ঘড়ি থামিয়েছে, দুজনেই grace-এ
        $this->travel(5)->days();
        app(PrepaidEngine::class)->expire();
        $this->assertSame('expired', $a->fresh()->state, 'the membership stops at its end');
        $grace = collect($renewals->desk(MembershipRenewals::GRACE, CarbonImmutable::today()))->pluck('public_id');
        $this->assertEqualsCanonicalizing([$a->public_id, $b->public_id], $grace->all());

        // ⓘ grace-এ দিলে আজ থেকে নতুন মেয়াদ
        $this->pay(MembershipRenewal::query()->where('membership_id', $a->id)->sole(), 'NG-RNW-2');
        $renewed = Membership::query()->where('customer_id', $a->customer_id)->whereKeyNot($a->id)->sole();
        $this->assertSame(CarbonImmutable::today()->toDateString(), $renewed->starts_on->toDateString());
        $this->assertSame([$b->public_id], collect($renewals->desk(MembershipRenewals::GRACE, CarbonImmutable::today()))->pluck('public_id')->all());

        // ⓘ grace (৭ দিন) পেরোলে নবায়ন বন্ধ, লিংক বাতিল
        $this->travel(6)->days();
        $this->assertSame(['asked' => 0, 'lapsed' => 1], $renewals->run());
        $closed = MembershipRenewal::query()->where('membership_id', $b->id)->sole();
        $this->assertSame(MembershipRenewal::LAPSED, $closed->state);
        $this->assertNotNull(PayLink::query()->findOrFail($closed->pay_link_id)->cancelled_at);
        $this->assertFalse(PayLink::query()->findOrFail($closed->pay_link_id)->isOpen());
        $this->get(route('beauty.renewal.index', ['tab' => MembershipRenewals::STOPPED]))->assertOk()
            ->assertSee('data-renewal-row="'.$b->public_id.'"', false)
            ->assertDontSee('data-renewal-row="'.$a->public_id.'"', false);
        $this->get(route('beauty.renewal.index', ['tab' => MembershipRenewals::STOPPED, 'export' => 'csv']))->assertOk();
    }

    public function test_the_desk_can_send_one_link_and_nothing_is_written_without_an_online_gateway(): void
    {
        $m = $this->member('01719000631', 'Dina RNW', 4);
        $this->post(route('beauty.renewal.ask', $m->public_id))->assertSessionHas('status', __('beauty::renewal.cannot_ask'));
        $this->assertSame(0, WebOrder::query()->count());
        $this->assertSame(0, MembershipRenewal::query()->count());

        $this->gateway();
        $this->post(route('beauty.renewal.ask', $m->public_id))->assertSessionHas('status', __('beauty::renewal.asked'));
        $this->post(route('beauty.renewal.ask', $m->public_id))->assertSessionHas('status', __('beauty::renewal.asked'));
        $this->assertSame(1, MembershipRenewal::query()->count(), 'a second press sends nothing new');
        $this->assertSame(1, SmsOutbox::query()->where('source', 'beauty_renewal')->count());
    }

    public function test_the_renewal_desk_needs_its_own_key(): void
    {
        $m = $this->member('01719000641', 'Mou RNW', 4);
        $company = (int) CompanyContext::id();
        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        foreach (['beauty.view', 'beauty.membership.view', 'beauty.membership.renewals'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['beauty.view', 'beauty.membership.view']);

        $this->actingAs($clerk)->get(route('beauty.renewal.index'))->assertForbidden();
        $this->actingAs($clerk)->post(route('beauty.renewal.ask', $m->public_id))->assertForbidden();
        $clerk->givePermissionTo('beauty.membership.renewals');
        $this->actingAs($clerk->fresh())->get(route('beauty.renewal.index'))->assertOk();
    }

    /** ⛔ নবায়নের খবর সেবার — বিজ্ঞাপনের সম্মতি লাগে না, কিন্তু গ্রাহক SMS বন্ধ করে থাকলে যায় না (abos-64-এর review ৯) */
    public function test_a_guest_who_stopped_sms_is_not_asked_to_renew(): void
    {
        $this->gateway();
        $member = $this->member('01719000699', 'Stop RNW', 5);
        app(\App\Modules\Beauty\Customers\CustomerProfiles::class)->consent((int) $member->customer_id, 'sms', false, 'reception', $this->branch, $this->owner->id);

        $this->assertNull(app(MembershipRenewals::class)->ask($member, $this->owner->id));
        $this->assertSame(0, SmsOutbox::query()->where('source', 'beauty_renewal')->count());
        $this->assertSame(0, MembershipRenewal::query()->count());
    }

    /**
     * 🔴 Tab2-এর review ১: ডেস্কে নতুন সদস্যপদ বিক্রি হলে খোলা নবায়ন-লিংক বাতিল; তবু (পথে থাকা) টাকা এলে দ্বিতীয় মেয়াদ নয় —
     *   অর্ডারে "ফেরত দিন", ডেস্কের "আটকে আছে" তালিকায়; আর পরে নতুন সদস্যপদ নেওয়া কাউকে নবায়ন চাওয়া হয় না।
     */
    public function test_a_desk_sale_shuts_the_open_link_and_a_late_payment_is_refunded_not_doubled(): void
    {
        $this->gateway();
        app(SettingsService::class)->set('beauty.renewal.on', true);
        $old = $this->member('01719000631', 'Desk RNW', 5);
        Membership::query()->whereKey($old->id)->update(['starts_on' => CarbonImmutable::today()->subDays(25)->toDateString()]);
        $this->assertSame(['asked' => 1, 'lapsed' => 0], app(MembershipRenewals::class)->run());
        $renewal = MembershipRenewal::query()->sole();

        $newer = app(PrepaidEngine::class)->issue(Holding::MEMBERSHIP, (int) $this->plan->id, (int) $old->customer_id, $this->branch, '1500', 'test_desk', 2, 'rnw:desk-again');
        $this->assertNotNull(PayLink::query()->findOrFail($renewal->pay_link_id)->cancelled_at, 'the open renewal link is shut');
        $this->assertTrue(app(MembershipRenewals::class)->replaced($old->fresh()));

        // ⓘ টাকা পথে ছিল — লিংক খোলা ধরে নিয়ে পরখ
        PayLink::query()->whereKey($renewal->pay_link_id)->update(['cancelled_at' => null]);
        $this->pay($renewal, 'VAL-LATE');
        $order = WebOrder::query()->findOrFail($renewal->web_order_id);
        $this->assertSame(MembershipRenewals::REFUND_DUE, $order->failed_reason);
        $this->assertNull($order->fulfilled_at);
        $this->assertSame(2, Membership::query()->where('customer_id', $old->customer_id)->count(), '⛔ no third period');

        $this->get(route('beauty.renewal.index', ['tab' => MembershipRenewals::STUCK]))->assertOk()
            ->assertSee('data-renewal-problem', false)->assertSee(__('beauty::renewal.refund_due'));

        // ⓘ নতুন সদস্যপদের পরে পুরোনোটার নবায়ন চাওয়া হয় না
        $other = $this->member('01719000632', 'Other RNW', 5);
        Membership::query()->whereKey($other->id)->update(['starts_on' => CarbonImmutable::today()->subDays(25)->toDateString()]);
        app(PrepaidEngine::class)->issue(Holding::MEMBERSHIP, (int) $this->plan->id, (int) $other->customer_id, $this->branch, '1500', 'test_desk', 3, 'rnw:other-again');
        $this->assertNull(app(MembershipRenewals::class)->ask($other->fresh(), $this->owner->id));
        $this->assertSame(0, MembershipRenewal::query()->where('membership_id', $other->id)->count());
        $this->assertNotNull($newer);
    }

    /** 🔴 Tab2-এর review ২: মেয়াদ গেছে কিন্তু grace চলছে — তখনও লিংক পাঠানো যায় */
    public function test_a_membership_in_grace_can_still_be_sent_a_link(): void
    {
        $this->gateway();
        $member = $this->member('01719000641', 'Grace RNW', -2);
        app(PrepaidEngine::class)->expire();
        $this->assertSame(MembershipRenewals::EXPIRED, $member->fresh()->state);

        $renewal = app(MembershipRenewals::class)->ask($member->fresh(), $this->owner->id);
        $this->assertNotNull($renewal);
        $this->assertSame(1, SmsOutbox::query()->where('source', 'beauty_renewal')->count());

        $late = $this->member('01719000642', 'Late RNW', -9);
        app(PrepaidEngine::class)->expire();
        $this->assertNull(app(MembershipRenewals::class)->ask($late->fresh(), $this->owner->id), 'past the grace days — no link');
    }

    /** 🟠 Tab2-এর review ৩: গ্রাহক যে দাম দেখে দিলেন সেই দামেই নবায়ন, মাঝে পরিকল্পনার দাম বদলালেও */
    public function test_the_price_the_guest_paid_holds_when_the_plan_price_changes(): void
    {
        $this->gateway();
        $member = $this->member('01719000651', 'Price RNW', 5);
        $renewal = app(MembershipRenewals::class)->ask($member, $this->owner->id);
        $this->plan->update(['price' => '2000']);

        $this->pay($renewal, 'VAL-PRICE');

        $renewal = $renewal->fresh();
        $this->assertSame(MembershipRenewal::RENEWED, $renewal->state);
        $this->assertSame('1500.0000', bcadd((string) Membership::query()->findOrFail($renewal->renewed_membership_id)->price, '0', 4));
        $this->assertNull(WebOrder::query()->findOrFail($renewal->web_order_id)->failed_reason);
    }

    /** 🟠 Tab2-এর review ৪, ৫: লিংকের মেয়াদ শাখার ঘড়িতে; লিংক পাঠানো কেবল নিজের শাখার সদস্যপদে */
    public function test_the_link_ends_on_the_branch_clock_and_only_the_branch_may_send_it(): void
    {
        $this->gateway();
        \App\Modules\Beauty\Models\BranchProfile::query()->updateOrCreate(['branch_id' => $this->branch], ['timezone' => 'America/New_York']);
        $member = $this->member('01719000661', 'Zone RNW', 5);
        $renewal = app(MembershipRenewals::class)->ask($member, $this->owner->id);
        $expected = CarbonImmutable::parse($member->ends_on->addDays(7)->toDateString().' 23:59:59', 'America/New_York')->setTimezone(config('app.timezone'));
        $this->assertSame($expected->format('Y-m-d H:i'), PayLink::query()->findOrFail($renewal->pay_link_id)->expires_at->format('Y-m-d H:i'));

        $away = (int) (\App\Models\Branch::query()->where('company_id', CompanyContext::id())->whereKeyNot($this->branch)->value('id') ?? 0);
        $this->assertGreaterThan(0, $away, 'the demo company has a second branch');
        $there = $this->member('01719000662', 'Away RNW', 5);
        Membership::query()->whereKey($there->id)->update(['sold_branch_id' => $away]);

        $company = CompanyContext::id();
        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        \App\Models\UserDataScope::query()->create(['company_id' => $company, 'user_id' => $clerk->id, 'scope_type' => \App\Models\UserDataScope::BRANCH, 'scope_id' => $this->branch]);
        app(\App\Core\Services\DataScope::class)->forget();
        foreach (['beauty.view', 'beauty.membership.renewals'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['beauty.view', 'beauty.membership.renewals']);

        $this->actingAs($clerk)->post(route('beauty.renewal.ask', $there->public_id))->assertNotFound();
        $this->assertSame(0, MembershipRenewal::query()->where('membership_id', $there->id)->count());
        $this->actingAs($clerk)->get(route('beauty.renewal.index'))->assertOk()->assertDontSee('Away RNW');
    }
}
