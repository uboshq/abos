<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\NotificationChannel;
use App\Models\PartyMessage;
use App\Models\PartyMessageTemplate;
use App\Models\User;
use App\Modules\Beauty\Booking\BeautyReminders;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\InboundReply;
use App\Modules\Beauty\Models\Service;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty plan rows 17/73 (CO 19 Dec 2026): a guest answers on WhatsApp - the signed Meta webhook hands the reply to the
 * modules that answer replies (Core [[\App\Core\Services\InboundReplyBook]]); with beauty.two_way on, "1" confirms the guest's one
 * booking in the next 48 h through the BookingFlow, "2" (or its Bengali digit) cancels it; several bookings, or a deposit
 * still owed, move nothing and wait for the desk; one message id acts once; off = not taken. The reminder goes by WhatsApp
 * only with an approved "booking reminder" text; two-way on gives the company a starter one with the 1 / 2 line.
 */
final class AGuestRepliesOneOrTwoOnWhatsAppAndTheBookingFollowsTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE_ID = '109876543210';

    private const APP_SECRET = 'app-secret-xyz-789';

    private Company $company;

    private int $branch;

    private int $customer;

    private Service $cut;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        app(SettingsService::class)->set('beauty.enabled', true);
        app(SettingsService::class)->set('beauty.two_way', true);

        NotificationChannel::query()->create(['company_id' => $this->company->id, 'channel' => NotificationChannel::PARTY_WHATSAPP, 'enabled' => true,
            'credentials' => ['phone_number_id' => self::PHONE_ID, 'token' => 'EAAG-token', 'app_secret' => self::APP_SECRET, 'waba_id' => '204060801234'],
            'last_check_ok' => true, 'last_checked_at' => now()]);

        $this->customer = app(CustomerByPhone::class)->forPhone((int) $this->company->id, '01719800051', 'Sadia', $this->branch);
        $this->cut = Service::query()->forceCreate(['company_id' => $this->company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000']);
    }

    public function test_one_confirms_two_cancels_and_one_message_acts_once(): void
    {
        $booking = $this->booking('requested', '+20 hours');

        $this->reply('wamid.ONE', '1')->assertOk()->assertJsonPath('data.accepted', 1);
        $this->assertSame('confirmed', $booking->fresh()?->state);
        $this->assertSame(InboundReply::CONFIRMED, InboundReply::query()->sole()->outcome);

        // Meta sends the same message again: nothing more
        $this->reply('wamid.ONE', '1')->assertOk()->assertJsonPath('data.accepted', 0);
        $this->assertSame(1, InboundReply::query()->count());

        $this->reply('wamid.TWO', "\u{09E8}")->assertOk();
        $this->assertSame('cancelled', $booking->fresh()?->state);
        $this->assertSame(InboundReply::CANCELLED, InboundReply::query()->latest('id')->firstOrFail()->outcome);
    }

    public function test_several_bookings_or_a_deposit_owed_wait_for_the_desk_and_the_desk_sees_them(): void
    {
        $owed = $this->booking('requested', '+5 hours', ['deposit_due' => '200']);
        $this->reply('wamid.D1', '1');
        $this->assertSame('requested', $owed->fresh()?->state, 'a deposit still owed is not skipped by a reply');
        $this->assertSame(InboundReply::FOR_DESK, InboundReply::query()->sole()->outcome);

        $other = $this->booking('confirmed', '+30 hours');
        $this->reply('wamid.D2', '2');
        $this->assertSame('requested', $owed->fresh()?->state);
        $this->assertSame('confirmed', $other->fresh()?->state, 'two bookings: nothing moves');
        $last = InboundReply::query()->latest('id')->firstOrFail();
        $this->assertSame(InboundReply::FOR_DESK, $last->outcome);
        $this->assertNull($last->appointment_id);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        // the "Action" column: the row menu carries "dealt with" (a POST to the seen address)
        $this->get(route('beauty.replies.index'))->assertOk()->assertSee('data-reply-outcome="for_desk"', false)
            ->assertSee('data-row-menu', false)->assertSee('action="'.route('beauty.replies.seen', $last->id).'"', false);
        $this->post(route('beauty.replies.seen', $last->id))->assertRedirect();
        $this->assertNotNull($last->fresh()?->seen_at);
    }

    public function test_off_or_another_text_or_no_booking_soon_is_not_taken(): void
    {
        $booking = $this->booking('requested', '+20 hours');
        $this->reply('wamid.T1', 'thanks');
        $this->assertSame(0, InboundReply::query()->count());

        app(SettingsService::class)->set('beauty.two_way', false);
        $this->reply('wamid.T2', '1');
        $this->assertSame('requested', $booking->fresh()?->state);
        $this->assertSame(0, InboundReply::query()->count());

        app(SettingsService::class)->set('beauty.two_way', true);
        $booking->forceFill(['starts_at' => CarbonImmutable::now('UTC')->addDays(4)])->save();
        $this->reply('wamid.T3', '1');
        $this->assertSame('requested', $booking->fresh()?->state, 'past the 48 hours');
        $this->assertSame(0, InboundReply::query()->count());
    }

    public function test_the_reminder_goes_by_whatsapp_only_with_an_approved_text_and_two_way_brings_a_starter(): void
    {
        $booking = $this->booking('confirmed', '+5 hours');
        $source = app(BeautyReminders::class);
        $source->due(CarbonImmutable::now('UTC'));
        $starter = PartyMessageTemplate::query()->where('document_type', PartyMessage::BOOKING_REMINDER)->sole();
        $this->assertSame(PartyMessageTemplate::WHATSAPP, $starter->channel);
        $this->assertStringContainsString('{date}', (string) $starter->body_en);
        $this->assertSame([], PartyMessageTemplate::unknownIn((string) $starter->body_en), 'only the known variables');
        $this->assertFalse($source->sendItself(['id' => (int) $booking->id, 'phone' => '01719800051', 'body' => 'x']), 'not approved yet = SMS');

        $source->due(CarbonImmutable::now('UTC'));
        $this->assertSame(1, PartyMessageTemplate::query()->where('document_type', PartyMessage::BOOKING_REMINDER)->count(), 'one starter, once');

        $this->assertSame('8801719800051', BeautyReminders::international('01719800051'));
        $this->assertSame('8801719800051', BeautyReminders::international('+880 1719-800051'));
    }

    /** @param array<string, mixed> $extra */
    private function booking(string $state, string $in, array $extra = []): Appointment
    {
        $start = CarbonImmutable::now('UTC')->modify($in);
        $a = Appointment::query()->forceCreate(['company_id' => $this->company->id, 'branch_id' => $this->branch, 'customer_id' => $this->customer,
            'channel' => 'web', 'state' => $state, 'starts_at' => $start, 'ends_at' => $start->addMinutes(45), ...$extra]);
        AppointmentLine::query()->forceCreate(['company_id' => $this->company->id, 'appointment_id' => $a->id, 'service_id' => $this->cut->id,
            'starts_at' => $start, 'ends_at' => $start->addMinutes(45), 'price' => '1000']);

        return $a;
    }

    private function reply(string $id, string $text): \Illuminate\Testing\TestResponse
    {
        $body = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => [[
            'id' => '204060801234',
            'changes' => [['field' => 'messages', 'value' => [
                'metadata' => ['phone_number_id' => self::PHONE_ID],
                'messages' => [['id' => $id, 'from' => '8801719800051', 'type' => 'text', 'text' => ['body' => $text]]],
            ]]],
        ]]]);

        return $this->call('POST', route('api.notification.whatsapp_webhook', $this->company->public_id), [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::APP_SECRET)], $body);
    }
}
