<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\AssignmentMember;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Sales\Services\LeadService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ লিড বণ্টনের নিয়মের পর্দা ([[AssignmentController]], [[AssignmentRules]])।
 *
 * ⛔ যা ধরে: পর্দা থেকে নিয়ম তৈরি, ঠিকানায় public_id (সংখ্যা নয়); সদস্য যোগ, পালা আর সীমা বসানো, "রাখুন" তুলে দিলে সরে যান;
 *   বসানো সীমা বণ্টনে খাটে; বন্ধ নিয়ম লিড বসায় না; অন্য কোম্পানির বা বন্ধ মানুষ সদস্য নয়; চাবি ছাড়া পাতা নয়।
 */
final class AnAssignmentRuleIsSetOnTheScreenTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    /** @var list<User> */
    private array $team = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        foreach (['ana', 'bilu'] as $n) {
            $u = User::factory()->create(['email' => "{$n}@assign.test", 'is_active' => true]);
            $u->companies()->attach($this->company->id, ['is_active' => true]);
            $this->team[] = $u;
        }
    }

    private function rule(): AssignmentRule
    {
        $this->post(route('crm.assignment.store'), ['name' => 'Referrals', 'sort_order' => 1, 'method' => 'round_robin', 'source' => 'referral', 'is_active' => 1])
            ->assertSessionHasNoErrors();

        return AssignmentRule::query()->where('name', 'Referrals')->firstOrFail();
    }

    public function test_a_rule_and_its_members_are_set_from_the_screen_and_the_limit_counts(): void
    {
        $rule = $this->rule();
        $this->get(route('crm.assignment.index'))->assertOk()->assertSee(route('crm.assignment.edit', $rule->public_id), false)
            ->assertSee('data-assignment-totals', false);
        $this->get(route('crm.assignment.edit', $rule->public_id))->assertOk();

        $this->post(route('crm.assignment.members', $rule->public_id), ['add_user_id' => $this->team[0]->id])->assertSessionHasNoErrors();
        $this->post(route('crm.assignment.members', $rule->public_id), ['add_user_id' => $this->team[1]->id,
            'members' => [['user_id' => $this->team[0]->id, 'sort_order' => 0, 'max_open' => 1, 'keep' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(2, AssignmentMember::query()->where('rule_id', $rule->id)->count());
        $this->assertSame(1, (int) AssignmentMember::query()->where('rule_id', $rule->id)->where('user_id', $this->team[0]->id)->value('max_open'));

        $leads = app(LeadService::class);
        $first = $leads->create(['name' => 'A', 'phone' => '01811000801', 'source' => 'referral'], $this->owner)->fresh();
        $second = $leads->create(['name' => 'B', 'phone' => '01811000802', 'source' => 'referral'], $this->owner)->fresh();
        $third = $leads->create(['name' => 'C', 'phone' => '01811000803', 'source' => 'referral'], $this->owner)->fresh();
        $this->assertSame([$this->team[0]->id, $this->team[1]->id, $this->team[1]->id],
            [(int) $first->owner_user_id, (int) $second->owner_user_id, (int) $third->owner_user_id], 'Ana holds her one open lead — Bilu takes the next');

        $this->post(route('crm.assignment.members', $rule->public_id), ['members' => [
            ['user_id' => $this->team[0]->id, 'sort_order' => 0, 'keep' => 0],
            ['user_id' => $this->team[1]->id, 'sort_order' => 1, 'keep' => 1],
        ]])->assertSessionHasNoErrors();
        $this->assertSame([$this->team[1]->id], AssignmentMember::query()->where('rule_id', $rule->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_a_rule_turned_off_places_nothing_and_strangers_are_not_members(): void
    {
        $rule = $this->rule();
        $this->post(route('crm.assignment.members', $rule->public_id), ['add_user_id' => $this->team[0]->id])->assertSessionHasNoErrors();
        $this->post(route('crm.assignment.toggle', $rule->public_id))->assertSessionHasNoErrors();
        $lead = app(LeadService::class)->create(['name' => 'D', 'phone' => '01811000811', 'source' => 'referral'], $this->owner)->fresh();
        $this->assertSame($this->owner->id, (int) $lead->owner_user_id);

        $stranger = User::factory()->create(['email' => 'stranger@assign.test', 'is_active' => true]);
        $this->post(route('crm.assignment.members', $rule->public_id), ['add_user_id' => $stranger->id])->assertSessionHasErrors('members');
    }

    public function test_the_screen_needs_its_key(): void
    {
        $this->actingAs($this->team[0])->get(route('crm.assignment.index'))->assertForbidden();
    }
}
