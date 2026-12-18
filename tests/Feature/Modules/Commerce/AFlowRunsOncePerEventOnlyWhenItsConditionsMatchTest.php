<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Jobs\RunFlow;
use App\Modules\Commerce\Models\Flow;
use App\Modules\Commerce\Models\FlowRun;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\Flows;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D6 Flow (29 Dec 2026) — নিয়ম:
 *    অর্ডারের নিজের খবরে সারিতে যায়, অন্য ঘটনায় নয়; শর্ত সব মিললে তবেই কাজ; একটা ঘটনায় একবারই;
 *    ক্রেতা SMS-এ "না" বললে তাকে নয়; ট্যাগ বসে; ফর্মে ভুল ফোন/মেইল ফেরে; চাবি ছাড়া বানানো যায় না।
 */
final class AFlowRunsOncePerEventOnlyWhenItsConditionsMatchTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBF', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBF', 'name_en' => 'Web Flow', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->buyer = $this->branchCustomers((int) $branch->id, 1)[0];
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_orders_own_news_queues_only_the_flows_of_that_event(): void
    {
        $placed = $this->flow('order.placed', [], [['type' => 'tag', 'to' => '', 'text' => 'new']]);
        $this->flow('order.cancelled', [], [['type' => 'tag', 'to' => '', 'text' => 'gone']]);

        $order = $this->order(2);

        Queue::assertPushed(RunFlow::class, fn (RunFlow $j) => $j->flowId === $placed->id && $j->orderId === $order->id && $j->event === 'order.placed');
        Queue::assertPushed(RunFlow::class, 1);
    }

    public function test_it_acts_only_when_every_condition_matches_and_only_once(): void
    {
        $flow = $this->flow('order.placed', [['field' => 'total', 'op' => 'gte', 'value' => '300'], ['field' => 'pay_mode', 'op' => 'in', 'value' => 'cod, account']], [
            ['type' => 'sms_buyer', 'to' => '', 'text' => 'Thanks {name}, order {order} for {total} is in.'],
            ['type' => 'sms_staff', 'to' => '01719800001', 'text' => 'Big COD order {order}'],
            ['type' => 'tag', 'to' => '', 'text' => 'big-cod'],
        ]);
        $flows = app(Flows::class);

        $small = $this->order(1); // 170 < 300
        $this->assertSame('skipped', $flows->run($flow, $small, 'order.placed')?->status);
        $this->assertSame(0, SmsOutbox::query()->where('source', 'commerce_flow')->count());

        $big = $this->order(2); // 340
        $this->assertSame('done', $flows->run($flow, $big, 'order.placed')?->status);
        $this->assertNull($flows->run($flow, $big, 'order.placed'), 'একই ঘটনায় দুবার চলল');

        $this->assertSame(1, FlowRun::query()->where('online_order_id', $big->id)->count());
        $this->assertSame(['big-cod'], $big->fresh()?->tags);
        $sms = SmsOutbox::query()->where('source', 'commerce_flow')->where('source_id', $big->id)->get();
        $this->assertCount(2, $sms);
        $this->assertTrue($sms->contains(fn ($s) => str_contains((string) $s->body, (string) $big->salesOrder?->document_no) && str_starts_with((string) $s->body, 'Thanks')));
    }

    public function test_a_buyer_who_said_no_to_sms_gets_none(): void
    {
        $this->app->instance(CustomerConsent::class, new class implements CustomerConsent
        {
            public function allows(int $customerId, string $channel): ?bool
            {
                return false;
            }
        });
        $flow = $this->flow('order.placed', [], [['type' => 'sms_buyer', 'to' => '', 'text' => 'Hi {name}']]);

        $order = $this->order(1);
        $this->assertSame('done', app(Flows::class)->run($flow, $order, 'order.placed')?->status);
        $this->assertSame(0, SmsOutbox::query()->where('source', 'commerce_flow')->count());
    }

    public function test_the_form_refuses_a_bad_staff_email_and_saves_a_good_rule(): void
    {
        $base = ['name' => 'Tell the boss', 'trigger' => 'order.placed', 'is_active' => '1',
            'conditions' => [['field' => 'first_order', 'op' => 'eq', 'value' => '1']]];

        $this->post(route('commerce.flow.save'), $base + ['actions' => [['type' => 'email_staff', 'to' => 'not-an-email', 'text' => 'New buyer {name}']]])
            ->assertSessionHasErrors('actions.0.to');
        $this->assertSame(0, Flow::query()->count());

        $this->post(route('commerce.flow.save'), $base + ['actions' => [['type' => 'email_staff', 'to' => 'owner@abos.test', 'text' => 'New buyer {name}']]])
            ->assertRedirect(route('commerce.flow.index'));
        $this->assertSame('first_order', Flow::query()->firstOrFail()->conditions[0]['field']);
        $this->get(route('commerce.flow.index'))->assertOk()->assertSee('Tell the boss');
    }

    /** ⭐ abos-64 — একই ফোনের আগের অর্ডার থাকলে প্রথম নয় (অন্য গ্রাহকের নামে হলেও) */
    public function test_first_order_also_knows_a_returning_phone(): void
    {
        $flow = $this->flow('order.placed', [['field' => 'first_order', 'op' => 'eq', 'value' => '1']], [['type' => 'tag', 'to' => '', 'text' => 'first']]);
        $flows = app(Flows::class);
        $one = $this->order(1);
        $this->assertTrue($flows->matches($flow, $one));

        $this->buyer = $this->branchCustomers((int) CompanyContext::branchId(), 2)[1];
        $two = $this->order(1);
        $this->assertNotSame((int) $one->customer_id, (int) $two->customer_id);
        $this->assertFalse($flows->matches($flow, $two), 'একই ফোন — প্রথম নয়');
    }

    /** ⭐ abos-64 — শর্ত পড়তে ভুল হলে চলা failed (সারির কাজ ভাঙে না); গোনা increment দিয়ে */
    public function test_a_broken_condition_fails_the_run_and_every_run_is_counted(): void
    {
        $broken = $this->flow('order.placed', [], [['type' => 'tag', 'to' => '', 'text' => 'x']]);
        $broken->forceFill(['conditions' => ['oops']])->save();
        $order = $this->order(1);
        $run = app(Flows::class)->run($broken->fresh(), $order, 'order.placed');
        $this->assertSame('failed', $run?->status);
        $this->assertStringContainsString('conditions:', (string) $run?->note);

        $good = $this->flow('order.placed', [], [['type' => 'tag', 'to' => '', 'text' => 'y']]);
        app(Flows::class)->run($good, $order, 'order.placed');
        app(Flows::class)->run($good, $this->order(1), 'order.placed');
        $this->assertSame(2, (int) $good->fresh()->runs);
    }

    /** ⭐ abos-64 — দশমিক ছাঁচ, কেবল কর্মীর নম্বর, কেবল দেখা শাখার দোকান */
    public function test_the_form_refuses_odd_numbers_outsiders_and_another_branchs_shop(): void
    {
        $base = ['name' => 'Big', 'trigger' => 'order.placed', 'is_active' => '1'];
        $tag = ['actions' => [['type' => 'tag', 'to' => '', 'text' => 'big']]];

        $this->post(route('commerce.flow.save'), $base + $tag + ['conditions' => [['field' => 'total', 'op' => 'gte', 'value' => '1e5']]])
            ->assertSessionHasErrors('conditions.0.value');
        $this->post(route('commerce.flow.save'), $base + ['actions' => [['type' => 'sms_staff', 'to' => '01719800001', 'text' => 'Big {order}']]])
            ->assertSessionHasErrors('actions.0.to');
        $this->assertSame(0, Flow::query()->count());

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $owner->forceFill(['mobile' => '01719800077'])->save();
        $this->post(route('commerce.flow.save'), $base + ['actions' => [['type' => 'sms_staff', 'to' => '+8801719800077', 'text' => 'Big {order}']]])
            ->assertRedirect(route('commerce.flow.index'));
        $this->assertSame(1, Flow::query()->count());

        // ⓘ অন্য শাখার দোকান — হেডারে MMS বাছা থাকলে নয়
        $ntk = Branch::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('code', 'NTK')->firstOrFail();
        $other = Storefront::query()->create(['code' => 'WEBFN', 'name_en' => 'Web Flow NTK', 'branch_id' => $ntk->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->actingAs($owner->fresh())->post(route('branch.switch'), ['branch_id' => (string) CompanyContext::branchId()])->assertRedirect();
        app(DataScope::class)->forget();
        $this->app->forgetScopedInstances();
        $this->actingAs($owner->fresh());
        $this->post(route('commerce.flow.save'), $base + $tag + ['storefront_id' => (string) $other->id])->assertSessionHasErrors('storefront_id');

        $theirs = $this->flow('order.placed', [], [['type' => 'tag', 'to' => '', 'text' => 'z']]);
        $theirs->forceFill(['storefront_id' => $other->id])->save();
        $this->get(route('commerce.flow.edit', $theirs))->assertNotFound();
    }

    /**
     * @param  list<array{field: string, op: string, value: string}>  $conditions
     * @param  list<array{type: string, to: string, text: string}>  $actions
     */
    private function flow(string $trigger, array $conditions, array $actions): Flow
    {
        return Flow::query()->create(['name' => 'F '.$trigger, 'trigger' => $trigger, 'conditions' => $conditions, 'actions' => $actions, 'is_active' => true]);
    }

    private function order(int $qty): OnlineOrder
    {
        return app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => (int) $this->buyer->id, 'fulfilment' => 'delivery', 'pay_mode' => 'cod',
            'ship_name' => 'Rahima', 'ship_phone' => '01719800099', 'ship_address' => 'House 1', 'ship_area' => 'Kachari',
        ], [['product_id' => $this->tea->id, 'qty' => (string) $qty]]);
    }
}
