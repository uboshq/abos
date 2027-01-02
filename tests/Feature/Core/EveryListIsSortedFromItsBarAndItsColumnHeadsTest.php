<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Standard;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * ⭐ সাজানো সব তালিকায়, দুই জায়গা থেকে — বারের "সাজান" ঘর আর কলামের মাথা ([[HeaderSort]]; মালিক, ২ জানুয়ারি ২০২৭)।
 */
final class EveryListIsSortedFromItsBarAndItsColumnHeadsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        CompanyContext::set(Company::query()->where('code', 'TDEPOT')->firstOrFail()->id, null);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    /** @param  array<string, mixed>  $query */
    private function ask(array $query): void
    {
        $this->app->instance('request', Request::create('/x', 'GET', $query));
    }

    public function test_a_list_without_its_own_sorting_is_sorted_by_its_date_and_amount(): void
    {
        $ids = Customer::query()->orderBy('id')->pluck('id')->all();
        foreach ($ids as $n => $id) {
            Customer::query()->whereKey($id)->update(['credit_limit' => 1000 - $n, 'created_at' => now()->subDays(100)->addHours($n)]);
        }
        $listed = fn (): array => Customer::query()->tap(Standard::on(dates: 'created_at', money: 'credit_limit'))->orderByDesc('code')->pluck('id')->all();

        $this->ask(['sort' => 'std_high']);
        $this->assertSame($ids, $listed());
        $this->ask(['sort' => 'std_low']);
        $this->assertSame(array_reverse($ids), $listed());
        $this->ask(['sort' => 'std_oldest']);
        $this->assertSame($ids, $listed());
        $this->assertSame(['', 'std_newest', 'std_oldest', 'std_high', 'std_low'], array_keys(HeaderSort::forBar([])));

        // ⛔ অচেনা সাজানো কিছু বদলায় না
        $this->ask(['sort' => 'credit_limit desc']);
        $this->assertSame(Customer::query()->orderByDesc('code')->pluck('id')->all(), $listed());
    }

    public function test_a_column_head_turns_the_order_around_and_says_which_way_it_is(): void
    {
        $this->ask(['q' => 'a', 'page' => '3']);
        HeaderSort::forBar(['newest' => 'n', 'oldest' => 'o', 'amount_high' => 'h', 'amount_low' => 'l']);
        $keys = ['date', 'customer', 'amount', 'status'];

        $this->assertSame('descending', HeaderSort::link('date', $keys)['now'], 'কিছু বাছা না থাকলে প্রথম সাজানোটাই চলছে।');
        $amount = HeaderSort::link('amount', $keys);
        $this->assertNull($amount['now']);
        $this->assertStringContainsString('sort=amount_high', $amount['url']);
        $this->assertStringContainsString('q=a', $amount['url'], '⛔ ছাঁকনি হারাল।');
        $this->assertStringNotContainsString('page=', $amount['url']);

        $this->ask(['sort' => 'amount_high']);
        HeaderSort::forBar(['newest' => 'n', 'oldest' => 'o', 'amount_high' => 'h', 'amount_low' => 'l']);
        $amount = HeaderSort::link('amount', $keys);
        $this->assertSame('descending', $amount['now']);
        $this->assertStringContainsString('sort=amount_low', $amount['url']);
    }

    /** ⛔ যা সাজানো যায় না তার মাথায় লিংক নেই; টাকার কলাম দুইটা হলে কোনটা বোঝা যায় না, তাই নেই */
    public function test_a_column_that_cannot_be_sorted_has_no_link(): void
    {
        $this->ask([]);
        $this->assertNull(HeaderSort::link('amount', ['amount']), 'বারে সাজানো নেই।');
        HeaderSort::forBar(['amount_high' => 'h']);
        $this->assertNull(HeaderSort::link('status', ['status', 'amount']));
        $this->assertNull(HeaderSort::link('amount', ['amount', 'balance']));
    }

    public function test_the_real_page_draws_the_links(): void
    {
        // ⓘ সার্ভিস ঐচ্ছিক মডিউল — বন্ধ থাকলে পাতাটা নিজেই ৪০৪
        app(\App\Core\Services\SettingsService::class)->set('service.enabled', true);
        $this->get(route('sales.collection.index'))->assertOk();
        $this->get(route('customer.index'))->assertOk();
        $this->get(route('service.estimate.index', ['sort' => 'std_high', 'money_min' => '1']))->assertOk()->assertSee('std_low', false);
    }
}
