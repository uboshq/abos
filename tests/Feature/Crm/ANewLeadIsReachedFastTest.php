<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\TrackedEmail;
use App\Modules\Crm\Services\SpeedToLead;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২২ — স্পিড-টু-লিড ([[SpeedToLead]], [[LeadFacts]])।
 *
 * ⛔ যা ধরে: প্রথম ছোঁয়া = হয়ে যাওয়া কল/মিটিং/ভিজিট বা পাঠানো ইমেইল, যেটা আগে; খোলা কাজ ছোঁয়া নয়; মাঝের সময় আর
 *   এক ঘণ্টা/এক দিনের হার; এখনো না-ছোঁয়া লিড তালিকায়; চাবি ছাড়া পাতা বন্ধ।
 */
final class ANewLeadIsReachedFastTest extends TestCase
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
        Permission::findOrCreate('crm.speed.view', 'web');
        $this->owner->givePermissionTo('crm.speed.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    private function lead(string $name, CarbonImmutable $at): Lead
    {
        $lead = app(LeadService::class)->create(['name' => $name, 'phone' => '0171'.random_int(1000000, 9999999), 'source' => 'other',
            'status' => Lead::NEW, 'owner_user_id' => $this->owner->id, 'branch_id' => $this->branch], $this->owner);
        DB::table('sal_leads')->where('id', $lead->id)->update(['created_at' => $at]);

        return $lead;
    }

    private function activity(Lead $lead, string $kind, string $status, ?CarbonImmutable $doneAt): void
    {
        Activity::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->branch, 'kind' => $kind, 'subject' => 'Touch',
            'due_at' => $doneAt ?? now(), 'owner_user_id' => $this->owner->id, 'lead_id' => $lead->id, 'status' => $status, 'done_at' => $doneAt,
            'call_direction' => $kind === 'call' ? 'out' : null, 'created_by' => $this->owner->id]);
    }

    public function test_the_first_touch_counts_and_an_untouched_lead_waits_in_the_list(): void
    {
        $now = CarbonImmutable::now()->startOfMinute();
        $quick = $this->lead('Quick Reply', $now->subHours(5));
        $slow = $this->lead('Slow Reply', $now->subHours(30));
        $this->lead('Nobody Yet', $now->subHours(3));

        /* ⓘ quick: ইমেইল ২০ মিনিটে, পরে কল — ইমেইলই প্রথম */
        TrackedEmail::query()->create(['company_id' => $this->company->id, 'user_id' => $this->owner->id, 'lead_id' => $quick->id,
            'to_email' => 'quick@example.com', 'subject' => 'Hello', 'body' => 'Hi', 'track_token' => Str::random(40), 'sent_at' => $now->subHours(5)->addMinutes(20)]);
        $this->activity($quick, 'call', 'done', $now->subHours(4));
        /* ⓘ slow: খোলা কাজ ছোঁয়া নয়; ভিজিট ২৬ ঘণ্টায় */
        $this->activity($slow, 'todo', 'done', $now->subHours(29));
        $this->activity($slow, 'visit', 'open', null);
        $this->activity($slow, 'visit', 'done', $now->subHours(4));

        $found = app(SpeedToLead::class)->report($this->owner, $now->subDays(2), $now);

        $this->assertSame(3, $found['all']['leads']);
        $this->assertSame(2, $found['all']['touched']);
        $this->assertSame(1, $found['all']['waiting']);
        /* ⓘ ২০ আর ১৫৬০ মিনিটের মাঝ = ৭৯০ */
        $this->assertSame(790, $found['all']['median']);
        $this->assertSame(33, $found['all']['hour']);
        $this->assertSame(33, $found['all']['day']);
        $this->assertSame(['Nobody Yet'], array_column($found['rows'], 'name'));

        $this->get(route('crm.speed.index', ['from' => $now->subDays(2)->toDateString(), 'to' => $now->toDateString()]))
            ->assertOk()->assertSee('Nobody Yet')->assertDontSee('Quick Reply');
    }

    public function test_the_page_needs_its_key(): void
    {
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branch]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);

        $this->actingAs($clerk)->get(route('crm.speed.index'))->assertForbidden();
    }
}
