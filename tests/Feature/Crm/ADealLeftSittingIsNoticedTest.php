<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\DealAlert;
use App\Modules\Crm\Models\StageLimit;
use App\Modules\Crm\Services\DealAlerts;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\OpportunityService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ২ — পড়ে থাকা ডিলের সতর্কতা ([[DealAlerts]])।
 *
 * ⓘ যা ধরে: ধাপের সীমা পেরোলে আর পরের কাজ না থাকলে বিক্রয়কর্মীর ঘণ্টায় খবর, একই দিনে আবার নয়; খোলা কাজ বসালে "পরের কাজ নেই"
 *   সরে যায়; ধাপ বদলালে দিন আবার শূন্য থেকে; আটকে থাকা ডিলের পাতায় সারি, মোট আর মূল্য; সুযোগের পাতায় চিহ্ন; শর্তের পাতা সীমা রাখে;
 *   রাতের ঘড়ি একই কাজ ডাকে।
 */
final class ADealLeftSittingIsNoticedTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->boss);
        app(OpportunityService::class)->ensureStages();
    }

    private function stage(string $code): OpportunityStage
    {
        return OpportunityStage::query()->where('code', $code)->firstOrFail();
    }

    private function form(array $overrides = []): array
    {
        return [
            'title' => 'Warehouse racks',
            'customer_id' => (int) Customer::query()->value('id'),
            'stage_id' => $this->stage('PROS')->id,
            'salesperson_user_id' => $this->boss->id,
            'lines' => [['product_id' => (int) Product::query()->value('id'), 'qty' => '1', 'value' => '7000']],
            ...$overrides,
        ];
    }

    /** ধাপ NEGO-তে ৩ দিনের সীমা আর পরের কাজ জরুরি; ডিলটা ৫ দিন আগে NEGO-তে গেছে। */
    private function sittingDeal(): Opportunity
    {
        $this->post(route('crm.deal_stage.save'), ['limit' => [
            $this->stage('NEGO')->id => ['days' => 3, 'next' => 1],
        ]])->assertSessionHasNoErrors();

        $this->travelTo(now()->subDays(9));
        $this->post(route('sales.opportunity.store'), $this->form())->assertSessionHasNoErrors();
        $deal = Opportunity::query()->latest('id')->firstOrFail();
        $this->travelBack();

        $this->travelTo(now()->subDays(5));
        $this->put(route('sales.opportunity.update', $deal->id), $this->form(['stage_id' => $this->stage('NEGO')->id]))
            ->assertSessionHasNoErrors();
        $this->travelBack();

        return $deal->fresh();
    }

    public function test_a_sitting_deal_with_no_next_step_tells_its_seller_once_a_day(): void
    {
        $deal = $this->sittingDeal();
        $this->assertSame(3, StageLimit::query()->firstOrFail()->stale_days);

        $this->assertSame(2, app(DealAlerts::class)->alert($this->company->id));
        $this->assertSame(['no_next_step', 'stale'], DealAlert::query()->where('opportunity_id', $deal->id)->orderBy('reason')->pluck('reason')->all());
        $this->assertSame(5, (int) DealAlert::query()->where('reason', 'stale')->value('days'));
        $this->assertSame(2, Notification::query()->where('user_id', $this->boss->id)->where('type', 'crm.deal_stale')->count());

        // ⓘ একই দিনে আবার — কিছু নয়
        $this->assertSame(0, app(DealAlerts::class)->alert($this->company->id));

        // ⓘ খোলা পরের কাজ বসালে কেবল "পড়ে আছে" থাকে
        Activity::create(['company_id' => $this->company->id, 'kind' => 'call', 'subject' => 'Call back', 'due_at' => now()->addDay(),
            'owner_user_id' => $this->boss->id, 'opportunity_id' => $deal->id, 'status' => 'open']);
        $state = app(DealAlerts::class)->stateOf($deal);
        $this->assertTrue($state['stale']);
        $this->assertFalse($state['no_next_step']);
    }

    public function test_a_stage_move_starts_the_days_again(): void
    {
        $deal = $this->sittingDeal();
        $this->assertNotNull(app(DealAlerts::class)->stateOf($deal));

        $this->post(route('crm.deal_stage.save'), ['limit' => [
            $this->stage('PROP')->id => ['days' => 3, 'next' => 0],
        ]])->assertSessionHasNoErrors();
        $this->put(route('sales.opportunity.update', $deal->id), $this->form(['stage_id' => $this->stage('PROP')->id]))
            ->assertSessionHasNoErrors();

        $this->assertNull(app(DealAlerts::class)->stateOf($deal->fresh()));
        // ⓘ NEGO-র সীমা সব টিক তোলায় মুছে গেছে — কেবল PROP-এর থাকে
        $this->assertSame([$this->stage('PROP')->id], StageLimit::query()->pluck('stage_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_the_stuck_page_lists_the_deal_with_totals_and_the_deal_page_marks_it(): void
    {
        $deal = $this->sittingDeal();

        $this->get(route('crm.deal_stage.stuck'))->assertOk()
            ->assertSee('data-stuck-deal="'.$deal->document_no.'"', false)
            ->assertSee(__('crm::alert.no_next_step'));

        $this->get(route('sales.opportunity.show', $deal->id))->assertOk()
            ->assertSee('data-deal-stuck', false)
            ->assertSee(__('crm::alert.stale_for', ['days' => 5]));

        $this->get(route('crm.deal_stage.rules'))->assertOk()->assertSee('name="limit['.$this->stage('NEGO')->id.'][days]"', false);
    }

    public function test_the_night_clock_sends_the_alerts(): void
    {
        $this->sittingDeal();

        $this->artisan('abos:crm-clock', ['--daily' => true])->assertSuccessful();

        $this->assertSame(2, DealAlert::query()->count());
    }
}
