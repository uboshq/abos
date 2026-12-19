<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\Subscription;
use App\Modules\Commerce\Services\Subscriptions;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ E9 (6 Jan 2028) — পণ্যপ্রতি অর্ডারে কম আর বেশির সীমা:
 *    চেকআউট সীমার বাইরে ফেরায় (চাবি qty.{পণ্য}), সীমার ভেতরে বসে; দোকানের পাতায় সর্বোচ্চ আর ছোট লেখা;
 *    নিয়মিত অর্ডারের পরের অর্ডারও একই নিয়মে (না মিললে ভুল গোনা); তালিকার ফর্ম ভগ্নাংশ আর উল্টো সীমা ফেরায়,
 *    প্রকাশ ছোঁয় না, অন্য শাখার দোকানে 404।
 */
final class AProductHasAPerOrderMinAndMaxTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private StorefrontProduct $listing;

    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBT9', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBT9', 'name_en' => 'Web Page', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        $this->listing = StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        [$a] = $this->branchCustomers((int) $branch->id, 1);
        // ⓘ সীমা ক্রেতা বানানোর পরে — নতুন ক্রেতা সীমা নিয়ে জন্মান না (শূন্য মানে শূন্য), আগে বসালে তাঁর সীমা ০ থাকত (ch1, 20 Dec 2026)
        Customer::query()->update(['credit_limit' => '1000000000']);
        $a->forceFill(['phone' => '01719300001'])->save();
    }

    public function test_checkout_refuses_outside_the_limits_and_takes_inside(): void
    {
        $this->listing->forceFill(['min_qty' => '2', 'max_qty' => '5'])->save();

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()
            ->assertSee('max="5"', false)->assertSee(__('commerce::limits.hint.both', ['min' => '2', 'max' => '5']));

        $this->checkout(['qty' => [$this->tea->id => '1']])->assertSessionHasErrors('qty.'.$this->tea->id);
        $this->checkout(['qty' => [$this->tea->id => '6']])->assertSessionHasErrors('qty.'.$this->tea->id);
        $this->assertSame(0, OnlineOrder::query()->count());

        $this->checkout(['qty' => [$this->tea->id => '3']])->assertSessionHasNoErrors();
        $this->assertSame(1, OnlineOrder::query()->count());
    }

    public function test_no_limits_means_the_old_way(): void
    {
        $this->checkout(['qty' => [$this->tea->id => '1']])->assertSessionHasNoErrors();
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('max="1000"', false);
    }

    public function test_the_next_repeat_order_follows_limits_set_later(): void
    {
        $this->logInAs('01719300001');
        $this->checkout(['repeat_every' => 7, 'qty' => [$this->tea->id => '1']])->assertSessionHasNoErrors();
        $sub = Subscription::query()->sole();

        $this->listing->forceFill(['min_qty' => '2'])->save();
        $this->travel(7)->days();
        app(Subscriptions::class)->runDue();

        $this->assertSame(1, OnlineOrder::query()->count(), 'সীমার নিচে — পরের অর্ডার বসে না');
        $this->assertSame(1, (int) $sub->fresh()->fails);
        $this->assertStringContainsString('2', (string) $sub->fresh()->last_error);
    }

    public function test_the_listing_form_checks_and_keeps_publishing_alone(): void
    {
        $this->actingAs($this->owner);
        $url = route('commerce.listing.limits', $this->listing);

        $this->put($url, ['min_qty' => '5', 'max_qty' => '2'])->assertSessionHasErrors('max_qty');
        if (! (bool) ($this->tea->unit?->allows_fraction ?? false)) {
            $this->put($url, ['min_qty' => '1.5'])->assertSessionHasErrors('min_qty');
        }
        $this->put($url, ['min_qty' => '2', 'max_qty' => ''])->assertSessionHasNoErrors();

        $row = $this->listing->fresh();
        $this->assertSame(0, bccomp('2', (string) $row->min_qty, 4));
        $this->assertNull($row->max_qty);
        $this->assertTrue($row->published, 'সীমা রাখায় প্রকাশ বদলায় না');

        $other = Branch::query()->where('company_id', $this->company->id)->where('code', '!=', 'MMS')->firstOrFail();
        $this->owner->forceFill(['view_all_branches' => false, 'current_branch_id' => $other->id])->save();
        CompanyContext::set($this->company->id, $other->id);
        $this->actingAs($this->owner->fresh())->put($url, ['min_qty' => '3'])->assertNotFound();
    }

    /** @param  array<string, mixed>  $extra */
    private function checkout(array $extra): TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Limit Buyer', 'phone' => '01719300009', 'fulfilment' => 'pickup', ...$extra,
        ]);
    }

    private function logInAs(string $phone): void
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => $phone])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => $phone, 'code' => $m[1]])
            ->assertRedirect(route('commerce.account.show', $this->shop->public_id));
    }
}
