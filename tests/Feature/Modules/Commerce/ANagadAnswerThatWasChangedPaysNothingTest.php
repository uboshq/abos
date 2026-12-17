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
 * D3-২ · নগদ: Nagad-এর উত্তর বদলানো হলে টাকা জমা হয় না।
 *
 * ⛔ এই ফাইল NagadPaysOnlyWhenItsOwnServerSaysSoTest-এর বাইরের তিনটে কিনারা দেখে:
 *   ক) verify-এর উত্তরে অঙ্ক বদলানো (বেশি বা কম) → পাওয়া নয়;
 *   খ) অন্য মার্চেন্টের উত্তর → পাওয়া নয়;
 *   গ) initialize-এর উত্তরে Nagad-এর চাবির আসল সই, কিন্তু অন্য কথার ওপর (গোপন অংশ বদলানো) → শুরুই হয় না।
 */
final class ANagadAnswerThatWasChangedPaysNothingTest extends TestCase
{
    use RefreshDatabase;

    private const MERCHANT = '683002007104225';

    private Storefront $shop;

    private Product $tea;

    private \OpenSSLAsymmetricKey $nagadKey;

    private string $merchantPublic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEB8', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBT', 'name_en' => 'Web Tamper', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bankParent = Account::query()->where('code', StandardChart::BANK)->value('id');
        $bank = Account::query()->where('parent_id', $bankParent)->where('is_group', false)->orderBy('id')->firstOrFail();
        $method = PaymentMethod::query()->create(['code' => 'NAGADT', 'name_en' => 'Nagad web', 'kind' => 'mfs', 'account_id' => $bank->id, 'is_active' => true]);

        $merchant = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $nagad = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($merchant);
        $this->assertNotFalse($nagad);
        openssl_pkey_export($merchant, $merchantPrivate);
        $this->merchantPublic = (string) openssl_pkey_get_details($merchant)['key'];
        $this->nagadKey = $nagad;

        PaymentGateway::query()->create(['gateway' => 'nagad', 'payment_method_id' => $method->id, 'sandbox' => true, 'is_active' => true, 'credentials' => [
            'merchant_id' => self::MERCHANT,
            'merchant_private_key' => $merchantPrivate,
            'nagad_public_key' => (string) openssl_pkey_get_details($nagad)['key'],
        ]]);
    }

    public function test_a_higher_amount_in_the_answer_pays_nothing(): void
    {
        $this->assertAnswerPaysNothing(fn (string $total) => ['amount' => bcadd($total, '100', 2)]);
    }

    public function test_a_lower_amount_in_the_answer_pays_nothing(): void
    {
        $this->assertAnswerPaysNothing(fn (string $total) => ['amount' => bcsub($total, '1', 2)]);
    }

    public function test_an_answer_for_another_merchant_pays_nothing(): void
    {
        $this->assertAnswerPaysNothing(fn () => ['merchantId' => '683002000000001']);
    }

    public function test_a_success_without_nagads_own_reference_pays_nothing(): void
    {
        $this->assertAnswerPaysNothing(fn () => ['issuerPaymentRefNo' => '']);
    }

    public function test_a_true_signature_over_other_words_does_not_start(): void
    {
        $order = $this->order();
        Http::fake([
            // ⛔ সই আসল Nagad-চাবির, কিন্তু সই করা কথা আর গোপনে পাঠানো কথা আলাদা — ref বদলে দেওয়া
            '*/check-out/initialize/*' => fn () => Http::response($this->sealedApart(
                ['paymentReferenceId' => 'REF-REAL', 'challenge' => 'abc'],
                ['paymentReferenceId' => 'REF-SWAPPED', 'challenge' => 'abc'],
            )),
            '*/check-out/complete/*' => Http::response(['status' => 'Success', 'callBackUrl' => 'https://evil.example/']),
        ]);

        $this->post(route('commerce.pay.start', [$order->pay_token, 'nagad']))->assertSessionHasErrors('gateway');

        Http::assertNotSent(fn (Sent $sent) => str_contains($sent->url(), '/check-out/complete/'));
        $this->assertSame(0, OnlinePayment::query()->where('session_ref', 'REF-SWAPPED')->count(), 'বদলানো ref পেমেন্টে বসে গেল');
    }

    /**
     * Nagad-এর verify-এর উত্তরে একটা কিছু বদলে দিয়ে ফেরার পথ চালায় — পেমেন্ট পাওয়া হবে না, অর্ডারও "paid" নয়।
     *
     * @param  callable(string): array<string, string>  $change
     */
    private function assertAnswerPaysNothing(callable $change): void
    {
        $order = $this->order();
        $total = (string) $order->salesOrder?->total;
        $verified = 0;

        Http::fake([
            '*/check-out/initialize/*' => fn () => Http::response($this->sealed(['paymentReferenceId' => 'REF9', 'challenge' => 'abc'])),
            '*/check-out/complete/REF9' => Http::response(['status' => 'Success', 'callBackUrl' => 'https://sandbox-ssl.mynagad.com:10061/check-out/REF9']),
            '*/verify/payment/REF9' => function () use (&$verified, $total, $change) {
                $verified++;

                return Http::response(array_merge([
                    'status' => 'Success', 'paymentRefId' => 'REF9', 'orderId' => OnlinePayment::query()->latest('id')->value('tran_id'),
                    'merchantId' => self::MERCHANT, 'amount' => $total, 'issuerPaymentRefNo' => 'NG901',
                ], $change($total)));
            },
        ]);

        $this->post(route('commerce.pay.start', [$order->pay_token, 'nagad']))->assertRedirect();
        $payment = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->assertSame('REF9', $payment->session_ref);
        $payment->forceFill(['status' => PaymentStatus::STARTED])->save();

        $this->get(route('api.commerce.pay.return', $payment->tran_id).'?payment_ref_id=REF9&status=Success')->assertRedirect();

        $this->assertSame(1, $verified, 'Nagad-কে জিজ্ঞেসই করা হলো না — দৃশ্যটা বানানো যায়নি');
        $this->assertNotSame(PaymentStatus::PAID, $payment->fresh()?->status, '⛔ বদলানো উত্তরে টাকা পাওয়া ধরা হলো');
        $this->assertNull($payment->fresh()?->receipt_voucher_id, '⛔ বদলানো উত্তরে খাতায় টাকা উঠল');
        $this->assertNotSame('paid', $order->fresh()?->payment_state, '⛔ বদলানো উত্তরে অর্ডার পরিশোধিত');
    }

    private function order(): OnlineOrder
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Nagad Tamper', 'phone' => '01999-333222', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '2'],
        ])->assertSessionHasNoErrors();

        return OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();
    }

    /**
     * Nagad-এর মতো উত্তর: আমাদের চাবিতে গোপন, Nagad-এর চাবিতে সই।
     *
     * @param  array<string, string>  $data
     * @return array{sensitiveData: string, signature: string}
     */
    private function sealed(array $data): array
    {
        return $this->sealedApart($data, $data);
    }

    /**
     * @param  array<string, string>  $signed  যে কথায় সই
     * @param  array<string, string>  $sent  যে কথা গোপনে পাঠানো
     * @return array{sensitiveData: string, signature: string}
     */
    private function sealedApart(array $signed, array $sent): array
    {
        openssl_public_encrypt((string) json_encode($sent), $secret, $this->merchantPublic, OPENSSL_PKCS1_PADDING);
        openssl_sign((string) json_encode($signed), $signature, $this->nagadKey, OPENSSL_ALGO_SHA256);

        return ['sensitiveData' => base64_encode($secret), 'signature' => base64_encode($signature)];
    }
}
