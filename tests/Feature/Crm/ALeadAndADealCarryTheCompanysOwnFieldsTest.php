<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\OpportunityService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪৯ — লিড আর ডিলে কোম্পানির নিজস্ব ঘর (লেখা/সংখ্যা/তারিখ/বাছাই), ফর্মে, পাতায়, তালিকার ছাঁকনিতে
 * ([[CustomFieldService]] — এক ইঞ্জিন)। ভুল বা দরকারি-খালি ঘরে রেকর্ডই বসে না।
 */
final class ALeadAndADealCarryTheCompanysOwnFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        CustomField::create(['entity' => 'sales_lead', 'key' => 'industry', 'label_en' => 'Industry', 'label_bn' => 'শিল্প',
            'type' => 'text', 'options' => null, 'is_required' => false, 'is_active' => true, 'sort' => 0]);
        CustomField::create(['entity' => 'sales_lead', 'key' => 'size', 'label_en' => 'Size', 'label_bn' => 'আকার',
            'type' => 'select', 'options' => ['Small', 'Large'], 'is_required' => false, 'is_active' => true, 'sort' => 1]);
        CustomField::create(['entity' => 'sales_opportunity', 'key' => 'go_live', 'label_en' => 'Go-live', 'label_bn' => 'চালুর দিন',
            'type' => 'date', 'options' => null, 'is_required' => true, 'is_active' => true, 'sort' => 0]);
    }

    private function lead(string $name, array $custom): Lead
    {
        $this->post(route('sales.lead.store'), ['name' => $name, 'phone' => '0171'.random_int(1000000, 9999999), 'source' => 'other', 'custom' => $custom])
            ->assertSessionHasNoErrors();

        return Lead::query()->where('name', $name)->firstOrFail();
    }

    public function test_a_lead_keeps_its_own_fields_and_shows_them(): void
    {
        $lead = $this->lead('Hotel Sonar', ['industry' => 'Hospitality', 'size' => 'Large']);

        $this->assertSame(2, CustomFieldValue::query()->where('entity', 'sales_lead')->where('entity_id', $lead->id)->count());
        $this->get(route('sales.lead.create'))->assertOk()->assertSee('custom[industry]', false);
        $this->get(route('sales.lead.show', $lead->id))->assertOk()->assertSee('Hospitality')->assertSee('Large');
    }

    public function test_the_lead_list_filters_by_an_own_field(): void
    {
        $this->lead('Hotel Sonar', ['industry' => 'Hospitality', 'size' => 'Large']);
        $this->lead('Rupa Textiles', ['industry' => 'Garments', 'size' => 'Small']);

        $this->get(route('sales.lead.index'))->assertOk()->assertSee('data-custom-field-filters', false);
        $this->get(route('sales.lead.index', ['cf' => ['industry' => 'hospit']]))->assertOk()
            ->assertSee('Hotel Sonar')->assertDontSee('Rupa Textiles');
        $this->get(route('sales.lead.index', ['cf' => ['size' => 'Small']]))->assertOk()
            ->assertSee('Rupa Textiles')->assertDontSee('Hotel Sonar');
    }

    public function test_a_bad_choice_keeps_the_lead_out(): void
    {
        $this->post(route('sales.lead.store'), ['name' => 'Odd Co', 'source' => 'other', 'custom' => ['size' => 'Huge']])
            ->assertSessionHasErrors('custom.size');
        $this->assertSame(0, Lead::query()->where('name', 'Odd Co')->count());
    }

    public function test_a_deal_needs_its_required_own_field_before_it_is_made(): void
    {
        app(OpportunityService::class)->ensureStages();
        $form = ['title' => 'Kitchen fit-out', 'customer_id' => (int) Customer::query()->value('id'),
            'stage_id' => OpportunityStage::query()->where('code', 'PROP')->firstOrFail()->id, 'estimated_value' => '50000'];

        $this->post(route('sales.opportunity.store'), $form)->assertSessionHasErrors('custom.go_live');
        $this->assertSame(0, Opportunity::query()->where('title', 'Kitchen fit-out')->count());

        $this->post(route('sales.opportunity.store'), $form + ['custom' => ['go_live' => now()->addMonth()->toDateString()]])->assertSessionHasNoErrors();
        $deal = Opportunity::query()->where('title', 'Kitchen fit-out')->firstOrFail();
        $this->get(route('sales.opportunity.show', $deal->id))->assertOk()->assertSee(now()->addMonth()->toDateString());
    }
}
