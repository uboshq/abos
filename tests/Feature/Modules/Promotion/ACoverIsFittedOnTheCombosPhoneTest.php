<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Promotion\Models\ComboItem;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Services\ComboRules;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use App\Modules\Sales\Services\CounterOffers;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ কম্বোর আনুষাঙ্গিক "ফোনে লাগিয়ে দেওয়া" — মালিক, ১৭ ডিসেম্বর ২০২৬ (নমুনা v2 অমিল ২৯)।
 *
 * দাবি:
 * - কম্বোর উপাদানে "ফোনে লাগিয়ে দেওয়া" চিহ্ন বসে ([[ComboRules::addItem()]]), না দিলে বসে না।
 * - কাউন্টারের বান্ডলে `fitted` = [আনুষাঙ্গিকের সারি, ফোনের সারি] — ফোন = কম্বোর নম্বর-রাখা পণ্য, সারির ক্রম যা-ই হোক।
 * - চিহ্ন না থাকলে, বা কম্বোয় ফোন না থাকলে, জোড়া নেই।
 */
final class ACoverIsFittedOnTheCombosPhoneTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $phone;

    private Product $cover;

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        [$this->phone, $this->cover] = Product::query()->orderBy('id')->take(2)->get()->all();
        $this->phone->forceFill(['track_serial' => true])->save();
        $this->cover->forceFill(['track_serial' => false])->save();
    }

    public function test_the_combo_item_remembers_it_is_fitted_onto_the_phone(): void
    {
        $offer = $this->offer(PromotionStatus::DRAFT);
        $rules = app(ComboRules::class);

        $this->assertFalse($rules->addItem($offer, $this->phone->id, '1')->fitted, '⛔ চিহ্ন না দিলেও "লাগিয়ে দেওয়া" বসেছে।');
        $this->assertTrue($rules->addItem($offer, $this->cover->id, '1', true)->fresh()?->fitted, '⛔ কভারের "লাগিয়ে দেওয়া" চিহ্ন বসেনি।');
    }

    public function test_the_counter_learns_which_line_the_cover_goes_on(): void
    {
        $this->bundle(fitted: true);

        // ⓘ কভার আগে, ফোন পরে — সারির ক্রম যা-ই হোক, কভার যায় ফোনের সারিতে
        $found = app(CounterOffers::class)->bundlesForScreen(null, CompanyContext::branchId(), null, [
            ['product_id' => $this->cover->id, 'qty' => '1', 'rate' => '500'],
            ['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '20000'],
        ]);

        $this->assertCount(1, $found, '⛔ বান্ডলটা কাউন্টারে আসেনি।');
        $this->assertSame([[0, 1]], $found[0]['fitted'], '⛔ কভার কোন সারির ফোনে, কাউন্টার জানে না।');
    }

    public function test_no_pair_without_the_mark(): void
    {
        $this->bundle(fitted: false);

        $found = app(CounterOffers::class)->bundlesForScreen(null, CompanyContext::branchId(), null, [
            ['product_id' => $this->cover->id, 'qty' => '1', 'rate' => '500'],
            ['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '20000'],
        ]);

        $this->assertCount(1, $found);
        $this->assertSame([], $found[0]['fitted'], '⛔ চিহ্ন ছাড়াই "লাগিয়ে দেওয়া" এসেছে।');
    }

    public function test_no_pair_when_the_combo_has_no_phone(): void
    {
        $this->phone->forceFill(['track_serial' => false])->save();
        $this->bundle(fitted: true);

        $found = app(CounterOffers::class)->bundlesForScreen(null, CompanyContext::branchId(), null, [
            ['product_id' => $this->cover->id, 'qty' => '1', 'rate' => '500'],
            ['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '20000'],
        ]);

        $this->assertSame([], $found[0]['fitted'] ?? [], '⛔ ফোন ছাড়া কম্বোতেও "লাগিয়ে দেওয়া" এসেছে।');
    }

    private function offer(PromotionStatus $status): Promotion
    {
        $this->serial++;
        $offer = new Promotion(['name_en' => 'Fit '.$this->serial, 'starts_on' => Carbon::today()->subDay(), 'ends_on' => Carbon::today()->addMonth()]);
        $offer->code = 'PROM-FIT-'.$this->serial;
        $offer->type = PromotionType::BUNDLE;
        $offer->status = $status;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $this->owner->id;
        $offer->save();

        return $offer;
    }

    private function bundle(bool $fitted): Promotion
    {
        $offer = $this->offer(PromotionStatus::ACTIVE);
        ComboItem::query()->create(['promotion_id' => $offer->id, 'product_id' => $this->phone->id, 'min_qty' => '1']);
        ComboItem::query()->create(['promotion_id' => $offer->id, 'product_id' => $this->cover->id, 'min_qty' => '1', 'fitted' => $fitted]);
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'promotion_condition_id' => null, 'kind' => BenefitKind::AMOUNT, 'amount' => '300']);

        return $offer;
    }
}
