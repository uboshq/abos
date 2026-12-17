<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsGatewayPhone;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Services\ConsentRegister;
use App\Modules\Crm\Services\Surveys;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentSource;
use App\Modules\Crm\Support\ConsentState;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CSAT — অভিযোগের সমাধানের পরে SMS-এ লিংক, গ্রাহক নম্বর দেন, কম নম্বরে করণীয় ([[Surveys]], [[SurveyAnswerController]], [[CrmClock]])।
 *
 * ⓘ যা ধরে: ঘড়ি সমাধানের কয়েক ঘণ্টা পরে লিংক বানায় আর SMS-এর সারিতে দেয়; SMS-এ "না" বলা গ্রাহককে পাঠানো নয় (বাদ, কারণসহ);
 *   লিংক লগইন ছাড়া খোলে; ১–৫ এর বাইরে নয়; উত্তর একবারই; কম নম্বর অভিযোগে বসে আর দায়িত্বপ্রাপ্তের করণীয় হয়;
 *   ফলের পাতা চাবি ছাড়া ৪০৩, নিয়ম বদল কেবল manage চাবিতে।
 */
final class ACustomerScoresUsAfterAComplaintTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        /* ⓘ CSAT ডিফল্ট বন্ধ — এই পরীক্ষায় কোম্পানি নিজে চালু করেছে */
        \App\Modules\Crm\Models\SurveySetting::query()->create(['company_id' => $this->company->id, 'csat_enabled' => true, 'csat_delay_hours' => 2]);
        SmsGatewayPhone::query()->create(['company_id' => $this->company->id, 'name' => 'Desk phone', 'token_hash' => hash('sha256', 'csat-test'), 'daily_limit' => 500, 'is_active' => true]);
    }

    private function resolvedTicket(Customer $customer): int
    {
        $desk = app(TicketDesk::class);
        $ticket = $desk->open($this->company->id, ['branch_id' => $customer->branch_id ?? $this->company->defaultBranch()?->id,
            'customer_id' => $customer->id, 'subject' => 'Late delivery', 'assignee_user_id' => $this->owner->id]);
        $ticket->forceFill(['assignee_user_id' => $this->owner->id])->save();
        $desk->change($ticket->fresh(), ['status' => 'resolved']);

        return (int) $ticket->id;
    }

    public function test_the_clock_sends_the_link_and_a_low_score_becomes_a_to_do(): void
    {
        [$happy, $quiet] = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->take(2)->get()->all();
        $happy->forceFill(['phone' => '01711000001', 'branch_id' => $happy->branch_id ?? $this->company->defaultBranch()?->id])->saveQuietly();
        $quiet->forceFill(['phone' => '01711000002', 'branch_id' => $quiet->branch_id ?? $this->company->defaultBranch()?->id])->saveQuietly();
        app(ConsentRegister::class)->record(ConsentChannel::SMS, ConsentState::OPT_OUT, ConsentSource::BY_HAND, $quiet->fresh());
        $ticket = $this->resolvedTicket($happy->fresh());
        $this->resolvedTicket($quiet->fresh());
        $before = (int) SmsOutbox::query()->max('id');

        $this->travel(3)->hours();
        Artisan::call('abos:crm-clock');

        $survey = Survey::query()->withoutGlobalScopes()->where('ticket_id', $ticket)->firstOrFail();
        $this->assertSame('sent', $survey->status);
        $this->assertSame(1, SmsOutbox::query()->where('id', '>', $before)->where('source', 'crm_survey')->count(), 'not exactly one survey SMS went');
        $this->assertSame('opted_out', Survey::query()->withoutGlobalScopes()->where('customer_id', $quiet->id)->value('skip_reason'), 'an opted-out customer was asked');

        auth()->logout();
        $this->get(route('crm.survey.public', $survey->token))->assertOk();
        $this->post(route('crm.survey.answer', $survey->token), ['score' => 9])->assertSessionHasErrors('score');
        $this->post(route('crm.survey.answer', $survey->token), ['score' => 1, 'comment' => 'Nobody called'])->assertSessionHasNoErrors();
        $this->post(route('crm.survey.answer', $survey->token), ['score' => 5])->assertSessionHasErrors('score');

        $survey->refresh();
        $this->assertSame(1, (int) $survey->score);
        $this->assertNotNull($survey->followup_activity_id, 'a low score made no to-do');
        $this->assertSame(1, (int) \App\Modules\Crm\Models\Ticket::query()->withoutGlobalScopes()->whereKey($ticket)->value('csat_score'));
    }

    public function test_with_no_rules_saved_no_survey_goes_by_itself(): void
    {
        \App\Modules\Crm\Models\SurveySetting::query()->where('company_id', $this->company->id)->delete();
        $this->assertFalse((bool) app(Surveys::class)->settings($this->company->id)->csat_enabled);
        $this->assertFalse((bool) app(Surveys::class)->settings($this->company->id)->nps_enabled);
        $customer = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->firstOrFail();
        $customer->forceFill(['phone' => '01711000003', 'branch_id' => $customer->branch_id ?? $this->company->defaultBranch()?->id])->saveQuietly();
        $this->resolvedTicket($customer->fresh());

        $this->travel(3)->hours();
        $this->assertSame(0, app(Surveys::class)->askCsat($this->company->id));
        $this->assertSame(0, Survey::query()->withoutGlobalScopes()->count());
    }

    public function test_the_results_page_needs_its_key_and_rules_need_manage(): void
    {
        $viewer = $this->person(['crm.survey.view']);
        $this->actingAs($viewer);
        $this->get(route('crm.survey.index'))->assertOk()->assertDontSee(route('crm.survey.settings'), false);
        $this->post(route('crm.survey.settings'), ['csat_delay_hours' => 1, 'csat_low_score' => 2, 'nps_active_days' => 90, 'nps_per_year' => 2,
            'nps_low_score' => 6, 'fatigue_days' => 30, 'expires_days' => 7])->assertForbidden();

        $this->actingAs($this->person(['crm.survey.view', 'crm.survey.manage']));
        $this->post(route('crm.survey.settings'), ['csat_enabled' => '0', 'csat_delay_hours' => 1, 'csat_low_score' => 2, 'nps_active_days' => 90,
            'nps_per_year' => 2, 'nps_low_score' => 6, 'fatigue_days' => 30, 'expires_days' => 7])->assertSessionHasNoErrors();
        $this->assertFalse((bool) app(Surveys::class)->settings($this->company->id)->csat_enabled);

        $this->actingAs($this->person([]));
        $this->get(route('crm.survey.index'))->assertForbidden();
    }

    /** @param list<string> $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->company->defaultBranch()?->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
