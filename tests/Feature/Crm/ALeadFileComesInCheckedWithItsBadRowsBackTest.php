<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\AssignmentMember;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Sales\Models\Lead;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৫০ — লিডের CSV আমদানি: আগে দেখা, ভুল সারির ফাইল (কারণসহ, একবার, নিজের সেশনে), নকল ৪৬-এর চাবিতে
 * (একই ফাইলের আগের সারিসহ), মালিক না দিলে বণ্টনের নিয়ম ([[LeadImporter]], [[ImportRunner::errorRows()]])।
 */
final class ALeadFileComesInCheckedWithItsBadRowsBackTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    private function file(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'abos-leads').'.csv';
        file_put_contents($path, implode("\n", [
            'name,contact_person,phone,email,address,source,owner_email,notes,branch_code',
            'Nadia Traders,Nadia,01712345601,,,,,,',
            'Bad Mail Co,,,not-an-email,,,,,',
            'Twin One,,01712345602,,,,,,',
            'Twin Two,,+8801712345602,,,,,,',
            '=1+2,,,,,,,,',
        ])."\n");

        return new UploadedFile($path, 'leads.csv', 'text/csv', null, true);
    }

    public function test_the_preview_hands_back_a_file_of_bad_rows_once(): void
    {
        $this->post(route('system_admin.import.check'), ['kind' => 'lead', 'file' => $this->file()])->assertRedirect()->assertSessionHasNoErrors();
        $token = session('import_error_file');
        $this->assertIsString($token);
        $this->assertSame(0, Lead::query()->whereIn('name', ['Nadia Traders', 'Twin One'])->count(), 'a preview saves nothing');

        $this->get(route('system_admin.import.index'))->assertOk()->assertSee('data-import-error-file', false);

        $csv = $this->get(route('system_admin.import.errors', $token))->assertOk()->streamedContent();
        $this->assertStringContainsString('line,error', $csv);
        $this->assertStringContainsString('Bad Mail Co', $csv);
        $this->assertStringContainsString('Twin Two', $csv);
        $this->assertStringContainsString('earlier row of this file', $csv);
        $this->assertStringNotContainsString('Nadia Traders', $csv);
        $this->assertStringContainsString("'=1+2", $csv, 'a formula cell is defused');

        $this->get(route('system_admin.import.errors', $token))->assertNotFound();
    }

    public function test_another_session_cannot_take_the_file(): void
    {
        $this->post(route('system_admin.import.check'), ['kind' => 'lead', 'file' => $this->file()])->assertRedirect();
        $token = session('import_error_file');
        $this->flushSession();

        $this->get(route('system_admin.import.errors', $token))->assertNotFound();
    }

    public function test_good_rows_come_in_through_the_rules_and_a_plus_880_twin_of_an_open_lead_is_refused(): void
    {
        $seller = User::factory()->create(['email' => 'import@rule.test', 'is_active' => true]);
        $rule = AssignmentRule::query()->create(['name' => 'Imported', 'source' => 'other', 'method' => 'round_robin', 'sort_order' => 0]);
        AssignmentMember::query()->create(['rule_id' => $rule->id, 'user_id' => $seller->id, 'sort_order' => 0]);

        $this->post(route('system_admin.import.store'), ['kind' => 'lead', 'file' => $this->file()])->assertRedirect()->assertSessionHasNoErrors();

        $nadia = Lead::query()->where('name', 'Nadia Traders')->firstOrFail();
        $this->assertSame((int) $seller->id, (int) $nadia->owner_user_id);
        $this->assertSame(1, Lead::query()->where('name', 'Twin One')->count());
        $this->assertSame(0, Lead::query()->where('name', 'Twin Two')->count());
        $this->assertIsString(session('import_error_file'));
    }
}
