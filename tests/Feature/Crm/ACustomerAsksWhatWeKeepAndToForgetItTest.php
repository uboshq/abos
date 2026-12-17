<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Models\ApprovalFlowStep;
use App\Models\Company;
use App\Models\User;
use App\Modules\Approval\Services\ApprovalFlowService;
use App\Modules\Crm\Models\DataRequest;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketMessage;
use App\Modules\Crm\Services\ConsentRegister;
use App\Modules\Crm\Services\PersonalData;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentSource;
use App\Modules\Crm\Support\ConsentState;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ গ্রাহক জানতে চান CRM-এ তাঁর কী আছে, আর মুছতে বলেন ([[PersonalData]], [[PersonalDataController]])।
 *
 * ⓘ যা ধরে: চাবি ছাড়া ৪০৩; ফাইলে তাঁর অভিযোগ আর বার্তা আছে, ভেতরের টীকা নেই; সইয়ের ছক থাকলে মোছা অপেক্ষায় — কিছু মোছে না;
 *   ছক না থাকলে জমা দেওয়াই মোছা; মোছার পরে অভিযোগের লেখা "[erased]", কিন্তু গ্রাহকের মূল ঘর আর সম্মতির "না" থাকে;
 *   অন্য গ্রাহকের অভিযোগ অটুট; একবারই মোছে।
 */
final class ACustomerAsksWhatWeKeepAndToForgetItTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $clerk;

    private Customer $me;

    private Customer $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $branch = (int) $this->company->defaultBranch()?->id;
        [$this->me, $this->other] = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->take(2)->get()->all();
        $this->me->forceFill(['branch_id' => $branch, 'phone' => '01711000009'])->saveQuietly();
        $this->other->forceFill(['branch_id' => $branch])->saveQuietly();
        $this->clerk = $this->person(['crm.privacy.manage']);
        $this->actingAs($this->clerk);
    }

    private function complaint(Customer $customer, string $subject): Ticket
    {
        $desk = app(TicketDesk::class);
        $ticket = $desk->open($this->company->id, ['branch_id' => $customer->branch_id, 'customer_id' => $customer->id, 'subject' => $subject,
            'contact_name' => 'Rahim', 'contact_mobile' => '01711000009', 'description' => 'My address is Road 5']);
        $desk->customerSays($ticket, 'Call me at home');
        TicketMessage::query()->create(['company_id' => $this->company->id, 'ticket_id' => $ticket->id, 'body' => 'INSIDE NOTE', 'is_internal' => true]);

        return $ticket;
    }

    public function test_the_file_holds_their_complaints_and_no_inside_notes(): void
    {
        $this->complaint($this->me->fresh(), 'Broken seal');
        $this->post(route('crm.privacy.store'), ['customer_id' => $this->me->id, 'kind' => 'export', 'asked_via' => 'phone'])->assertSessionHasNoErrors();
        $request = DataRequest::query()->firstOrFail();

        $file = $this->get(route('crm.privacy.download', $request->id))->assertOk()->streamedContent();
        $this->assertStringContainsString('Broken seal', $file);
        $this->assertStringContainsString('Call me at home', $file);
        $this->assertStringNotContainsString('INSIDE NOTE', $file);
        $this->assertSame('done', $request->fresh()->status);

        $this->actingAs($this->person([]));
        $this->get(route('crm.privacy.index'))->assertForbidden();
        $this->get(route('crm.privacy.download', $request->id))->assertForbidden();
    }

    public function test_erasing_waits_for_the_signature_then_keeps_the_customer_and_their_no(): void
    {
        $mine = $this->complaint($this->me->fresh(), 'Broken seal');
        $theirs = $this->complaint($this->other->fresh(), 'Other complaint');
        app(ConsentRegister::class)->record(ConsentChannel::SMS, ConsentState::OPT_OUT, ConsentSource::BY_HAND, $this->me->fresh());

        app(ApprovalFlowService::class)->create(['module' => PersonalData::MODULE, 'action' => PersonalData::ACTION, 'is_active' => true],
            [['level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => User::query()->where('email', 'accounts@abos.test')->value('id'), 'requires_all' => false]]);
        $this->app->forgetInstance(ApprovalEngine::class);

        $this->post(route('crm.privacy.store'), ['customer_id' => $this->me->id, 'kind' => 'erase', 'asked_via' => 'letter'])->assertSessionHasNoErrors();
        $request = DataRequest::query()->firstOrFail();
        $this->post(route('crm.privacy.erase', $request->id))->assertSessionHas('saved', __('crm::privacy.sent_for_signature'));
        $this->assertSame('waiting', $request->fresh()->status);
        $this->assertSame('Broken seal', Ticket::query()->withoutGlobalScopes()->find($mine->id)->subject, 'erased before the signature');

        app(PersonalData::class)->erase($request->fresh(), $this->clerk->id);

        $after = Ticket::query()->withoutGlobalScopes()->find($mine->id);
        $this->assertSame(PersonalData::ERASED, $after->subject);
        $this->assertNull($after->contact_mobile);
        $this->assertNull($after->description);
        $this->assertSame(0, TicketMessage::query()->withoutGlobalScopes()->where('ticket_id', $mine->id)->where('body', '!=', PersonalData::ERASED)->count());
        $this->assertSame('Other complaint', Ticket::query()->withoutGlobalScopes()->find($theirs->id)->subject, 'someone else\'s complaint was erased');
        $this->assertNotNull(Customer::query()->withoutGlobalScopes()->find($this->me->id), 'the customer record went');
        $this->assertSame(ConsentState::OPT_OUT, app(ConsentRegister::class)->standing($this->me->fresh(), ConsentChannel::SMS)?->state, 'the customer\'s "no" was erased');

        $this->expectException(\LogicException::class);
        app(PersonalData::class)->erase($request->fresh(), $this->clerk->id);
    }

    public function test_with_no_signing_flow_submitting_erases_at_once(): void
    {
        $mine = $this->complaint($this->me->fresh(), 'Broken seal');
        $this->post(route('crm.privacy.store'), ['customer_id' => $this->me->id, 'kind' => 'erase', 'asked_via' => 'in_person'])->assertSessionHasNoErrors();
        $request = DataRequest::query()->firstOrFail();

        $this->post(route('crm.privacy.erase', $request->id))->assertSessionHas('saved', __('crm::privacy.erased_now'));
        $this->assertSame('done', $request->fresh()->status);
        $this->assertSame(PersonalData::ERASED, Ticket::query()->withoutGlobalScopes()->find($mine->id)->subject);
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
