<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TeamMember;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ জমা দেওয়া রিপোর্ট — নমুনা v4-এর পর্দা ১৮ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কেবল আমার লেখা; পাঁচ ট্যাব সংখ্যাসহ; "কার কাছে" অপেক্ষায় AM, সিদ্ধান্তে যিনি দিলেন; ফেরতের কারণ দেখা যায়;
 *   "ঠিক করুন" কেবল খসড়া আর ফেরতে; ট্যাবের মোট = সারিগুলোর যোগ।
 */
final class MySubmittedEntriesShowOnlyMineByStateTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $sr;

    private User $am;

    private User $other;

    private Distributor $distributor;

    private TeamMember $srMember;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-05 11:40:00');

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->sr = $this->person(['sales_intel.view', 'sales_intel.entry.create'], 'রফিকুল ইসলাম');
        $this->am = $this->person(['sales_intel.view', 'sales_intel.entry.approve'], 'মাহমুদ হাসান');
        $this->other = $this->person(['sales_intel.view', 'sales_intel.entry.create'], 'অন্য SR');

        $territory = GeoUnit::query()->create(['level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->distributor = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
        $boss = TeamMember::query()->create(['code' => 'T-041', 'name' => 'মাহমুদ হাসান', 'position' => 'am', 'user_id' => $this->am->id]);
        $this->srMember = TeamMember::query()->create(['code' => 'T-101', 'name' => 'রফিকুল ইসলাম', 'position' => 'sr', 'reports_to_id' => $boss->id, 'user_id' => $this->sr->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_my_entries_show_counted_by_state_with_who_has_them_and_the_reason(): void
    {
        $this->entry($this->sr, 'draft', '500');
        $waitA = $this->entry($this->sr, 'submitted', '1260', 'return', submitted: '2026-12-05 11:40');
        $waitB = $this->entry($this->sr, 'submitted', '12480', 'secondary', submitted: '2026-12-04 21:05');
        $back = $this->entry($this->sr, 'returned', '9150', 'delivery', decidedBy: $this->am, note: 'পৌঁছানো 4 কার্টন 22 পিস — কারণ লিখুন');
        $ok = $this->entry($this->sr, 'approved', '46500', decidedBy: $this->am);
        $theirs = $this->entry($this->other, 'submitted', '77777');

        $this->actingAs($this->sr);
        $page = $this->get(route('sales_intel.submitted.index'))->assertOk();
        $this->assertSame(['draft' => 1, 'waiting' => 2, 'returned' => 1, 'approved' => 1, 'rejected' => 0], $page->viewData('counts'));
        $ids = collect($page->viewData('rows')->items())->pluck('id')->sort()->values()->all();
        $this->assertSame([$waitA->id, $waitB->id], $ids, '⛔ অন্যের বা অন্য অবস্থার এন্ট্রি "অপেক্ষায়"-তে।');
        $this->assertSame(0, bccomp($page->viewData('total'), '13740', 4), 'অপেক্ষার মোট ১,২৬০ + ১২,৪৮০ = ১৩,৭৪০');
        $page->assertSee('AM মাহমুদ হাসান')->assertSee('৳13,740.00')->assertSee('আজ 11:40')->assertSee('গতকাল 21:05')
            ->assertDontSee('77,777')->assertDontSee(route('sales_intel.entries.edit', $waitA->id));
        $this->assertNotContains($theirs->id, $ids);

        $returned = $this->get(route('sales_intel.submitted.index', ['tab' => 'returned']))->assertOk()
            ->assertSee('পৌঁছানো 4 কার্টন 22 পিস — কারণ লিখুন')->assertSee('মাহমুদ হাসান')
            ->assertSee(route('sales_intel.entries.edit', $back->id), false);
        $this->assertSame([$back->id], collect($returned->viewData('rows')->items())->pluck('id')->all());

        $this->get(route('sales_intel.submitted.index', ['tab' => 'approved']))->assertOk()
            ->assertDontSee(route('sales_intel.entries.edit', $ok->id), false);

        // ⓘ নম্বর দিয়ে খোঁজা
        $found = $this->get(route('sales_intel.submitted.index', ['q' => 'SI-'.$waitB->id]))->assertOk();
        $this->assertSame([$waitB->id], collect($found->viewData('rows')->items())->pluck('id')->all());
    }

    public function test_someone_who_never_writes_entries_cannot_open_it(): void
    {
        $this->actingAs($this->am)->get(route('sales_intel.submitted.index'))->assertForbidden();
    }

    private function entry(User $by, string $status, string $amount, string $kind = 'secondary', ?string $submitted = null, ?User $decidedBy = null, ?string $note = null): Entry
    {
        $e = new Entry(['kind' => $kind, 'mode' => 'value', 'entry_date' => '2026-12-04', 'distributor_id' => $this->distributor->id,
            'sr_member_id' => $this->srMember->id, 'source' => 'sr']);
        $e->forceFill(['status' => $status, 'gross_amount' => $amount, 'net_amount' => $amount, 'created_by' => $by->id,
            'submitted_at' => $submitted ?? ($status === 'draft' ? null : '2026-12-04 10:00'),
            'decided_by' => $decidedBy?->id, 'decided_at' => $decidedBy ? now() : null, 'decision_note' => $note])->save();

        return $e;
    }

    private function person(array $keys, string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh() ?? $user;
    }
}
