<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\ImportRunner;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Imports\ConsentImporter;
use App\Modules\Crm\Imports\KbArticleImporter;
use App\Modules\Crm\Models\ContactConsent;
use App\Modules\Crm\Models\KbArticle;
use App\Modules\Crm\Services\Events;
use App\Modules\Crm\Services\Knowledge;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM ইমপোর্ট/এক্সপোর্ট (১৮ ডিসেম্বর ২০২৬) — ABOS-এর একই ইঞ্জিনে।
 *
 * - সম্মতি ফাইল থেকে: শাখা ধরে, উৎস 'import'; অন্য শাখার কোড, ভবিষ্যতের দিন, অজানা পথ — ভুল।
 * - জ্ঞানভাণ্ডারের লেখা ফাইল থেকে: খসড়া হয়ে, একই শিরোনাম দুবার নয়।
 * - CRM তালিকা আর ইভেন্টের নাম-লেখানোদের তালিকা CSV হয়ে নামে (চাবি থাকলে)।
 */
final class CrmDataComesInAndGoesOutTest extends TestCase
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
        /* ⓘ CRM চতুর্থ ফাঁক ৩০ — CRM-এর তালিকা নামাতে সাধারণ চাবির ওপরে crm.export ([[CrmExportRules]]) */
        \Spatie\Permission\Models\Permission::findOrCreate('crm.export', 'web');
        $this->owner->givePermissionTo('crm.export');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner);
    }

    public function test_consent_comes_in_from_a_file_branch_by_branch(): void
    {
        $this->assertSame(ConsentImporter::class, app(ImportRunner::class)->available()['crm_consent'] ?? null);
        $importer = app(ConsentImporter::class);
        $row = ['customer_code' => '', 'branch_code' => '', 'phone' => '01711000991', 'email' => '', 'channel' => 'sms', 'state' => 'opt_out', 'said_at' => '2026-11-01', 'proof' => 'old system'];

        $this->assertSame([], $importer->check($row));
        $this->assertNotSame([], $importer->check(['channel' => 'pigeon'] + $row));
        $this->assertNotSame([], $importer->check(['state' => 'maybe'] + $row));
        $this->assertNotSame([], $importer->check(['said_at' => '2099-01-01'] + $row));
        $this->assertNotSame([], $importer->check(['phone' => ''] + $row), 'nobody to hold the answer');
        $this->assertNotSame([], $importer->check(['customer_code' => 'NO-SUCH'] + $row));

        $importer->import($row);
        $c = ContactConsent::query()->withoutGlobalScopes()->where('phone', '01711000991')->sole();
        $this->assertSame($this->branchId, (int) $c->branch_id);
        $this->assertSame('import', $c->source instanceof \BackedEnum ? $c->source->value : $c->source);
        $this->assertSame('2026-11-01', $c->said_at->format('Y-m-d'));

        /* ⛔ খোলা শাখা ছাড়া অন্য শাখার কোড চলে না */
        $other = $this->company->branches()->where('id', '!=', $this->branchId)->value('code');
        if ($other !== null) {
            $this->assertNotSame([], $importer->check(['branch_code' => $other] + $row));
        }
    }

    public function test_knowledge_articles_come_in_as_drafts_and_never_twice(): void
    {
        $this->assertSame(KbArticleImporter::class, app(ImportRunner::class)->available()['crm_kb'] ?? null);
        $importer = app(KbArticleImporter::class);
        $row = ['title' => 'How to reset the router', 'body' => 'Hold the button for ten seconds.', 'category' => 'Network', 'for_customers' => 'yes'];

        $this->assertSame([], $importer->check($row));
        $this->assertNotSame([], $importer->check(['body' => ''] + $row));
        $importer->import($row);

        $a = KbArticle::query()->where('title', 'How to reset the router')->sole();
        $this->assertSame('draft', $a->status);
        $this->assertTrue((bool) $a->for_customers);
        $this->assertNotSame([], $importer->check($row), 'the same title twice');
    }

    public function test_crm_lists_and_the_people_of_an_event_go_out_as_csv(): void
    {
        app(Knowledge::class)->write($this->company->id, ['title' => 'Warranty days', 'body' => 'One year.'], $this->owner->id);
        $this->get(route('crm.kb.index', ['export' => 'csv']))->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')->assertSee('Warranty days');

        $event = app(Events::class)->create($this->company->id, $this->branchId, ['title' => 'Launch day', 'starts_at' => now()->addDays(3)->format('Y-m-d 10:00'),
            'ends_at' => now()->addDays(3)->format('Y-m-d 12:00'), 'seats' => 10], $this->owner->id);
        app(Events::class)->register($event, ['name' => 'Rina Akter', 'phone' => '01711000992']);

        $this->get(route('crm.event.show', $event->id))->assertOk()->assertSee('Rina Akter');
        $this->get(route('crm.event.show', [$event->id, 'export' => 'csv']))->assertOk()->assertSee('Rina Akter');
    }
}
