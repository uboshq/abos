<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\StageMove;
use App\Modules\Crm\Models\StageRule;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\OpportunityService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ১ — ধাপের শর্ত, হারানোর কারণ, ধাপের খাতা, হার-জিত ([[StageGates]], [[DealStageGate]])।
 *
 * ⓘ যা ধরে: শর্ত বসানো ধাপে ফাঁকা ঘর নিয়ে ঢোকা যায় না (ঘর ভরলে যায়); একই ধাপে থেকে সম্পাদনা আটকায় না; হারানো ধাপে কারণ
 *   ছাড়া নয় আর খোলা ধাপে ফিরলে কারণ মোছে; প্রতিটা বদল খাতায়, আগের ধাপের দিনসহ, সুযোগের পাতায় দেখা যায়; হার-জিতের পাতা
 *   জয়ের হার আর কারণ গোনে; শর্তের পাতা কেবল manage চাবিতে।
 */
final class ADealStageAsksBeforeItLetsInTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $boss;

    private int $customer;

    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->boss);
        app(OpportunityService::class)->ensureStages();
        $this->customer = (int) Customer::query()->value('id');
        $this->product = (int) Product::query()->value('id');
    }

    private function stage(string $code): OpportunityStage
    {
        return OpportunityStage::query()->where('code', $code)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return [
            'title' => 'Shop fit-out',
            'customer_id' => $this->customer,
            'stage_id' => $this->stage('PROS')->id,
            'lines' => [['product_id' => $this->product, 'qty' => '2', 'value' => '5000']],
            ...$overrides,
        ];
    }

    private function newDeal(array $overrides = []): Opportunity
    {
        $this->post(route('sales.opportunity.store'), $this->form($overrides))->assertSessionHasNoErrors();

        return Opportunity::query()->latest('id')->firstOrFail();
    }

    public function test_a_stage_with_a_rule_refuses_an_empty_field_and_lets_a_filled_one_in(): void
    {
        $this->post(route('crm.deal_stage.save'), ['rule' => [
            $this->stage('NEGO')->id => ['expected_close_date', 'competitor'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(2, StageRule::query()->count());

        $deal = $this->newDeal();

        $this->put(route('sales.opportunity.update', $deal->id), $this->form(['stage_id' => $this->stage('NEGO')->id]))
            ->assertSessionHasErrors(['expected_close_date', 'competitor']);
        $this->assertSame($this->stage('PROS')->id, (int) $deal->fresh()->stage_id);

        $this->put(route('sales.opportunity.update', $deal->id), $this->form([
            'stage_id' => $this->stage('NEGO')->id, 'expected_close_date' => now()->addWeek()->toDateString(), 'competitor' => 'Rival Ltd',
        ]))->assertSessionHasNoErrors();
        $this->assertSame($this->stage('NEGO')->id, (int) $deal->fresh()->stage_id);

        // ⓘ ধাপ না বদলালে শর্ত আবার জিজ্ঞেস হয় না — পরে বসানো শর্ত পুরনো সুযোগের লেখা আটকায় না
        $this->post(route('crm.deal_stage.save'), ['rule' => [$this->stage('NEGO')->id => ['remarks']]])->assertSessionHasNoErrors();
        $this->assertSame(['remarks'], StageRule::query()->pluck('field')->all());
        $this->put(route('sales.opportunity.update', $deal->id), $this->form([
            'stage_id' => $this->stage('NEGO')->id, 'title' => 'Shop fit-out, phase 1',
        ]))->assertSessionHasNoErrors();
    }

    public function test_a_lost_deal_needs_its_reason_and_an_open_stage_clears_it(): void
    {
        $deal = $this->newDeal();

        $this->put(route('sales.opportunity.update', $deal->id), $this->form(['stage_id' => $this->stage('LOST')->id]))
            ->assertSessionHasErrors('lost_reason');

        $this->put(route('sales.opportunity.update', $deal->id), $this->form([
            'stage_id' => $this->stage('LOST')->id, 'lost_reason' => 'Price too high',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('Price too high', $deal->fresh()->lost_reason);
        $this->assertNotNull($deal->fresh()->closed_at);

        $this->put(route('sales.opportunity.update', $deal->id), $this->form([
            'stage_id' => $this->stage('PROP')->id, 'lost_reason' => 'Price too high',
        ]))->assertSessionHasNoErrors();
        $this->assertNull($deal->fresh()->lost_reason);
    }

    public function test_every_move_is_kept_with_the_days_in_the_earlier_stage_and_shows_on_the_deal(): void
    {
        $this->travelTo(now()->subDays(5));
        $deal = $this->newDeal();
        $this->travelBack();

        $this->put(route('sales.opportunity.update', $deal->id), $this->form(['stage_id' => $this->stage('PROP')->id]))
            ->assertSessionHasNoErrors();

        $moves = StageMove::query()->where('opportunity_id', $deal->id)->orderBy('id')->get();
        $this->assertCount(2, $moves);
        $this->assertNull($moves[0]->from_stage_id);
        $this->assertSame($this->stage('PROS')->id, (int) $moves[1]->from_stage_id);
        $this->assertSame($this->stage('PROP')->id, (int) $moves[1]->to_stage_id);
        $this->assertSame(5, $moves[1]->days_in_from);

        // ⓘ একই ধাপে সম্পাদনা — নতুন সারি নয়
        $this->put(route('sales.opportunity.update', $deal->id), $this->form(['stage_id' => $this->stage('PROP')->id, 'title' => 'Renamed']))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, StageMove::query()->where('opportunity_id', $deal->id)->count());

        $this->get(route('sales.opportunity.show', $deal->id))->assertOk()
            ->assertSee(__('crm::stage.history'))->assertSee('data-stage-history', false);
    }

    public function test_the_win_loss_page_counts_the_rate_and_the_reasons(): void
    {
        foreach (['Price too high', 'price too high ', 'Went with a rival'] as $reason) {
            $deal = $this->newDeal();
            $this->put(route('sales.opportunity.update', $deal->id), $this->form([
                'stage_id' => $this->stage('LOST')->id, 'lost_reason' => $reason,
            ]))->assertSessionHasNoErrors();
        }
        $won = $this->newDeal();
        $this->put(route('sales.opportunity.update', $won->id), $this->form(['stage_id' => $this->stage('WON')->id]))
            ->assertSessionHasNoErrors();

        $this->get(route('crm.deal_stage.win_loss'))->assertOk()
            ->assertSee('25%')
            ->assertSee('Price too high')
            ->assertSee('Went with a rival')
            ->assertDontSee('price too high ', false);

        $this->get(route('crm.deal_stage.win_loss', ['from' => '2026-12-31', 'to' => '2026-01-01']))
            ->assertSessionHasErrors('from');
    }

    public function test_only_the_manage_key_sets_the_rules(): void
    {
        $viewer = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->company->defaultBranch()?->id]);
        $viewer->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('crm.win_loss.view', 'web');
        $viewer->givePermissionTo(['crm.win_loss.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($viewer->fresh());
        $this->get(route('crm.deal_stage.win_loss'))->assertOk();
        $this->get(route('crm.deal_stage.rules'))->assertForbidden();
        $this->post(route('crm.deal_stage.save'), ['rule' => [$this->stage('NEGO')->id => ['remarks']]])->assertForbidden();
        $this->assertSame(0, StageRule::query()->count());

        $this->actingAs($this->boss);
        $this->get(route('crm.deal_stage.rules'))->assertOk()->assertSee(__('crm::stage.lost_needs_reason'));
    }
}
