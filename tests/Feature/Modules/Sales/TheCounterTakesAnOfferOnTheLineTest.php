<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionApplication;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Models\PromotionCondition;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\ConditionKind;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের "অফারে" চিপ — অফার বিলের সারিতে বসে, ইঞ্জিনের দামে (মালিকের ok করা নমুনা, ৮ ডিসেম্বর ২০২৬; [[CounterOffers]])।
 *
 * ── হাতে মেলানো ──────────────────────────────────────────────────────
 * 3 × ৳150 = ৳450; 10% অফার → ছাড় ৳45; বিল ৳405।
 *
 * ⛔ যা ভাঙলে লাল:
 * - পর্দা দেখায় এক ছাড়, বিলে বসে আরেক (ইঞ্জিনের দাম আর বসানো না মিললে);
 * - না-খাটা অফার পর্দার পাঠানো আইডিতে বসে যায়;
 * - প্রচার বন্ধ, তবু অফার বসে;
 * - অফারের ছাড় মানুষের ছাড় বলে গোনা হয় (`promotion_discount` আলাদা না থাকলে ছাড়ের সই চাইত)।
 */
final class TheCounterTakesAnOfferOnTheLineTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashTill $till;

    private Product $product;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->till = app(CashTillService::class)->create(['name_en' => 'Counter 2', 'name_bn' => 'কাউন্টার 2', 'holder_id' => $this->owner->id]);
        $this->product = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        app(ShiftService::class)->open($this->till, '0');
    }

    public function test_the_screen_is_told_which_offer_fits_and_for_how_much(): void
    {
        $offer = $this->offer('1');

        $found = $this->postJson(route('sales.pos.offers'), [
            'warehouse_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '3', 'rate' => '150']],
        ])->assertOk()->json('lines');

        $this->assertCount(1, $found);
        $this->assertSame([(int) $offer->id], array_column($found[0], 'id'), '⛔ খাটা অফার চিপে নেই');
        $this->assertSame(0, bccomp((string) $found[0][0]['worth'], '45', 4), '⛔ চিপের ছাড় 450-এর 10% = 45 নয়');
    }

    public function test_the_offer_sits_on_the_bill_line_at_the_engines_price(): void
    {
        $offer = $this->offer('1');

        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([(int) $offer->id], '405', 'test-offer'))
            ->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'test-offer')->firstOrFail();
        $line = $bill->lines()->firstOrFail();

        // ⓘ হাতে: 3 × 150 = 450 − 45 = 405
        $this->assertSame(0, bccomp((string) $bill->total, '405', 4), '⛔ বিলের মোট 405 নয়');
        $this->assertSame(0, bccomp((string) $line->promotion_discount, '45', 4), '⛔ সারির অফারের ছাড় 45 নয়');
        $this->assertSame(0, bccomp((string) $line->discount, '45', 4), '⛔ সারির মোট ছাড়ে অফার নেই');

        $applied = PromotionApplication::query()->where('source_type', SalesInvoice::drillSourceType())
            ->where('source_id', $bill->id)->whereNull('reversed_at')->get();
        $this->assertCount(1, $applied, '⛔ অফারের খাতায় প্রয়োগ নেই');
        $this->assertSame((int) $line->id, (int) $applied[0]->source_line_id, '⛔ প্রয়োগ অন্য সারিতে বাঁধা');
        $this->assertSame(0, bccomp((string) $applied[0]->worth, '45', 4), '⛔ বিলে এক ছাড়, অফারের খাতায় আরেক');
    }

    public function test_an_offer_that_does_not_fit_the_line_is_refused_and_nothing_is_billed(): void
    {
        // ⓘ 5 পিস থেকে খাটে — 3 পিসে নয়
        $offer = $this->offer('5');

        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([(int) $offer->id], '405', 'test-unfit'))
            ->assertSessionHasErrors('lines');

        $this->assertNull(SalesInvoice::query()->where('idempotency_key', 'test-unfit')->first(), '⛔ না-খাটা অফারে বিল বসল');
        $this->assertSame(0, PromotionApplication::query()->count(), '⛔ না-খাটা অফার খাতায় বসল');
    }

    public function test_with_promotions_off_the_chip_is_empty_and_an_offer_is_refused(): void
    {
        $offer = $this->offer('1');
        app(SettingsService::class)->set('promotion.enabled', false);

        $found = $this->postJson(route('sales.pos.offers'), [
            'lines' => [['product_id' => $this->product->id, 'qty' => '3', 'rate' => '150']],
        ])->assertOk()->json('lines');
        $this->assertSame([[]], $found, '⛔ প্রচার বন্ধ, তবু চিপে অফার');

        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([(int) $offer->id], '405', 'test-off'))
            ->assertSessionHasErrors('lines');
        $this->assertSame(0, PromotionApplication::query()->count(), '⛔ প্রচার বন্ধ, তবু অফার বসল');
    }

    public function test_a_bill_without_offers_is_billed_as_before(): void
    {
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([], '450', 'test-plain'))->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'test-plain')->firstOrFail();
        $this->assertSame(0, bccomp((string) $bill->total, '450', 4));
        $this->assertSame(0, bccomp((string) $bill->lines()->firstOrFail()->promotion_discount, '0', 4));
    }

    /**
     * @param  list<int>  $offers
     * @return array<string, mixed>
     */
    private function form(array $offers, string $paid, string $key): array
    {
        return [
            'warehouse_id' => $this->warehouse->id,
            'paid' => $paid,
            'idempotency_key' => $key,
            'lines' => [['product_id' => $this->product->id, 'qty' => '3', 'rate' => '150', 'offers' => $offers]],
        ];
    }

    private function offer(string $fromQty): Promotion
    {
        $offer = new Promotion([
            'name_en' => 'Counter offer',
            'name_bn' => 'কাউন্টারের অফার',
            'starts_on' => Carbon::today()->subDay(),
            'ends_on' => Carbon::today()->addWeek(),
            'priority' => 0,
        ]);
        $offer->code = 'PROM-POS-0001';
        $offer->type = PromotionType::QUANTITY_SLAB;
        $offer->status = PromotionStatus::ACTIVE;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $this->owner->id;
        $offer->save();

        $condition = PromotionCondition::query()->create([
            'promotion_id' => $offer->id,
            'kind' => ConditionKind::QUANTITY,
            'value_from' => $fromQty,
            'value_to' => null,
            'step_order' => 0,
        ]);

        PromotionBenefit::query()->create([
            'promotion_id' => $offer->id,
            'promotion_condition_id' => $condition->id,
            'kind' => BenefitKind::PERCENT,
            'amount' => '10',
        ]);

        return $offer->fresh();
    }
}
