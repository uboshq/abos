<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\AppointmentLineStaff;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty plan row 18: a professional makes her own calendar link (shown once, only its hash kept); her phone calendar reads
 * an iCalendar feed of her live bookings and the ones she shares - time, service and branch, never the client or the notes;
 * a requested booking is tentative; a cancelled one or another stylist's is not there. A new link ends the old one, "remove"
 * ends it, and an inactive professional's link is shut (the token door BeautyStaffCalendarDoor answers 404).
 */
final class AStylistSeesHerBookingsInHerPhoneCalendarTest extends TestCase
{
    use RefreshDatabase;

    private int $company;

    private int $branch;

    private Professional $me;

    private Professional $other;

    private Service $colour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->company = (int) $company->id;
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(SettingsService::class)->set('beauty.enabled', true);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        $this->me = Professional::query()->forceCreate(['company_id' => $this->company, 'user_id' => $owner->id, 'display_name' => 'Dipa', 'home_branch_id' => $this->branch]);
        $this->other = Professional::query()->forceCreate(['company_id' => $this->company, 'display_name' => 'Rumi', 'home_branch_id' => $this->branch]);
        $this->colour = Service::query()->forceCreate(['company_id' => $this->company, 'code' => 'CLR', 'name_en' => 'Colour, long; with toner and a very long name that runs past the seventy five octets',
            'duration_min' => 60, 'price' => '3000']);
    }

    public function test_the_feed_has_her_live_bookings_and_nothing_about_the_client(): void
    {
        $confirmed = $this->booking('confirmed', $this->me, '+1 day 10:00');
        $requested = $this->booking('requested', $this->me, '+2 days 11:00');
        $cancelled = $this->booking('cancelled', $this->me, '+3 days 12:00');
        $theirs = $this->booking('confirmed', $this->other, '+1 day 15:00');
        $shared = $this->booking('confirmed', $this->other, '+4 days 09:00');
        AppointmentLineStaff::query()->forceCreate(['company_id' => $this->company, 'appointment_line_id' => $shared[1]->id, 'professional_id' => $this->me->id,
            'role' => 'assist', 'share_percent' => '50']);

        $this->get(route('beauty.my_calendar'))->assertOk()->assertSee('data-calendar-off', false);
        $this->post(route('beauty.my_calendar.issue'))->assertRedirect(route('beauty.my_calendar'));
        $page = (string) $this->get(route('beauty.my_calendar'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('#book-calendar/([A-Za-z0-9]{40})\.ics#', $page, $m), 'the link is shown once');
        $token = $m[1];
        $this->assertSame(hash('sha256', $token), $this->me->fresh()?->calendar_token_hash, 'only the hash is kept');
        $this->assertStringNotContainsString($token, (string) $this->get(route('beauty.my_calendar'))->getContent(), 'not shown again');

        $res = $this->get(route('beauty.public.calendar', $token))->assertOk();
        $this->assertStringStartsWith('text/calendar', (string) $res->headers->get('Content-Type'));
        $ics = (string) $res->getContent();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('UID:'.$confirmed[0]->public_id.'-'.$confirmed[1]->id.'@beauty.abos', $ics);
        $this->assertStringContainsString('UID:'.$requested[0]->public_id.'-'.$requested[1]->id.'@beauty.abos', $ics);
        $this->assertStringContainsString('UID:'.$shared[0]->public_id.'-'.$shared[1]->id.'@beauty.abos', $ics, 'a line she shares');
        $this->assertStringNotContainsString((string) $cancelled[0]->public_id, $ics, 'a cancelled booking is gone');
        $this->assertStringNotContainsString((string) $theirs[0]->public_id, $ics, 'another stylist\'s booking');
        $this->assertSame(1, substr_count($ics, 'STATUS:TENTATIVE'), 'the requested one');
        $this->assertStringContainsString('DTSTART:'.CarbonImmutable::parse((string) $confirmed[1]->getRawOriginal('starts_at'), 'UTC')->format('Ymd\THis\Z'), $ics);
        $this->assertStringNotContainsString('Sadia', $ics, 'no client data');
        $this->assertStringNotContainsString('01719', $ics, 'no client data');

        $unfolded = str_replace("\r\n ", '', $ics);
        $this->assertStringContainsString('SUMMARY:Colour\\, long\; with toner', $unfolded, 'RFC 5545 text escapes');
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), 'folded at 75 octets: '.$line);
        }
    }

    public function test_a_new_link_ends_the_old_one_remove_ends_it_and_an_inactive_stylist_is_shut(): void
    {
        $first = $this->issue();
        $this->get(route('beauty.public.calendar', $first))->assertOk();

        $second = $this->issue();
        // BeautyStaffCalendarDoor: the replaced link no longer opens
        $this->get(route('beauty.public.calendar', $first))->assertNotFound();
        $this->get(route('beauty.public.calendar', $second))->assertOk();

        $this->me->forceFill(['active' => false])->save();
        $this->get(route('beauty.public.calendar', $second))->assertNotFound();
        $this->me->forceFill(['active' => true])->save();
        $this->get(route('beauty.public.calendar', $second))->assertOk();

        $this->post(route('beauty.my_calendar.revoke'))->assertRedirect(route('beauty.my_calendar'));
        $this->assertNull($this->me->fresh()?->calendar_token_hash);
        $this->get(route('beauty.public.calendar', $second))->assertNotFound();
        $this->get('/book-calendar/'.str_repeat('a', 40).'.ics')->assertNotFound();
    }

    private function issue(): string
    {
        $this->post(route('beauty.my_calendar.issue'))->assertRedirect();
        $this->assertSame(1, preg_match('#book-calendar/([A-Za-z0-9]{40})\.ics#', (string) $this->get(route('beauty.my_calendar'))->getContent(), $m));

        return $m[1];
    }

    /** @return array{0: Appointment, 1: AppointmentLine} */
    private function booking(string $state, Professional $pro, string $when): array
    {
        $start = CarbonImmutable::parse($when, 'Asia/Dhaka')->utc();
        $a = Appointment::query()->forceCreate(['company_id' => $this->company, 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => $state,
            'starts_at' => $start, 'ends_at' => $start->addHour(), 'notes' => 'Sadia 01719800031']);
        $l = AppointmentLine::query()->forceCreate(['company_id' => $this->company, 'appointment_id' => $a->id, 'service_id' => $this->colour->id,
            'professional_id' => $pro->id, 'starts_at' => $start, 'ends_at' => $start->addHour(), 'price' => '3000']);

        return [$a, $l];
    }
}
