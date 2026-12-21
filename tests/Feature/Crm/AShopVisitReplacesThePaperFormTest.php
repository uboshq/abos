<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Playbook;
use App\Modules\Crm\Models\ShopVisit;
use App\Modules\Sales\Models\Lead;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ দোকান যাচাই — কাগজের ফর্মের জায়গায় ([[ShopVisits]], [[ShopVisitController]]; মালিক, ২১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ যা ধরে (পরিকল্পনা L): আগে থেকে সাজানো প্রশ্ন বসে আর ডিলের পাতায় ওঠে না; মাঠের যাচাই লিড বানায়, একই ফোনে দ্বিতীয় লিড নয়;
 *   পরের ভিজিট কাজের তালিকায়; সম্মতি ছাড়া নাম/ফোন থাকে না; কাগজে ছবি আর ১৪ দিনের সীমা; কাছের দোকানে কারণ; ভুল ফোন ফেরে;
 *   অন্যের যাচাই দেখা যায় না।
 */
final class AShopVisitReplacesThePaperFormTest extends TestCase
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
    }

    /** @param array<string, mixed> $over */
    private function visit(array $over = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('crm.shop_visit.store'), array_merge([
            'source' => 'field', 'shop_name' => 'Rahim Telecom', 'owner_name' => 'Rahim', 'phone' => '+880 1711-000000',
            'address' => 'Bashundhara City, Level 5', 'interest' => 'hot', 'consent' => 1,
            'lat' => '23.7509000', 'lng' => '90.3900000', 'gps_accuracy_m' => 12,
        ], $over));
    }

    /** @return array<int, mixed> প্রতিটা "লাগবে" প্রশ্নের একটা বৈধ উত্তর, ধরন ধরে */
    private function requiredAnswers(Playbook $book): array
    {
        $out = [];
        foreach ($book->questions->where('is_required', true) as $q) {
            $out[$q->id] = match ($q->kind) {
                'multi' => [$q->choiceList()[0]],
                'choice' => $q->choiceList()[0],
                'yes_no' => 'yes',
                'number' => '1',
                default => 'ok',
            };
        }

        return $out;
    }

    private function seedQuestions(): Playbook
    {
        $this->post(route('crm.shop_visit.seed'))->assertRedirect();

        return Playbook::query()->with('questions')->where('purpose', 'shop_visit')->firstOrFail();
    }

    public function test_the_ready_questions_come_once_and_stay_off_the_deal_pages(): void
    {
        $book = $this->seedQuestions();
        $this->post(route('crm.shop_visit.seed'))->assertRedirect();

        $this->assertSame(1, Playbook::query()->where('purpose', 'shop_visit')->count());
        $this->assertGreaterThanOrEqual(10, $book->questions->count());
        $this->assertNull($book->stage_id);
        $this->assertSame(0, Playbook::query()->where('purpose', 'deal')->whereKey($book->id)->count());
        $this->get(route('crm.shop_visit.create'))->assertOk()->assertSee($book->questions->first()->question);
    }

    public function test_a_field_visit_makes_one_lead_scores_the_answers_and_books_the_next_visit(): void
    {
        $book = $this->seedQuestions();
        $kind = $book->questions->firstWhere('kind', 'multi');
        $sale = $book->questions->firstWhere('kind', 'choice');
        $answers = [$kind->id => [$kind->choiceList()[0]], $sale->id => $sale->choiceList()[2]];

        $this->visit(['answers' => $answers, 'next_visit_at' => now()->addDays(3)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors()->assertRedirect();
        $first = ShopVisit::query()->latest('id')->firstOrFail();

        $this->assertSame('01711000000', $first->phone);
        $this->assertNotNull($first->lead_id);
        $this->assertNotNull($first->score);
        $this->assertSame((string) $kind->question, $first->answers[0]['q']);
        $this->assertNotNull($first->followup_activity_id);
        $this->assertSame('visit', Activity::query()->findOrFail($first->followup_activity_id)->kind);

        // ⓘ একই দোকানে আবার — একই লিড, দ্বিতীয় নয়; কাছের নিজের যাচাই কারণ চায় না
        $this->visit(['answers' => $answers, 'interest' => 'warm'])->assertSessionHasNoErrors();
        $this->assertSame(1, Lead::query()->where('phone', '01711000000')->count());
        $this->assertSame(2, ShopVisit::query()->where('lead_id', $first->lead_id)->count());

        $this->get(route('crm.shop_visit.index'))->assertOk()->assertSee('Rahim Telecom');
        $this->get(route('crm.shop_visit.show', $first->public_id))->assertOk()->assertSee($first->document_no);
    }

    public function test_without_consent_no_name_or_number_is_kept(): void
    {
        // ⓘ ফেরত-ঠিকানা দেখা — ৫০০ বা ৪০৪-ও "ভুল নেই" পার হত (abos-6a, crmr4)
        $this->visit(['consent' => 0, 'whatsapp' => '01811000000'])->assertSessionHasNoErrors()->assertRedirect();
        $v = ShopVisit::query()->latest('id')->firstOrFail();

        $this->assertNull($v->owner_name);
        $this->assertNull($v->phone);
        $this->assertNull($v->whatsapp);
        $this->assertSame('Rahim Telecom', $v->shop_name);
    }

    public function test_a_wrong_phone_comes_back(): void
    {
        $this->visit(['phone' => '12345'])->assertSessionHasErrors('phone');
        $this->assertSame(0, ShopVisit::query()->count());
    }

    public function test_a_paper_entry_needs_its_photo_and_a_recent_past_date(): void
    {
        $paper = ['source' => 'paper', 'lat' => null, 'lng' => null, 'gps_accuracy_m' => null];

        $this->visit($paper + ['visited_at' => now()->subDays(2)->format('Y-m-d\TH:i')])->assertSessionHasErrors('paper_photo');
        $this->visit($paper + ['visited_at' => now()->subDays(40)->format('Y-m-d\TH:i'), 'paper_photo' => UploadedFile::fake()->image('form.jpg')])->assertSessionHasErrors('visited_at');
        $this->visit($paper + ['visited_at' => now()->addDay()->format('Y-m-d\TH:i'), 'paper_photo' => UploadedFile::fake()->image('form.jpg')])->assertSessionHasErrors('visited_at');
        $this->assertSame(0, ShopVisit::query()->count());

        $this->visit($paper + ['visited_at' => now()->subDays(2)->format('Y-m-d\TH:i'), 'paper_photo' => UploadedFile::fake()->image('form.jpg')])->assertSessionHasNoErrors();
        $this->assertSame('paper', ShopVisit::query()->latest('id')->value('source'));
    }

    public function test_a_different_shop_a_few_metres_away_needs_a_reason(): void
    {
        $this->visit()->assertSessionHasNoErrors();
        $next = ['shop_name' => 'Karim Mobile', 'phone' => '01911000000', 'lat' => '23.7509200', 'lng' => '90.3900100'];

        $this->getJson(route('crm.shop_visit.around', ['lat' => $next['lat'], 'lng' => $next['lng']]))->assertOk()->assertJsonCount(1, 'near');
        $this->visit($next)->assertSessionHasErrors('near_reason');
        $this->visit($next + ['near_reason' => 'Next stall, different owner'])->assertSessionHasNoErrors();
        $this->assertSame(2, ShopVisit::query()->count());
    }

    /** ⭐ গরম দোকান → সবার যাচাই দেখার চাবিওয়ালার কাছে খবর, যাচাইকারী নিজে নন; তালিকায় ধাপ আর বেশি দেওয়া উত্তর (পরিকল্পনা ৩১, ৩২, ৩৬) */
    public function test_a_hot_shop_reaches_the_manager_and_the_list_shows_the_funnel(): void
    {
        $branchId = $this->company->defaultBranch()?->id;
        $manager = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $branchId]);
        $manager->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('crm.visit.view_all', 'web');
        $manager->givePermissionTo('crm.visit.view_all');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $book = $this->seedQuestions();
        $kind = $book->questions->firstWhere('kind', 'multi');
        // ⓘ তৈরি প্রশ্নের "লাগবে" প্রশ্নগুলোর উত্তরও — নইলে ফর্ম ঠিকই থামায় (বিক্রির ধরন …)
        $answers = $this->requiredAnswers($book);
        $answers[$kind->id] = [$kind->choiceList()[0]];
        $this->visit(['answers' => $answers, 'demo_shown' => 1])->assertSessionHasNoErrors();

        $this->assertSame(1, \App\Models\Notification::query()->where('user_id', $manager->id)->where('type', 'crm.visit_hot')->count(), '⛔ ম্যানেজার গরম দোকানের খবর পেলেন না।');
        $this->assertSame(0, \App\Models\Notification::query()->where('user_id', $this->boss->id)->where('type', 'crm.visit_hot')->count(), '⛔ যাচাইকারী নিজেই নিজের খবর পেলেন।');

        $this->get(route('crm.shop_visit.index'))->assertOk()
            ->assertSee('data-shop-visit-funnel', false)->assertSee('data-shop-visit-answers', false)->assertSee($kind->choiceList()[0]);
    }

    /** ⭐ যাচাইকারী নিজের যাচাই ২৪ ঘণ্টা বদলাতে পারেন, তারপর নয়; তারিখ আর নম্বর বদলায় না (পরিকল্পনা ১৯) */
    public function test_a_surveyor_corrects_their_own_visit_for_a_day_only(): void
    {
        $branchId = $this->company->defaultBranch()?->id;
        $rep = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $branchId]);
        $rep->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['crm.visit.view_own', 'crm.visit.create'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $rep->givePermissionTo(['crm.visit.view_own', 'crm.visit.create']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $rep = $rep->fresh();

        $this->actingAs($rep);
        $this->visit(['interest' => 'warm'])->assertSessionHasNoErrors();
        $v = ShopVisit::query()->latest('id')->firstOrFail();
        $before = [$v->document_no, (string) $v->visited_at];

        $this->get(route('crm.shop_visit.edit', $v->public_id))->assertOk()->assertSee('Rahim Telecom');
        $this->put(route('crm.shop_visit.update', $v->public_id), ['shop_name' => 'Rahim Telecom 2', 'interest' => 'hot', 'consent' => 1, 'phone' => '01711000000'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $v = $v->fresh();
        $this->assertSame(['Rahim Telecom 2', 'hot'], [$v->shop_name, $v->interest]);
        $this->assertSame($before, [$v->document_no, (string) $v->visited_at], '⛔ নম্বর বা তারিখ বদলাল।');

        // ⓘ ঘড়ি না সরিয়ে যাচাইটাই ২৫ ঘণ্টা পুরনো — লগইনের অলস-সময়ের পাহারা যেন পরীক্ষায় না ঢোকে
        $v->forceFill(['created_at' => now()->subHours(25)])->saveQuietly();
        $this->get(route('crm.shop_visit.edit', $v->public_id))->assertForbidden();
        $this->put(route('crm.shop_visit.update', $v->public_id), ['shop_name' => 'Late change', 'interest' => 'cold'])->assertSessionHasErrors('shop_name');
        $this->assertSame('Rahim Telecom 2', $v->fresh()->shop_name);
    }

    public function test_a_surveyor_sees_only_their_own_visits(): void
    {
        $this->visit()->assertSessionHasNoErrors();
        $v = ShopVisit::query()->latest('id')->firstOrFail();

        $branchId = $this->company->defaultBranch()?->id;
        $other = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $branchId]);
        $other->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['crm.visit.view_own', 'crm.visit.create'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $other->givePermissionTo(['crm.visit.view_own', 'crm.visit.create']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $other = $other->fresh();
        $this->actingAs($other)->get(route('crm.shop_visit.show', $v->public_id))->assertForbidden();
        $this->actingAs($other)->get(route('crm.shop_visit.index'))->assertOk()->assertDontSee('Rahim Telecom');
    }
}
