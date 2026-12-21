<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Models\ApprovalFlowStep;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Approval\Services\ApprovalFlowService;
use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\Segment;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Services\Campaigns;
use App\Modules\Crm\Services\Segments;
use App\Modules\Crm\Services\WebForms;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM C5 — প্রচারণা, গ্রাহকের ভাগ আর ওয়েব-ফর্মের পর্দা বাইরের দিক থেকে
 * ([[CampaignController]], [[SegmentController]], [[WebFormController]])।
 *
 * ⓘ যা ধরে: কেবল-দেখার কর্মী তালিকা দেখেন কিন্তু নতুন-জমা-পাঠানো ৪০৩, কিছু লেখা হয় না; শাখায় বাঁধা কর্মীর কাছে অন্য শাখার
 *   প্রচারণা আর ফর্ম ৪০৪; সইয়ের ছক থাকলে জমা দিলে "সইয়ের অপেক্ষায়" — পর্দা নিজে অনুমোদন করে না, ছক না থাকলে জমাই অনুমোদন;
 *   মেইলের "এখনই পাঠান" অনুরোধের ভেতরে একটাও মেইল পাঠায় না (ঘড়ির কাজ); আর অন্য শাখার গ্রাহক হাতে-বাছা ভাগে ঢোকে না।
 */
final class TheCampaignScreensKeepToTheirBranchAndKeysTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    private int $home;

    private Branch $away;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->home = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->home);
        $this->homeTheDemoCustomers($this->company->id, $this->home); // ⓘ অংশ গোনে শাখার গ্রাহক — ডেমোর গ্রাহকেরা কোম্পানি-জোড়া
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->away = Branch::query()->create(['company_id' => $this->company->id, 'code' => 'C5-AWAY', 'name_en' => 'Away branch', 'is_active' => true]);
    }

    private function segment(): Segment
    {
        return app(Segments::class)->save($this->company->id, 'Phones', 'dynamic', [['rule' => 'has_phone']], $this->owner->id);
    }

    private function campaign(int $branch, string $road = 'sms'): Campaign
    {
        return app(Campaigns::class)->draft($this->company->id, [
            'branch_id' => $branch, 'segment_id' => $this->segment()->id, 'name' => 'Branch '.$branch.' '.$road,
            'road' => $road, 'subject' => $road === 'email' ? 'Hello' : null, 'body' => 'Winter deals',
        ], $this->owner->id);
    }

    public function test_a_viewer_sees_the_list_but_cannot_make_submit_or_send(): void
    {
        $campaign = $this->campaign($this->home);
        $viewer = $this->person(['crm.campaign.view']);
        $this->actingAs($viewer);

        $this->get(route('crm.campaign.index'))->assertOk()->assertSee($campaign->document_no)->assertDontSee(route('crm.campaign.create'), false);
        $this->get(route('crm.campaign.show', $campaign->id))->assertOk()->assertDontSee(route('crm.campaign.submit', $campaign->id), false);
        $this->get(route('crm.segment.index'))->assertOk();
        $this->get(route('crm.webform.index'))->assertOk();

        $this->get(route('crm.campaign.create'))->assertForbidden();
        $this->post(route('crm.campaign.submit', $campaign->id))->assertForbidden();
        $this->post(route('crm.campaign.send', $campaign->id))->assertForbidden();
        $this->post(route('crm.segment.store'), ['name' => 'X', 'kind' => 'static'])->assertForbidden();
        $this->post(route('crm.webform.store'), ['name' => 'X', 'owner_user_id' => $viewer->id])->assertForbidden();

        $this->assertSame('draft', $campaign->fresh()->status, 'a viewer moved the campaign');
        $this->assertSame(0, Segment::query()->where('name', 'X')->count());

        $this->actingAs($this->person([]));
        $this->get(route('crm.campaign.index'))->assertForbidden();
    }

    public function test_a_person_bound_to_one_branch_never_opens_another_branchs_campaign_or_form(): void
    {
        $mine = $this->campaign($this->home);
        $theirs = $this->campaign((int) $this->away->id);
        $form = app(WebForms::class)->create($this->company->id, ['branch_id' => (int) $this->away->id, 'name' => 'Away form', 'owner_user_id' => $this->owner->id]);

        $clerk = $this->person(['crm.campaign.view', 'crm.campaign.manage']);
        $clerk->forceFill(['current_branch_id' => $this->home, 'view_all_branches' => false])->save();
        $this->actingAs($clerk->fresh());

        $this->get(route('crm.campaign.index'))->assertOk()->assertSee($mine->document_no)->assertDontSee($theirs->document_no);
        $this->get(route('crm.campaign.show', $theirs->id))->assertNotFound();
        $this->post(route('crm.campaign.submit', $theirs->id))->assertNotFound();
        $this->post(route('crm.campaign.cancel', $theirs->id), ['reason' => 'not mine'])->assertNotFound();
        $this->get(route('crm.webform.show', $form->id))->assertNotFound();
        $this->post(route('crm.webform.close', $form->id))->assertNotFound();

        $this->assertSame('draft', $theirs->fresh()->status);
        $this->assertTrue((bool) $form->fresh()->is_active);
    }

    public function test_with_a_signing_flow_submitting_waits_for_the_signature_and_without_one_it_approves(): void
    {
        $plain = $this->campaign($this->home);
        $this->post(route('crm.campaign.submit', $plain->id))->assertSessionHasNoErrors()
            ->assertSessionHas('saved', __('crm::campaign.approved_now'));
        $this->assertSame('approved', $plain->fresh()->status);

        app(ApprovalFlowService::class)->create(
            ['module' => Campaigns::MODULE, 'action' => Campaigns::ACTION, 'is_active' => true],
            [['level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER,
                'approver_id' => User::query()->where('email', 'accounts@abos.test')->value('id'), 'requires_all' => false]],
        );
        $this->app->forgetInstance(ApprovalEngine::class);

        $signed = $this->campaign($this->home);
        $this->post(route('crm.campaign.submit', $signed->id))->assertSessionHasNoErrors()
            ->assertSessionHas('saved', __('crm::campaign.sent_for_signature'));
        $this->assertSame('waiting', $signed->fresh()->status, 'the screen approved what still needs a signature');
        $this->assertNotNull(app(ApprovalEngine::class)->latestFor($signed->fresh(), Campaigns::ACTION));

        $this->post(route('crm.campaign.send', $signed->id))->assertSessionHasErrors('campaign');
        $this->assertSame(0, CampaignSend::query()->where('campaign_id', $signed->id)->count(), 'a campaign went before its signature');

        /* ⓘ বাতিল: যিনি জমা দিয়েছেন তিনি অনুরোধ ফেরান, তারপর প্রচারণা বাতিল */
        $this->post(route('crm.campaign.cancel', $signed->id), ['reason' => 'Wrong text'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $signed->fresh()->status);
    }

    public function test_send_now_on_a_mail_campaign_sends_nothing_inside_the_request(): void
    {
        $campaign = $this->campaign($this->home, 'sms');
        $campaign->forceFill(['road' => 'email', 'subject' => 'Hello', 'status' => 'approved'])->saveQuietly();

        $this->post(route('crm.campaign.send', $campaign->id))->assertSessionHas('saved', __('crm::campaign.mail_by_clock'));
        $this->assertSame(0, CampaignSend::query()->where('campaign_id', $campaign->id)->count(), 'mail went inside the request — the clock sends mail');
        $this->assertSame('approved', $campaign->fresh()->status);
    }

    public function test_a_hand_picked_segment_takes_only_customers_of_the_viewed_branch(): void
    {
        $this->post(route('crm.segment.store'), ['name' => 'Picked', 'kind' => 'static'])->assertSessionHasNoErrors();
        $segment = Segment::query()->where('name', 'Picked')->firstOrFail();
        $there = Customer::query()->create(['code' => 'C5-AWAY', 'name_en' => 'Away Store', 'branch_id' => $this->away->id, 'is_active' => true]);
        $here = Customer::query()->create(['code' => 'C5-HOME', 'name_en' => 'Home Store', 'branch_id' => $this->home, 'is_active' => true]);

        $this->owner->forceFill(['current_branch_id' => $this->home, 'view_all_branches' => false])->save();
        $this->actingAs($this->owner->fresh());

        $this->post(route('crm.segment.add', $segment->id), ['customer_id' => $there->id])->assertSessionHasErrors('customer_id');
        $this->post(route('crm.segment.add', $segment->id), ['customer_id' => $here->id])->assertSessionHasNoErrors();
        $this->get(route('crm.segment.edit', $segment->id))->assertOk()->assertSee('Home Store')->assertDontSee('Away Store');

        $this->post(route('crm.segment.update', $segment->id), ['name' => 'Picked', 'kind' => 'dynamic', 'rules' => ['has_phone' => '1']])
            ->assertSessionHasErrors('kind');
    }

    /** @param list<string> $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->home]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
