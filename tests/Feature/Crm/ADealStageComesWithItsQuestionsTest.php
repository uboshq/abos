<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Playbook;
use App\Modules\Crm\Models\PlaybookAnswer;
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
 * ⭐ CRM দ্বিতীয় ফাঁক ৫ — প্লেবুক ([[Playbooks]], [[PlaybookController]])।
 *
 * ⓘ যা ধরে: বাছাইয়ের প্রশ্নে দুটো পছন্দ চাই; ধাপের প্লেবুক কেবল সেই ধাপের ডিলে দেখা যায়; জরুরি প্রশ্ন ফাঁকা রাখা যায় না; ভুল পছন্দ ফেরে;
 *   আবার উত্তর দিলে বদলায়, ফাঁকা দিলে মোছে; অন্যের ডিল (দেখার বাইরে) ৪০৪; বানানো কেবল manage চাবিতে।
 */
final class ADealStageComesWithItsQuestionsTest extends TestCase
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

    private function deal(string $stage = 'PROP'): Opportunity
    {
        $this->post(route('sales.opportunity.store'), [
            'title' => 'Cold room', 'customer_id' => (int) Customer::query()->value('id'), 'stage_id' => $this->stage($stage)->id,
            'lines' => [['product_id' => (int) Product::query()->value('id'), 'qty' => '1', 'value' => '9000']],
        ])->assertSessionHasNoErrors();

        return Opportunity::query()->latest('id')->firstOrFail();
    }

    private function playbook(): Playbook
    {
        $this->post(route('crm.playbook.store'), [
            'name' => 'Discovery call', 'guidance' => 'Ask about budget first.', 'stage_id' => $this->stage('PROP')->id,
            'questions' => [
                ['question' => 'Who decides?', 'kind' => 'text', 'required' => 1],
                ['question' => 'Budget agreed?', 'kind' => 'yes_no', 'required' => 0],
                ['question' => 'Size', 'kind' => 'choice', 'choices' => 'Small | Large', 'required' => 0],
                ['question' => '', 'kind' => 'text'],
            ],
        ])->assertSessionHasNoErrors();

        return Playbook::query()->with('questions')->latest('id')->firstOrFail();
    }

    public function test_a_choice_needs_two_options_and_empty_rows_are_skipped(): void
    {
        $this->post(route('crm.playbook.store'), [
            'name' => 'Bad', 'questions' => [['question' => 'Colour', 'kind' => 'choice', 'choices' => 'Red']],
        ])->assertSessionHasErrors('questions');

        $book = $this->playbook();
        $this->assertCount(3, $book->questions);
        $this->assertSame(['Small', 'Large'], $book->questions[2]->choiceList());
        $this->get(route('crm.playbook.index'))->assertOk()->assertSee('Discovery call');
    }

    public function test_a_deal_in_the_stage_answers_and_the_required_one_must_be_filled(): void
    {
        $book = $this->playbook();
        [$who, $budget, $size] = $book->questions->all();
        $deal = $this->deal('PROP');

        $this->get(route('sales.opportunity.show', $deal->id))->assertOk()
            ->assertSee('data-deal-playbooks', false)->assertSee('Ask about budget first.')
            ->assertSee(__('crm::playbook.required_left', ['n' => 1]));

        $this->post(route('crm.playbook.answer', [$deal->id, $book->id]), ['answer' => [$budget->id => 'yes']])
            ->assertSessionHasErrors('answer');
        $this->post(route('crm.playbook.answer', [$deal->id, $book->id]), ['answer' => [$who->id => 'Mr Karim', $size->id => 'Huge']])
            ->assertSessionHasErrors('answer');
        $this->assertSame(0, PlaybookAnswer::query()->count());

        $this->post(route('crm.playbook.answer', [$deal->id, $book->id]), ['answer' => [$who->id => 'Mr Karim', $budget->id => 'yes', $size->id => 'Large']])
            ->assertSessionHasNoErrors()->assertRedirect(route('sales.opportunity.show', $deal->id));
        $this->assertSame(3, PlaybookAnswer::query()->where('opportunity_id', $deal->id)->count());

        $this->post(route('crm.playbook.answer', [$deal->id, $book->id]), ['answer' => [$who->id => 'Ms Rina', $budget->id => '', $size->id => 'Large']])
            ->assertSessionHasNoErrors();
        $this->assertSame('Ms Rina', PlaybookAnswer::query()->where('question_id', $who->id)->value('answer'));
        $this->assertSame(2, PlaybookAnswer::query()->where('opportunity_id', $deal->id)->count());

        // ⓘ অন্য ধাপের ডিলে এই প্লেবুক নেই
        $other = $this->deal('PROS');
        $this->get(route('crm.playbook.fill', [$other->id, $book->id]))->assertNotFound();
    }

    public function test_only_the_manage_key_builds_and_a_deal_outside_the_view_is_hidden(): void
    {
        $book = $this->playbook();
        $deal = $this->deal('PROP');

        $seller = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->company->defaultBranch()?->id]);
        $seller->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['crm.playbook.use', 'sales.opportunity.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $seller->givePermissionTo(['crm.playbook.use', 'sales.opportunity.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($seller->fresh());
        $this->get(route('crm.playbook.index'))->assertForbidden();
        $this->post(route('crm.playbook.store'), ['name' => 'x', 'questions' => [['question' => 'q']]])->assertForbidden();
        // ⓘ ডিলটা মালিকের — বিক্রয়কর্মীর দেখার বাইরে
        $this->get(route('crm.playbook.fill', [$deal->id, $book->id]))->assertNotFound();
    }
}
