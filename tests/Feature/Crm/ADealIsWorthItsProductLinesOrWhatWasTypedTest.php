<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\OpportunityService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪৪ — ডিলের মূল্য: পণ্যের লাইন থাকলে তাদের যোগফল; না থাকলে হাতে লেখা মূল্য ([[OpportunityService]])।
 */
final class ADealIsWorthItsProductLinesOrWhatWasTypedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(OpportunityService::class)->ensureStages();
    }

    /** @param array<string, mixed> $more */
    private function form(array $more): array
    {
        return ['title' => 'Cold room', 'customer_id' => (int) Customer::query()->value('id'),
            'stage_id' => OpportunityStage::query()->where('code', 'PROP')->firstOrFail()->id, ...$more];
    }

    public function test_with_lines_the_value_is_their_sum_and_a_typed_value_is_ignored(): void
    {
        $products = Product::query()->orderBy('id')->limit(2)->pluck('id')->all();
        $this->post(route('sales.opportunity.store'), $this->form([
            'estimated_value' => '99',
            'lines' => [['product_id' => $products[0], 'qty' => '1', 'value' => '9000'], ['product_id' => $products[1], 'qty' => '2', 'value' => '1500.50']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame('10500.5000', (string) Opportunity::query()->latest('id')->firstOrFail()->estimated_value);
    }

    public function test_without_lines_the_typed_value_stays(): void
    {
        $this->post(route('sales.opportunity.store'), $this->form(['estimated_value' => '25000']))->assertSessionHasNoErrors();
        $deal = Opportunity::query()->latest('id')->firstOrFail();
        $this->assertSame('25000.0000', (string) $deal->estimated_value);
        $this->assertSame(0, $deal->lines()->count());

        $this->get(route('sales.opportunity.show', $deal->id))->assertOk()->assertSee(__('sales::crm.no_lines_typed_value'));
        $this->get(route('sales.opportunity.edit', $deal->id))->assertOk()->assertSee('data-typed-value', false)->assertSee('25000');
    }

    public function test_neither_lines_nor_a_value_is_refused(): void
    {
        $this->post(route('sales.opportunity.store'), $this->form([]))->assertSessionHasErrors('lines');
        $this->post(route('sales.opportunity.store'), $this->form(['estimated_value' => '-5']))->assertSessionHasErrors('estimated_value');
        $this->assertSame(0, Opportunity::query()->where('title', 'Cold room')->count());
    }
}
