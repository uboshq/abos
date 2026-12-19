<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\PrepaidSale;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Beauty\Models\WebOrder;
use App\Modules\Beauty\Models\WebPayment;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\Tax;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty digital D5: a signed-in customer buys a package (or loads the wallet) on the brand's site. The price is the Prepaid
 * engine's quote (net + VAT = total, VAT on the sale day - CRM's commission counts it so); the order and its pay link carry
 * that total; only the verified payment issues it, once, through PrepaidEngine::issue() with the order as source
 * (bw_web_order) and its own key. A wallet load has no VAT. A price changed between order and payment issues nothing:
 * the order stays paid with the reason for staff. The gateway is a Core contract - faked here.
 */
final class ACustomerBuysAPackageOnlineAndTheVatIsTakenOnTheSaleDayTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Service $cut;

    private CarbonImmutable $day;

    private PackagePlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30]);
        $product = Product::query()->create(['code' => 'BW-CUT-WEB', 'name_en' => 'Hair cut WEB', 'is_service' => true, 'sale_price' => '1000',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000',
            'online_bookable' => true, 'product_id' => $product->id]);
        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '13:00']);

        $vat = Tax::query()->where('kind', 'vat')->where('rate', '>', 0)->orderBy('id')->firstOrFail();
        $this->plan = PackagePlan::query()->create(['name_en' => 'Cut x5 WEB', 'price' => '4000', 'lines' => [(string) $this->cut->id => 5],
            'validity_days' => 180, 'vat_rate_id' => $vat->id, 'is_active' => true]);
        PackagePlan::query()->create(['name_en' => 'Old plan WEB', 'price' => '100', 'lines' => [(string) $this->cut->id => 1], 'is_active' => false]);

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

    public function test_a_package_is_priced_with_vat_paid_and_issued_once_through_the_engine(): void
    {
        $customerId = (int) $this->signIn('01719800041');
        $quote = app(PrepaidEngine::class)->quote(Holding::PACKAGE, (int) $this->plan->id, (int) $this->branch->id);
        $this->assertSame(1, bccomp($quote['vat'], '0', 4), 'the plan carries VAT');

        $this->get(route('beauty.public.me.shop', 'glow'))->assertOk()
            ->assertSee('data-plan="package:'.$this->plan->public_id.'"', false)
            ->assertDontSee('Old plan WEB')
            ->assertSee('data-wallet-amount="1000"', false);

        // an inactive or unknown plan is not sold
        $this->post(route('beauty.public.me.shop.buy', 'glow'), ['kind' => 'package', 'plan' => '00000000-0000-4000-8000-000000000000',
            'branch' => $this->branch->public_id])->assertSessionHasErrors('plan');
        $this->assertSame(0, WebOrder::query()->count());

        $response = $this->post(route('beauty.public.me.shop.buy', 'glow'), ['kind' => 'package', 'plan' => $this->plan->public_id, 'branch' => $this->branch->public_id]);
        $order = WebOrder::query()->sole();
        $this->assertSame(Holding::PACKAGE, $order->kind);
        $this->assertSame((int) $this->plan->id, (int) $order->plan_id);
        $this->assertSame(bcadd($quote['net'], '0', 4), (string) $order->net);
        $this->assertSame(bcadd($quote['vat'], '0', 4), (string) $order->vat, 'VAT is taken at the sale');
        $this->assertSame(bcadd($quote['total'], '0', 4), (string) $order->total);
        $this->assertSame(bcadd($quote['total'], '0', 4), (string) PayLink::query()->sole()->amount, 'the link asks the total with VAT');

        $this->assertSame(1, preg_match('#/book-pay/([A-Za-z0-9]{40})$#', (string) $response->headers->get('Location'), $m));
        $this->get(route('beauty.public.pay', $m[1]))->assertOk()->assertSee('data-order-label', false)->assertSee('data-order-vat', false);

        $try = $this->startTry($m[1]);
        $paid = ['tran_id' => $try->tran_id, 'status' => 'VALID', 'val_id' => 'NG-1', 'amount' => bcadd($quote['total'], '0', 2), 'currency' => 'BDT'];
        $this->post(route('api.beauty.pay.ipn', $try->tran_id), $paid)->assertOk();
        $this->post(route('api.beauty.pay.ipn', $try->tran_id), $paid)->assertOk();
        $this->get(route('api.beauty.pay.return', $try->tran_id).'?'.http_build_query($paid))->assertRedirect();

        $order = $order->fresh();
        $this->assertSame(WebOrder::FULFILLED, $order?->state, (string) $order?->failed_reason);
        $package = Package::query()->where('customer_id', $customerId)->sole();
        $this->assertSame((int) $package->id, (int) $order?->holding_id);
        $this->assertSame(5, (int) $package->units_left);

        $sale = PrepaidSale::query()->sole();
        $this->assertSame('bw_web_order', $sale->source_type);
        $this->assertSame((int) $order?->id, (int) $sale->source_id);
        $this->assertSame(bcadd($quote['vat'], '0', 2), bcadd((string) $sale->vat, '0', 2), 'the engine booked the same VAT');
        $this->assertNotNull($sale->voucher_id);

        $this->assertSame(0, SmsOutbox::query()->where('source', 'beauty_web_gift_card')->count());
        $this->get(route('beauty.public.me', 'glow'))->assertOk()->assertSee('data-holding="package"', false);
    }

    public function test_a_wallet_load_has_no_vat_and_a_changed_price_issues_nothing(): void
    {
        $customerId = (int) $this->signIn('01719800042');

        // an amount not offered is refused
        $this->post(route('beauty.public.me.shop.buy', 'glow'), ['kind' => 'wallet', 'amount' => '777', 'branch' => $this->branch->public_id])->assertSessionHasErrors('amount');

        $this->post(route('beauty.public.me.shop.buy', 'glow'), ['kind' => 'wallet', 'amount' => '2000', 'branch' => $this->branch->public_id])->assertRedirect();
        $wallet = WebOrder::query()->sole();
        $this->assertSame('0.0000', (string) $wallet->vat, 'a wallet load is multi-purpose store credit: no VAT at load');
        $this->assertSame('2000.0000', (string) $wallet->total);
        $this->pay($wallet, '2000.00', 'NG-W');
        $this->assertSame(WebOrder::FULFILLED, $wallet->fresh()?->state, (string) $wallet->fresh()?->failed_reason);
        $this->assertSame('bw_web_order', PrepaidSale::query()->sole()->source_type);

        // the plan's price changes after the order: the payment counts, nothing is issued, the reason stays for staff
        $this->post(route('beauty.public.me.shop.buy', 'glow'), ['kind' => 'package', 'plan' => $this->plan->public_id, 'branch' => $this->branch->public_id])->assertRedirect();
        $order = WebOrder::query()->where('kind', Holding::PACKAGE)->sole();
        $this->plan->update(['price' => '4500']);
        $this->pay($order, bcadd((string) $order->total, '0', 2), 'NG-P');

        $order = $order->fresh();
        $this->assertSame(WebOrder::PAID, $order?->state);
        $this->assertSame('prepaid: price_changed', $order?->failed_reason);
        $this->assertNull($order?->holding_id);
        $this->assertSame(0, Package::query()->where('customer_id', $customerId)->count());
        $this->assertSame(1, PrepaidSale::query()->count(), 'only the wallet sale');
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

    private function pay(WebOrder $order, string $amount, string $ref): void
    {
        $link = PayLink::query()->where('web_order_id', $order->id)->sole();
        $before = (int) WebPayment::query()->max('id');
        // the token is shown once; the try is started the way the pay page does, by the service
        $try = app(\App\Modules\Beauty\Services\Digital\PayLinks::class);
        $redirect = $try->start($link, 7, ['success' => 'https://x.test', 'fail' => 'https://x.test', 'cancel' => 'https://x.test', 'ipn' => 'https://x.test']);
        $payment = WebPayment::query()->where('id', '>', $before)->firstOrFail();
        $this->assertSame('https://gateway.test/pay/'.$payment->tran_id, $redirect);
        $this->post(route('api.beauty.pay.ipn', $payment->tran_id), ['tran_id' => $payment->tran_id, 'status' => 'VALID', 'val_id' => $ref, 'amount' => $amount, 'currency' => 'BDT'])->assertOk();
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
