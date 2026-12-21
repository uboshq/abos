<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\CustomerSalesFilters;
use App\Core\Services\NoCustomerSalesFilters;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৫ — ক্রস-সেলের ফাঁকা ঘর ([[CrossSell]])।
 *
 * ⓘ যা ধরে: "ক কেনেন যাঁরা তাঁদের ৬৬% খ-ও কেনেন" — খ না কেনা গ্রাহকের প্রস্তাবে খ; ক্রেতা কম হলে প্রস্তাব নেই;
 *   ফলো-আপ একবারই; বিক্রয় বন্ধ হলে পাতা বলে দেয়। বিক্রির তথ্য Core contract দিয়ে (এখানে নকল উত্তর)।
 */
final class ACustomerIsOfferedWhatBuyersLikeThemBuyTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private User $owner;

    /** @var list<int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        foreach (['crm.crosssell.view', 'crm.activity.manage', 'customer.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $this->owner->givePermissionTo(['crm.crosssell.view', 'crm.activity.manage', 'customer.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
        /* ⓘ ডেমোর পাঁচ গ্রাহক কোম্পানি-জোড়া — শাখায় বসিয়ে বাকি দুজন শাখার নিজের পথে (rt21v2: শাখায় ছয়জন, তার একজন নগদ গ্রাহক) */
        $this->homeTheDemoCustomers($company->id, (int) $company->defaultBranch()?->id);
        $this->ids = array_map(fn (Customer $c) => (int) $c->id, $this->branchCustomers((int) $company->defaultBranch()?->id, 7));
        $this->assertCount(7, $this->ids, 'the demo needs seven customers in the branch');
    }

    /** ছয়জন ক কেনেন, তাঁদের চারজন খ-ও; সপ্তমজন কেবল গ (একা — জোড়া হয় না) */
    private function fakeSales(): void
    {
        $rows = [];
        foreach (array_slice($this->ids, 0, 6) as $i => $id) {
            $rows[] = ['customer_id' => $id, 'category_id' => 901, 'name_en' => 'Paint', 'name_bn' => null, 'amount' => '1000.0000'];
            if ($i < 4) {
                $rows[] = ['customer_id' => $id, 'category_id' => 902, 'name_en' => 'Brushes', 'name_bn' => null, 'amount' => '250.0000'];
            }
        }
        $rows[] = ['customer_id' => $this->ids[6], 'category_id' => 903, 'name_en' => 'Ladders', 'name_bn' => null, 'amount' => '5000.0000'];

        $this->app->instance(CustomerSalesFilters::class, new class($rows) implements CustomerSalesFilters
        {
            /** @param list<array<string, mixed>> $rows */
            public function __construct(private readonly array $rows) {}

            public function salesTotal(string $from, string $to): ?Builder { return null; }

            public function boughtBetween(Builder $customers, string $from, string $to): Builder { return $customers; }

            public function noOverdueBill(Builder $customers): Builder { return $customers; }

            public function billsBetween(string $from, string $to): ?array { return null; }

            public function topBuyers(string $from, string $to, int $limit): ?array { return null; }

            public function overdueByCustomer(string $today, ?array $customerIds = null): ?array { return null; }

            public function categoriesBought(string $from, string $to, array $customerIds = []): ?array { return $this->rows; }
            public function lastBoughtInCategory(int $categoryId, string $from, string $to): ?array { return null; }

            public function lastBought(string $from, string $to, array $customerIds = []): ?array { return null; }

            public function monthsBought(string $from, string $to): ?array { return null; }
        });
    }

    public function test_a_paint_buyer_without_brushes_is_offered_brushes_with_the_reason(): void
    {
        $this->fakeSales();
        $without = Customer::query()->findOrFail($this->ids[5]);

        $this->get(route('crm.crosssell.index'))->assertOk()
            ->assertSee($without->name())
            ->assertSee(__('crm::crosssell.because', ['pct' => 66, 'have' => 'Paint', 'gap' => 'Brushes']));

        $this->get(route('crm.crosssell.index', ['category' => 903]))->assertOk()->assertSee(__('crm::crosssell.none'));
    }

    public function test_a_follow_up_is_made_once_and_only_for_a_real_idea(): void
    {
        $this->fakeSales();

        $this->post(route('crm.crosssell.task'), ['customer_id' => $this->ids[4], 'category_id' => 902])->assertSessionHasNoErrors();
        $this->assertSame(1, Activity::query()->where('customer_id', $this->ids[4])->where('status', 'open')
            ->where('subject', __('crm::crosssell.task_subject', ['category' => 'Brushes']))->count());

        $this->post(route('crm.crosssell.task'), ['customer_id' => $this->ids[4], 'category_id' => 902])->assertSessionHasErrors('category_id');
        $this->post(route('crm.crosssell.task'), ['customer_id' => $this->ids[0], 'category_id' => 902])->assertSessionHasErrors('category_id');
    }

    public function test_with_sales_off_the_page_says_so(): void
    {
        $this->app->instance(CustomerSalesFilters::class, new NoCustomerSalesFilters);

        $this->get(route('crm.crosssell.index'))->assertOk()->assertSee(__('crm::crosssell.sales_off'));
    }
}
