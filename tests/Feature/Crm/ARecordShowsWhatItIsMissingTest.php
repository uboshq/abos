<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Services\DataQuality;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৫ — ডেটার মান ([[DataQuality]], [[FieldFill]], [[LeadFacts]])।
 *
 * ⛔ যা ধরে: কম-পূর্ণ রেকর্ড আগে, ফাঁকা ঘরের নামসহ; শুধু-ফাঁকা-জায়গা লেখা ভরা নয়; হারানো লিড গোনায় নেই;
 *   ৯০ দিন ছোঁয়া হয়নি এমন খোলা লিড আলাদা তালিকায়, সম্প্রতি কাজ হলে নয়; চাবি ছাড়া পাতা বন্ধ; কিছু বদলায় না।
 */
final class ARecordShowsWhatItIsMissingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        Permission::findOrCreate('crm.quality.view', 'web');
        $this->owner->givePermissionTo('crm.quality.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
        DB::table('sal_leads')->delete();
    }

    private function lead(string $name, array $more = []): Lead
    {
        return app(LeadService::class)->create(['name' => $name, 'phone' => '0171'.random_int(1000000, 9999999), 'source' => 'other',
            'status' => Lead::NEW, 'owner_user_id' => $this->owner->id, 'branch_id' => $this->branch] + $more, $this->owner);
    }

    public function test_the_least_complete_lead_comes_first_with_its_empty_fields_named(): void
    {
        $full = $this->lead('Full Lead', ['email' => 'full@example.com', 'contact_person' => 'Rahim', 'address' => 'Dhaka', 'expected_value' => '5000']);
        $thin = $this->lead('Thin Lead', ['contact_person' => '   ']);
        $lost = $this->lead('Lost Lead');
        DB::table('sal_leads')->where('id', $lost->id)->update(['status' => Lead::LOST, 'lost_reason' => 'price']);

        $found = app(DataQuality::class)->of('leads', $this->owner);

        $this->assertSame(2, $found['total'], 'a lost lead is not in the count');
        $rows = collect($found['rows']->items());
        $this->assertSame($thin->id, $rows->first()['id']);
        $this->assertContains('email', $rows->first()['missing']);
        $this->assertContains('contact_person', $rows->first()['missing'], 'spaces alone are not a filled field');
        $this->assertNotContains('phone', $rows->first()['missing']);
        $fullRow = $rows->firstWhere('id', $full->id);
        $this->assertGreaterThan($rows->first()['score'], $fullRow['score']);
        $this->assertSame(100, $found['fill']['phone']);
        $this->assertSame(50, $found['fill']['email']);
    }

    public function test_an_open_lead_untouched_for_ninety_days_is_listed_until_someone_works_on_it(): void
    {
        $old = $this->lead('Forgotten Lead');
        $worked = $this->lead('Worked Lead');
        $this->lead('New Lead');
        $long = CarbonImmutable::now()->subDays(120);
        DB::table('sal_leads')->whereIn('id', [$old->id, $worked->id])->update(['updated_at' => $long]);
        Activity::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->branch, 'kind' => 'call', 'subject' => 'Call',
            'due_at' => now(), 'owner_user_id' => $this->owner->id, 'lead_id' => $worked->id, 'status' => 'done', 'done_at' => now()->subDays(3),
            'call_direction' => 'out', 'created_by' => $this->owner->id]);

        $quiet = app(DataQuality::class)->quietLeads($this->owner);

        $this->assertSame([$old->id], array_column($quiet, 'id'));
    }

    public function test_the_page_shows_each_object_and_is_shut_without_the_key(): void
    {
        $this->lead('Page Lead');
        $before = DB::table('sal_leads')->max('updated_at');

        foreach (['leads', 'customers', 'contacts'] as $object) {
            $this->get(route('crm.quality.index', ['object' => $object]))->assertOk()->assertSee('data-quality-totals', false);
        }
        $this->get(route('crm.quality.index'))->assertOk()->assertSee('Page Lead')->assertSee('data-quality-quiet', false);
        $this->assertSame($before, DB::table('sal_leads')->max('updated_at'), 'looking changes nothing');

        $this->owner->revokePermissionTo('crm.quality.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
        $this->get(route('crm.quality.index'))->assertForbidden();
    }
}
