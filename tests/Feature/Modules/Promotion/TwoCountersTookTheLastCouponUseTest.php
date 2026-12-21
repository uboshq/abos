<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Models\PromotionCoupon;
use App\Modules\Promotion\Models\PromotionCouponRedemption;
use App\Modules\Promotion\Services\CouponDesk;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Tests\Concerns\MigratesFreshForRealCommits;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * ⭐ দুই কাউন্টার একই মুহূর্তে কুপনের শেষ ব্যবহারটা নেয় — [[CouponDesk::redeem()]] (CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ দৃশ্য: কাউন্টার ক-এর লেনদেন কুপনের সারি পড়ামাত্র (প্রথম `promotion_coupons` SELECT) আরেক সংযোগে কাউন্টার খ একই কোড
 *   খাটাতে চায়। ⭐ সারিতে তালা থাকলে খ ক-এর কমিট পর্যন্ত আটকে থাকে (এখানে ১ সেকেন্ডে সময় পার) — শেষে একটাই ব্যবহার।
 * ⛔ তালা না থাকলে দুজনেই used_count = 0 পড়ে, দুটো ব্যবহার লেখা হয় — এক-বারের কুপন দুবার।
 * ⓘ দুই সংযোগই READ COMMITTED — InnoDB-র ফাঁক-তালা অ্যাপের নিজের তালার কাজ ঢাকে না।
 */
final class TwoCountersTookTheLastCouponUseTest extends TestCase
{
    use MigratesFreshForRealCommits;

    private const SECOND = 'coupon_two';

    private User $owner;

    private Product $product;

    /** @var list<Customer> */
    private array $buyers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->product = Product::query()->orderBy('id')->firstOrFail();
        $this->buyers = Customer::query()->orderBy('id')->take(2)->get()->all();
        $this->assertCount(2, $this->buyers);

        $offer = new Promotion(['name_en' => 'Last use', 'starts_on' => Carbon::today()->subDay(), 'ends_on' => Carbon::today()->addWeek()]);
        $offer->code = 'PROM-LAST-1';
        $offer->type = PromotionType::COUPON;
        $offer->status = PromotionStatus::ACTIVE;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $this->owner->id;
        $offer->save();
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'kind' => BenefitKind::AMOUNT, 'amount' => '100']);
        app(CouponDesk::class)->issue($offer, 1, 'LAST-ONE', ['max_uses' => 1]);

        config(['database.connections.'.self::SECOND => config('database.connections.'.DB::getDefaultConnection())]);
        DB::purge(self::SECOND);
        DB::connection(self::SECOND)->statement('SET SESSION innodb_lock_wait_timeout = 1');
        DB::connection(self::SECOND)->statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }

    /** ⓘ [[TwoCountersSoldPastTheLimitTest]]-এর মতো — কমিট হওয়া সারি পরের ক্লাসে না পড়ে থাকে */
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

    public function test_two_counters_at_once_spend_a_one_use_coupon_once(): void
    {
        $secondRan = false;
        $secondStopped = null;
        $main = DB::getDefaultConnection();
        $armed = true;

        Event::listen(QueryExecuted::class, function (QueryExecuted $q) use (&$armed, &$secondRan, &$secondStopped, $main): void {
            if (! $armed || $q->connectionName !== $main || DB::transactionLevel() === 0
                || ! str_contains($q->sql, 'promotion_coupons') || ! str_starts_with(strtolower(ltrim($q->sql)), 'select')) {
                return;
            }
            $armed = false;

            DB::setDefaultConnection(self::SECOND);
            try {
                $this->redeem($this->buyers[1], 9802);
                $secondRan = true;
            } catch (\Throwable $e) {
                $secondStopped = $e;
            } finally {
                DB::setDefaultConnection($main);
            }
        });

        $firstStopped = null;
        try {
            $this->redeem($this->buyers[0], 9801);
        } catch (\Throwable $e) {
            $firstStopped = $e;
        }

        $this->assertFalse($armed, 'দৃশ্যটাই বানানো যায়নি — কাউন্টার ক কুপনের সারি পড়েনি।');
        $this->assertTrue($secondRan || $secondStopped !== null);

        $coupon = PromotionCoupon::query()->where('code', 'LAST-ONE')->firstOrFail();
        $uses = PromotionCouponRedemption::query()->where('coupon_id', $coupon->id)->whereNull('reversed_at')->count();
        $this->assertSame(1, $uses, "⛔ এক-বারের কুপন {$uses} বার খাটল (দুই কাউন্টার একসাথে)।"
            .($firstStopped ? ' ক থামল: '.$firstStopped->getMessage() : ''));
        $this->assertSame(1, (int) $coupon->used_count, '⛔ গোনা আর ব্যবহার মেলে না।');
    }

    private function redeem(Customer $buyer, int $bill): void
    {
        app(CouponDesk::class)->redeem('LAST-ONE', [
            'product_id' => $this->product->id, 'qty' => '10', 'value' => '1000', 'customer_id' => $buyer->id,
        ], 'sales_invoice', $bill);
    }
}
