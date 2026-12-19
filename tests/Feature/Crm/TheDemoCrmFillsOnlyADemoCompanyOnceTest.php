<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Crm\Demo\CrmDemoSeeder;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Models\CannedReply;
use App\Modules\Crm\Models\Event;
use App\Modules\Crm\Models\EventRegistration;
use App\Modules\Crm\Models\KbArticle;
use App\Modules\Crm\Models\Segment;
use App\Modules\Crm\Models\SocialPost;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Models\WebFormEntry;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The sample CRM ([[CrmDemoSeeder]], `crm:demo`; CO 20 Dec 2026): only with --demo in a demo company; leads in every state, a deal
 * in every stage, activities, tickets, help articles, saved replies, a segment, a campaign DRAFT, a social post DRAFT, an event and
 * a web form - no SMS, no mail, nothing posted, no user made, and a second run adds nothing.
 */
final class TheDemoCrmFillsOnlyADemoCompanyOnceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();
        Mail::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        config(['abos.demo_companies' => ['TDEPOT']]);
    }

    public function test_it_refuses_without_the_flag_and_outside_a_demo_company(): void
    {
        $this->artisan('crm:demo', ['company' => 'TDEPOT', '--user' => $this->owner->id])->assertExitCode(1);
        $this->artisan('crm:demo', ['company' => 'FMART', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(1);

        $this->assertSame(0, Lead::query()->count());
        $this->assertEmpty(app(SettingsService::class)->get(CrmDemoSeeder::MARK));
    }

    public function test_one_run_fills_the_crm_through_the_real_paths_sends_nothing_and_a_second_run_adds_nothing(): void
    {
        $users = User::query()->count();
        $texts = SmsOutbox::query()->count();

        $this->artisan('crm:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);

        $this->assertSame($users, User::query()->count(), 'No user is made.');
        $leads = Lead::query()->get();
        $this->assertCount(6, $leads);
        $this->assertSame(1, $leads->where('status', Lead::LOST)->whereNotNull('lost_reason')->count());
        $this->assertTrue($leads->every(fn (Lead $l) => str_starts_with((string) $l->phone, '010')), 'Every sample phone starts 010.');

        $deals = Opportunity::query()->with('stage')->get();
        $this->assertCount(5, $deals, 'One deal in each of the five stages.');
        $this->assertSame(['LOST', 'NEGO', 'PROP', 'PROS', 'WON'], $deals->map(fn (Opportunity $o) => $o->stage->code)->sort()->values()->all());

        $this->assertSame(5, Activity::query()->count());
        $this->assertSame(1, Activity::query()->where('status', 'done')->count());
        $this->assertSame(4, Ticket::query()->count());
        $this->assertSame(1, Ticket::query()->where('status', 'resolved')->count());
        $this->assertSame(2, KbArticle::query()->where('status', 'published')->count());
        $this->assertSame(3, CannedReply::query()->count());
        $this->assertSame(1, Segment::query()->count());

        $this->assertSame(['draft'], Campaign::query()->pluck('status')->all(), 'The campaign stays a draft - never signed, never sent.');
        $this->assertSame(['draft'], SocialPost::query()->pluck('status')->all(), 'The post stays a draft - never posted.');
        $this->assertSame(1, Event::query()->count());
        $this->assertSame(0, EventRegistration::query()->count(), 'Nobody registered: registering texts a ticket.');
        $this->assertSame(1, WebForm::query()->count());
        $this->assertSame(0, WebFormEntry::query()->count());
        $this->assertSame(0, Survey::query()->count(), 'No survey link: that is what the nightly run texts.');

        $this->assertSame($texts, SmsOutbox::query()->count(), 'No SMS queued.');
        Mail::assertNothingSent();
        $this->assertNotEmpty(app(SettingsService::class)->get(CrmDemoSeeder::MARK));

        $this->artisan('crm:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])
            ->expectsOutputToContain('Nothing done')
            ->assertExitCode(0);
        $this->assertSame(6, Lead::query()->count());
        $this->assertSame(5, Opportunity::query()->count());
    }
}
