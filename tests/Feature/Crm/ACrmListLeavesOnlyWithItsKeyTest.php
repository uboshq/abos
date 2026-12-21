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
use Tests\Concerns\TakesKeysAway;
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
    use TakesKeysAway;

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
        $this->owner = $this->takeKeys($this->owner, [CrmExportRules::PERMISSION, 'crm.export.log']);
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
        $this->assertSame(2, $export->cutAt());

        /* ⓘ abos-64-এর পর্যালোচনা: কাটা ফাইলের ভেতরেই লেখা থাকে, কেবল খাতায় নয় */
        $note = __('core.listing.cut_by_rule', ['n' => 2]);
        $this->assertStringContainsString($note, (string) $export->csv());
        $json = json_decode((string) $export->json(), true);
        $this->assertSame(2, $json['cut_at']);
        $this->assertSame($note, $json['note']);
        $this->assertNull($json['grand_total']);

        $export->reset();
        $this->assertNull($export->cutAt(), 'a new request starts uncut');
    }

    /** ⭐ abos-64-এর পর্যালোচনা: নিয়ম পাশাপাশি থাকে — CRM-এর নিয়ম `export_rules`-এ, খাতা প্রথম অ-null উত্তর নেয় */
    public function test_module_export_rules_sit_side_by_side_in_one_book(): void
    {
        $book = app(\App\Core\Contracts\ExportRules::class);
        $this->assertInstanceOf(\App\Core\Services\ExportRuleBook::class, $book);

        $crm = \Illuminate\Http\Request::create('/crm/kb');
        $crm->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', 'crm/kb', []))->name('crm.kb.index'));
        $this->assertSame(['permission' => CrmExportRules::PERMISSION, 'max_rows' => CrmExportRules::MAX_ROWS], $book->for($crm));

        $other = \Illuminate\Http\Request::create('/customers');
        $other->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', 'customers', []))->name('customer.index'));
        $this->assertNull($book->for($other), 'a list of another module keeps only the general key');

        $crmModule = collect(app(\App\Core\Module\ModuleRegistry::class)->all())->first(fn ($m) => $m->code === 'crm');
        $this->assertContains(CrmExportRules::class, $crmModule->exportRules);
        $this->assertArrayNotHasKey(\App\Core\Contracts\ExportRules::class, $crmModule->bindings, 'a binding would hide every other module rule');
    }

    /** ⭐ abos-64-এর পর্যালোচনা: যাঁর সাধারণ চাবি আর CRM-এর চাবি ছিল, তিনি নতুন চাবিও পান — আগে যা পারতেন, এখনো পারেন */
    public function test_who_could_export_crm_lists_before_still_can(): void
    {
        $role = \Spatie\Permission\Models\Role::findOrCreate('CRM export keeper '.uniqid(), 'web');
        $role->givePermissionTo(['system_admin.list.export', Permission::findOrCreate('crm.lead.view', 'web')]);
        $bare = \Spatie\Permission\Models\Role::findOrCreate('List only '.uniqid(), 'web');
        $bare->givePermissionTo('system_admin.list.export');
        Permission::query()->where('name', CrmExportRules::PERMISSION)->first()?->roles()->detach([$role->id, $bare->id]);

        (require base_path('app/Modules/Crm/Database/Migrations/2027_12_29_270000_who_could_export_crm_lists_still_can.php'))->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertTrue($role->fresh()->hasPermissionTo(CrmExportRules::PERMISSION), 'list.export + a crm key → crm.export');
        $this->assertFalse($bare->fresh()->hasPermissionTo(CrmExportRules::PERMISSION), 'list.export alone opens nothing new');
    }

    public function test_the_log_page_needs_its_key(): void
    {
        $this->get(route('crm.exports.index'))->assertForbidden();
    }
}
