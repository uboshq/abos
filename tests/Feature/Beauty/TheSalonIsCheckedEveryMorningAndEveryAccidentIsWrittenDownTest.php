<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\ShopFloor\Incident;
use App\Modules\Beauty\Models\ShopFloor\ShopCheck;
use App\Modules\Beauty\Models\ShopFloor\ShopChecklist;
use App\Modules\Beauty\Support\BranchClock;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ দোকান চালানো (পরিকল্পনা §13-90, §13-91): সকালের খোলা/রাতের বন্ধ/পরিচ্ছন্নতার চেকলিস্ট শাখায় দিনে একবার, কোনটা বাকি
 *   তা গোনা থাকে; ঘটনা (দুর্ঘটনা, অভিযোগ) লেখা হয় শাখার ঘড়িতে, রাখা UTC-তে, খোলা থাকে যতক্ষণ না কী করা হলো লিখে বন্ধ হয়;
 *   অন্য শাখার মানুষ এই শাখায় লিখতে বা বন্ধ করতে পারেন না (৪০৪)।
 */
final class TheSalonIsCheckedEveryMorningAndEveryAccidentIsWrittenDownTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->branch = (int) CompanyContext::branchId();
        $this->company = (int) $company->id;
    }

    public function test_a_checklist_is_done_once_a_day_and_what_was_missed_stays_counted(): void
    {
        $this->post(route('beauty.shop_check.lists.store'), ['kind' => 'open', 'name' => 'Morning', 'items' => "Lights on\n\nTowels clean\nTill counted\n"])
            ->assertRedirect(route('beauty.shop_check.lists'));
        $list = ShopChecklist::query()->sole();
        $this->assertSame(['Lights on', 'Towels clean', 'Till counted'], $list->items, '⛔ খালি লাইন প্রশ্ন হয়ে বসল।');
        $this->get(route('beauty.shop_check.lists'))->assertOk()->assertSee('Morning');

        $this->get(route('beauty.shop_check.today'))->assertOk()->assertSee('Towels clean')->assertSee('data-shop-check="'.$list->public_id.'"', false);
        $this->post(route('beauty.shop_check.store', ['checklist' => $list->public_id]), ['branch_id' => $this->branch,
            'done' => [0 => '1', 2 => '1'], 'note' => [1 => 'Laundry late']])->assertSessionHas('status');

        $check = ShopCheck::query()->sole();
        $this->assertSame(BranchClock::today($this->branch)->toDateString(), substr((string) $check->getRawOriginal('day'), 0, 10), '⛔ দিন শাখার ঘড়িতে নয়।');
        $this->assertSame([2, 3], [$check->done_count, $check->item_count]);
        // ⓘ MySQL-এর JSON ঘর চাবির ক্রম নিজে সাজায় — মান মেলে, ক্রম নয়
        $this->assertEquals(['item' => 'Towels clean', 'done' => false, 'note' => 'Laundry late'], $check->answers[1]);

        // ⓘ একই দিনে দ্বিতীয়বার — আগেরটাই থাকে
        $this->post(route('beauty.shop_check.store', ['checklist' => $list->public_id]), ['branch_id' => $this->branch, 'done' => [0 => '1', 1 => '1', 2 => '1']])
            ->assertSessionHas('error');
        $this->assertSame(1, ShopCheck::query()->count());
        $this->assertSame(2, ShopCheck::query()->sole()->done_count, '⛔ আজকের চেকলিস্ট পরে বদলানো গেল।');
        $this->get(route('beauty.shop_check.today'))->assertOk()->assertSee('Laundry late');

        // ⓘ বন্ধ করা ছাঁচ আর আজকের পাতায় আসে না, পুরোনো জমা থাকে
        $this->post(route('beauty.shop_check.lists.toggle', ['checklist' => $list->public_id]))->assertRedirect();
        $this->assertFalse($list->fresh()->active);
        $this->post(route('beauty.shop_check.store', ['checklist' => $list->public_id]), ['branch_id' => $this->branch])->assertNotFound();
    }

    public function test_an_incident_is_logged_in_branch_time_and_closed_with_what_was_done(): void
    {
        $pro = Professional::query()->create(['display_name' => 'Rumi', 'engagement' => 'staff', 'home_branch_id' => $this->branch]);
        // ⓘ এক ঘণ্টা আগের, শাখার ঘড়িতে — আগে "আজ ১০:৩০" ছিল, আর সকাল ১০:৩০-এর আগে চালালে সেটাই ভবিষ্যৎ, ফর্ম ফেরত দিত (Mac tsa1, ২৩ ডিসেম্বর ২০২৬)
        $local = CarbonImmutable::now(BranchClock::zone($this->branch))->subHour()->second(0);
        $this->post(route('beauty.incident.store'), ['branch_id' => $this->branch, 'kind' => 'accident', 'severity' => 'high',
            'occurred_at' => $local->format('Y-m-d\TH:i'), 'professional_id' => $pro->id, 'summary' => 'Hot wax burn on wrist'])
            ->assertRedirect(route('beauty.incident.index'));

        $incident = Incident::query()->sole();
        $this->assertSame('open', $incident->state);
        $this->assertSame($local->utc()->format('Y-m-d H:i'), $incident->occurred_at->utc()->format('Y-m-d H:i'), '⛔ সময় UTC-তে রাখা হয়নি।');
        $this->get(route('beauty.incident.index'))->assertOk()->assertSee('Hot wax burn on wrist')->assertSee('data-incident-close', false);

        // ⓘ ভবিষ্যতের সময় নয়
        $this->post(route('beauty.incident.store'), ['branch_id' => $this->branch, 'kind' => 'complaint', 'severity' => 'low',
            'occurred_at' => BranchClock::today($this->branch)->addDays(2)->format('Y-m-d\TH:i'), 'summary' => 'x'])->assertSessionHasErrors('occurred_at');

        $this->post(route('beauty.incident.close', ['incident' => $incident->public_id]), [])->assertSessionHasErrors('action_taken');
        $this->post(route('beauty.incident.close', ['incident' => $incident->public_id]), ['action_taken' => 'Cold water, burn cream, manager called'])
            ->assertRedirect(route('beauty.incident.index'));
        $incident->refresh();
        $this->assertSame(['closed', 'Cold water, burn cream, manager called'], [$incident->state, $incident->action_taken]);
        $this->assertNotNull($incident->closed_by);
        $this->get(route('beauty.incident.index', ['state' => 'open']))->assertOk()->assertDontSee('Hot wax burn on wrist');
    }

    public function test_a_one_branch_person_cannot_write_or_close_for_another_branch(): void
    {
        $away = (int) Branch::query()->withoutGlobalScopes()->where('company_id', $this->company)->whereKeyNot($this->branch)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $away, 'ডেমোতে দ্বিতীয় শাখা নেই।');
        $list = ShopChecklist::query()->create(['kind' => 'hygiene', 'name' => 'Hygiene', 'items' => ['Sterilise tools'], 'active' => true]);
        $incident = Incident::query()->create(['branch_id' => $away, 'kind' => 'damage', 'severity' => 'low', 'occurred_at' => now(), 'summary' => 'Broken mirror', 'state' => 'open']);

        $clerk = User::factory()->create(['current_company_id' => $this->company]);
        $clerk->companies()->attach($this->company, ['is_active' => true]);
        UserDataScope::query()->create(['company_id' => $this->company, 'user_id' => $clerk->id, 'scope_type' => UserDataScope::BRANCH, 'scope_id' => $this->branch]);
        app(DataScope::class)->forget();
        $keys = ['beauty.view', 'beauty.checklist.do', 'beauty.incident.report', 'beauty.incident.close'];
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo($keys);
        $this->actingAs($clerk);

        $this->post(route('beauty.shop_check.store', ['checklist' => $list->public_id]), ['branch_id' => $away, 'done' => [0 => '1']])->assertNotFound();
        $this->post(route('beauty.incident.store'), ['branch_id' => $away, 'kind' => 'other', 'severity' => 'low',
            'occurred_at' => BranchClock::today($away)->format('Y-m-d\TH:i'), 'summary' => 'x'])->assertNotFound();
        $this->post(route('beauty.incident.close', ['incident' => $incident->public_id]), ['action_taken' => 'x'])->assertNotFound();
        $this->get(route('beauty.incident.index'))->assertOk()->assertDontSee('Broken mirror');
        $this->get(route('beauty.shop_check.today', ['branch' => $away]))->assertSessionHasErrors('branch');
        $this->get(route('beauty.shop_check.lists'))->assertForbidden();
        $this->assertSame(0, ShopCheck::query()->count());
        $this->assertSame('open', $incident->fresh()->state);
    }
}
