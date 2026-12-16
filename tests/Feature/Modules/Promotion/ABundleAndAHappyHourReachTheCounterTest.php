<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Promotion\Models\ComboItem;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionApplication;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Services\BillOfferDesk;
use App\Modules\Promotion\Services\HappyHours;
use App\Modules\Promotion\Services\PromotionEngine;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use App\Modules\Sales\Services\CounterOffers;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ Retail-এর প্রমোশন (১৮ ডিসেম্বর ২০২৬) — হ্যাপি আওয়ার, বান্ডল কাউন্টারে, আর চার পাতা।
 *
 * ⓘ যা ধরে: জানালার বাইরে অফার খোলে না (মাঝরাত পেরোনো জানালাও); সময় কেবল খসড়ায় বসে; বান্ডলের ভাগ সারিগুলোতে
 *   বসে আর যোগফল ঠিক; একই বিলে দুইবার নয়; সই না হওয়া (খসড়া) বান্ডল খোলে না; চার পাতা খোলে।
 */
final class ABundleAndAHappyHourReachTheCounterTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $a;

    private Product $b;

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        [$this->a, $this->b] = Product::query()->orderBy('id')->take(2)->get()->all();
    }

    public function test_a_happy_hour_offer_opens_only_inside_its_window(): void
    {
        $offer = $this->offer(PromotionType::PERCENT_DISCOUNT, PromotionStatus::DRAFT);
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'kind' => BenefitKind::PERCENT, 'amount' => '10']);
        app(HappyHours::class)->set($offer, '15:00', '17:00', [5, 6]);
        $offer->status = PromotionStatus::ACTIVE;
        $offer->save();

        $line = ['product_id' => $this->a->id, 'qty' => '1', 'value' => '1000'];
        $friday = Carbon::parse('next friday')->setTime(16, 0);
        $engine = app(PromotionEngine::class);

        $this->assertTrue($engine->offersFor($line, $friday)->contains(fn ($r) => $r['promotion']->id === $offer->id), 'শুক্রবার ৪টায় খোলে।');
        $this->assertFalse($engine->offersFor($line, $friday->copy()->setTime(18, 0))->contains(fn ($r) => $r['promotion']->id === $offer->id), '৬টায় নয়।');
        $this->assertFalse($engine->offersFor($line, $friday->copy()->subDays(2)->setTime(16, 0))->contains(fn ($r) => $r['promotion']->id === $offer->id), 'বুধবার নয়।');

        $this->expectException(ValidationException::class);
        app(HappyHours::class)->set($offer, '10:00', '12:00', []);
    }

    public function test_a_window_past_midnight_belongs_to_the_day_it_started(): void
    {
        $offer = $this->offer(PromotionType::PERCENT_DISCOUNT, PromotionStatus::DRAFT);
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'kind' => BenefitKind::PERCENT, 'amount' => '5']);
        app(HappyHours::class)->set($offer, '22:00', '02:00', [6]);
        $offer->status = PromotionStatus::ACTIVE;
        $offer->save();
        $offer->load('conditions');

        $saturday = Carbon::parse('next saturday');
        $this->assertTrue($offer->hoursFit($saturday->copy()->setTime(23, 0)));
        $this->assertTrue($offer->hoursFit($saturday->copy()->addDay()->setTime(1, 0)), 'রবিবার ভোর ১টা = শনিবার রাতের জানালা।');
        $this->assertFalse($offer->hoursFit($saturday->copy()->setTime(1, 0)), 'শনিবার ভোর ১টা = শুক্রবার রাত — বার মেলে না।');
    }

    public function test_a_bundle_spreads_over_its_lines_and_is_seated_once(): void
    {
        $bundle = $this->bundle(PromotionStatus::ACTIVE, '300');
        $lines = [
            ['line_id' => 0, 'product_id' => $this->a->id, 'qty' => '1', 'value' => '1000'],
            ['line_id' => 1, 'product_id' => $this->b->id, 'qty' => '1', 'value' => '500'],
        ];
        $desk = app(BillOfferDesk::class);
        $found = collect($desk->suggest($lines))->firstWhere('id', $bundle->id);
        $this->assertNotNull($found);
        $this->assertSame(0, bccomp(bcadd($found['spread'][0], $found['spread'][1], 4), '300', 4), 'ভাগের যোগফল ঠিক ৩০০।');

        $seated = $desk->apply($bundle, $lines, 'sales_invoice', 999001, [0 => 501, 1 => 502]);
        $this->assertSame(2, PromotionApplication::query()->where('promotion_id', $bundle->id)->count());
        $this->assertSame(0, bccomp(array_sum(array_map('floatval', $seated)) . '', '300', 2));

        $this->expectException(ValidationException::class);
        $desk->apply($bundle, $lines, 'sales_invoice', 999001, [0 => 501, 1 => 502]);
    }

    public function test_an_unsigned_bundle_never_reaches_the_counter(): void
    {
        $this->bundle(PromotionStatus::DRAFT, '300');
        $lines = [
            ['product_id' => $this->a->id, 'qty' => '1', 'rate' => '1000'],
            ['product_id' => $this->b->id, 'qty' => '1', 'rate' => '500'],
        ];
        $this->assertSame([], app(CounterOffers::class)->bundlesForScreen(null, CompanyContext::branchId(), null, $lines));
    }

    public function test_the_four_retail_promotion_pages_open(): void
    {
        foreach (['pos.bundles', 'pos.happy_hours', 'pos.special_discounts', 'pos.markdowns'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    private function offer(PromotionType $type, PromotionStatus $status): Promotion
    {
        $this->serial++;
        $offer = new Promotion(['name_en' => $type->value.' '.$this->serial, 'starts_on' => Carbon::today()->subDay(), 'ends_on' => Carbon::today()->addMonth()]);
        $offer->code = 'PROM-R-'.$this->serial;
        $offer->type = $type;
        $offer->status = $status;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $this->owner->id;
        $offer->save();

        return $offer;
    }

    private function bundle(PromotionStatus $status, string $amount): Promotion
    {
        $offer = $this->offer(PromotionType::BUNDLE, $status);
        foreach ([$this->a, $this->b] as $p) {
            ComboItem::query()->create(['promotion_id' => $offer->id, 'product_id' => $p->id, 'min_qty' => '1']);
        }
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'promotion_condition_id' => null, 'kind' => BenefitKind::AMOUNT, 'amount' => $amount]);

        return $offer;
    }
}
