<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CustomFieldValue;
use App\Models\User;
use App\Modules\Crm\Models\CustomObject;
use App\Modules\Crm\Models\CustomRecord;
use App\Modules\Crm\Services\CustomObjects;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ abos-64-এর custom objects রিভিউ (073497eea, ১৯ ডিসেম্বর ২০২৬) — সীমা, শাখা, দায়িত্ব, অবসর, মোছা, অন্য কোম্পানি।
 */
final class OwnKindsOfRecordHoldTheirLinesTest extends TestCase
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

    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branchId]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_twenty_kinds_in_use_and_thirty_fields_are_the_limits_and_a_retired_kind_frees_its_place(): void
    {
        $objects = app(CustomObjects::class);
        $kinds = collect(range(1, CustomObjects::MAX_OBJECTS))->map(fn ($i) => $objects->define($this->company->id, ['name_en' => "Kind {$i}"]));

        try {
            $objects->define($this->company->id, ['name_en' => 'One too many']);
            $this->fail('a 21st kind was made');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $objects->retire($kinds->first());
        $this->assertSame('one_too_many', $objects->define($this->company->id, ['name_en' => 'One too many'])->code);

        $kind = $kinds->last();
        foreach (range(1, CustomObjects::MAX_FIELDS) as $i) {
            $objects->addField($kind, ['key' => "f{$i}", 'label_en' => "Field {$i}", 'type' => 'text']);
        }
        $this->expectException(InvalidArgumentException::class);
        $objects->addField($kind, ['key' => 'f31', 'label_en' => 'Field 31', 'type' => 'text']);
    }

    public function test_a_branch_outside_the_persons_view_is_refused_even_under_all_branches(): void
    {
        $other = Branch::query()->where('company_id', $this->company->id)->where('id', '!=', $this->branchId)->first()
            ?? Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-OTHER', 'name_en' => 'Other branch', 'type' => 'branch']);
        $kind = app(CustomObjects::class)->define($this->company->id, ['name_en' => 'Visit']);

        $rep = $this->person(['crm.object.view', 'crm.object.write']);
        /* ⓘ সত্যিই "সব শাখা" হেডারে — নিজের শাখায় বসা মানুষের লেখা নিজের শাখাতেই যায়, পাঠানো branch_id কেউ পড়েই না (rt21v2) */
        $rep->forceFill(['view_all_branches' => true, 'current_branch_id' => null])->save();
        \App\Models\UserDataScope::query()->create(['user_id' => $rep->id, 'company_id' => $this->company->id, 'scope_type' => \App\Models\UserDataScope::BRANCH, 'scope_id' => $this->branchId]);
        app(\App\Core\Services\DataScope::class)->forget();
        CompanyContext::set($this->company->id, null);

        $this->actingAs($rep)->post(route('crm.object.store', $kind->id), ['title' => 'Elsewhere', 'branch_id' => $other->id])->assertSessionHasErrors('branch_id');
        $this->assertSame(0, CustomRecord::query()->withoutGlobalScopes()->count());
    }

    public function test_only_the_all_key_hands_a_record_over_and_a_record_can_be_deleted_with_its_values(): void
    {
        $objects = app(CustomObjects::class);
        $kind = $objects->define($this->company->id, ['name_en' => 'Card']);
        $objects->addField($kind, ['key' => 'serial', 'label_en' => 'Serial', 'type' => 'text', 'is_required' => true]);

        $rep = $this->person(['crm.object.view', 'crm.object.write']);
        $this->actingAs($rep)->post(route('crm.object.store', $kind->id), ['title' => 'Mine', 'owner_user_id' => $this->owner->id, 'custom' => ['serial' => 'S1']])
            ->assertSessionHasNoErrors();
        $record = CustomRecord::query()->sole();
        $this->assertSame((int) $rep->id, (int) $record->owner_user_id, 'a person without the all key handed the record over');

        /* দরকারি ঘর ফাঁকা — লেনদেন ফেরে, শিরোনামও বদলায় না */
        $this->post(route('crm.object.update', [$kind->id, $record->id]), ['title' => 'Changed', 'custom' => ['serial' => '']])->assertSessionHasErrors();
        $this->assertSame('Mine', $record->fresh()->title);

        $this->actingAs($this->owner)->post(route('crm.object.update', [$kind->id, $record->id]), ['title' => 'Mine', 'owner_user_id' => $this->owner->id, 'custom' => ['serial' => 'S1']])
            ->assertSessionHasNoErrors();
        $this->assertSame((int) $this->owner->id, (int) $record->fresh()->owner_user_id);

        $this->post(route('crm.object.destroy', [$kind->id, $record->id]))->assertRedirect(route('crm.object.show', $kind->id));
        $this->assertSame(0, CustomRecord::query()->count());
        $this->assertSame(0, CustomFieldValue::query()->where('entity', $kind->entity())->count());
    }

    public function test_another_companys_kind_is_not_found(): void
    {
        $elsewhere = Company::query()->where('id', '!=', $this->company->id)->firstOrFail();
        $foreign = CompanyContext::forCompany($elsewhere->id, fn () => app(CustomObjects::class)->define($elsewhere->id, ['name_en' => 'Theirs']));

        $this->get(route('crm.object.show', $foreign->id))->assertNotFound();
        $this->post(route('crm.object.store', $foreign->id), ['title' => 'Sneak'])->assertNotFound();
        $this->assertSame(0, CustomRecord::query()->withoutGlobalScopes()->count());
        $this->assertSame(1, CustomObject::query()->withoutGlobalScopes()->where('company_id', $elsewhere->id)->count());
    }
}
