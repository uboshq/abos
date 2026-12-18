<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Platform\Models\CompanyApiKey;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketMessage;
use App\Modules\Crm\Services\TicketDesk;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ অভিযোগের পর্দা বাইরের দিক থেকে — [[TicketController]]।
 *
 * ⓘ যা ধরে: এক শাখায় বাঁধা কর্মী তালিকায় অন্য শাখার অভিযোগ দেখেন না, আর নম্বর জেনে সরাসরি খুলতে, উত্তর দিতে বা বদলাতে
 *   পারেন না (৪০৪); চাবি ছাড়া তালিকা, পাতা, নতুন, উত্তর — সব ৪০৩, কিছু লেখা হয় না; দায়িত্ব দেওয়া কেবল manage চাবিতে;
 *   ভেতরের নোট কর্মীর পাতায় "ভেতরের" দাগে, কিন্তু বাইরে যাওয়া দরজায় (open API) তার লেখা কখনো নয়।
 *
 * ⚠️ ed1e80982-এ `show/reply/change/assign` অভিযোগ খোঁজে `Ticket::query()->findOrFail()` দিয়ে, শাখা না দেখে
 *   (মডেলে `ScopedToUserBranch` নেই, তালিকা নিজে `CompanyContext::branchId()` ধরে ছাঁকে) — তাই সরাসরি খোলার পরীক্ষা আজ লাল।
 */
final class TheComplaintScreenKeepsToItsBranchAndKeysTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private int $here;

    private int $away;

    private Ticket $homeTicket;

    private Ticket $awayTicket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['abos.platform.enabled' => true]);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->here);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'CRM-AWAY', 'name_en' => 'Away branch', 'is_active' => true])->id;

        $desk = app(TicketDesk::class);
        $this->homeTicket = $desk->open($this->company->id, ['branch_id' => $this->here, 'contact_mobile' => '01711000111', 'subject' => 'Home branch complaint'], $this->owner->id);
        $this->awayTicket = $desk->open($this->company->id, ['branch_id' => $this->away, 'contact_mobile' => '01711000222', 'subject' => 'Away branch complaint'], $this->owner->id);
    }

    public function test_a_branch_clerk_does_not_see_another_branchs_complaint_in_the_list(): void
    {
        $this->signIn($this->person(['crm.ticket.view'], $this->here));

        $this->get(route('crm.ticket.index'))->assertOk()
            ->assertSee('Home branch complaint')->assertDontSee('Away branch complaint');
    }

    public function test_a_branch_clerk_cannot_open_answer_or_change_another_branchs_complaint_by_its_number(): void
    {
        $this->signIn($this->person(['crm.ticket.view', 'crm.ticket.manage'], $this->here));
        $id = $this->awayTicket->id;

        $this->get(route('crm.ticket.show', $id))->assertNotFound();
        $this->post(route('crm.ticket.reply', $id), ['body' => 'Peeking'])->assertNotFound();
        $this->post(route('crm.ticket.change', $id), ['status' => 'resolved'])->assertNotFound();
        $this->post(route('crm.ticket.assign', $id), ['assignee_user_id' => $this->owner->id])->assertNotFound();

        $this->assertSame(0, TicketMessage::query()->where('ticket_id', $id)->count(), '⛔ অন্য শাখার অভিযোগে উত্তর লেখা হলো।');
        $this->assertSame($this->awayTicket->status, $this->awayTicket->fresh()->status);

        $this->get(route('crm.ticket.show', $this->homeTicket->id))->assertOk()->assertSee('Home branch complaint');
    }

    public function test_without_the_view_key_every_door_is_closed(): void
    {
        $this->signIn($this->person([], $this->here));

        $this->get(route('crm.ticket.index'))->assertForbidden();
        $this->get(route('crm.ticket.create'))->assertForbidden();
        $this->get(route('crm.ticket.show', $this->homeTicket->id))->assertForbidden();
        $this->post(route('crm.ticket.store'), ['contact_mobile' => '01711000333', 'subject' => 'Sneaked', 'channel' => 'phone', 'priority' => 'normal'])->assertForbidden();
        $this->post(route('crm.ticket.reply', $this->homeTicket->id), ['body' => 'Sneaked'])->assertForbidden();

        $this->assertSame(0, Ticket::query()->where('subject', 'Sneaked')->count());
        $this->assertSame(0, TicketMessage::query()->where('body', 'Sneaked')->count());
    }

    /** ⓘ CO, ১৯ ডিসেম্বর ২০২৬: উত্তর আর বদলও manage চাবির পেছনে — কেবল view চাবিতে পড়া যায়, লেখা নয় */
    public function test_answering_changing_and_assigning_need_the_manage_key(): void
    {
        $this->signIn($this->person(['crm.ticket.view'], $this->here));
        $status = $this->homeTicket->status;

        $this->get(route('crm.ticket.show', $this->homeTicket->id))->assertOk();
        $this->post(route('crm.ticket.reply', $this->homeTicket->id), ['body' => 'Viewer wrote'])->assertForbidden();
        $this->post(route('crm.ticket.change', $this->homeTicket->id), ['status' => 'resolved'])->assertForbidden();
        $this->post(route('crm.ticket.assign', $this->homeTicket->id), ['assignee_user_id' => $this->owner->id])->assertForbidden();

        $this->assertSame(0, TicketMessage::query()->where('body', 'Viewer wrote')->count());
        $this->assertSame($status, $this->homeTicket->fresh()->status);
        $this->assertNull($this->homeTicket->fresh()->assignee_user_id);
    }

    public function test_an_internal_note_is_marked_for_staff_and_never_leaves_by_the_open_door(): void
    {
        $this->signIn($this->owner);
        $this->post(route('crm.ticket.reply', $this->homeTicket->id), ['body' => 'SECRET-NOTE-7731 refund only if manager agrees', 'internal' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $note = TicketMessage::query()->where('ticket_id', $this->homeTicket->id)->latest('id')->firstOrFail();
        $this->assertTrue($note->is_internal);
        $this->assertNull($this->homeTicket->fresh()->first_responded_at, 'ভেতরের নোট গ্রাহককে দেওয়া উত্তর নয়।');
        $this->get(route('crm.ticket.show', $this->homeTicket->id))->assertOk()
            ->assertSee('SECRET-NOTE-7731')->assertSee(__('crm::desk.internal_badge'));

        $plain = CompanyApiKey::issue($this->company->id, 'CRM note test', ['read'], $this->owner->id)[1];
        CompanyContext::clear();
        $body = $this->withToken($plain)->getJson('/api/open/v1/crm/tickets')->assertOk()->getContent();
        $this->assertStringNotContainsString('SECRET-NOTE-7731', (string) $body, '⛔ ভেতরের নোট বাইরের দরজায় গেল।');
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user);
        CompanyContext::set($this->company->id, $user->view_all_branches ? null : (int) $user->current_branch_id);
    }

    /** @param  list<string>  $keys */
    private function person(array $keys, int $branch): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $branch, 'view_all_branches' => false]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
