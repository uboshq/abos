<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\GiftCardIssuer;
use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Beauty\Models\WebOrder;
use App\Modules\Beauty\Models\WebPayment;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty digital D5: a signed-in customer buys a gift card on the brand's site. The amount must be one the company offers;
 * the order gets a pay link (purpose order, the order's total, no booking); only the gateway's verified answer marks it paid,
 * and the card is issued once (return + IPN twice = one card), its code and PIN by SMS to the recipient. No gift card module
 * (POS off) or no gateway = nothing on sale. The gift card module and the gateway are Core contracts - faked here.
 */
final class ACustomerBuysAGiftCardOnlineAndGetsItOnceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Service $cut;

    private CarbonImmutable $day;

    /** @var list<array{id: int, gateway: string}> */
    public static array $choices = [];

    public static bool $giftCards = true;

    /** @var list<array{customer: int, amount: string, expires: ?string}> */
    public static array $issued = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$choices = [['id' => 7, 'gateway' => 'bkash']];
        self::$giftCards = true;
        self::$issued = [];
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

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
                return ACustomerBuysAGiftCardOnlineAndGetsItOnceTest::$choices;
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

        $this->app->instance(GiftCardIssuer::class, new class implements GiftCardIssuer
        {
            public function isAvailable(): bool
            {
                return ACustomerBuysAGiftCardOnlineAndGetsItOnceTest::$giftCards;
            }

            public function fromAdvance(int $customerId, string $amount, ?string $expiresOn, string $note): array
            {
                ACustomerBuysAGiftCardOnlineAndGetsItOnceTest::$issued[] = ['customer' => $customerId, 'amount' => $amount, 'expires' => $expiresOn];

                return ['card_id' => 900 + count(ACustomerBuysAGiftCardOnlineAndGetsItOnceTest::$issued), 'code' => 'GC-TEST-0001', 'pin' => '482915'];
            }
        });
    }

    public function test_a_paid_gift_card_order_is_issued_once_and_its_code_goes_to_the_recipient(): void
    {
        $customerId = (int) $this->signIn('01719800031');

        $this->get(route('beauty.public.me', 'glow'))->assertOk()->assertSee('data-shop-link', false);
        $this->get(route('beauty.public.me.shop', 'glow'))->assertOk()->assertSee('data-gift-card-form', false);

        // an amount the company does not offer is refused; nothing is placed
        $this->post(route('beauty.public.me.shop.gift_card', 'glow'), ['amount' => '1', 'branch' => $this->branch->public_id])->assertSessionHasErrors('amount');
        $this->assertSame(0, WebOrder::query()->count());

        $response = $this->post(route('beauty.public.me.shop.gift_card', 'glow'), [
            'amount' => '2000', 'branch' => $this->branch->public_id, 'recipient_name' => 'Rumi', 'recipient_phone' => '01719800099', 'message' => 'Happy birthday',
        ]);
        $order = WebOrder::query()->sole();
        $this->assertSame(WebOrder::GIFT_CARD, $order->kind);
        $this->assertSame($customerId, (int) $order->customer_id);
        $this->assertSame('2000.0000', (string) $order->total);
        $this->assertSame('0.0000', (string) $order->vat, 'a gift card carries no VAT at sale');
        $this->assertSame(WebOrder::OPEN, $order->state);

        $link = PayLink::query()->sole();
        $this->assertNull($link->appointment_id);
        $this->assertSame((int) $order->id, (int) $link->web_order_id);
        $this->assertSame(PayLink::ORDER, $link->purpose);
        $this->assertSame('2000.0000', (string) $link->amount);
        $location = (string) $response->headers->get('Location');
        $this->assertSame(1, preg_match('#/book-pay/([A-Za-z0-9]{40})$#', $location, $m), 'straight to the pay page');
        $token = $m[1];

        $this->get(route('beauty.public.pay', $token))->assertOk()
            ->assertSee('data-order-label', false)->assertSee('data-pay-amount="2,000.00"', false)->assertSee('data-gateway="bkash"', false);

        // a refused answer: the order waits, nothing issued
        $first = $this->startTry($token);
        $this->post(route('api.beauty.pay.ipn', $first->tran_id), ['status' => 'FAILED'])->assertOk();
        $this->assertSame(WebOrder::OPEN, $order->fresh()?->state);
        $this->assertSame([], self::$issued);

        // paid: IPN twice and the return - one card
        $second = $this->startTry($token);
        $paid = ['tran_id' => $second->tran_id, 'status' => 'VALID', 'val_id' => 'BK-1', 'amount' => '2000.00', 'currency' => 'BDT'];
        $this->post(route('api.beauty.pay.ipn', $second->tran_id), $paid)->assertOk();
        $this->post(route('api.beauty.pay.ipn', $second->tran_id), $paid)->assertOk();
        $this->get(route('api.beauty.pay.return', $second->tran_id).'?'.http_build_query($paid))->assertRedirect(route('beauty.public.pay.done', $second->tran_id));

        $this->assertCount(1, self::$issued, 'issued once');
        $this->assertSame($customerId, self::$issued[0]['customer']);
        $this->assertSame('2000.00', self::$issued[0]['amount']);
        $this->assertNotNull(self::$issued[0]['expires'], 'the default life is 365 days');

        $order = $order->fresh();
        $this->assertSame(WebOrder::FULFILLED, $order?->state);
        $this->assertSame(901, (int) $order?->gift_card_id);
        $this->assertNotNull($order?->paid_at);
        $this->assertNotNull($order?->fulfilled_at);

        $sms = SmsOutbox::query()->where('source', 'beauty_web_gift_card')->where('source_id', $order?->id)->get();
        $this->assertCount(1, $sms);
        $this->assertStringContainsString('01719800099', (string) $sms->first()?->phone);
        $this->assertStringContainsString('GC-TEST-0001', (string) $sms->first()?->body);
        $this->assertStringContainsString('482915', (string) $sms->first()?->body);

        $this->get(route('beauty.public.pay.done', $second->tran_id))->assertOk()->assertSee('data-paid', false)->assertSee('data-order-state="fulfilled"', false);
        $this->get(route('beauty.public.me.shop', 'glow'))->assertOk()->assertSee('data-order="fulfilled"', false);
        $this->post(route('beauty.public.pay.start', $token), ['gateway' => 7])->assertSessionHasErrors('gateway');
    }

    public function test_without_the_gift_card_module_or_a_gateway_nothing_is_on_sale_and_the_shop_needs_the_phone_code(): void
    {
        $this->get(route('beauty.public.me.shop', 'glow'))->assertRedirect(route('beauty.public.me.sign_in', 'glow'));
        $this->post(route('beauty.public.me.shop.gift_card', 'glow'), ['amount' => '2000', 'branch' => $this->branch->public_id])
            ->assertRedirect(route('beauty.public.me.sign_in', 'glow'));

        $this->signIn('01719800032');

        self::$giftCards = false;
        $this->get(route('beauty.public.me.shop', 'glow'))->assertOk()->assertDontSee('data-gift-card-form', false);
        $this->post(route('beauty.public.me.shop.gift_card', 'glow'), ['amount' => '2000', 'branch' => $this->branch->public_id])->assertNotFound();

        self::$giftCards = true;
        self::$choices = [];
        $this->get(route('beauty.public.me.shop', 'glow'))->assertOk()->assertSee('data-shop-closed', false);
        $this->post(route('beauty.public.me.shop.gift_card', 'glow'), ['amount' => '2000', 'branch' => $this->branch->public_id])->assertNotFound();

        // another brand's (or no) branch is not found
        self::$choices = [['id' => 7, 'gateway' => 'bkash']];
        $this->post(route('beauty.public.me.shop.gift_card', 'glow'), ['amount' => '2000', 'branch' => '00000000-0000-4000-8000-000000000000'])->assertNotFound();
        $this->assertSame(0, WebOrder::query()->count());
        $this->assertSame([], self::$issued);
    }

    /** A booking proved by its phone code signs the customer into the portal (D4); returns the customer's id */
    private function signIn(string $phone): ?int
    {
        $html = (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="starts" value="([^"]+)"/', $html, $m));
        $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => '', 'starts' => html_entity_decode($m[1]), 'name' => 'Sadia', 'phone' => $phone, 'policy' => '1',
        ])->assertRedirect();
        $booking = Appointment::query()->latest('id')->firstOrFail();
        $body = (string) SmsOutbox::query()->where('source', 'beauty_booking_code')->where('source_id', $booking->id)->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $c));
        $this->post(route('beauty.public.book.prove', ['glow', $this->branch->public_id, $booking->public_id]), ['code' => $c[1]]);

        return $booking->fresh()?->customer_id;
    }

    private function startTry(string $token): WebPayment
    {
        $before = (int) WebPayment::query()->max('id');
        $response = $this->post(route('beauty.public.pay.start', $token), ['gateway' => 7]);
        $try = WebPayment::query()->where('id', '>', $before)->firstOrFail();
        $response->assertRedirect('https://gateway.test/pay/'.$try->tran_id);

        return $try;
    }
}
