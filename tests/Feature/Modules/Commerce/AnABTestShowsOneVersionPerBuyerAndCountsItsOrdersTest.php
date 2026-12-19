<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\Experiment;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\Experiments;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ D6 A/B (30 Dec 2026):
 *    খসড়া দোকানে কিছু বদলায় না; চালু হলে ক্রেতা একটা রূপ দেখেন, বারবার এলেও সেটাই; অর্ডার সেই রূপে গোনা;
 *    এক দোকানে একসাথে একটা; p-মান আর জেতা কেবল যথেষ্ট ভিজিটরে।
 */
final class AnABTestShowsOneVersionPerBuyerAndCountsItsOrdersTest extends TestCase
{
    use RefreshDatabase;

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
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBA', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBA', 'name_en' => 'Web AB', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_a_buyer_keeps_one_version_and_their_order_counts_for_it(): void
    {
        $exp = $this->experiment(['text' => 'BANNER-ALPHA'], ['text' => 'BANNER-BRAVO'], 50);
        $page = route('commerce.storefront.show', $this->shop->public_id);

        // ⓘ খসড়ায় দোকান আগের মতো
        $this->get($page)->assertOk()->assertDontSee('BANNER-ALPHA')->assertDontSee('BANNER-BRAVO');

        app(Experiments::class)->start($exp);
        $first = $this->get($page)->assertOk();
        $shown = str_contains((string) $first->getContent(), 'BANNER-BRAVO') ? 'b' : 'a';
        $this->assertStringContainsString($shown === 'b' ? 'BANNER-BRAVO' : 'BANNER-ALPHA', (string) $first->getContent());

        // ⓘ আবার এলেও একই রূপ, একটাই সারি
        $this->get($page)->assertOk()->assertSee($shown === 'b' ? 'BANNER-BRAVO' : 'BANNER-ALPHA')->assertDontSee($shown === 'b' ? 'BANNER-ALPHA' : 'BANNER-BRAVO');
        $this->assertSame(1, DB::table('commerce_experiment_hits')->where('experiment_id', $exp->id)->count());
        $this->assertSame($shown, DB::table('commerce_experiment_hits')->where('experiment_id', $exp->id)->value('variant'));

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'AB Buyer', 'phone' => '01719900001', 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => '1'],
        ])->assertSessionHasNoErrors();

        $r = app(Experiments::class)->results($exp->fresh());
        $this->assertSame(1, $r[$shown]['orders']);
        $this->assertSame(0, bccomp('170', $r[$shown]['revenue'], 2));
        $this->assertNull($r['winner'], 'একজনেই জেতা ঘোষণা হলো');
    }

    public function test_one_running_test_per_shop_and_a_sort_test_reorders_only_its_side(): void
    {
        $one = $this->experiment(['sort' => 'picks'], ['sort' => 'price_low'], 90);
        $two = $this->experiment(['sort' => 'name'], ['sort' => 'newest'], 50);
        app(Experiments::class)->start($one);

        try {
            app(Experiments::class)->start($two);
            $this->fail('দুটো পরীক্ষা একসাথে চলল');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        app(Experiments::class)->stop($one);
        $this->assertSame(Experiment::RUNNING, app(Experiments::class)->start($two)->status);
    }

    public function test_the_p_value_matches_the_two_proportion_test_and_a_winner_needs_enough_visitors(): void
    {
        $ab = app(Experiments::class);
        $this->assertEqualsWithDelta(0.0355, $ab->pValue(100, 1000, 130, 1000), 0.001);
        $this->assertNull($ab->pValue(0, 0, 1, 10));

        $exp = $this->experiment(['text' => 'x'], ['text' => 'y'], 50);
        $rows = [];
        foreach (['a' => [1000, 100], 'b' => [1000, 130]] as $v => [$n, $o]) {
            for ($i = 0; $i < $n; $i++) {
                $rows[] = ['company_id' => $exp->company_id, 'experiment_id' => $exp->id, 'visitor' => sha1($v.$i), 'variant' => $v, 'seen_at' => now(),
                    'online_order_id' => null, 'revenue' => $i < $o ? '100' : '0'];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('commerce_experiment_hits')->insert($chunk);
        }
        // ⓘ অর্ডার গোনা online_order_id দিয়ে — পরীক্ষার জন্য একটা আসল অর্ডার নম্বর লাগে না, তাই গোনাটা সরাসরি দেখা হয় pValue-তে
        $this->assertSame(1000, $ab->results($exp)['a']['visitors']);
        $this->assertNull($ab->results($exp)['winner'], 'অর্ডার ছাড়া জেতা হলো');
    }

    /** ⭐ abos-64 — চলার মাঝে উঁকি দিয়ে রায় নয় (নমুনা পূর্ণ হলে বা থামালে); সীমা p < 0.01; বাতিল অর্ডার গোনা নয় */
    public function test_no_verdict_while_peeking_and_a_cancelled_order_does_not_count(): void
    {
        $ab = app(Experiments::class);
        $exp = $this->experiment(['text' => 'x'], ['text' => 'y'], 50);
        $this->assertSame(Experiments::SAMPLE_DEFAULT, (int) $exp->fresh()->sample_size);
        $ab->start($exp);

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'AB Peek', 'phone' => '01719900002', 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => '1'],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        DB::table('commerce_experiment_hits')->where('experiment_id', $exp->id)->delete();

        $rows = [];
        foreach (['a' => 5, 'b' => 40] as $v => $o) {
            for ($i = 0; $i < 150; $i++) {
                $rows[] = ['company_id' => $exp->company_id, 'experiment_id' => $exp->id, 'visitor' => sha1('peek'.$v.$i), 'variant' => $v, 'seen_at' => now(),
                    'online_order_id' => $i < $o ? $order->id : null, 'revenue' => $i < $o ? '170' : '0'];
            }
        }
        DB::table('commerce_experiment_hits')->insert($rows);

        $running = $ab->results($exp->fresh());
        $this->assertLessThan(Experiments::P_LIMIT, (float) $running['p']);
        $this->assertFalse($running['due']);
        $this->assertNull($running['winner'], 'নমুনা পূর্ণ হওয়ার আগে রায় দিল');

        $ab->stop($exp->fresh());
        $this->assertSame('b', $ab->results($exp->fresh())['winner']);

        $order->forceFill(['status' => OnlineOrderStatus::CANCELLED])->save();
        $after = $ab->results($exp->fresh());
        $this->assertSame(0, $after['b']['orders']);
        $this->assertSame(0, bccomp('0', $after['b']['revenue'], 2));
        $this->assertNull($after['winner']);
    }

    public function test_the_page_opens_and_a_same_same_test_is_refused(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->post(route('commerce.experiment.store'), ['storefront_id' => $this->shop->id, 'name' => 'Same', 'kind' => 'sort',
            'a_sort' => 'name', 'b_sort' => 'name', 'split_b' => 50])->assertSessionHasErrors('b_text');
        $this->post(route('commerce.experiment.store'), ['storefront_id' => $this->shop->id, 'name' => 'Cheap first', 'kind' => 'sort',
            'a_sort' => 'picks', 'b_sort' => 'price_low', 'split_b' => 50])->assertSessionHasNoErrors();
        $this->get(route('commerce.experiment.index'))->assertOk()->assertSee('Cheap first');
    }

    /**
     * @param  array<string, string>  $a
     * @param  array<string, string>  $b
     */
    private function experiment(array $a, array $b, int $splitB): Experiment
    {
        return Experiment::query()->create(['storefront_id' => $this->shop->id, 'name' => 'T', 'kind' => isset($a['sort']) ? 'sort' : 'banner',
            'variant_a' => $a, 'variant_b' => $b, 'split_b' => $splitB, 'status' => Experiment::DRAFT]);
    }
}
