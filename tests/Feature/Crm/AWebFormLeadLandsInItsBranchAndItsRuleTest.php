<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\AssignmentMember;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Crm\Models\WebFormEntry;
use App\Modules\Crm\Services\WebForms;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪৭ — শাখার ওয়েব-ফর্মের লিড বণ্টনের নিয়মে যায়, ফাঁদের ঘরে স্প্যাম, আর "+880…" / "0…" একই মানুষ
 * ([[WebForms]], [[LeadAssignment]])। নামওয়ালা throttle (crm-web-form) রুটেই।
 */
final class AWebFormLeadLandsInItsBranchAndItsRuleTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branchId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function token(): string
    {
        return app(WebForms::class)->create($this->company->id, ['branch_id' => $this->branchId, 'name' => 'Site', 'owner_user_id' => $this->owner->id])->token;
    }

    public function test_a_form_lead_goes_to_the_web_form_rule(): void
    {
        $seller = User::factory()->create(['email' => 'web@rule.test', 'is_active' => true]);
        $rule = AssignmentRule::query()->create(['name' => 'Website', 'source' => 'web_form', 'method' => 'round_robin', 'sort_order' => 0]);
        AssignmentMember::query()->create(['rule_id' => $rule->id, 'user_id' => $seller->id, 'sort_order' => 0]);
        $token = $this->token();
        auth()->logout();

        $this->postJson(route('api.crm.forms.submit', $token), ['name' => 'Mita', 'phone' => '01711000884'])->assertSuccessful();

        $entry = WebFormEntry::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('lead', $entry->status);
        $lead = Lead::query()->withoutGlobalScopes()->findOrFail($entry->lead_id);
        $this->assertSame($this->branchId, (int) $lead->branch_id);
        $this->assertSame((int) $seller->id, (int) $lead->owner_user_id);
        $this->assertSame((int) $rule->id, (int) $lead->assigned_by_rule_id);
    }

    public function test_the_honeypot_makes_spam_and_no_lead(): void
    {
        $before = Lead::query()->withoutGlobalScopes()->count();
        $entry = app(WebForms::class)->submit($this->token(), ['name' => 'Bot', 'phone' => '01711000885', 'website' => 'http://spam.test']);

        $this->assertSame('spam', $entry->status);
        $this->assertSame($before, Lead::query()->withoutGlobalScopes()->count());
    }

    public function test_a_plus_880_number_joins_the_open_lead_written_with_a_zero(): void
    {
        $lead = app(LeadService::class)->create(['name' => 'Karim', 'phone' => '01711000886', 'source' => 'other', 'owner_user_id' => $this->owner->id], $this->owner);
        $entry = app(WebForms::class)->submit($this->token(), ['name' => 'Karim', 'phone' => '+8801711000886']);

        $this->assertSame('duplicate', $entry->status);
        $this->assertSame((int) $lead->id, (int) $entry->lead_id);
    }
}
