<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\AuditTrail;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\FreeDeliveryRule;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ⭐ ফ্রি ডেলিভারি (CO, 18 Dec 2026) — মালিকের নিয়ম: যেকোনো ছাড়ে সই।
 *    নিয়ম সই না হওয়া পর্যন্ত চার্জ বসে; সই হলে অঙ্কের উপরের হোম ডেলিভারিতে চার্জ 0, অর্ডারে নিয়মের নম্বর আর ছাড়া চার্জ;
 *    নিচের অর্ডার আর দোকান থেকে নেওয়ায় কিছু বদলায় না; নতুন অঙ্ক আবার সইয়ে (ততক্ষণ আগেরটা), "না"-তে আগেরটাই;
 *    থামাতে সই লাগে না; চাবি ছাড়া 403; ছক না থাকলে সরাসরি চালু।
 */
final class FreeDeliveryStartsOnlyAfterItsRuleIsSignedTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private User $signer;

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
        Customer::query()->update(['credit_limit' => '1000000000']);

        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBFD', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBFD', 'name_en' => 'Web Free', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        $this->signer = User::create(['name' => 'Free Signer', 'email' => 'free-signer@abos.test', 'password' => 'x']);
        $this->signer->companies()->attach($company->id, ['is_active' => true]);
        CompanyContext::forCompany((int) $company->id, fn () => $this->signer->assignRole(Role::findOrCreate(PermissionSyncer::SUPER_ADMIN_ROLE, 'web')));
    }

    public function test_the_rule_works_only_once_signed_and_each_order_says_which_rule(): void
    {
        $flow = ApprovalFlow::create(['module' => 'commerce', 'action' => 'free_delivery', 'threshold_amount' => null]);
        ApprovalFlowStep::create(['approval_flow_id' => $flow->id, 'level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $this->signer->id]);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $this->actingAs(User::factory()->create())->post(route('commerce.free_delivery.store'), ['storefront_id' => $this->shop->id, 'min_goods' => '300'])->assertForbidden();

        $this->actingAs($owner);
        $this->post(route('commerce.free_delivery.store'), ['storefront_id' => $this->shop->id, 'min_goods' => '0'])->assertSessionHasErrors('min_goods');
        $this->post(route('commerce.free_delivery.store'), ['storefront_id' => $this->shop->id, 'min_goods' => '300'])->assertSessionHasNoErrors();
        $rule = FreeDeliveryRule::query()->sole();
        $this->assertSame(FreeDeliveryRule::PENDING, $rule->status, 'সই না হওয়া পর্যন্ত চালু নয়');
        $this->post(route('commerce.free_delivery.store'), ['storefront_id' => $this->shop->id, 'min_goods' => '250'])->assertSessionHasErrors('min_goods');
        auth()->logout();

        $this->assertSame('60', $this->charge($this->order('01719480001', '2')), 'সইয়ের আগে চার্জ বসে');

        $pending = Approval::query()->where('module', 'commerce')->where('action', 'free_delivery')->where('status', Approval::PENDING)->sole();
        $this->actingAs($this->signer)->get(route('approval.inbox.show', $pending->id))->assertOk();
        app(ApprovalEngine::class)->approve($pending, $this->signer);
        auth()->logout();
        $this->assertSame(FreeDeliveryRule::APPROVED, $rule->fresh()->status);

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('data-free-delivery', false);

        $free = $this->order('01719480002', '2');
        $this->assertSame('0', $this->charge($free));
        $this->assertSame((int) $rule->id, (int) $free->free_delivery_rule_id);
        $this->assertSame(0, bccomp('60', (string) $free->delivery_waived, 4));
        $this->assertSame('60', $this->charge($this->order('01719480003', '1')), 'অঙ্কের নিচে চার্জ বসে');

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Pickup', 'phone' => '01719480004',
            'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$this->tea->id => '2']])->assertSessionHasNoErrors();
        $this->assertNull(OnlineOrder::query()->latest('id')->value('free_delivery_rule_id'));

        $this->actingAs($owner)->get(route('commerce.order.show', $free))->assertOk()
            ->assertSee(__('commerce::free_delivery.line', ['code' => 'FD-'.$rule->id]));
        $this->get(route('commerce.pay.show', $free->pay_token))->assertOk()->assertSee('data-free-delivery', false);

        // ⓘ নতুন অঙ্ক আবার সইয়ে — "না" হলে আগেরটাই চলে
        $this->post(route('commerce.free_delivery.store'), ['storefront_id' => $this->shop->id, 'min_goods' => '500'])->assertSessionHasNoErrors();
        $second = FreeDeliveryRule::query()->latest('id')->firstOrFail();
        auth()->logout();
        $this->assertSame('0', $this->charge($this->order('01719480005', '2')), 'অপেক্ষার সময় আগের সই হওয়া নিয়ম চলে');
        app(ApprovalEngine::class)->reject(Approval::query()->where('action', 'free_delivery')->where('status', Approval::PENDING)->sole(), $this->signer, 'No');
        $this->assertSame(FreeDeliveryRule::REJECTED, $second->fresh()->status);
        $this->assertSame(FreeDeliveryRule::APPROVED, $rule->fresh()->status);

        // ⓘ থামানো — সই লাগে না
        $this->actingAs($owner)->post(route('commerce.free_delivery.stop', $rule))->assertSessionHasNoErrors();
        auth()->logout();
        $this->assertSame(FreeDeliveryRule::ENDED, $rule->fresh()->status);
        $this->assertSame('60', $this->charge($this->order('01719480006', '2')));
    }

    /** ⛔ রিভিউ (abos-64) — fail-closed: সইয়ের ছক না থাকলে নিয়ম চালুই হয় না, কোনো খসড়াও থাকে না */
    public function test_with_no_signing_flow_the_rule_is_refused_and_nothing_starts(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->post(route('commerce.free_delivery.store'), ['storefront_id' => $this->shop->id, 'min_goods' => '300'])
            ->assertSessionHasErrors(['min_goods' => __('commerce::free_delivery.refuse.no_signer')]);
        $this->assertSame(0, FreeDeliveryRule::query()->count());
        auth()->logout();

        $this->assertSame('60', $this->charge($this->order('01719480007', '2')));
        $this->assertNull(OnlineOrder::query()->latest('id')->value('free_delivery_rule_id'));
    }

    /** ⓘ রিভিউ (abos-64) — অপেক্ষার নিয়ম থামালে তার সইয়ের অনুরোধও তুলে নেওয়া হয়; পরে সই দেওয়ার কিছু থাকে না */
    public function test_stopping_a_waiting_rule_withdraws_its_signature_request(): void
    {
        $flow = ApprovalFlow::create(['module' => 'commerce', 'action' => 'free_delivery', 'threshold_amount' => null]);
        ApprovalFlowStep::create(['approval_flow_id' => $flow->id, 'level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $this->signer->id]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->post(route('commerce.free_delivery.store'), ['storefront_id' => $this->shop->id, 'min_goods' => '300'])->assertSessionHasNoErrors();
        $rule = FreeDeliveryRule::query()->sole();
        $approval = Approval::query()->whereKey($rule->approval_id)->sole();
        $this->assertSame(0, bccomp('300', (string) $approval->amount, 4), 'sign amount = the rule own min_goods');

        $this->post(route('commerce.free_delivery.stop', $rule))->assertSessionHasNoErrors();
        $this->assertSame(FreeDeliveryRule::ENDED, $rule->fresh()->status);
        $this->assertSame(Approval::CANCELLED, $approval->fresh()->status);
        auth()->logout();

        $this->assertSame('60', $this->charge($this->order('01719480008', '2')));
    }

    /**
     * The demo run (19 Dec 2026) found every new rule crashed in the audit: AuditEngine::documentNoFor() read `code` with
     *   getAttribute(), and FreeDeliveryRule's plain code() method was taken for a relation - "must return a relationship
     *   instance", the whole save rolled back (fixed by Abos CO, int 999d4ce5b). Proposed from the screen, the rule is in
     *   and its audit row is there, carrying no paper number the model does not have as a column.
     */
    public function test_a_rule_proposed_on_the_screen_is_saved_and_audited(): void
    {
        // ⓘ সইয়ের ধাপ — ধাপ ছাড়া নিয়ম ফেরে (fail-closed, abos-64 ১৮ ডিসেম্বর, 416f51b26); এই পরীক্ষা কোড আর খাতার, তাই অন্য পরীক্ষাগুলোর একই ধাপ (rt22b)
        $flow = ApprovalFlow::create(['module' => 'commerce', 'action' => 'free_delivery', 'threshold_amount' => null]);
        ApprovalFlowStep::create(['approval_flow_id' => $flow->id, 'level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $this->signer->id]);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->post(route('commerce.free_delivery.store'), ['storefront_id' => $this->shop->id, 'min_goods' => '400'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $rule = FreeDeliveryRule::query()->sole();
        $this->assertSame('FD-'.$rule->id, $rule->code(), 'the shown code is still the method');
        $trail = AuditTrail::query()->where('auditable_type', $rule->getMorphClass())->where('auditable_id', $rule->id)->get();
        $this->assertNotEmpty($trail, 'the new rule is in the audit');
        $this->assertTrue($trail->every(fn (AuditTrail $t) => $t->document_no === null), 'no paper number read from a method');
    }

    private function order(string $phone, string $qty): OnlineOrder
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Free Buyer', 'phone' => $phone,
            'fulfilment' => 'delivery', 'ship_address' => 'House 1', 'ship_area' => 'Mymensingh', 'pay_mode' => 'cod', 'qty' => [$this->tea->id => $qty]])
            ->assertSessionHasNoErrors();

        return OnlineOrder::query()->latest('id')->firstOrFail();
    }

    private function charge(OnlineOrder $order): string
    {
        return rtrim(rtrim((string) $order->delivery_charge, '0'), '.') ?: '0';
    }
}
