<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\CalendarEvent;
use App\Modules\Crm\Models\CalendarLink;
use App\Modules\Crm\Services\Activities;
use App\Modules\Crm\Services\CalendarSync;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ⭐ "আমার দিন" নিজের Google/Outlook ক্যালেন্ডারে, দুই দিকে (CRM ফাঁক-তালিকা, ১৯ ডিসেম্বর ২০২৬).
 *
 * - কোম্পানির অ্যাপ (.env) না থাকলে জোড়ার বোতাম নেই, কিছু যায় না।
 * - জোড়া: state সেশনে মিলিয়ে, কোড → টোকেন; টোকেন কেবল হেডারে আর এনক্রিপ্ট করা সারিতে।
 * - পাঠানো: নতুন কাজ → ঘটনা; না বদলালে আবার যায় না; বাতিল → মোছা। ⛔ ফোন/ফল যায় না।
 * - টানা: আমাদের ঘটনার সময় সরালে কাজও সরে; মুছলে খোলা কাজ বাতিল; অন্যের ঘটনা ছোঁয়া হয় না।
 */
final class MyDayLivesInMyOwnCalendarTest extends TestCase
{
    use RefreshDatabase;

    private const ACCESS = 'ya29.access-secret';

    private Company $company;

    private User $owner;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->customer = Customer::query()->orderBy('id')->firstOrFail();
        CarbonImmutable::setTestNow('2026-12-20 09:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function link(): CalendarLink
    {
        return CalendarLink::query()->create(['company_id' => $this->company->id, 'user_id' => $this->owner->id, 'provider' => 'google',
            'calendar_id' => 'primary', 'enabled' => true, 'last_pulled_at' => CarbonImmutable::now()->subHour(),
            'credentials' => ['refresh' => 'refresh-secret', 'access' => self::ACCESS, 'expires_at' => CarbonImmutable::now()->addHour()->getTimestamp()]]);
    }

    private function meeting(): Activity
    {
        return app(Activities::class)->schedule(['kind' => 'meeting', 'subject' => 'Price talk', 'owner_user_id' => $this->owner->id,
            'customer_id' => $this->customer->id, 'due_at' => CarbonImmutable::parse('2026-12-21 10:00'), 'duration_minutes' => 30,
            'description' => 'Phone 01711000999, wants 20 drums'], $this->owner->id);
    }

    public function test_without_the_company_app_there_is_no_join_button(): void
    {
        config(['services.google_calendar.client_id' => '', 'services.google_calendar.client_secret' => '']);
        $this->assertFalse(app(CalendarSync::class)->configured('google'));
        $this->get(route('crm.activity.index'))->assertOk()->assertDontSee(route('crm.calendar_sync.go', 'google'))
            ->assertSee(__('crm::activity.sync_not_set'));
        $this->get(route('crm.calendar_sync.go', 'google'))->assertRedirect(route('crm.activity.index'));
    }

    public function test_joining_checks_the_state_and_keeps_the_token_encrypted(): void
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'csecret']);
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => self::ACCESS, 'refresh_token' => 'refresh-secret', 'expires_in' => 3600])]);

        $go = $this->get(route('crm.calendar_sync.go', 'google'));
        $this->assertStringStartsWith('https://accounts.google.com/', (string) $go->headers->get('Location'));
        parse_str((string) parse_url((string) $go->headers->get('Location'), PHP_URL_QUERY), $q);

        $this->get(route('crm.calendar_sync.back', ['provider' => 'google', 'state' => 'forged', 'code' => 'c1']))
            ->assertSessionHas('failed');
        $this->assertSame(0, CalendarLink::query()->count(), 'a forged state joins nothing');

        $this->get(route('crm.calendar_sync.go', 'google'));
        $state = (string) session('crm_calendar_state.state');
        $this->get(route('crm.calendar_sync.back', ['provider' => 'google', 'state' => $state, 'code' => 'c1']))->assertSessionHas('saved');

        $link = CalendarLink::query()->firstOrFail();
        $this->assertSame([(int) $this->owner->id, true], [(int) $link->user_id, $link->enabled]);
        $this->assertStringNotContainsString(self::ACCESS, (string) DB::table('crm_calendar_links')->value('credentials'));
        $this->get(route('crm.activity.index'))->assertOk()->assertDontSee(self::ACCESS)->assertDontSee('refresh-secret');
        $this->assertNotEmpty($q['state'] ?? null);
    }

    public function test_work_goes_once_changes_follow_and_a_cancel_deletes(): void
    {
        $link = $this->link();
        $a = $this->meeting();
        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events?*' => Http::response(['items' => []]),
            'www.googleapis.com/calendar/v3/calendars/primary/events' => Http::response(['id' => 'ev1']),
            'www.googleapis.com/calendar/v3/calendars/primary/events/ev1' => Http::response(['id' => 'ev1']),
        ]);
        $sync = app(CalendarSync::class);

        $this->assertSame(1, $sync->sync($link));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/events')
            && str_contains((string) $r['summary'], 'Price talk') && $r['start']['dateTime'] === '2026-12-21T04:00:00Z'
            && ! str_contains($r->body(), '01711000999') && ! str_contains($r->url(), self::ACCESS)
            && $r->hasHeader('Authorization', 'Bearer '.self::ACCESS));
        $this->assertSame('ev1', CalendarEvent::query()->value('external_id'));

        $this->assertSame(0, $sync->sync($link->fresh()), 'nothing changed — nothing goes');

        $a->forceFill(['subject' => 'Price talk, second round'])->save();
        $this->assertSame(1, $sync->sync($link->fresh()));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/events/ev1'));

        app(Activities::class)->cancel($a->fresh(), 'Customer away');
        $this->assertSame(1, $sync->sync($link->fresh()));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/events/ev1'));
        $this->assertSame(0, CalendarEvent::query()->count());
    }

    public function test_moving_or_deleting_in_the_calendar_comes_back_and_private_events_are_left_alone(): void
    {
        $link = $this->link();
        $a = $this->meeting();
        CalendarEvent::query()->create(['company_id' => $this->company->id, 'link_id' => $link->id, 'activity_id' => $a->id, 'external_id' => 'ev1', 'pushed_hash' => 'old']);
        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events?*' => Http::sequence()
                ->push(['items' => [
                    ['id' => 'ev1', 'status' => 'confirmed', 'start' => ['dateTime' => '2026-12-22T05:00:00Z'], 'end' => ['dateTime' => '2026-12-22T06:00:00Z']],
                    ['id' => 'private-dentist', 'status' => 'confirmed', 'start' => ['dateTime' => '2026-12-22T08:00:00Z'], 'end' => ['dateTime' => '2026-12-22T09:00:00Z']],
                ]])
                ->push(['items' => [['id' => 'ev1', 'status' => 'cancelled']]]),
            'www.googleapis.com/calendar/v3/calendars/primary/events/ev1' => Http::response(['id' => 'ev1']),
        ]);
        $sync = app(CalendarSync::class);

        $sync->sync($link);
        $a->refresh();
        $this->assertSame('2026-12-22 05:00', CarbonImmutable::parse($a->due_at)->utc()->format('Y-m-d H:i'));
        $this->assertSame(60, (int) $a->duration_minutes);
        $this->assertSame(1, CalendarEvent::query()->count(), 'the private event is not kept');

        $sync->sync($link->fresh());
        $this->assertSame(['cancelled', __('crm::activity.calendar_removed')], [$a->fresh()->status, $a->fresh()->outcome]);
    }

    public function test_a_refused_refresh_stops_the_link_without_leaking_the_key(): void
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'csecret']);
        $link = $this->link();
        $link->forceFill(['credentials' => ['refresh' => 'refresh-secret', 'access' => null, 'expires_at' => 0]])->save();
        $this->meeting();
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token refresh-secret revoked'], 400)]);

        $this->assertSame(0, app(CalendarSync::class)->sync($link));
        $link->refresh();
        $this->assertFalse($link->enabled);
        $this->assertStringContainsString('invalid_grant', (string) $link->last_error);
        $this->assertStringNotContainsString('refresh-secret', (string) $link->last_error);
    }
}
