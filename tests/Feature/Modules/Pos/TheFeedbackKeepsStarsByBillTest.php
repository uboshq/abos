<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Pos\Models\Feedback;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ গ্রাহকের মতামত — বিল নম্বর ধরে ১–৫ তারা আর একটা কথা ([[FeedbackController]], মালিক, ১৭ ডিসেম্বর ২০২৬)।
 *
 * ভাঙার উপায়:
 * - `store()`-এ বিল না পেলে থামা সরালে — ভুল বিল নম্বরের পরীক্ষা লাল (নামহীন সারি বসে যায়)।
 * - `between:1,5` সরালে — ০ আর ৬ তারার পরীক্ষা লাল।
 * - `index()`-এ `inViewedBranch()` সরালে — অন্য শাখার কথা তালিকায় আসে, শাখার পরীক্ষা লাল।
 * - বিলের শাখা/গ্রাহক না নিয়ে চলতি শাখা বসালে — রাখার পরীক্ষা লাল।
 */
final class TheFeedbackKeepsStarsByBillTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);
    }

    /** কাউন্টারে একটা আসল বিল (হাতে: 1 × 100 = ৳100, পুরো নগদ) */
    private function bill(): SalesInvoice
    {
        $till = app(CashTillService::class)->create(['name_en' => 'Counter F', 'name_bn' => 'কাউন্টার F', 'holder_id' => $this->owner->id]);
        app(ShiftService::class)->open($till, '0');

        return app(PosService::class)->checkout(
            ['warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id, 'paid' => '100', 'idempotency_key' => 'test-feedback'],
            [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
        )['invoice'];
    }

    public function test_a_feedback_is_kept_against_its_bill(): void
    {
        $bill = $this->bill();

        $this->post(route('pos.feedback.store'), ['bill_no' => '  '.$bill->document_no.' ', 'rating' => 4, 'comment' => 'Quick counter'])
            ->assertRedirect(route('pos.feedback'))->assertSessionHasNoErrors();

        $row = Feedback::query()->sole();
        $this->assertSame([(int) $bill->id, $bill->customer_id === null ? null : (int) $bill->customer_id, (int) $bill->branch_id, 4, 'Quick counter', (int) $this->owner->id],
            [(int) $row->invoice_id, $row->customer_id === null ? null : (int) $row->customer_id, (int) $row->branch_id, $row->rating, $row->comment, (int) $row->created_by],
            '⛔ মতামত বিলের সাথে, বিলের গ্রাহক আর শাখায় বসেনি।');

        $this->get(route('pos.feedback'))->assertOk()->assertSee('Quick counter');
    }

    public function test_a_feedback_without_a_bill_is_kept_nameless(): void
    {
        $this->post(route('pos.feedback.store'), ['rating' => 5])->assertSessionHasNoErrors();

        $row = Feedback::query()->sole();
        $this->assertNull($row->invoice_id);
        $this->assertNull($row->customer_id);
    }

    public function test_a_wrong_bill_number_is_refused_and_nothing_is_kept(): void
    {
        $this->from(route('pos.feedback'))
            ->post(route('pos.feedback.store'), ['bill_no' => 'NO-SUCH-BILL-999', 'rating' => 3])
            ->assertSessionHasErrors(['bill_no' => __('pos::feedback.no_bill')]);

        $this->assertSame(0, Feedback::query()->count(), '⛔ ভুল বিল নম্বরে নামহীন মতামত বসে গেল।');
    }

    /** @return array<string, array{0: mixed}> */
    public static function badStars(): array
    {
        return ['zero' => [0], 'six' => [6], 'negative' => [-1], 'missing' => [null], 'text' => ['five']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badStars')]
    public function test_stars_outside_one_to_five_are_refused(mixed $rating): void
    {
        $this->from(route('pos.feedback'))
            ->post(route('pos.feedback.store'), array_filter(['rating' => $rating], fn ($v) => $v !== null))
            ->assertSessionHasErrors('rating');

        $this->assertSame(0, Feedback::query()->count(), '⛔ ১–৫-এর বাইরের তারা বসে গেল।');
    }

    public function test_one_branchs_list_does_not_show_another_branchs_feedback(): void
    {
        $here = (int) $this->company->defaultBranch()?->id;
        $away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'FB-AWAY', 'name_en' => 'Away branch', 'is_active' => true])->id;

        foreach ([[$here, 'Said at home branch'], [$away, 'Said at away branch']] as [$branch, $comment]) {
            Feedback::query()->create(['company_id' => $this->company->id, 'branch_id' => $branch, 'rating' => 5, 'comment' => $comment, 'created_by' => $this->owner->id]);
        }

        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $here, 'view_all_branches' => false]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('pos.view', 'web');
        $clerk->givePermissionTo('pos.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($clerk->fresh())->get(route('pos.feedback'))->assertOk()
            ->assertSee('Said at home branch')
            ->assertDontSee('Said at away branch');
    }
}
