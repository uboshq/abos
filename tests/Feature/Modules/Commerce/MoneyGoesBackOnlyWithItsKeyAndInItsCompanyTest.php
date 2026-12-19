<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OnlineRefund;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Support\PaymentStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * D3-২ · টাকা ফেরত: পাওয়ার বেশি নয়, চাবি ছাড়া নয়, অন্য কোম্পানির নয়।
 *
 * ⛔ MoneyTakenOnlineGoesBackOnlyOnceAndThroughTheBooksTest-এর বাইরের কিনারা:
 *   ক) আংশিক ফেরতের পরে বাকির চেয়ে এক পয়সা বেশি → না, খাতা আর অঙ্ক অটুট;
 *   খ) কমার্সের সব চাবি আছে, শুধু commerce.payment.refund নেই → 403; চাবি দিলে চলে (একই মানুষ);
 *   গ) অন্য কোম্পানির পেমেন্ট → খোলেই না, কিছু লেখা হয় না।
 */
final class MoneyGoesBackOnlyWithItsKeyAndInItsCompanyTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEB9', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBK', 'name_en' => 'Web Keys', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bank = $this->aBankLeaf();
        $method = PaymentMethod::query()->create(['code' => 'WEBKY', 'name_en' => 'Web wallet', 'kind' => 'mfs', 'account_id' => $bank->id, 'is_active' => true]);

        // ⓘ নগদের ফেরত গেটওয়ে করে না — পোর্টালের নম্বর লাগে; তাই এখানে কোনো HTTP নেই
        PaymentGateway::query()->create(['gateway' => 'nagad', 'payment_method_id' => $method->id, 'sandbox' => true, 'is_active' => true,
            'credentials' => ['merchant_id' => 'm', 'merchant_private_key' => 'x', 'nagad_public_key' => 'y']]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_after_a_part_back_one_paisa_more_than_the_rest_is_refused(): void
    {
        $payment = $this->paid();
        $total = (string) $payment->amount;
        $part = bcdiv($total, '3', 2);
        $rest = bcsub($total, $part, 2);

        $this->refund($payment, $part, 'R-1')->assertSessionHasNoErrors();

        $this->refund($payment, bcadd($rest, '0.01', 2), 'R-2')->assertSessionHasErrors('amount');
        $this->assertSame(0, bccomp((string) $payment->fresh()?->refunded_amount, $part, 2), 'ফেরত না হয়েও অঙ্ক বাড়ল');
        $this->assertSame(1, OnlineRefund::query()->count());
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()?->status);

        // ঠিক বাকিটা চলে — পুরো ফেরত, আর মোট ফেরত = পাওয়া টাকা
        $this->refund($payment, $rest, 'R-3')->assertSessionHasNoErrors();
        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()?->status);
        $this->assertSame(0, bccomp((string) OnlineRefund::query()->sum('amount'), $total, 2), 'মোট ফেরত পাওয়া টাকার সমান নয়');
    }

    public function test_zero_or_minus_is_not_a_refund(): void
    {
        $payment = $this->paid();

        $this->refund($payment, '0', 'R-0')->assertSessionHasErrors('amount');
        $this->refund($payment, '-5', 'R-M')->assertSessionHasErrors('amount');
        $this->assertSame(0, OnlineRefund::query()->count());
        $this->assertSame(0, bccomp((string) $payment->fresh()?->refunded_amount, '0', 2));
    }

    public function test_every_commerce_key_but_the_refund_key_is_403_and_the_key_opens_it(): void
    {
        $payment = $this->paid();
        $staff = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $staff->companies()->attach($this->company->id, ['is_active' => true]);

        // ⛔ কমার্সের অন্য সব চাবি — দোকান চালানো, অর্ডার, পেমেন্টের তালিকা — কিন্তু ফেরতের চাবি নয়
        $others = Permission::query()->where('name', 'like', 'commerce.%')->where('name', '!=', 'commerce.payment.refund')->pluck('name')->all();
        $others = array_values(array_unique(array_merge($others, ['commerce.view', 'commerce.order.manage'])));
        CompanyContext::forCompany($this->company->id, fn () => $staff->givePermissionTo(
            array_map(fn (string $name) => Permission::findOrCreate($name, 'web'), $others)));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($staff->fresh());
        $this->refund($payment, '10', 'K-1')->assertForbidden();
        $this->assertSame(0, OnlineRefund::query()->count());
        $this->assertSame(0, bccomp((string) $payment->fresh()?->refunded_amount, '0', 2));

        // ✓ একই মানুষ, ফেরতের চাবি পেলে — চলে (৪০৩ চাবির জন্যই ছিল, অন্য কিছুর জন্য নয়)
        CompanyContext::forCompany($this->company->id, fn () => $staff->givePermissionTo(Permission::findOrCreate('commerce.payment.refund', 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($staff->fresh());
        $this->refund($payment, '10', 'K-2')->assertSessionHasNoErrors();
        $this->assertSame(1, OnlineRefund::query()->count());
    }

    public function test_another_companys_payment_cannot_be_given_back(): void
    {
        $payment = $this->paid();
        $other = Company::query()->where('code', '!=', 'TDEPOT')->orderBy('id')->firstOrFail();

        // ⓘ একই পেমেন্টকে অন্য কোম্পানির করে দেওয়া — মালিক (সব কোম্পানিতে super admin) TDEPOT-এ বসে চেষ্টা করেন
        OnlinePayment::query()->withoutGlobalScopes()->whereKey($payment->id)->update(['company_id' => $other->id]);

        $status = $this->refund($payment, '10', 'X-1')->getStatusCode();

        $this->assertContains($status, [403, 404], "⛔ অন্য কোম্পানির পেমেন্টে ফেরতের পাতা {$status} দিল");
        $this->assertSame(0, OnlineRefund::query()->withoutGlobalScopes()->count(), '⛔ অন্য কোম্পানির পেমেন্টে ফেরত লেখা হলো');
        $this->assertSame(0, bccomp((string) OnlinePayment::query()->withoutGlobalScopes()->whereKey($payment->id)->value('refunded_amount'), '0', 2));
    }

    private function refund(OnlinePayment $payment, string $amount, string $ref): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('commerce.payment.refund', $payment), ['amount' => $amount, 'reason' => 'test', 'refund_ref' => $ref]);
    }

    private function paid(): OnlinePayment
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Key Buyer', 'phone' => '01999-525252', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '3'],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();

        $payment = OnlinePayment::query()->create([
            'company_id' => $order->company_id, 'online_order_id' => $order->id, 'gateway' => 'nagad',
            'gateway_id' => PaymentGateway::query()->where('gateway', 'nagad')->value('id'), 'amount' => (string) $order->salesOrder?->total,
            'currency' => 'BDT', 'status' => PaymentStatus::PAID, 'tran_id' => 'K'.now()->format('ymdHis').random_int(1000, 9999),
            'session_ref' => 'S1', 'gateway_ref' => 'G-K'.random_int(1000, 9999), 'paid_at' => now(),
        ]);
        $order->update(['payment_state' => 'paid']);
        $this->assertNotNull(app(OnlinePayments::class)->book($payment), 'পাওয়া টাকা খাতায় উঠল না');

        return $payment->fresh() ?? $payment;
    }
}
