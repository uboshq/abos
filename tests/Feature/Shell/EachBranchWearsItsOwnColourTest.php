<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ প্রতিটা শাখা নিজের রঙে — "ABOS" রূপের উপরের বারে শাখার গোল খোপ (মালিক, ৬ ডিসেম্বর ২০২৬ রাত: "এক একটা শাখা এক এক রকমের
 * কালার হয়ে বসবে, এবং কালারটাও সিলেক্ট করে দিবা"; নমুনা "ABOS-রূপ-উপরের-বার-নমুনা-২")।
 *
 * দাবি:
 *   ক — রং না দেওয়া শাখা সোনালি; বারের খোপ শাখার নিজের রং বহন করে;
 *   খ — যিনি শাখা সাজাতে পারেন তিনি চলতি শাখার রং বাছেন, আর বারে সেটাই বসে;
 *   গ — তালিকার বাইরের রং নেওয়া হয় না; চাবিহীন মানুষ রং বদলাতে পারেন না (বাক্সও দেখেন না);
 *   ঘ — কেবল চলতি কোম্পানির চলতি শাখা বদলায়, অন্য কোনো শাখা নয়;
 *   ঙ — অন্য শাখায় খোলা রঙের বাক্স (ট্যাবে শাখা বদলের পরে) চুপচাপ এই শাখা রঙায় না ([[FormBranchPin::CREATE_DOORS]])।
 */
final class EachBranchWearsItsOwnColourTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = $this->company->defaultBranch();
        CompanyContext::set($this->company->id, $this->branch->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->owner->forceFill(['ui' => 'navy', 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->branch->id, 'view_all_branches' => false])->save();
    }

    public function test_a_branch_with_no_colour_is_golden_and_the_bar_carries_its_colour(): void
    {
        $this->assertSame('#ffd23f', $this->branch->fresh()->colour(), '⛔ রং না দেওয়া শাখা সোনালি নয়।');

        $html = $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-shell-branch[^>]*--branch-colour: #ffd23f/', $html, '⛔ বারের শাখার খোপে শাখার রং নেই।');
        $this->assertStringContainsString('data-branch-colours', $html, '⛔ মালিক রং বাছার বাক্স পান না।');
    }

    public function test_the_owner_picks_a_colour_and_the_bar_shows_it(): void
    {
        $this->actingAs($this->owner->fresh())->post(route('branch.colour'), ['colour' => '#7ee3a1', '_branch' => $this->branch->public_id])->assertRedirect();

        $this->assertSame('#7ee3a1', $this->branch->fresh()->colour);
        $html = $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-shell-branch[^>]*--branch-colour: #7ee3a1/', $html, '⛔ বাছা রং বারে বসেনি।');
    }

    public function test_a_colour_outside_the_list_and_a_person_without_the_key_are_refused(): void
    {
        $this->actingAs($this->owner->fresh())->post(route('branch.colour'), ['colour' => '#000000', '_branch' => $this->branch->public_id])->assertSessionHasErrors('colour');
        $this->assertNull($this->branch->fresh()->colour, '⛔ তালিকার বাইরের রং বসে গেছে।');

        $clerk = User::factory()->create(['current_company_id' => $this->company->id, 'current_branch_id' => $this->branch->id,
            'is_active' => true, 'ui' => 'navy', 'view_all_branches' => false]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        $this->app['auth']->forgetGuards();

        $this->actingAs($clerk)->post(route('branch.colour'), ['colour' => '#7ee3a1', '_branch' => $this->branch->public_id])->assertForbidden();
        $this->assertNull($this->branch->fresh()->colour, '⛔ চাবিহীন মানুষ শাখার রং বদলেছেন।');
        $html = $this->actingAs($clerk)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-branch-colours', $html, '⛔ চাবিহীন মানুষ রং বাছার বাক্স দেখেন।');
    }

    public function test_only_the_current_branch_changes(): void
    {
        $others = Branch::query()->withoutGlobalScopes()->whereKeyNot($this->branch->id)->pluck('colour', 'id')->all();

        $this->actingAs($this->owner->fresh())->post(route('branch.colour'), ['colour' => '#c4a8ff', '_branch' => $this->branch->public_id])->assertRedirect();

        $this->assertSame($others, Branch::query()->withoutGlobalScopes()->whereKeyNot($this->branch->id)->pluck('colour', 'id')->all(),
            '⛔ চলতি শাখা ছাড়া অন্য শাখার রংও বদলেছে।');
    }

    public function test_a_colour_box_opened_in_another_branch_does_not_paint_this_one(): void
    {
        $other = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->whereKeyNot($this->branch->id)->first()
            ?? Branch::query()->withoutGlobalScopes()->create(['company_id' => $this->company->id, 'code' => 'B2', 'name_en' => 'Second', 'name_bn' => 'দ্বিতীয়', 'is_active' => true]);

        // ⓘ বাক্সটা $other-এ খোলা ছিল (ছাপ তার), তারপর অন্য ট্যাবে চলতি শাখা $this->branch — জমা থামে
        $this->actingAs($this->owner->fresh())->post(route('branch.colour'), ['colour' => '#ffa8c5', '_branch' => $other->public_id])->assertRedirect();

        $this->assertNull($this->branch->fresh()->colour, '⛔ অন্য শাখায় খোলা রঙের বাক্স চলতি শাখা রঙিয়ে দিল (ঙ)।');
    }
}
