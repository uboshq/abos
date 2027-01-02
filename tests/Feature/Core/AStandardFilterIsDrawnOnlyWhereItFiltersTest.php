<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\ListFilter\Facets;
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
 * ⭐ তালিকার সাধারণ ছাঁকনি ([[Standard]]) — এক ডাকে কোয়েরিতে বসে আর প্যানেলে আঁকা হয় (মালিক, ৩১ ডিসেম্বর ২০২৬: *"ফিল্টারের
 *   ক্লিক করার পরে ফিল্টার কি ফিল্টার হবে এই জিনিসগুলো দাও"*)।
 */
final class AStandardFilterIsDrawnOnlyWhereItFiltersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, null);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    /** @param  array<string, mixed>  $query */
    private function ask(array $query): void
    {
        $this->app->instance('request', Request::create('/x', 'GET', $query));
    }

    public function test_the_panel_draws_what_the_query_obeys(): void
    {
        $one = Customer::query()->orderBy('id')->firstOrFail();
        $one->forceFill(['created_by' => $this->owner->id])->saveQuietly();
        Customer::query()->whereKeyNot($one->id)->update(['created_by' => null]);

        $this->ask([]);
        $all = Customer::query()->tap(Standard::on(dates: 'created_at', by: 'created_by', active: 'is_active'))->count();
        $this->assertSame(Customer::query()->count(), $all, '⛔ কিছু বাছা নেই — তালিকা পুরো।');
        $this->assertSame(['date', 'is_on', 'entered_by'], array_column(Facets::panel([])['sections'], 'key'));

        $this->ask(['entered_by' => [(string) $this->owner->id]]);
        $this->assertSame([$one->id], Customer::query()->tap(Standard::on(by: 'created_by'))->pluck('id')->all());
        $this->assertSame(1, Facets::panel([])['count'], '⛔ বাছা ঘরটা চিপ হয়ে দেখা যায়।');
    }

    public function test_a_date_and_a_switch_narrow_the_list(): void
    {
        $one = Customer::query()->orderBy('id')->firstOrFail();
        Customer::query()->update(['created_at' => '2020-05-05 23:59:00', 'is_active' => true]);
        $one->forceFill(['is_active' => false, 'created_at' => '2020-05-06 08:00:00'])->saveQuietly();

        $this->ask(['from' => '2020-05-06', 'to' => '2020-05-06']);
        $this->assertSame([$one->id], Customer::query()->tap(Standard::on(dates: 'created_at'))->pluck('id')->all());

        $this->ask(['is_on' => 'no']);
        $this->assertSame([$one->id], Customer::query()->tap(Standard::on(active: 'is_active'))->pluck('id')->all());
    }

    /** ⭐ টাকা কত থেকে কত — দুই মাথাই ধরা, একটা দিলেও চলে, আর বাজে লেখা কিছু বদলায় না (২ জানুয়ারি ২০২৭) */
    public function test_an_amount_range_narrows_the_list(): void
    {
        [$low, $mid, $high] = Customer::query()->orderBy('id')->limit(3)->pluck('id')->all();
        Customer::query()->update(['credit_limit' => 0]);
        foreach ([$low => '499.99', $mid => '500', $high => '5000.01'] as $id => $limit) {
            Customer::query()->whereKey($id)->update(['credit_limit' => $limit]);
        }
        $listed = fn (): array => Customer::query()->tap(Standard::on(money: 'credit_limit'))->orderBy('id')->pluck('id')->all();

        $this->ask(['money_min' => '500', 'money_max' => '5,000']);
        $this->assertSame([$mid], $listed());
        $this->assertSame(['money'], array_column(Facets::panel([])['sections'], 'key'));

        $this->ask(['money_min' => '500']);
        $this->assertSame([$mid, $high], $listed());

        $this->ask(['money_min' => '1e5']);
        $this->assertCount(Customer::query()->count(), $listed());
    }

    /** ⛔ তালিকায় নেই এমন নাম ঘরে নেই, আর ঠিকানায় লেখা অচেনা নম্বর কিছু বদলায় না */
    public function test_only_names_from_the_list_itself_are_offered(): void
    {
        $other = User::query()->whereKeyNot($this->owner->id)->firstOrFail();
        Customer::query()->update(['created_by' => $this->owner->id]);

        $this->ask(['entered_by' => (string) $other->id]);
        $this->assertSame(Customer::query()->count(), Customer::query()->tap(Standard::on(by: 'created_by'))->count());
        $options = array_column(Facets::panel([])['sections'][0]['options'], 'value');
        $this->assertSame([(string) $this->owner->id], $options);
    }

    public function test_the_page_own_filter_wins_over_the_standard_one(): void
    {
        $this->ask([]);
        Customer::query()->tap(Standard::on(dates: 'created_at', active: 'is_active'))->count();
        $sections = Facets::panel([Facets::dates('নিজের তারিখ'), Facets::flag('is_on', 'নিজের')])['sections'];

        $this->assertSame(['নিজের তারিখ', 'নিজের'], array_column($sections, 'label'));
    }
}
