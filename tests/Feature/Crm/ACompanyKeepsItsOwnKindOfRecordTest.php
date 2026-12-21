<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\User;
use App\Modules\Crm\Models\CustomObject;
use App\Modules\Crm\Models\CustomRecord;
use App\Modules\Crm\Services\CustomObjects;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ নিজের ধরনের রেকর্ড (CRM ফাঁক-তালিকা: custom objects, ১৯ ডিসেম্বর ২০২৬) — ঘর ABOS-এর নিজস্ব ঘরের ইঞ্জিনে।
 *
 * - ধরন → ঘর (লেখা, সংখ্যা, বাছাই, দরকারি) → রেকর্ড; ঘরের যাচাই ইঞ্জিনের; ভুল হলে রেকর্ডও বসে না।
 * - জোড়া গ্রাহক এই শাখারই; তালিকা CSV হয়ে নামে, ঘরের মানসহ।
 * - চাবি ছাড়া কেবল নিজের দায়িত্বের রেকর্ড; ধরন বানানো আলাদা চাবিতে।
 */
final class ACompanyKeepsItsOwnKindOfRecordTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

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
        $this->homeTheDemoCustomers($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        /* ⓘ CRM চতুর্থ ফাঁক ৩০ — CRM-এর তালিকা নামাতে সাধারণ চাবির ওপরে crm.export ([[CrmExportRules]]) */
        \Spatie\Permission\Models\Permission::findOrCreate('crm.export', 'web');
        $this->owner->givePermissionTo('crm.export');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner);
    }

    private function warranty(): CustomObject
    {
        $this->post(route('crm.object.define'), ['name_en' => 'Warranty Card', 'links_to' => 'customer'])->assertRedirect();
        $kind = CustomObject::query()->where('name_en', 'Warranty Card')->sole();
        $this->assertSame('warranty_card', $kind->code);

        foreach ([
            ['label_en' => 'Serial', 'key' => 'serial', 'type' => 'text', 'is_required' => 1],
            ['label_en' => 'Months', 'key' => 'months', 'type' => 'number'],
            ['label_en' => 'Plan', 'key' => 'plan', 'type' => 'select', 'options' => 'Basic, Gold'],
        ] as $f) {
            $this->post(route('crm.object.field.add', $kind->id), $f)->assertSessionHasNoErrors();
        }

        return $kind;
    }

    public function test_a_kind_its_fields_and_its_records_come_through_the_one_field_engine(): void
    {
        $kind = $this->warranty();
        $this->assertSame(3, CustomField::query()->where('entity', 'crm_obj_'.$kind->id)->count());
        $this->post(route('crm.object.field.add', $kind->id), ['label_en' => 'Plan again', 'key' => 'plan', 'type' => 'text'])->assertSessionHasErrors('key');
        $this->post(route('crm.object.field.add', $kind->id), ['label_en' => 'Bad', 'key' => 'Bad Key', 'type' => 'text'])->assertSessionHasErrors('key');

        $customer = Customer::acrossDealers()->where('company_id', $this->company->id)->where('branch_id', $this->branchId)->orderBy('id')->firstOrFail();
        $this->post(route('crm.object.store', $kind->id), ['title' => 'Fridge W-1', 'customer_id' => $customer->id,
            'custom' => ['serial' => 'SN-777', 'months' => '24', 'plan' => 'Gold']])->assertSessionHasNoErrors();
        $record = CustomRecord::query()->sole();
        $this->assertSame((int) $customer->id, (int) $record->customer_id);
        $this->assertSame('SN-777', CustomFieldValue::query()->where('entity_id', $record->id)->whereHas('field', fn ($q) => $q->where('key', 'serial'))->value('value'));

        /* ইঞ্জিনের যাচাই — দরকারি ঘর ফাঁকা, অজানা বাছাই; রেকর্ডও বসে না */
        $this->post(route('crm.object.store', $kind->id), ['title' => 'No serial', 'custom' => ['plan' => 'Gold']])->assertSessionHasErrors();
        $this->post(route('crm.object.store', $kind->id), ['title' => 'Odd plan', 'custom' => ['serial' => 'X', 'plan' => 'Platinum']])->assertSessionHasErrors();
        $this->assertSame(1, CustomRecord::query()->count());

        $this->get(route('crm.object.show', $kind->id))->assertOk()->assertSee('Fridge W-1')->assertSee('SN-777');
        $this->get(route('crm.object.show', [$kind->id, 'export' => 'csv']))->assertOk()->assertSee('SN-777')->assertSee('Gold');

        $this->post(route('crm.object.update', [$kind->id, $record->id]), ['title' => 'Fridge W-1 (renewed)', 'customer_id' => $customer->id,
            'custom' => ['serial' => 'SN-777', 'months' => '36', 'plan' => 'Gold']])->assertRedirect(route('crm.object.show', $kind->id));
        $this->assertSame('Fridge W-1 (renewed)', $record->fresh()->title);
    }

    public function test_a_customer_of_another_branch_is_refused(): void
    {
        $kind = $this->warranty();
        /* ⓘ অন্য শাখা আর তার গ্রাহক পরীক্ষা নিজেই বানায় — ডেমোতে না থাকলে এড়িয়ে যাওয়া নয় */
        $away = Branch::query()->create(['company_id' => $this->company->id, 'code' => 'CO-AWAY', 'name_en' => 'Away branch', 'is_active' => true]);
        $elsewhere = Customer::query()->create(['code' => 'CO-AWAY-1', 'name_en' => 'Away Store', 'branch_id' => $away->id, 'is_active' => true]);

        $this->post(route('crm.object.store', $kind->id), ['title' => 'Wrong branch', 'customer_id' => $elsewhere->id,
            'custom' => ['serial' => 'SN-1']])->assertSessionHasErrors('title');
        $this->assertSame(0, CustomRecord::query()->count());
    }

    public function test_without_the_all_key_a_person_sees_only_their_own_records_and_cannot_design(): void
    {
        $kind = app(CustomObjects::class)->define($this->company->id, ['name_en' => 'Site visit', 'links_to' => 'none'], $this->owner->id);
        app(CustomObjects::class)->write($kind, $this->branchId, ['title' => 'Owner visit'], [], $this->owner->id);

        $rep = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branchId]);
        $rep->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['crm.object.view', 'crm.object.write'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $rep->givePermissionTo(['crm.object.view', 'crm.object.write']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $rep = $rep->fresh();

        $this->actingAs($rep);
        $this->post(route('crm.object.store', $kind->id), ['title' => 'Rep visit'])->assertSessionHasNoErrors();
        $this->get(route('crm.object.show', $kind->id))->assertOk()->assertSee('Rep visit')->assertDontSee('Owner visit');
        $this->post(route('crm.object.define'), ['name_en' => 'Sneaky', 'links_to' => 'none'])->assertForbidden();
        $owners = CustomRecord::query()->where('title', 'Owner visit')->sole();
        $this->get(route('crm.object.edit', [$kind->id, $owners->id]))->assertNotFound();
    }
}
