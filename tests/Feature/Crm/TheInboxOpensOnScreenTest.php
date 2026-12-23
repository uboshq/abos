<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Crm\Models\CannedReply;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\ConversationMessage;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Services\Inbox;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM C4 — এক ইনবক্সের পর্দা বাইরের দিক থেকে ([[InboxController]], [[CannedReplyController]])।
 *
 * ⓘ যা ধরে: তালিকা আর কথোপকথন খোলে, খুললে "পড়া"; SMS-এর উত্তর ABOS-এর SMS সারিতে যায়; নোট গ্রাহকের কাছে যায় না;
 *   যে মাধ্যমে পাঠানোর পথ নেই (WhatsApp) বা মেইল বন্ধ, সেখানে উত্তরের ঘর নেই আর সরাসরি পাঠালেও ফেরে — "পাঠানো" লেখা হয় না;
 *   এক শাখার কর্মী অন্য শাখার কথোপকথন তালিকায় দেখেন না, নম্বর জেনেও খুলতে-লিখতে পারেন না (৪০৪);
 *   কেবল দেখার চাবিতে লেখার সব দরজা ৪০৩; কথোপকথন থেকে অভিযোগ একবারই; তৈরি উত্তর — অন্যের নিজেরটা দেখা বা বদলানো যায় না,
 *   একই ছোট নাম দুবার নয়, আর ডাকলে গ্রাহকের নাম বসে।
 */
final class TheInboxOpensOnScreenTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private int $here;

    private int $away;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->here);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'INB-AWAY', 'name_en' => 'Away branch', 'is_active' => true])->id;
        $this->customer = Customer::query()->orderBy('id')->firstOrFail();
        $this->customer->forceFill(['branch_id' => $this->here, 'phone' => '01711000111'])->saveQuietly();
    }

    private function message(string $channel, string $from, string $body, ?int $branch = null): Conversation
    {
        $in = app(Inbox::class)->receive($this->company->id, ['channel' => $channel, 'address' => $from, 'body' => $body, 'branch_id' => $branch ?? $this->here]);

        return Conversation::acrossDealers()->withoutGlobalScope('user-branch')->findOrFail($in->conversation_id);
    }

    public function test_the_list_and_a_conversation_open_and_an_sms_reply_goes_to_the_sms_queue(): void
    {
        $talk = $this->message('sms', '01711000111', 'Fridge is broken');

        $this->get(route('crm.inbox.index'))->assertOk()->assertSee('Fridge is broken');
        $this->get(route('crm.inbox.show', $talk->id))->assertOk()->assertSee('Fridge is broken')->assertSee(route('crm.inbox.reply', $talk->id), false);
        $this->assertSame(0, (int) $talk->fresh()->unread, '⛔ উত্তর দিতে পারেন এমন মানুষ খুললেও না-পড়া থাকল।');

        $this->post(route('crm.inbox.reply', $talk->id), ['body' => 'We will come today'])->assertSessionHasNoErrors()->assertRedirect();
        $out = ConversationMessage::query()->where('conversation_id', $talk->id)->where('direction', 'out')->firstOrFail();
        $this->assertSame('We will come today', $out->body);
        $this->assertNotNull($out->sms_outbox_id, '⛔ SMS-এর উত্তর SMS সারিতে যায়নি।');
        $this->assertTrue(SmsOutbox::query()->whereKey($out->sms_outbox_id)->exists());

        $this->post(route('crm.inbox.note', $talk->id), ['note' => 'Customer is angry'])->assertSessionHasNoErrors();
        $note = ConversationMessage::query()->where('conversation_id', $talk->id)->where('direction', 'note')->firstOrFail();
        $this->assertNull($note->sms_outbox_id, '⛔ ভেতরের নোট গ্রাহকের কাছে গেল।');
        $this->assertSame(1, SmsOutbox::query()->where('source', 'crm_conversation')->where('source_id', $talk->id)->count());
    }

    public function test_a_channel_with_no_sender_has_no_reply_box_and_a_direct_post_is_refused(): void
    {
        $talk = $this->message('whatsapp', '01711000999', 'Hello on WhatsApp');

        $this->get(route('crm.inbox.show', $talk->id))->assertOk()
            ->assertDontSee(route('crm.inbox.reply', $talk->id), false)->assertSee(__('crm::inbox.no_sender'));
        $this->post(route('crm.inbox.reply', $talk->id), ['body' => 'Hi'])->assertSessionHasErrors('body');
        // ⛔ মেনু-যাচাই (CO, ২৪ ডিসেম্বর ২০২৬): ফেরানোর কথাটা কোডে ইংরেজিতে লেখা ছিল, পুরনো নাম "ABOS"-সহ — বাংলার মানুষও ইংরেজি পেতেন
        $said = (string) session('errors')->first('body');
        $this->assertContains($said, [__('crm::inbox.no_sender', [], 'bn'), __('crm::inbox.no_sender', [], 'en')],
            '⛔ ফেরানোর কথাটা মানুষের ভাষায় নয় (কোডে লেখা ইংরেজি): '.$said);

        $this->assertSame(0, ConversationMessage::query()->where('conversation_id', $talk->id)->where('direction', 'out')->count(),
            '⛔ পাঠানোর পথ নেই এমন মাধ্যমে "পাঠানো" উত্তর জমল।');
    }

    public function test_with_mail_switched_off_an_email_reply_is_refused_not_kept_as_sent(): void
    {
        app(SettingsService::class)->set('mail.enabled', false);
        $talk = $this->message('email', 'rahim@traders.test', 'Send the invoice copy');

        $this->get(route('crm.inbox.show', $talk->id))->assertOk()->assertSee(__('crm::inbox.no_sender_mail'));
        $this->post(route('crm.inbox.reply', $talk->id), ['body' => 'Attached'])->assertSessionHasErrors('body');

        $this->assertSame(0, ConversationMessage::query()->where('conversation_id', $talk->id)->where('direction', 'out')->count());
    }

    public function test_a_branch_clerk_neither_sees_nor_touches_another_branchs_conversation(): void
    {
        $home = $this->message('sms', '01711000111', 'Home branch message');
        $away = $this->message('sms', '01711000222', 'Away branch message', $this->away);
        $this->signIn($this->person(['crm.inbox.view', 'crm.inbox.manage', 'crm.ticket.view'], $this->here));

        $this->get(route('crm.inbox.index'))->assertOk()->assertSee('Home branch message')->assertDontSee('Away branch message');

        $this->get(route('crm.inbox.show', $away->id))->assertNotFound();
        $this->post(route('crm.inbox.reply', $away->id), ['body' => 'Peeking'])->assertNotFound();
        $this->post(route('crm.inbox.note', $away->id), ['note' => 'Peeking'])->assertNotFound();
        $this->post(route('crm.inbox.status', $away->id), ['status' => 'closed'])->assertNotFound();
        $this->post(route('crm.inbox.assign', $away->id), ['owner_user_id' => null])->assertNotFound();
        $this->post(route('crm.inbox.ticket', $away->id))->assertNotFound();

        $this->assertSame(1, ConversationMessage::query()->where('conversation_id', $away->id)->count(), '⛔ অন্য শাখার কথোপকথনে লেখা হল।');
        $this->assertSame('open', $away->fresh()->status);
        $this->get(route('crm.inbox.show', $home->id))->assertOk();
    }

    public function test_the_view_key_reads_but_every_writing_door_is_closed(): void
    {
        $talk = $this->message('sms', '01711000111', 'Where is my order');
        $this->signIn($this->person(['crm.inbox.view'], $this->here));

        $this->get(route('crm.inbox.show', $talk->id))->assertOk()->assertDontSee(route('crm.inbox.reply', $talk->id), false);
        $this->assertSame(1, (int) $talk->fresh()->unread, '⛔ কেবল দেখার মানুষ খুললেন, অথচ "পড়া" হয়ে গেল।');

        $this->post(route('crm.inbox.reply', $talk->id), ['body' => 'x'])->assertForbidden();
        $this->post(route('crm.inbox.note', $talk->id), ['note' => 'x'])->assertForbidden();
        $this->post(route('crm.inbox.status', $talk->id), ['status' => 'closed'])->assertForbidden();
        $this->post(route('crm.inbox.assign', $talk->id), ['owner_user_id' => null])->assertForbidden();
        $this->post(route('crm.inbox.ticket', $talk->id))->assertForbidden();
        $this->get(route('crm.canned.index'))->assertForbidden();
        $this->assertSame(1, ConversationMessage::query()->where('conversation_id', $talk->id)->count());

        $this->signIn($this->person([], $this->here));
        $this->get(route('crm.inbox.index'))->assertForbidden();
        $this->get(route('crm.inbox.show', $talk->id))->assertForbidden();
    }

    public function test_a_conversation_opens_one_ticket_only(): void
    {
        $talk = $this->message('sms', '01711000111', 'Compressor noise');

        $this->post(route('crm.inbox.ticket', $talk->id), ['priority' => 'high'])->assertSessionHasNoErrors()->assertRedirect();
        $ticket = Ticket::acrossDealers()->findOrFail($talk->fresh()->ticket_id);
        $this->assertSame('high', $ticket->priority);
        $this->assertSame((int) $this->customer->id, (int) $ticket->customer_id);

        $this->post(route('crm.inbox.ticket', $talk->id))->assertRedirect(route('crm.ticket.show', $ticket->id));
        $this->assertSame(1, Ticket::acrossDealers()->count(), '⛔ এক কথোপকথনে দুইটা অভিযোগ।');
        $this->get(route('crm.inbox.show', $talk->id))->assertOk()->assertSee($ticket->ticket_no);
    }

    public function test_saved_replies_keep_their_owner_their_name_once_and_fill_the_customer_name(): void
    {
        $one = $this->person(['crm.inbox.view', 'crm.inbox.manage'], $this->here);
        $two = $this->person(['crm.inbox.view', 'crm.inbox.manage'], $this->here);

        $this->signIn($one);
        $this->post(route('crm.canned.store'), ['shortcut' => '/Hello', 'title' => 'Greeting', 'body' => 'Dear {name}, thanks', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->post(route('crm.canned.store'), ['shortcut' => 'mine', 'title' => 'Private', 'body' => 'Only me', 'only_mine' => '1', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->post(route('crm.canned.store'), ['shortcut' => 'hello', 'title' => 'Again', 'body' => 'x', 'is_active' => '1'])
            ->assertSessionHasErrors('shortcut');
        $shared = CannedReply::query()->where('shortcut', 'hello')->firstOrFail();
        $private = CannedReply::query()->where('shortcut', 'mine')->firstOrFail();
        $this->assertSame((int) $one->id, (int) $private->owner_user_id);

        $this->signIn($two);
        $this->get(route('crm.canned.index'))->assertOk()->assertSee('Greeting')->assertDontSee('Only me');
        $this->get(route('crm.canned.edit', $private->id))->assertNotFound();
        $this->post(route('crm.canned.update', $private->id), ['shortcut' => 'mine', 'title' => 'Taken', 'body' => 'x'])->assertNotFound();

        $talk = $this->message('sms', '01711000111', 'Thanks for the visit');
        $this->post(route('crm.inbox.reply', $talk->id), ['canned_reply_id' => $private->id])->assertSessionHasErrors('body');
        $this->post(route('crm.inbox.reply', $talk->id), ['canned_reply_id' => $shared->id])->assertSessionHasNoErrors();

        $out = ConversationMessage::query()->where('conversation_id', $talk->id)->where('direction', 'out')->firstOrFail();
        $this->assertSame('Dear '.$this->customer->name_en.', thanks', $out->body);
        $this->assertSame(1, (int) $shared->fresh()->uses);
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
