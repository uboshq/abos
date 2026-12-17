<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketMessage;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM C7 — গ্রাহক পোর্টাল থেকে নিজের অভিযোগ খোলেন, পড়েন, লেখেন ([[PortalSupportController]])।
 *
 * ⓘ যা ধরে: একই পোর্টাল-লগইনে পাতা খোলে, প্রথম পাতায় লিংক আসে; নতুন অভিযোগ গ্রাহকের নিজের শাখায়, মাধ্যম "পোর্টাল";
 *   গ্রাহকের লেখা কর্মীর "প্রথম উত্তর" নয়; সমাধান-হওয়াটায় লিখলে আবার চলতি; ভেতরের টীকা দেখা যায় না; অন্যের অভিযোগ ৪০৪;
 *   লগইন ছাড়া পোর্টালের দরজায় ফেরে; CRM বন্ধ হলে ৪০৪।
 */
final class ACustomerWritesAComplaintFromThePortalTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $me;

    private Customer $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        [$this->me, $this->other] = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->take(2)->get()->all();
        foreach ([$this->me, $this->other] as $c) {
            $c->forceFill(['portal_enabled' => true, 'is_active' => true, 'branch_id' => $c->branch_id ?? $this->company->defaultBranch()?->id])->saveQuietly();
        }
        $this->me->refresh();
        $this->other->refresh();
    }

    public function test_a_customer_opens_reads_and_writes_only_their_own_complaints(): void
    {
        $this->get(route('crm.portal.index'))->assertRedirect();

        $this->actingAs($this->me, 'portal');
        $this->get(route('sales.portal.home'))->assertOk()->assertSee(route('crm.portal.index'), false);
        $this->get(route('crm.portal.index'))->assertOk();

        $this->post(route('crm.portal.store'), ['subject' => 'Broken seal', 'description' => 'Two cartons came open'])->assertSessionHasNoErrors();
        $ticket = Ticket::query()->withoutGlobalScopes()->where('subject', 'Broken seal')->firstOrFail();
        $this->assertSame((int) $this->me->id, (int) $ticket->customer_id);
        $this->assertSame((int) $this->me->branch_id, (int) $ticket->branch_id);
        $this->assertSame('portal', $ticket->channel);

        $this->post(route('crm.portal.reply', $ticket->public_id), ['body' => 'Photos attached later'])->assertSessionHasNoErrors();
        $this->assertNull($ticket->fresh()->first_responded_at, 'the customer\'s own message stopped the first-answer clock');
        $this->assertTrue((bool) TicketMessage::query()->withoutGlobalScopes()->where('ticket_id', $ticket->id)->latest('id')->firstOrFail()->from_customer);

        CompanyContext::set($this->company->id, $ticket->branch_id);
        TicketMessage::query()->create(['company_id' => $this->company->id, 'ticket_id' => $ticket->id, 'body' => 'SECRET NOTE', 'is_internal' => true]);
        app(TicketDesk::class)->change($ticket->fresh(), ['status' => 'resolved']);
        $this->get(route('crm.portal.show', $ticket->public_id))->assertOk()->assertSee('Photos attached later')->assertDontSee('SECRET NOTE');

        $this->post(route('crm.portal.reply', $ticket->public_id), ['body' => 'Still broken'])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $ticket->fresh()->status, 'a resolved complaint did not reopen when the customer wrote');

        $theirs = app(TicketDesk::class)->open($this->company->id, ['branch_id' => $this->other->branch_id, 'customer_id' => $this->other->id, 'subject' => 'Not yours']);
        $this->get(route('crm.portal.show', $theirs->public_id))->assertNotFound();
        $this->post(route('crm.portal.reply', $theirs->public_id), ['body' => 'hi'])->assertNotFound();
        $this->get(route('crm.portal.index'))->assertOk()->assertSee('Broken seal')->assertDontSee('Not yours');
    }

    public function test_with_crm_switched_off_the_pages_are_not_there(): void
    {
        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('crm.enabled', false));
        $this->actingAs($this->me, 'portal');

        $this->get(route('crm.portal.index'))->assertNotFound();
        $this->get(route('sales.portal.home'))->assertOk()->assertDontSee(route('crm.portal.index'), false);
    }
}
