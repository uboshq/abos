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
use Illuminate\Database\Events\QueryExecuted;
use Tests\Concerns\MigratesFreshForRealCommits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * D3-২ · দুই জন একসাথে একই পেমেন্টের টাকা ফেরত দিলেন — মোট ফেরত পাওয়া টাকা ছাড়ায় না।
 *
 * ⓘ দৃশ্য: ক ফেরত চাইলেন অর্ধেক — তালা ছাড়া প্রথম যাচাই পার হলো (তখনো কিছু ফেরত হয়নি)।
 *   ঠিক তখন (ক গেটওয়ের সারি পড়ছেন) খ দ্বিতীয় সংযোগে পুরো টাকা ফেরত দিয়ে commit করলেন।
 *   ক-এর তালাবদ্ধ দ্বিতীয় যাচাই এটা দেখে থামবে — নইলে মোট ফেরত = দেড় গুণ।
 */
final class TwoPeopleGaveTheSameMoneyBackTest extends TestCase
{
    use HasABankLeaf;
    use MigratesFreshForRealCommits;

    private const SECOND = 'refund_two';

    private Storefront $shop;

    private Product $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEB10', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEB2', 'name_en' => 'Web Two', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bank = $this->aBankLeaf();
        $method = PaymentMethod::query()->create(['code' => 'WEB2W', 'name_en' => 'Web wallet', 'kind' => 'mfs', 'account_id' => $bank->id, 'is_active' => true]);
        PaymentGateway::query()->create(['gateway' => 'nagad', 'payment_method_id' => $method->id, 'sandbox' => true, 'is_active' => true,
            'credentials' => ['merchant_id' => 'm', 'merchant_private_key' => 'x', 'nagad_public_key' => 'y']]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        config(['database.connections.'.self::SECOND => config('database.connections.'.DB::getDefaultConnection())]);
        DB::purge(self::SECOND);
        DB::connection(self::SECOND)->statement('SET SESSION innodb_lock_wait_timeout = 1');
        DB::connection(self::SECOND)->statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select('SHOW TABLES') as $row) {
            $table = array_values((array) $row)[0];
            if ($table !== 'migrations') {
                DB::table($table)->truncate();
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        DB::purge(self::SECOND);

        parent::tearDown();
    }

    public function test_two_people_at_once_never_give_back_more_than_came_in(): void
    {
        $payment = $this->paid();
        $total = (string) $payment->amount;
        $half = bcdiv($total, '2', 2);

        $main = DB::getDefaultConnection();
        $armed = true;
        $secondRan = false;
        $secondStopped = null;

        Event::listen(QueryExecuted::class, function (QueryExecuted $q) use (&$armed, &$secondRan, &$secondStopped, $main, $payment, $total): void {
            if (! $armed || $q->connectionName !== $main
                || ! str_contains($q->sql, 'commerce_gateways') || ! str_starts_with(strtolower(ltrim($q->sql)), 'select')) {
                return;
            }
            $armed = false;

            DB::setDefaultConnection(self::SECOND);
            try {
                $fresh = OnlinePayment::query()->findOrFail($payment->id);
                app(OnlinePayments::class)->refund($fresh, $total, 'খ — পুরো ফেরত', 'NGR-B');
                $secondRan = true;
            } catch (\Throwable $e) {
                $secondStopped = $e;
            } finally {
                DB::setDefaultConnection($main);
            }
        });

        $firstStopped = null;
        try {
            // ⓘ ক-এর হাতে পুরনো ছবি — তখনো refunded_amount = 0
            app(OnlinePayments::class)->refund($payment, $half, 'ক — অর্ধেক', 'NGR-A');
        } catch (\Throwable $e) {
            $firstStopped = $e;
        }

        $this->assertFalse($armed, 'দৃশ্যটাই বানানো যায়নি — ক গেটওয়ের সারি পড়েননি।');
        /*
         * ⓘ Since the refund keeps its SENDING place-holder row (review 4, 94f58d185), ক's half is booked and committed BEFORE ক
         *   talks to the gateway — so at the moment খ comes in (ক reading the gateway row) the room left is only the other half.
         *   The race now ends the other way round from when this test was written: খ's full refund is the one refused, ক's half goes.
         *   The claim is unchanged and checked the same way — never more back than came in, and the books agree with the rows.
         */
        $this->assertFalse($secondRan, '⛔ খ-এর পুরো ফেরত চলে গেল, অথচ ক-এর অর্ধেক আগেই রাখা ছিল।');
        $this->assertInstanceOf(\Illuminate\Validation\ValidationException::class, $secondStopped, 'খ থামলেন অন্য কারণে: '.($secondStopped?->getMessage() ?? ''));
        $this->assertNull($firstStopped, 'ক-এর অর্ধেক ফেরত থামল: '.($firstStopped?->getMessage() ?? ''));

        $given = (string) OnlineRefund::query()->where('online_payment_id', $payment->id)->sum('amount');
        $this->assertLessThanOrEqual(0, bccomp($given, $total, 2),
            "⛔ মোট ফেরত ৳{$given} — পাওয়া টাকা ৳{$total}-এর বেশি (দুই জন একসাথে)।");
        $this->assertSame(0, bccomp($given, $half, 2), '⛔ ফেরতের সারিতে ক-এর অর্ধেকই থাকার কথা');
        $this->assertSame(0, bccomp((string) $payment->fresh()?->refunded_amount, $half, 2), 'পেমেন্টের ফেরতের অঙ্ক আর ফেরতের সারি মেলে না');
        $this->assertNotSame(PaymentStatus::REFUNDED, $payment->fresh()?->status, '⛔ অর্ধেক ফেরতেই পুরো ফেরত দেখাল');
    }

    private function paid(): OnlinePayment
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Two Buyer', 'phone' => '01999-626262', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '2'],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();

        $payment = OnlinePayment::query()->create([
            'company_id' => $order->company_id, 'online_order_id' => $order->id, 'gateway' => 'nagad',
            'gateway_id' => PaymentGateway::query()->where('gateway', 'nagad')->value('id'), 'amount' => (string) $order->salesOrder?->total,
            'currency' => 'BDT', 'status' => PaymentStatus::PAID, 'tran_id' => 'T2'.now()->format('ymdHis'),
            'session_ref' => 'S1', 'gateway_ref' => 'G-T2', 'paid_at' => now(),
        ]);
        $order->update(['payment_state' => 'paid']);
        $this->assertNotNull(app(OnlinePayments::class)->book($payment), 'পাওয়া টাকা খাতায় উঠল না');

        return $payment->fresh() ?? $payment;
    }
}
