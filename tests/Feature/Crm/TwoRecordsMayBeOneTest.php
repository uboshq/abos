<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\NotDuplicate;
use App\Modules\Crm\Services\PossibleDuplicates;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৯ — সম্ভাব্য দ্বিগুণ ([[PossibleDuplicates]])।
 *
 * ⛔ যা ধরে: একই শাখায় একই ফোনের দুই গ্রাহক এক দলে; অন্য শাখার যমজ কখনো নয় (মালিকের নিয়ম); কিছু এক হয় না বা মোছে না;
 *   "আলাদা" বললে দল আর আসে না; দুই শাখার জোড়া "আলাদা" বলাও যায় না; কন্টাক্টে একই ইমেইল; চাবি ছাড়া পাতা বন্ধ।
 */
final class TwoRecordsMayBeOneTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private int $branchId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        foreach (['crm.duplicates.view', 'crm.duplicates.manage', 'crm.contact.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $this->owner->givePermissionTo(['crm.duplicates.view', 'crm.duplicates.manage', 'crm.contact.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    private function twin(Customer $of, string $code, ?int $branchId = null): Customer
    {
        $copy = $of->replicate();
        $copy->forceFill(['code' => $code, 'public_id' => (string) Str::uuid7(), 'branch_id' => $branchId ?? $of->branch_id,
            'name_en' => 'Twin '.$code, 'name_bn' => null, 'email' => null])->saveQuietly();

        return $copy;
    }

    public function test_same_phone_in_one_branch_is_a_group_and_another_branch_never_joins(): void
    {
        $first = Customer::query()->inViewedBranch()->whereNotNull('phone')->where('phone', '!=', '')->firstOrFail();
        $first->forceFill(['phone' => '01799000111'])->saveQuietly();
        $twin = $this->twin($first, 'DUP-1');
        $far = Branch::query()->create(['company_id' => $this->company->id, 'code' => 'FAR', 'name_en' => 'Far branch', 'is_active' => true]);
        $farTwin = $this->twin($first, 'DUP-FAR', (int) $far->id);

        $found = app(PossibleDuplicates::class)->find('customers', $this->owner);
        $group = collect($found['groups'])->first(fn ($g) => in_array($first->id, array_column($g['members'], 'id'), true));
        $this->assertNotNull($group);
        $this->assertSame('phone', $group['why']);
        $ids = array_column($group['members'], 'id');
        $this->assertContains($twin->id, $ids);
        $this->assertNotContains($farTwin->id, $ids, 'a customer of another branch is never the same customer');

        $this->get(route('crm.duplicates.index'))->assertOk()->assertSee('data-duplicate-group', false)->assertSee('Twin DUP-1');

        /* ⛔ দুই শাখার জোড়া "আলাদা" বলাও যায় না — দেখা যায় না, আর এক শাখারও নয় */
        try {
            app(PossibleDuplicates::class)->dismiss('customers', [$first->id, $farTwin->id], $this->owner);
            $this->fail('a pair across branches was accepted');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->post(route('crm.duplicates.dismiss'), ['kind' => 'customers', 'ids' => $ids])->assertSessionHasNoErrors();
        $this->assertGreaterThan(0, NotDuplicate::query()->where('kind', 'customers')->count());
        $again = collect(app(PossibleDuplicates::class)->find('customers', $this->owner)['groups'])
            ->first(fn ($g) => in_array($first->id, array_column($g['members'], 'id'), true) && $g['why'] === 'phone');
        $this->assertNull($again);
        $this->assertNotNull($twin->fresh(), 'nothing is removed');
    }

    public function test_contacts_with_one_email_are_grouped_and_the_page_needs_its_key(): void
    {
        $customer = Customer::query()->inViewedBranch()->firstOrFail();
        $second = Customer::query()->inViewedBranch()->whereKeyNot($customer->id)->firstOrFail();
        foreach ([[$customer, 'Rina A'], [$second, 'Rina B']] as [$c, $name]) {
            Contact::query()->create(['company_id' => $this->company->id, 'branch_id' => $c->branch_id, 'customer_id' => $c->id,
                'name' => $name, 'email' => 'rina@shop.test']);
        }

        $this->get(route('crm.duplicates.index', ['kind' => 'contacts']))->assertOk()->assertSee('Rina A')->assertSee('Rina B')
            ->assertSee(__('crm::duplicates.why.email'));

        $this->owner->revokePermissionTo('crm.duplicates.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
        $this->get(route('crm.duplicates.index'))->assertForbidden();
    }

    /* ⛔ রিভিউ (abos-64) ৪ — খুব সাধারণ নামের বড় দল দেখানো হয় না; ছোট দল দেখায় */
    public function test_a_very_common_name_alone_does_not_make_a_huge_group(): void
    {
        $customer = Customer::query()->inViewedBranch()->firstOrFail();
        foreach (range(1, PossibleDuplicates::NAME_GROUP_MOST + 1) as $i) {
            Contact::query()->create(['company_id' => $this->company->id, 'branch_id' => $customer->branch_id, 'customer_id' => $customer->id, 'name' => 'Md Rahim']);
        }
        foreach (range(1, 2) as $i) {
            Contact::query()->create(['company_id' => $this->company->id, 'branch_id' => $customer->branch_id, 'customer_id' => $customer->id, 'name' => 'Selina Parvin']);
        }

        $names = collect(app(PossibleDuplicates::class)->find('contacts', $this->owner)['groups'])
            ->where('why', 'name')->map(fn ($g) => $g['members'][0]['name'])->all();
        $this->assertContains('Selina Parvin', $names);
        $this->assertNotContains('Md Rahim', $names);
    }
}
