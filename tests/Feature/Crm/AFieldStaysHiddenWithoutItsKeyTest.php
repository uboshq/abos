<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Services\FieldGuard;
use App\Modules\Crm\Services\ReportBuilder;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Services\OpportunityService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\TakesKeysAway;
use Tests\TestCase;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৬ — ঘর-স্তরের অনুমতি ([[FieldGuard]])।
 *
 * ⛔ যা ধরে: পাহারা ডিফল্ট বন্ধ, তখন সবাই সব দেখে; চালু হলে চাবি ছাড়া ফোন/ইমেইল ঢাকা, রিপোর্টে টাকার কলাম, যোগফল আর
 *   ছাঁকনি থাকে না; চাবি পেলে আবার দেখা যায়; চালু-বন্ধের পাতা নিজের চাবিতে; কলের রেকর্ডের সেটিং এখন ঘোষিত।
 */
final class AFieldStaysHiddenWithoutItsKeyTest extends TestCase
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
        foreach (['crm.contact.view', 'crm.contact.manage', FieldGuard::CONTACT, FieldGuard::VALUE, FieldGuard::MANAGE] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $this->owner->givePermissionTo(['crm.contact.view', 'crm.contact.manage', FieldGuard::MANAGE]);
        $this->owner = $this->takeKeys($this->owner, [FieldGuard::CONTACT, FieldGuard::VALUE]);
        $this->refreshKeys();
    }

    private function refreshKeys(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->owner = $this->owner->fresh();
        $this->actingAs($this->owner);
    }

    public function test_phone_and_email_hide_only_when_the_guard_is_on_and_the_key_is_missing(): void
    {
        $customer = Customer::query()->inViewedBranch()->firstOrFail();
        Contact::query()->create(['company_id' => $this->company->id, 'customer_id' => $customer->id, 'name' => 'Rina Akter',
            'phone' => '01711000111', 'email' => 'rina@example.com']);

        $this->assertFalse(app(FieldGuard::class)->on(), 'the guard never turns itself on');
        $this->get(route('crm.contact.index'))->assertOk()->assertSee('01711000111')->assertSee('rina@example.com');

        $this->post(route('crm.fields.update'), ['on' => 1])->assertRedirect(route('crm.fields.index'));
        $this->assertTrue(app(FieldGuard::class)->on());
        $this->get(route('crm.contact.index'))->assertOk()->assertSee('Rina Akter')
            ->assertDontSee('01711000111')->assertDontSee('rina@example.com')->assertSee(FieldGuard::HIDDEN);

        $this->owner->givePermissionTo(FieldGuard::CONTACT);
        $this->refreshKeys();
        $this->get(route('crm.contact.index'))->assertOk()->assertSee('01711000111')->assertSee('rina@example.com');
    }

    public function test_a_report_drops_the_amount_column_sum_and_filter_without_the_value_key(): void
    {
        app(OpportunityService::class)->ensureStages();
        $this->post(route('sales.opportunity.store'), [
            'title' => 'Deal 2500', 'customer_id' => (int) Customer::query()->value('id'),
            'stage_id' => OpportunityStage::query()->where('code', 'PROS')->value('id'),
            'lines' => [['product_id' => (int) Product::query()->value('id'), 'qty' => '1', 'value' => '2500']],
        ])->assertSessionHasNoErrors();
        app(FieldGuard::class)->turn(true);

        $builder = app(ReportBuilder::class);
        $this->assertArrayNotHasKey('estimated_value', $builder->fieldsFor('deals', $this->owner));
        $s = $builder->clean(['object' => 'deals', 'columns' => ['title', 'estimated_value'], 'group' => 'stage_id', 'measure' => 'sum'], $this->owner);
        $this->assertSame(['title'], $s['columns']);
        $this->assertSame('count', $s['measure']);
        $this->assertNull($builder->totals($s, $this->owner)['total']);
        $this->get(route('crm.builder.index', ['object' => 'deals', 'columns' => ['title', 'estimated_value']]))->assertOk()
            ->assertSee('Deal 2500')->assertDontSee('2,500.00');
        $this->get(route('crm.builder.index', ['object' => 'deals', 'where_field' => 'estimated_value', 'where_value' => '2500']))
            ->assertSessionHasErrors('object');

        $this->owner->givePermissionTo(FieldGuard::VALUE);
        $this->refreshKeys();
        $this->get(route('crm.builder.index', ['object' => 'deals', 'columns' => ['title', 'estimated_value']]))->assertOk()->assertSee('2,500.00');
    }

    public function test_the_switch_page_needs_its_own_key_and_call_recording_settings_save(): void
    {
        $this->get(route('crm.fields.index'))->assertOk()->assertSee('data-fields-state', false);
        app(\App\Modules\Crm\Services\CallRecordings::class)->configure(true, 30);
        $this->assertTrue(app(\App\Modules\Crm\Services\CallRecordings::class)->on());
        $this->assertSame(30, app(\App\Modules\Crm\Services\CallRecordings::class)->days());

        $this->owner = $this->takeKeys($this->owner, FieldGuard::MANAGE);
        $this->refreshKeys();
        $this->get(route('crm.fields.index'))->assertForbidden();
        $this->post(route('crm.fields.update'), ['on' => 1])->assertForbidden();
        $this->assertFalse(app(FieldGuard::class)->on());
    }

    /* ⛔ রিভিউ (abos-64) ৪ — হার-জিত আর পার্টনারের যোগফলেও অঙ্ক ঢাকা; পূর্বাভাসের পাতা অঙ্কের চাবি ছাড়া বন্ধ */
    public function test_win_loss_partner_totals_and_the_forecast_keep_amounts_behind_the_key(): void
    {
        foreach (['crm.forecast.view', 'crm.partners.manage', 'crm.stage.view', 'crm.stage.manage'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $this->owner->givePermissionTo(['crm.forecast.view', 'crm.partners.manage']);
        $this->refreshKeys();
        app(FieldGuard::class)->turn(true);

        $this->get(route('crm.forecast.index'))->assertForbidden();
        $partners = $this->get(route('crm.partners.registrations'));
        $partners->assertOk()->assertSee(FieldGuard::HIDDEN);
        $this->assertSame(FieldGuard::HIDDEN, app(FieldGuard::class)->money('2500', $this->owner));

        $this->owner->givePermissionTo(FieldGuard::VALUE);
        $this->refreshKeys();
        $this->get(route('crm.forecast.index'))->assertOk();
        $this->get(route('crm.partners.registrations'))->assertOk()->assertDontSee(FieldGuard::HIDDEN);
    }

    /* ⛔ রিভিউ ৩ — "আমার দিন"-এর সারিতে কলের লিংক নম্বর ফাঁস করে না */
    public function test_the_call_link_on_my_day_needs_the_contact_key(): void
    {
        Permission::findOrCreate('crm.activity.view', 'web');
        $this->owner->givePermissionTo('crm.activity.view');
        $this->refreshKeys();
        $lead = app(\App\Modules\Sales\Services\LeadService::class)->create(['name' => 'Call Lead', 'phone' => '01711000999', 'source' => 'other',
            'status' => \App\Modules\Sales\Models\Lead::NEW, 'owner_user_id' => $this->owner->id, 'branch_id' => (int) $this->company->defaultBranch()?->id], $this->owner);
        \App\Modules\Crm\Models\Activity::query()->create(['company_id' => $this->company->id, 'branch_id' => (int) $this->company->defaultBranch()?->id,
            'kind' => 'call', 'subject' => 'Ring', 'due_at' => now(), 'owner_user_id' => $this->owner->id, 'lead_id' => $lead->id, 'status' => 'open',
            'call_direction' => 'out', 'created_by' => $this->owner->id]);
        app(FieldGuard::class)->turn(true);

        $this->get(route('crm.activity.index'))->assertOk()->assertSee('Ring')->assertDontSee('01711000999');
    }
}
