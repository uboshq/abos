<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\PaymentStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ D3-২ (17 Dec 2026): নগদ — initialize-এর উত্তর Nagad-এর চাবিতে সই করা না হলে শুরুই নয়; ব্রাউজারের "Success" কিছু নয়,
 *    টাকা কেবল Nagad-এর verify-এর উত্তরে, একবারই। চাবিগুলো পরীক্ষার ভিতরেই বানানো (কোনো আসল চাবি নেই)।
 */
final class NagadPaysOnlyWhenItsOwnServerSaysSoTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private \OpenSSLAsymmetricKey $nagadKey;

    private string $merchantPublic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEB6', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBN', 'name_en' => 'Web Nagad', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bankParent = Account::query()->where('code', StandardChart::BANK)->value('id');
        $bank = Account::query()->where('parent_id', $bankParent)->where('is_group', false)->orderBy('id')->firstOrFail();
        $method = PaymentMethod::query()->create(['code' => 'NAGADW', 'name_en' => 'Nagad web', 'kind' => 'mfs', 'account_id' => $bank->id, 'is_active' => true]);

        $merchant = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $nagad = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($merchant);
        $this->assertNotFalse($nagad);
        openssl_pkey_export($merchant, $merchantPrivate);
        $this->merchantPublic = (string) openssl_pkey_get_details($merchant)['key'];
        $this->nagadKey = $nagad;

        PaymentGateway::query()->create(['gateway' => 'nagad', 'payment_method_id' => $method->id, 'sandbox' => true, 'is_active' => true, 'credentials' => [
            'merchant_id' => '683002007104225',
            'merchant_private_key' => $merchantPrivate,
            'nagad_public_key' => (string) openssl_pkey_get_details($nagad)['key'],
        ]]);
    }

    public function test_the_browser_saying_success_is_nothing_and_verify_pays_once(): void
    {
        Queue::fake();
        $order = $this->order();
        $total = (string) $order->salesOrder?->total;
        $verified = 0;

        Http::fake([
            '*/check-out/initialize/*' => fn () => Http::response($this->sealed(['paymentReferenceId' => 'REF1', 'challenge' => 'abc'])),
            '*/check-out/complete/REF1' => Http::response(['status' => 'Success', 'callBackUrl' => 'https://sandbox-ssl.mynagad.com:10061/check-out/REF1']),
            '*/verify/payment/REF1' => function () use (&$verified, $total) {
                $verified++;

                return Http::response(['status' => 'Success', 'paymentRefId' => 'REF1', 'orderId' => OnlinePayment::query()->latest('id')->value('tran_id'),
                    'merchantId' => '683002007104225', 'amount' => $total, 'issuerPaymentRefNo' => 'NG777']);
            },
        ]);

        $this->post(route('commerce.pay.start', [$order->pay_token, 'nagad']))->assertRedirect('https://sandbox-ssl.mynagad.com:10061/check-out/REF1');
        $payment = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->assertSame('REF1', $payment->session_ref);

        // ⛔ complete-এ অঙ্ক আর মুদ্রা 050 আমাদের সই করা — Nagad-এর চাবিতে খুলে দেখা
        Http::assertSent(function (Sent $sent) use ($total) {
            if (! str_contains($sent->url(), '/check-out/complete/')) {
                return false;
            }
            openssl_private_decrypt((string) base64_decode((string) $sent['sensitiveData']), $json, $this->nagadKey, OPENSSL_PKCS1_PADDING);
            $data = json_decode((string) $json, true);

            return $data['currencyCode'] === '050' && $data['challenge'] === 'abc' && bccomp($data['amount'], $total, 2) === 0;
        });

        // ⛔ অন্য ref — Nagad-কে জিজ্ঞেসও করা হয় না
        $this->get(route('api.commerce.pay.return', $payment->tran_id).'?payment_ref_id=OTHER&status=Success')->assertRedirect();
        $this->assertSame(0, $verified);
        $payment->forceFill(['status' => PaymentStatus::STARTED])->save();

        $this->get(route('api.commerce.pay.return', $payment->tran_id).'?payment_ref_id=REF1&status=Success')->assertRedirect(route('commerce.pay.show', $order->pay_token));
        $this->get(route('api.commerce.pay.return', $payment->tran_id).'?payment_ref_id=REF1&status=Success')->assertRedirect();

        $this->assertSame(1, $verified, 'একবার পাওয়া টাকায় আবার verify');
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()?->status);
        $this->assertSame('NG777', $payment->fresh()?->gateway_ref);
        $this->assertSame('paid', $order->fresh()?->payment_state);
    }

    public function test_an_initialize_answer_not_signed_by_nagad_does_not_start(): void
    {
        $order = $this->order();
        $stranger = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($stranger);

        Http::fake([
            '*/check-out/initialize/*' => fn () => Http::response($this->sealed(['paymentReferenceId' => 'REF2', 'challenge' => 'x'], $stranger)),
            '*/check-out/complete/*' => Http::response(['status' => 'Success', 'callBackUrl' => 'https://evil.example/']),
        ]);

        $this->post(route('commerce.pay.start', [$order->pay_token, 'nagad']))->assertSessionHasErrors('gateway');
        Http::assertNotSent(fn (Sent $sent) => str_contains($sent->url(), '/check-out/complete/'));
    }

    private function order(): OnlineOrder
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Nagad Payer', 'phone' => '01999-333111', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '2'],
        ])->assertSessionHasNoErrors();

        return OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();
    }

    /**
     * ⓘ Nagad-এর মতো উত্তর: আমাদের (বণিকের) খোলা চাবিতে গোপন, Nagad-এর চাবিতে সই।
     *
     * @param  array<string, string>  $data
     * @return array{sensitiveData: string, signature: string}
     */
    private function sealed(array $data, ?\OpenSSLAsymmetricKey $signer = null): array
    {
        $json = (string) json_encode($data);
        openssl_public_encrypt($json, $secret, $this->merchantPublic, OPENSSL_PKCS1_PADDING);
        openssl_sign($json, $signature, $signer ?? $this->nagadKey, OPENSSL_ALGO_SHA256);

        return ['sensitiveData' => base64_encode($secret), 'signature' => base64_encode($signature)];
    }
}
