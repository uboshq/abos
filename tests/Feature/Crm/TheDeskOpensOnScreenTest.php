<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\User;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketMessage;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ অভিযোগের পর্দা (CRM, ১৭ ডিসেম্বর ২০২৬): তালিকা, নতুন, খোলা পাতা, উত্তর, অবস্থা, হাতে দেওয়া, কোম্পানির নিজের ঘর।
 * ⛔ চাবি ছাড়া দরজা বন্ধ; অন্য শাখার গ্রাহক ফর্মের ভুল হয়ে ফেরে।
 */
final class TheDeskOpensOnScreenTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->customer = Customer::query()->orderBy('id')->firstOrFail();
        $this->customer->forceFill(['branch_id' => $this->company->defaultBranch()?->id])->saveQuietly();
    }

    public function test_a_ticket_is_written_answered_resolved_and_given_by_hand_on_screen_with_the_company_own_field(): void
    {
        CustomField::create(['entity' => 'crm_ticket', 'key' => 'model_no', 'label_en' => 'Model', 'label_bn' => 'মডেল',
            'type' => 'text', 'options' => null, 'is_required' => false, 'is_active' => true, 'sort' => 0]);

        $this->get(route('crm.ticket.index'))->assertOk()->assertSee(__('crm::desk.no_tickets'));
        $this->get(route('crm.ticket.create'))->assertOk()->assertSee('custom[model_no]', false);

        $this->post(route('crm.ticket.store'), [
            'customer_id' => $this->customer->id, 'subject' => 'Screen cracked on day 3',
            'channel' => 'shop', 'priority' => 'high', 'custom' => ['model_no' => 'X-200'],
        ])->assertRedirect();

        $ticket = Ticket::query()->where('subject', 'Screen cracked on day 3')->firstOrFail();
        $this->assertSame((int) $this->customer->branch_id, (int) $ticket->branch_id);
        $this->assertSame('X-200', CustomFieldValue::query()->where('entity', 'crm_ticket')->where('entity_id', $ticket->id)->value('value'));

        $this->get(route('crm.ticket.index'))->assertOk()->assertSee($ticket->ticket_no);
        $this->get(route('crm.ticket.show', $ticket->id))->assertOk()->assertSee('X-200');

        $this->post(route('crm.ticket.reply', $ticket->id), ['body' => 'We will replace it', 'internal' => '0'])->assertRedirect();
        $this->assertSame('in_progress', $ticket->fresh()->status);
        $this->assertSame(1, TicketMessage::query()->where('ticket_id', $ticket->id)->count());

        $this->post(route('crm.ticket.change', $ticket->id), ['status' => 'resolved', 'priority' => 'high', 'csat_score' => '5'])->assertRedirect();
        $this->assertSame('resolved', $ticket->fresh()->status);
        $this->assertSame(5, $ticket->fresh()->csat_score);

        $this->post(route('crm.ticket.assign', $ticket->id), ['assignee_user_id' => $this->owner->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame((int) $this->owner->id, (int) $ticket->fresh()->assignee_user_id);

        /* ⛔ বাছাইয়ের তালিকার বাইরের মানুষ নয় */
        $stranger = User::factory()->create(['is_active' => true]);
        $this->post(route('crm.ticket.assign', $ticket->id), ['assignee_user_id' => $stranger->id])->assertSessionHasErrors('assignee_user_id');
    }

    public function test_no_key_no_door_and_a_customer_of_another_branch_comes_back_as_a_form_error(): void
    {
        $other = \App\Models\Branch::query()->create([
            'company_id' => $this->company->id, 'code' => 'B-T2', 'name_en' => 'Second', 'name_bn' => 'দ্বিতীয়',
        ]);
        $this->post(route('crm.ticket.store'), [
            'customer_id' => $this->customer->id, 'branch_id' => $other->id, 'subject' => 'Wrong branch',
            'channel' => 'phone', 'priority' => 'normal',
        ])->assertSessionHasErrors('subject');
        $this->assertSame(0, Ticket::query()->where('subject', 'Wrong branch')->count());

        $this->post(route('crm.ticket.store'), ['subject' => 'Nobody to call', 'channel' => 'phone', 'priority' => 'normal'])
            ->assertSessionHasErrors('contact_mobile');

        $this->actingAs(User::factory()->create(['is_active' => true]));
        $this->get(route('crm.ticket.index'))->assertForbidden();
    }
}
