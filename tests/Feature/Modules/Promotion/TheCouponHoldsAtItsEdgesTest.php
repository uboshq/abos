<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionApplication;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Models\PromotionCoupon;
use App\Modules\Promotion\Models\PromotionCouponRedemption;
use App\Modules\Promotion\Services\CouponDesk;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ কুপনের কিনারা (CO, ১৯ ডিসেম্বর ২০২৬) — [[TheCouponWorkedTwiceForTheSameBuyerTest]]-এর পাশে (মোট-সীমা সেখানে)।
 *
 * ⓘ যা ধরে: কুপনের শেষ দিন পেরোলে চলে না, শুরুর আগেও না; অফার শেষ হলে কুপন বেঁচে থাকলেও চলে না; বন্ধ কোড "নেই";
 *   থামা ব্যবহার গোনা হয় না, বিলে কিছু বসে না; ছাড় কখনো সারির দামের বেশি নয় — বিল ঋণাত্মক হয় না।
 */
final class TheCouponHoldsAtItsEdgesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    private Customer $buyer;

    private Promotion $offer;

    private int $bill = 9700;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->product = Product::query()->orderBy('id')->firstOrFail();
        $this->buyer = Customer::query()->orderBy('id')->firstOrFail();
        $this->offer = $this->offer('100');
    }

    public function test_a_coupon_past_its_last_day_or_before_its_first_does_not_work(): void
    {
        $yesterday = Carbon::yesterday()->toDateString();
        $this->coupon('EDGE-OLD', ['valid_from' => $yesterday, 'valid_to' => $yesterday]);
        $this->assertRefused(fn () => $this->redeem('EDGE-OLD', '1000'), 'EDGE-OLD');

        $tomorrow = Carbon::tomorrow()->toDateString();
        $this->coupon('EDGE-NEW', ['valid_from' => $tomorrow]);
        $this->assertRefused(fn () => $this->redeem('EDGE-NEW', '1000'), 'EDGE-NEW');
    }

    public function test_a_coupon_of_an_ended_offer_does_not_work(): void
    {
        $this->coupon('EDGE-END');

        $this->assertRefused(fn () => $this->redeem('EDGE-END', '1000', Carbon::today()->addWeeks(2)), 'EDGE-END');
        $this->assertSame(0, bccomp('100', (string) $this->redeem('EDGE-END', '1000')->worth, 4), 'পাল্টা-দাবি: অফারের ভিতরে চলে।');
    }

    public function test_a_switched_off_code_is_not_found(): void
    {
        $this->coupon('EDGE-OFF')->forceFill(['is_active' => false])->save();

        $this->assertRefused(fn () => $this->redeem('EDGE-OFF', '1000'), 'EDGE-OFF');
    }

    /** @return array<string, array{string, string}> ছাড় (অঙ্ক), সারির দাম */
    public static function bigDiscounts(): array
    {
        return ['amount over the line' => ['100', '60'], 'amount equal to the line' => ['100', '100'], 'amount on a one-taka line' => ['100', '1']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('bigDiscounts')]
    public function test_the_discount_never_passes_the_line_so_the_bill_never_goes_negative(string $amount, string $value): void
    {
        $this->offer = $this->offer($amount, 'PROM-EDGE-BIG');
        $this->coupon('EDGE-BIG');

        try {
            $applied = $this->redeem('EDGE-BIG', $value);
        } catch (ValidationException) {
            // ⓘ থামানোও চলে — তখন কিছু বসেনি তো?
            $this->assertSame(0, PromotionApplication::query()->where('source_id', $this->bill)->count());

            return;
        }

        $this->assertLessThanOrEqual(0, bccomp((string) $applied->worth, $value, 4),
            "⛔ {$value} টাকার সারিতে {$applied->worth} টাকা ছাড় — বিল ঋণাত্মক হলো।");
        $this->assertGreaterThanOrEqual(0, bccomp((string) $applied->worth, '0', 4));
    }

    private function assertRefused(callable $attempt, string $code): void
    {
        $bill = $this->bill + 1;
        try {
            $attempt();
            $this->fail("⛔ {$code} খেটে গেল, অথচ থামার কথা ছিল।");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('coupon', $e->errors());
        }

        $coupon = PromotionCoupon::query()->where('code', $code)->firstOrFail();
        $this->assertSame(0, (int) $coupon->used_count, '⛔ থামা ব্যবহারও গোনা হলো।');
        $this->assertSame(0, PromotionCouponRedemption::query()->where('coupon_id', $coupon->id)->count());
        $this->assertSame(0, PromotionApplication::query()->where('source_id', $bill)->count(), '⛔ কুপন থামল, অথচ বিলে ছাড় বসল।');
    }

    private function offer(string $amount, string $code = 'PROM-EDGE-1'): Promotion
    {
        $offer = new Promotion(['name_en' => 'Coupon '.$code, 'starts_on' => Carbon::today()->subDay(), 'ends_on' => Carbon::today()->addWeek()]);
        $offer->code = $code;
        $offer->type = PromotionType::COUPON;
        $offer->status = PromotionStatus::ACTIVE;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $this->owner->id;
        $offer->save();
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'kind' => BenefitKind::AMOUNT, 'amount' => $amount]);

        return $offer;
    }

    /** @param  array<string, mixed>  $terms */
    private function coupon(string $code, array $terms = []): PromotionCoupon
    {
        return app(CouponDesk::class)->issue($this->offer, 1, $code, $terms)->first();
    }

    private function redeem(string $code, string $value, ?Carbon $at = null): PromotionApplication
    {
        $this->bill++;

        return app(CouponDesk::class)->redeem($code, [
            'product_id' => $this->product->id, 'qty' => '1', 'value' => $value, 'customer_id' => $this->buyer->id,
        ], 'sales_invoice', $this->bill, null, null, $at);
    }
}
