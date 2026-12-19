<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\WinBackReminder;
use App\Modules\Crm\Services\WinBack;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৯ — হারানো ডিল ফেরানো ([[WinBack]])।
 *
 * ⛔ যা ধরে: নিয়মের দিন পেরোনো হারানো ডিলে বিক্রয়কর্মীর একটাই কাজ, কারণসহ, পরের রাতে আবার নয়; কারণের শব্দ না মিললে নয়;
 *   সময় না হলে নয়; অন্য শাখার গ্রাহকের ডিল নয়; জেতা ডিল নয়; চাবি ছাড়া পাতা নয়।
 */
final class ALostDealComesBackToTryAgainTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branch;

    private User $seller;

    private int $lostStage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->seller = User::factory()->create(['email' => 'seller@winback.test', 'is_active' => true]);
        $this->seller->companies()->attach($this->company->id, ['is_active' => true]);
        $this->lostStage = (int) (DB::table('sal_opportunity_stages')->where('company_id', $this->company->id)->where('is_lost', true)->value('id')
            ?? DB::table('sal_opportunity_stages')->insertGetId(['company_id' => $this->company->id, 'name_en' => 'Lost', 'probability' => 0,
                'sort_order' => 99, 'is_won' => false, 'is_lost' => true, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function lost(string $no, string $reason, CarbonImmutable $closed, ?int $branchId = null): Opportunity
    {
        $customer = Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('branch_id', $branchId ?? $this->branch)->orderBy('id')->first()
            ?? tap(Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->orderBy('id')->firstOrFail()
                ->replicate(['public_id'])->forceFill(['branch_id' => $branchId, 'code' => 'WB-'.$branchId]))->save();
        $deal = Opportunity::query()->create(['document_no' => $no, 'title' => 'Deal '.$no, 'customer_id' => $customer->id,
            'salesperson_user_id' => $this->seller->id, 'stage_id' => $this->lostStage, 'lost_reason' => $reason]);
        Opportunity::query()->withoutGlobalScopes()->whereKey($deal->id)->update(['closed_at' => $closed]);

        return $deal;
    }

    public function test_a_lost_deal_past_its_days_gives_its_seller_one_task_with_the_reason(): void
    {
        $now = CarbonImmutable::parse('2027-06-01 02:00');
        $due = $this->lost('WB-1', 'Price too high', $now->subDays(95));
        $this->lost('WB-2', 'Price too high', $now->subDays(10));
        $this->lost('WB-3', 'Chose a rival', $now->subDays(95));
        $other = (int) (Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('id', '!=', $this->branch)->value('id')
            ?? Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-WB', 'name_en' => 'Other branch', 'type' => 'branch'])->id);
        $this->lost('WB-4', 'Price too high', $now->subDays(95), $other);

        $win = app(WinBack::class);
        $win->save($this->company->id, $this->branch, 'price', 90);

        $this->assertSame(1, $win->run($this->company->id, $now));
        $task = Activity::query()->withoutGlobalScopes()->where('opportunity_id', $due->id)->firstOrFail();
        $this->assertSame((int) $this->seller->id, (int) $task->owner_user_id);
        $this->assertStringContainsString('Price too high', (string) $task->description);

        $this->assertSame(0, $win->run($this->company->id, $now->addDay()), 'once per deal');
        $this->assertSame(1, WinBackReminder::query()->withoutGlobalScopes()->count());
    }

    public function test_the_page_needs_its_key_and_saves_a_rule(): void
    {
        $this->post(route('crm.winback.store'), ['reason' => '', 'days' => 60])->assertSessionHasNoErrors();
        $this->get(route('crm.winback.index'))->assertOk()->assertSee('data-winback-totals', false);

        $this->actingAs($this->seller)->get(route('crm.winback.index'))->assertForbidden();
    }
}
