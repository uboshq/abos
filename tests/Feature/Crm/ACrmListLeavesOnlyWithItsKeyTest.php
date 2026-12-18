<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\ListExport;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\ExportLog;
use App\Models\User;
use App\Modules\Crm\Services\CrmExportRules;
use App\Modules\Crm\Services\Knowledge;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM চতুর্থ ফাঁক ৩০ — CRM-এর তালিকা নামানো ([[CrmExportRules]], [[ExportListing]], [[CrmExportLogController]])।
 *
 * ⛔ যা ধরে: সাধারণ চাবি থাকলেও crm.export ছাড়া CRM-এর ফাইল নয় (৪০৩), অন্য মডিউলের তালিকায় কিছু বদলায় না; নামালে খাতায় বসে;
 *   সীমা পেরোলে প্রথম সারিগুলোই থাকে আর মোট বাদ; খাতার পাতা নিজের চাবিতে।
 */
final class ACrmListLeavesOnlyWithItsKeyTest extends TestCase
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
        foreach ([CrmExportRules::PERMISSION, 'crm.export.log'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $this->owner->revokePermissionTo([CrmExportRules::PERMISSION, 'crm.export.log']);
        $this->keys();
    }

    private function keys(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->owner = $this->owner->fresh();
        $this->actingAs($this->owner);
    }

    public function test_a_crm_file_needs_its_own_key_and_lands_in_the_log(): void
    {
        $this->assertTrue($this->owner->can('system_admin.list.export'), 'the general key is there');
        app(Knowledge::class)->write($this->company->id, ['title' => 'Warranty days', 'body' => 'One year.'], $this->owner->id);

        $this->get(route('crm.kb.index', ['export' => 'csv']))->assertForbidden();
        $this->assertSame(0, ExportLog::query()->where('route', 'crm.kb.index')->count());

        $this->owner->givePermissionTo([CrmExportRules::PERMISSION, 'crm.export.log']);
        $this->keys();
        $this->get(route('crm.kb.index', ['export' => 'csv']))->assertOk()->assertSee('Warranty days');
        $this->assertSame(1, ExportLog::query()->where('route', 'crm.kb.index')->count());

        $this->get(route('crm.exports.index'))->assertOk()->assertSee('crm.kb.index')->assertSee('data-export-row', false);
    }

    public function test_a_file_past_the_limit_keeps_the_first_rows_and_drops_the_total(): void
    {
        $export = app(ListExport::class);
        $export->reset();
        $export->capture([['key' => 'name', 'label' => 'Name']], [['name' => 'a'], ['name' => 'b'], ['name' => 'c']], fn ($row, $col) => $row[$col['key']]);

        $this->assertFalse($export->capRows(5));
        $this->assertTrue($export->capRows(2));
        $this->assertSame(2, $export->rowCount());
    }

    public function test_the_log_page_needs_its_key(): void
    {
        $this->get(route('crm.exports.index'))->assertForbidden();
    }
}
