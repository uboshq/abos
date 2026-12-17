<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\ImportRunner;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Imports\LeadImporter;
use App\Modules\Sales\Models\Lead;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM বাড়তি অংশ — লিড একসাথে ফাইল থেকে (১৭ ডিসেম্বর ২০২৬): ABOS-এর ইমপোর্টের ইঞ্জিনে, আগে দেখা তারপর বসানো,
 * বসায় LeadService — একই মোবাইলের খোলা লিড থাকলে সারিটা ভুল।
 */
final class LeadsComeInFromAFileTest extends TestCase
{
    use RefreshDatabase;

    private function row(array $over = []): array
    {
        return $over + ['name' => 'Karim Store', 'contact_person' => 'Karim', 'phone' => '+880 1811-000999', 'email' => '', 'address' => '',
            'source' => 'referral', 'owner_email' => '', 'notes' => 'From the fair'];
    }

    public function test_a_lead_file_is_checked_first_and_then_comes_in_through_the_lead_service(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        $this->assertSame(LeadImporter::class, app(ImportRunner::class)->available()['lead'] ?? null, 'the owner sees the lead import');

        $importer = app(LeadImporter::class);
        $this->assertSame([], $importer->check($this->row()));
        $this->assertNotSame([], $importer->check($this->row(['phone' => '', 'email' => ''])), 'no way to reach the lead');
        $this->assertNotSame([], $importer->check($this->row(['source' => 'magic'])));
        $this->assertNotSame([], $importer->check($this->row(['owner_email' => 'nobody@nowhere.test'])));
        $this->assertNotSame([], $importer->check($this->row(['email' => 'not-an-email'])));

        $importer->import($this->row());
        $lead = Lead::query()->withoutGlobalScopes()->where('phone', '01811000999')->sole();
        $this->assertSame('referral', $lead->source);
        $this->assertSame((int) $company->id, (int) $lead->company_id);
        $this->assertNotEmpty($lead->document_no, 'numbered like a lead written by hand');

        $this->assertContains('already an open lead with this phone or email', $importer->check($this->row(['phone' => '01811000999'])));
    }
}
