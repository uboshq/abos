<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\CustomFieldService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\User;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\OpportunityService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM সপ্তম তালিকা ৪ — লিডের নিজস্ব ঘর রূপান্তরে গ্রাহকে আর সুযোগে যায় ([[CustomFieldService::carry()]]):
 * চাবি ও ধরন মিললে, খালি ঘরেই; লক্ষ্য যে মান নেয় না তা বাদ, রূপান্তর আটকায় না।
 */
final class ALeadsOwnFieldsFollowItIntoTheCustomerAndDealTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $field = fn (string $entity, string $key, string $type, ?array $options = null) => CustomField::create([
            'entity' => $entity, 'key' => $key, 'label_en' => ucfirst($key), 'label_bn' => $key,
            'type' => $type, 'options' => $options, 'is_required' => false, 'is_active' => true, 'sort' => 0,
        ]);
        $field('sales_lead', 'industry', 'text');
        $field('sales_lead', 'size', 'select', ['Small', 'Large']);
        $field('sales_lead', 'staff', 'number');
        $field('customer', 'industry', 'text');
        $field('customer', 'size', 'select', ['S', 'M', 'L']);   // same key, value not among its choices → not carried
        $field('customer', 'staff', 'text');                    // same key, other type → not carried
        $field('sales_opportunity', 'industry', 'text');
    }

    private function lead(string $name): Lead
    {
        $this->post(route('sales.lead.store'), ['name' => $name, 'phone' => '0171'.random_int(1000000, 9999999), 'source' => 'other',
            'custom' => ['industry' => 'Hospitality', 'size' => 'Large', 'staff' => '40']])->assertSessionHasNoErrors();

        return Lead::query()->where('name', $name)->firstOrFail();
    }

    public function test_convert_carries_matching_fields_to_the_customer_and_the_leads_deals(): void
    {
        $lead = $this->lead('Hotel Sonar');
        app(OpportunityService::class)->ensureStages();
        $deal = Opportunity::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'document_no' => 'OPP-C4', 'title' => 'Rooms', 'lead_id' => $lead->id,
            'salesperson_user_id' => auth()->id(), 'stage_id' => OpportunityStage::query()->where('code', 'PROP')->firstOrFail()->id,
            'estimated_value' => '1000', 'probability' => 50, 'created_by' => auth()->id(),
        ]);

        $this->post(route('sales.lead.convert', $lead->id), ['name_en' => 'Hotel Sonar'])->assertSessionHasNoErrors();

        $lead->refresh();
        $fields = app(CustomFieldService::class);
        $this->assertSame(['industry' => 'Hospitality'], $fields->valuesFor($lead->customer()->firstOrFail()));
        $this->assertSame(['industry' => 'Hospitality'], $fields->valuesFor($deal->fresh()));
        $this->assertCount(3, $fields->valuesFor($lead), 'the lead keeps all its own fields');
    }

    public function test_a_deal_opened_from_a_lead_starts_with_its_fields_but_typed_ones_win(): void
    {
        $lead = $this->lead('Cafe Nodi');
        app(OpportunityService::class)->ensureStages();
        $stage = OpportunityStage::query()->where('code', 'PROP')->firstOrFail()->id;

        $this->post(route('sales.opportunity.store'), ['title' => 'Cafe deal A', 'lead_id' => $lead->id, 'stage_id' => $stage,
            'estimated_value' => '5000'])->assertSessionHasNoErrors();
        $this->post(route('sales.opportunity.store'), ['title' => 'Cafe deal B', 'lead_id' => $lead->id, 'stage_id' => $stage,
            'estimated_value' => '5000', 'custom' => ['industry' => 'Bakery']])->assertSessionHasNoErrors();

        $fields = app(CustomFieldService::class);
        $this->assertSame('Hospitality', $fields->valuesFor(Opportunity::query()->where('title', 'Cafe deal A')->firstOrFail())['industry'] ?? null);
        $this->assertSame('Bakery', $fields->valuesFor(Opportunity::query()->where('title', 'Cafe deal B')->firstOrFail())['industry'] ?? null);
    }
}
