<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Services\Contacts;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৮ — কে কার অধীনে, প্রভাব আর পক্ষ ([[Contacts::save()]], [[Contacts::tree()]])।
 *
 * ⛔ যা ধরে: বস একই দলের হতে হবে; নিজের বা ঘুরে নিজের অধীনে নয়; গাছে বস আগে, অধীনেরা ভিতরে; প্রভাব আর পক্ষ পাতায়;
 *   বস সরলে অধীনেরা শিকড়ে।
 */
final class APersonKnowsWhoTheyReportToTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        foreach (['crm.contact.view', 'crm.contact.manage'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $this->owner->givePermissionTo(['crm.contact.view', 'crm.contact.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
        $this->customer = Customer::query()->inViewedBranch()->firstOrFail();
    }

    private function add(array $fields): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('crm.contact.store'), ['type' => 'customer', 'id' => $this->customer->id, ...$fields]);
    }

    public function test_a_team_forms_a_tree_with_influence_and_stance_and_never_a_loop(): void
    {
        $this->add(['name' => 'Boss Rahman', 'job_title' => 'Managing director', 'influence' => 'high', 'attitude' => 'supporter'])->assertSessionHasNoErrors();
        $boss = Contact::query()->where('name', 'Boss Rahman')->firstOrFail();
        $this->add(['name' => 'Mid Karim', 'reports_to_id' => $boss->id, 'influence' => 'medium'])->assertSessionHasNoErrors();
        $mid = Contact::query()->where('name', 'Mid Karim')->firstOrFail();
        $this->add(['name' => 'Junior Sumi', 'reports_to_id' => $mid->id, 'attitude' => 'opponent'])->assertSessionHasNoErrors();
        $junior = Contact::query()->where('name', 'Junior Sumi')->firstOrFail();

        $tree = app(Contacts::class)->tree(app(Contacts::class)->ofCustomer($this->customer));
        $order = array_map(fn ($row) => [$row[0]->name, $row[1]], $tree);
        $this->assertSame([['Boss Rahman', 0], ['Mid Karim', 1], ['Junior Sumi', 2]], array_values(array_filter($order, fn ($r) => in_array($r[0], ['Boss Rahman', 'Mid Karim', 'Junior Sumi'], true))));

        $this->get(route('customer.show', $this->customer->id))->assertOk()
            ->assertSee('data-contact-depth="2"', false)->assertSee(__('crm::contact.influences.high'))->assertSee(__('crm::contact.attitudes.opponent'));

        /* ⛔ চক্র নয়: বস নিজের অধীনের অধীনে যেতে পারেন না; নিজে নিজের বসও নন */
        $this->put(route('crm.contact.update', $boss->id), ['name' => 'Boss Rahman', 'reports_to_id' => $junior->id])->assertSessionHasErrors('name');
        $this->assertNull($boss->fresh()?->reports_to_id);

        /* ⛔ অন্য গ্রাহকের মানুষ বস নন */
        $other = Customer::query()->inViewedBranch()->whereKeyNot($this->customer->id)->firstOrFail();
        $stranger = Contact::query()->create(['company_id' => $this->company->id, 'customer_id' => $other->id, 'name' => 'Stranger']);
        $this->add(['name' => 'Wrong Boss', 'reports_to_id' => $stranger->id])->assertSessionHasErrors('name');

        /* ⓘ মাঝের মানুষ সরলে নিচের জন শিকড়ে */
        $this->delete(route('crm.contact.destroy', $mid->id))->assertSessionHasNoErrors();
        $this->assertNull($junior->fresh()?->reports_to_id);
    }
}
