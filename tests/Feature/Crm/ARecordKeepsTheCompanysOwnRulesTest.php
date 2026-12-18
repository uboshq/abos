<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\RecordRule;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৯ — লিড আর গ্রাহকের রেকর্ডের নিজের নিয়ম ([[RecordRuleBook]], [[RecordRules]])।
 *
 * ⓘ যা ধরে: "ফোন বা ইমেইল" না থাকলে লিড রাখা যায় না, বার্তাটা কোম্পানির নিজের; শর্তের নিয়ম কেবল শর্তে খাটে;
 *   বন্ধ নিয়ম খাটে না; বাইরের লিড (ওয়েব-ফর্ম) আটকায় না; বদলানোতেও খাটে; নিয়মের পাতায় regex নেই, ভুল মান ফেরায়।
 */
final class ARecordKeepsTheCompanysOwnRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        Permission::findOrCreate('crm.rules.manage', 'web');
        $this->owner->givePermissionTo('crm.rules.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    public function test_a_lead_needs_a_phone_or_an_email_and_a_referral_needs_a_note(): void
    {
        $this->post(route('crm.rules.store'), ['object' => 'lead', 'field' => 'phone', 'rule' => 'either', 'value' => 'email',
            'message' => 'Give a phone or an email'])->assertSessionHasNoErrors();
        $this->post(route('crm.rules.store'), ['object' => 'lead', 'field' => 'notes', 'rule' => 'required',
            'when_field' => 'source', 'when_value' => 'referral', 'message' => 'Who referred them?'])->assertSessionHasNoErrors();
        $leads = app(LeadService::class);

        try {
            $leads->create(['name' => 'No Way To Reach', 'source' => 'other', 'status' => Lead::NEW], $this->owner);
            $this->fail('A lead without phone or email was kept.');
        } catch (ValidationException $e) {
            $this->assertSame('Give a phone or an email', $e->errors()['phone'][0]);
        }

        $lead = $leads->create(['name' => 'Walk In', 'phone' => '01711000999', 'source' => 'other', 'status' => Lead::NEW], $this->owner);
        $this->expectException(ValidationException::class);
        $leads->update($lead, ['name' => 'Walk In', 'source' => 'referral'], $this->owner);
    }

    public function test_an_outside_lead_and_a_switched_off_rule_are_not_held_back(): void
    {
        $this->post(route('crm.rules.store'), ['object' => 'lead', 'field' => 'email', 'rule' => 'required', 'message' => 'Email please'])->assertSessionHasNoErrors();
        $leads = app(LeadService::class);

        $leads->create(['name' => 'From The Website', 'phone' => '01711000777', 'source' => 'web_form', 'status' => Lead::NEW], $this->owner, true);

        $rule = RecordRule::query()->firstOrFail();
        $this->post(route('crm.rules.toggle', $rule->id))->assertSessionHasNoErrors();
        $leads->create(['name' => 'At The Counter', 'phone' => '01711000778', 'source' => 'other', 'status' => Lead::NEW], $this->owner);

        $this->assertSame(2, Lead::query()->whereIn('name', ['From The Website', 'At The Counter'])->count());
    }

    public function test_a_bad_rule_is_refused(): void
    {
        $this->post(route('crm.rules.store'), ['object' => 'lead', 'field' => 'name', 'rule' => 'min_length', 'value' => 'abc', 'message' => 'x'])
            ->assertSessionHasErrors('rule');
        $this->post(route('crm.rules.store'), ['object' => 'customer', 'field' => 'source', 'rule' => 'required', 'message' => 'x'])
            ->assertSessionHasErrors('rule');
        $this->assertSame(0, RecordRule::query()->count());
    }

    /** মালিকের নিয়মে কাউন্টার কখনো থামে না: "ইমেইল লাগবেই" থাকলেও কাউন্টারে গ্রাহক বানানো যায়, পাতার ফর্মে যায় না */
    public function test_a_company_rule_never_stops_the_counter(): void
    {
        $this->post(route('crm.rules.store'), ['object' => 'customer', 'field' => 'email', 'rule' => 'required', 'message' => 'Email please'])->assertSessionHasNoErrors();
        foreach (['sales.pos', 'customer.create'] as $key) {
            Permission::findOrCreate($key, 'web');
            $this->owner->givePermissionTo($key);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());

        $this->postJson(route('sales.pos.customer.store'), ['phone' => '01712-990011', 'name' => 'Counter No Email'])->assertCreated();
        $this->assertDatabaseHas('customers', ['name_en' => 'Counter No Email']);

        $this->expectException(ValidationException::class);
        app(\App\Modules\Customer\Services\CustomerService::class)->create(['name_en' => 'Form No Email', 'phone' => '01712-990022'], companyRules: true);
    }
}
