<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\Bundle;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\OnlineReturns;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ E3 (1 Jan 2028) — কিট: দাম উপাদানের যোগফল (নিজের ছাড় নেই); কেনার সময় উপাদানের লাইন হয়ে অর্ডারে (একই পণ্য এক লাইনে);
 *    অন্য দোকানের বা বন্ধ কিট কেনা যায় না; ফর্মে কেবল এই দোকানে প্রকাশিত পণ্য, 2–10টা।
 */
final class AKitSellsItsPartsAtTheirOwnPricesTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Product $other;

    private User $owner;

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
        $list = PriceList::query()->create(['code' => 'TWEBK3', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBK3', 'name_en' => 'Web Page', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        $this->other = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->other->id, 'price' => '30', 'valid_from' => now()->subDay()->toDateString()]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->other->id, 'published' => true]);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_the_form_takes_only_this_shops_products_and_the_page_shows_the_sum(): void
    {
        $this->actingAs($this->owner);
        $form = ['storefront_id' => $this->shop->id, 'name_en' => 'Tea Pack', 'is_active' => '1'];
        $this->post(route('commerce.bundle.save'), $form + ['items' => $this->tea->code.' 1'])->assertSessionHasErrors('items');
        $this->post(route('commerce.bundle.save'), $form + ['items' => $this->tea->code." 1\nNO-SUCH 2"])->assertSessionHasErrors('items');
        $this->assertSame(0, Bundle::query()->count());

        $this->post(route('commerce.bundle.save'), $form + ['items' => $this->tea->code." 1\n".$this->other->code.' 2'])->assertRedirect(route('commerce.bundle.index'));
        $this->get(route('commerce.bundle.index'))->assertOk()->assertSee('Tea Pack');
        auth()->logout();

        // ⓘ 170 + 2 × 30 = 230
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('Tea Pack')->assertSee('BDT 230.00', false);
    }

    public function test_buying_a_kit_puts_its_parts_on_the_order_merged_with_single_lines(): void
    {
        $kit = $this->kit(true);
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Kit Buyer', 'phone' => '01719900051', 'fulfilment' => 'pickup',
            'qty' => [$this->tea->id => '1'], 'kit' => [$kit->id => '2'],
        ])->assertSessionHasNoErrors();

        // ⓘ পণ্যপ্রতি মোট — বিক্রয় আদেশ একই পণ্য একাধিক সারিতে ভাগ করতে পারে (keyBy শেষ সারিটাই রাখত, মোটের ভাগ; rt22b)
        $all = OnlineOrder::query()->with('salesOrder.lines')->latest('id')->firstOrFail()->salesOrder->lines;
        $lines = $all->keyBy('product_id');
        $sum = fn (int $id) => $all->where('product_id', $id)->reduce(fn (string $c, $l) => bcadd($c, (string) $l->ordered_qty, 4), '0');
        $this->assertCount(2, $lines);
        $seen = $all->map(fn ($l) => $l->product_id.'×'.$l->ordered_qty)->implode(', ').' (tea='.$this->tea->id.', other='.$this->other->id.')';
        $this->assertSame(0, bccomp('3', $sum((int) $this->tea->id), 4), 'চা: 1 একা + 2 কিটে — আদেশের সারি: '.$seen);
        $this->assertSame(0, bccomp('4', $sum((int) $this->other->id), 4));
        $this->assertSame(0, bccomp('170', (string) $lines[$this->tea->id]->rate, 2), 'কিটে দাম বদলাল');
    }

    public function test_an_inactive_kit_cannot_be_bought(): void
    {
        $kit = $this->kit(false);
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertDontSee('Tea Pack');
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Kit Buyer', 'phone' => '01719900052', 'fulfilment' => 'pickup', 'kit' => [$kit->id => '1'],
        ])->assertSessionHasErrors('kit');
    }

    /** ⭐ abos-64 — অর্ডার মনে রাখে কোন কিট কতটা; লাইনের নোটে কিটের নাম; পেমেন্টের পাতায় বিলের দামে কিটের যোগফল */
    public function test_the_order_remembers_its_kits_and_the_pay_page_shows_the_billed_sum(): void
    {
        $kit = $this->kit(true);
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Kit Buyer', 'phone' => '01719900053', 'fulfilment' => 'pickup', 'kit' => [$kit->id => '2'],
        ])->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->with('salesOrder.lines')->latest('id')->firstOrFail();
        // ⓘ assertEquals — MySQL-এর JSON ঘর চাবির ক্রম নিজে সাজায় (id, qty, name), মান একই (rt22b)
        $this->assertEquals([['id' => (int) $kit->id, 'name' => 'Tea Pack', 'qty' => 2]], array_map(fn ($k) => array_intersect_key($k, ['id' => 1, 'name' => 1, 'qty' => 1]), $order->kits));
        $this->assertStringContainsString('Tea Pack', (string) $order->salesOrder->lines->firstWhere('product_id', $this->tea->id)?->narration);

        // ⓘ (170 + 2 × 30) × 2 = 460
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertSee('Tea Pack')->assertSee('BDT 460.00', false);
    }

    /**
     * ⓘ CO-র প্রশ্ন (E3 ফাঁক): কিটের তাকের দাম আর বিল কি মেলে? দামের তালিকায় পরিমাণ-ভিত্তিক দাম নেই; বিক্রয় আদেশ তাকের দরটাই রাখে।
     *    কিটের সাথে একই পণ্য একা কিনলেও দর একই, আর আদেশের ভ্যাট-ছাড়া যোগফল = কিট × সংখ্যা + একা লাইন।
     *    বিক্রির ভ্যাট চালু থাকলে দোকান বলে "দাম ভ্যাটসহ" (পাইকারি দোকান ভ্যাট ছাড়া দেখালে "বিলে ভ্যাট যোগ হয়")।
     */
    public function test_the_kit_price_on_the_shelf_is_what_the_order_bills(): void
    {
        $kit = $this->kit(true);
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('BDT 230.00', false)
            ->assertDontSee(__('commerce::checkout.vat_added'));

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Kit Buyer', 'phone' => '01719900058', 'fulfilment' => 'pickup',
            'qty' => [$this->tea->id => '1', $this->other->id => '3'], 'kit' => [$kit->id => '3'],
        ])->assertSessionHasNoErrors();

        // ⓘ 230 × 3 + 170 + 3 × 30 = 950
        $so = OnlineOrder::query()->with('salesOrder.lines')->latest('id')->firstOrFail()->salesOrder;
        $this->assertSame(0, bccomp('950', (string) $so->subtotal, 2), 'কিটের দাম আর বিল মেলেনি');
        $this->assertSame(0, bccomp('30', (string) $so->lines->firstWhere('product_id', $this->other->id)?->rate, 2));

        // ⓘ ভ্যাট চালু: দোকান ভ্যাটসহ দেখায় (ডিফল্ট); পাইকারি দোকান ভ্যাট ছাড়া দেখালে "বিলে ভ্যাট যোগ হয়"
        app(SettingsService::class)->set('sales.vat_enabled', true);
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee(__('commerce::checkout.vat_inside'));
        $this->shop->forceFill(['prices_ex_vat' => true])->save();
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee(__('commerce::checkout.vat_added'));
    }

    /** ⭐ E3 ফাঁক — "পুরো কিট ফেরত": কিটের উপাদানে ভাঙে, একই পরিমাণের সীমা; অর্ডারে নেই এমন কিট বা বেশি সংখ্যা নয় */
    public function test_a_whole_kit_can_be_returned_as_its_parts_inside_the_same_limit(): void
    {
        $kit = $this->kit(true);
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Kit Buyer', 'phone' => '01719900059', 'fulfilment' => 'pickup', 'kit' => [$kit->id => '2'],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $orders = app(OnlineOrders::class);
        $orders->handOver($orders->markReady($order));
        $order = $order->fresh();
        $returns = app(OnlineReturns::class);
        $this->assertSame([(int) $kit->id => ['name' => 'Tea Pack', 'max' => 2]], $returns->kitRoom($order));

        $back = fn (array $form) => $this->from(route('commerce.pay.show', $order->pay_token))
            ->post(route('commerce.return.request', $order->pay_token), $form + ['reason' => 'gift not needed']);

        $back(['kit' => [$kit->id => '3']])->assertSessionHasErrors('lines');
        $back(['kit' => [999999 => '1']])->assertSessionHasErrors('lines');
        $back(['kit' => [$kit->id => '1']])->assertSessionHasNoErrors();

        $row = OnlineReturn::query()->where('online_order_id', $order->id)->sole();
        $lines = collect($row->lines)->keyBy('product_id');
        $this->assertSame(0, bccomp('1', (string) $lines[$this->tea->id]['qty'], 4));
        $this->assertSame(0, bccomp('2', (string) $lines[$this->other->id]['qty'], 4));
        $this->assertStringContainsString('Tea Pack × 1', (string) $row->reason);

        // ⓘ এক কিট বাকি; একটা উপাদান আলাদা ফেরত চাইলে পুরো কিটের জায়গাও কমে
        $this->assertSame(1, $returns->kitRoom($order->fresh())[(int) $kit->id]['max']);
        $back(['qty' => [$this->tea->id => '1']])->assertSessionHasNoErrors();
        $this->assertSame([], $returns->kitRoom($order->fresh()));
        $back(['kit' => [$kit->id => '1']])->assertSessionHasErrors('lines');
    }

    public function test_one_products_total_from_kits_is_capped(): void
    {
        $kit = Bundle::query()->create(['storefront_id' => $this->shop->id, 'name_en' => 'Crate', 'is_active' => true]);
        $kit->items()->create(['product_id' => $this->tea->id, 'qty' => '2000']);
        $kit->items()->create(['product_id' => $this->other->id, 'qty' => '1']);

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Kit Buyer', 'phone' => '01719900054', 'fulfilment' => 'pickup', 'kit' => [$kit->id => '60'],
        ])->assertSessionHasErrors('kit');
    }

    public function test_the_form_refuses_split_units_and_a_shared_barcode(): void
    {
        $this->actingAs($this->owner);
        $this->tea->loadMissing('unit');
        $this->tea->unit?->forceFill(['allows_fraction' => false])->save();
        $form = ['storefront_id' => $this->shop->id, 'name_en' => 'Half Pack', 'is_active' => '1'];

        $this->post(route('commerce.bundle.save'), $form + ['items' => $this->tea->code." 1.5\n".$this->other->code.' 1'])->assertSessionHasErrors('items');

        /*
         * ⓘ একই বারকোড দুই পণ্যে — ডেটাবেসই দেয় না (inv_products_company_barcode_unique, অক্টোবর ২০২৬ থেকে), তাই আগের মতো দুই পণ্যে
         *   বসিয়ে ফর্মের "দুবার" কথা দেখা যায় না (rt22b: বসাতেই 1062)। দাবিটা তবু একই: অস্পষ্ট কিট হয় না — দ্বিতীয় পণ্যে বসানো ফেরে,
         *   আর ফর্মে বারকোড তার একমাত্র পণ্যেই মেলে। ⓘ ফর্মের "দুবার" পাহারা ([[BundleController]]) রইল, সূচক না থাকা ইনস্টলের জন্য।
         */
        $this->assertSame(0, Bundle::query()->count());
        $this->tea->forceFill(['barcode' => 'DUPBAR1'])->save();
        $second = Product::query()->whereKeyNot($this->tea->id)->whereKeyNot($this->other->id)->orderBy('id')->firstOrFail();
        $this->assertThrows(fn () => $second->forceFill(['barcode' => 'DUPBAR1'])->save(), \Illuminate\Database\UniqueConstraintViolationException::class);
        $this->post(route('commerce.bundle.save'), $form + ['items' => "DUPBAR1 1\n".$this->other->code.' 1'])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([(int) $this->tea->id, (int) $this->other->id],
            Bundle::query()->sole()->items()->pluck('product_id')->map(fn ($id) => (int) $id)->all(), 'বারকোড তার একমাত্র পণ্যে মিলল না');
    }

    public function test_a_kit_can_be_deleted_but_not_from_another_branch(): void
    {
        $kit = $this->kit(true);
        $ntk = Branch::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('code', 'NTK')->firstOrFail();
        $far = Storefront::query()->create(['code' => 'WEBK3N', 'name_en' => 'Far Shop', 'branch_id' => $ntk->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $farKit = Bundle::query()->create(['storefront_id' => $far->id, 'name_en' => 'Far Kit', 'is_active' => true]);

        $this->actingAs($this->owner)->post(route('branch.switch'), ['branch_id' => (string) CompanyContext::branchId()])->assertRedirect();
        app(\App\Core\Services\DataScope::class)->forget();
        $this->app->forgetScopedInstances();
        $this->actingAs($this->owner->fresh());

        $this->get(route('commerce.bundle.index'))->assertOk()->assertSee('Tea Pack')->assertDontSee('Far Kit');
        $this->delete(route('commerce.bundle.destroy', $farKit))->assertNotFound();
        $this->post(route('commerce.bundle.save', $farKit), ['storefront_id' => $this->shop->id, 'name_en' => 'X', 'items' => 'A 1'])->assertNotFound();
        $this->assertTrue(Bundle::query()->whereKey($farKit->id)->exists());

        $this->delete(route('commerce.bundle.destroy', $kit))->assertRedirect(route('commerce.bundle.index'));
        $this->assertFalse(Bundle::query()->whereKey($kit->id)->exists());
    }

    private function kit(bool $active): Bundle
    {
        $kit = Bundle::query()->create(['storefront_id' => $this->shop->id, 'name_en' => 'Tea Pack', 'is_active' => $active]);
        $kit->items()->create(['product_id' => $this->tea->id, 'qty' => '1']);
        $kit->items()->create(['product_id' => $this->other->id, 'qty' => '2']);

        return $kit;
    }
}
