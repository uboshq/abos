<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\ConversationMessage;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Services\Inbox;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ CRM ধাপ C4 (১৬ ডিসেম্বর ২০২৬): সব মাধ্যমের বার্তা এক ইনবক্সে, তৈরি উত্তর, কথোপকথন থেকে টিকিট।
 *
 * ⓘ নিয়মগুলো NEXUS-এর CrmInbox থেকে — ABOS-এর নিজের মডেলে নতুন করে লেখা; SMS যায় ABOS-এর SmsOutbox দিয়ে।
 */
final class EveryChannelLandsInOneInboxTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branchId;

    private Customer $customer;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->orderBy('id')->firstOrFail();
        $this->customer->forceFill(['branch_id' => $this->branchId, 'phone' => '+880 1711-000111', 'email' => 'Rahim@Traders.test'])->saveQuietly();
        $this->agent = User::factory()->create(['email' => 'agent@inbox.test', 'is_active' => true]);
        $this->at('2026-12-16 10:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $when): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($when));
        Carbon::setTestNow(Carbon::parse($when));
    }

    private function inbox(): Inbox
    {
        return app(Inbox::class);
    }

    private function sms(string $from, string $body, ?string $ext = null, ?int $branchId = null): ConversationMessage
    {
        return $this->inbox()->receive($this->company->id, [
            'channel' => 'sms', 'address' => $from, 'body' => $body, 'branch_id' => $branchId ?? $this->branchId, 'external_id' => $ext,
        ]);
    }

    public function test_a_message_finds_its_customer_in_its_branch_and_lands_once(): void
    {
        $first = $this->sms('01711000111', 'My fridge is not cooling', 'gw-1');
        $again = $this->sms('8801711000111', 'My fridge is not cooling', 'gw-1');
        $this->sms('01711-000111', 'Any news?', 'gw-2');

        $this->assertSame($first->id, $again->id, 'the gateway sent it twice — one message');
        $conversation = Conversation::acrossDealers()->findOrFail($first->conversation_id);
        $this->assertSame(1, Conversation::acrossDealers()->count(), 'one number, one conversation');
        $this->assertSame((int) $this->customer->id, (int) $conversation->customer_id);
        $this->assertSame('01711000111', $conversation->address);
        $this->assertSame(2, $conversation->unread);
        $this->assertSame('Any news?', $conversation->last_text);
        $this->assertSame('2026-12-16 10:00:00', $conversation->waiting_since?->format('Y-m-d H:i:s'));

        $mail = $this->inbox()->receive($this->company->id, ['channel' => 'email', 'address' => ' rahim@traders.TEST ', 'subject' => 'Invoice copy', 'body' => 'Please send', 'branch_id' => $this->branchId]);
        $this->assertSame((int) $this->customer->id, (int) Conversation::acrossDealers()->findOrFail($mail->conversation_id)->customer_id, 'email finds the same branch customer');

        // ⛔ অন্য শাখায় একই নম্বর — সেখানকার গ্রাহক নয়, তাই মেলে না
        $other = DB::table('branches')->insertGetId(['company_id' => $this->company->id, 'code' => 'BR-X', 'name_en' => 'Other branch', 'created_at' => now(), 'updated_at' => now()]);
        $elsewhere = $this->sms('01711000111', 'Hello from the other shop', 'gw-3', $other);
        $c2 = Conversation::acrossDealers()->findOrFail($elsewhere->conversation_id);
        $this->assertNotSame($conversation->id, $c2->id);
        $this->assertNull($c2->customer_id, 'each branch has its own customer — never matched across');

        $this->expectException(InvalidArgumentException::class);
        $this->sms('', 'who?');
    }

    public function test_a_reply_goes_through_the_sms_outbox_and_stops_the_wait(): void
    {
        $in = $this->sms('01711000111', 'Fridge broken', 'gw-1');
        $conversation = Conversation::acrossDealers()->findOrFail($in->conversation_id);
        $note = $this->inbox()->note($conversation, 'Check the warranty first', $this->agent->id);
        $this->assertSame('internal', $note->status);
        $this->assertNotNull($conversation->fresh()->waiting_since, 'a note does not answer the customer');

        $this->at('2026-12-16 10:20:00');
        $out = $this->inbox()->reply($conversation, 'We will call you today.', $this->agent->id);

        $outbox = SmsOutbox::query()->findOrFail($out->sms_outbox_id);
        $this->assertSame('01711000111', $outbox->phone);
        $this->assertSame('crm_conversation', $outbox->source);
        $fresh = $conversation->fresh();
        $this->assertNull($fresh->waiting_since);
        $this->assertSame(0, $fresh->unread);
        $this->assertSame('2026-12-16 10:20:00', $fresh->first_human_at?->format('Y-m-d H:i:s'));
        $this->assertSame($this->agent->id, (int) $fresh->owner_user_id, 'who answers first holds it');

        // লেখা কখনো বদলায় না; শুধু পাঠানোর অবস্থা এগোয়
        $out->status = 'sent';
        $out->save();
        $this->expectException(LogicException::class);
        $out->body = 'changed';
        $out->save();
    }

    public function test_a_saved_reply_fills_its_blanks_and_counts_its_uses(): void
    {
        $inbox = $this->inbox();
        $shared = $inbox->saveCanned($this->company->id, ['shortcut' => '/Thanks', 'title' => 'Thanks', 'body' => 'Dear {name}, thank you. — {agent}']);
        $mine = $inbox->saveCanned($this->company->id, ['shortcut' => 'mine', 'title' => 'Mine', 'body' => 'Only mine', 'owner_user_id' => $this->agent->id]);
        $this->assertSame('thanks', $shared->shortcut);

        try {
            $inbox->saveCanned($this->company->id, ['shortcut' => 'thanks', 'title' => 'Twice', 'body' => 'x']);
            $this->fail('one shortcut, one reply');
        } catch (InvalidArgumentException) {
        }

        $this->assertNotNull($inbox->canned($this->company->id, '/thanks', 999999));
        $this->assertNull($inbox->canned($this->company->id, 'mine', 999999), 'someone else\'s own reply is not offered');

        $conversation = Conversation::acrossDealers()->findOrFail($this->sms('01711000111', 'Got it?', 'gw-9')->conversation_id);
        $out = $inbox->reply($conversation, '', $this->agent->id, $shared->id);
        $this->assertSame('Dear '.$this->customer->name_en.', thank you. — '.$this->agent->name, $out->body);
        $this->assertSame((int) $shared->id, (int) $out->canned_reply_id);
        $this->assertSame(1, $shared->fresh()->uses);

        $this->expectException(InvalidArgumentException::class);
        $inbox->reply($conversation, '', 999999, $mine->id);
    }

    public function test_a_conversation_becomes_one_ticket_and_a_closed_one_opens_when_the_customer_writes(): void
    {
        $in = $this->sms('01711000111', 'Fridge is leaking water', 'gw-1');
        $conversation = Conversation::acrossDealers()->findOrFail($in->conversation_id);

        $ticket = $this->inbox()->toTicket($conversation, $this->agent->id, null, 'high');
        $again = $this->inbox()->toTicket($conversation, $this->agent->id);
        $this->assertSame($ticket->id, $again->id, 'asked twice — one ticket');
        $this->assertSame(1, Ticket::acrossDealers()->count());
        $this->assertSame('Fridge is leaking water', $ticket->subject);
        $this->assertSame('phone', $ticket->channel, 'an SMS ticket is a phone ticket');
        $this->assertSame((int) $this->customer->id, (int) $ticket->customer_id);
        $this->assertSame($ticket->id, (int) $conversation->fresh()->ticket_id);

        $this->inbox()->setStatus($conversation->fresh(), 'closed');
        try {
            $this->inbox()->reply($conversation->fresh(), 'late', $this->agent->id);
            $this->fail('a closed conversation takes no reply');
        } catch (InvalidArgumentException) {
        }

        $this->at('2026-12-17 09:00:00');
        $this->sms('01711000111', 'Still leaking', 'gw-2');
        $reopened = $conversation->fresh();
        $this->assertSame('open', $reopened->status);
        $this->assertNull($reopened->closed_at);
        $this->assertSame(1, Conversation::acrossDealers()->count(), 'the same conversation opens again');
    }
}
