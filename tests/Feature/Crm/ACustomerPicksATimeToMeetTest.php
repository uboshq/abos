<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Booking;
use App\Modules\Crm\Models\BookingPage;
use App\Modules\Crm\Services\Activities;
use App\Modules\Crm\Services\Bookings;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ বুকিং লিংক (CRM ফাঁক-তালিকা, ১৮ ডিসেম্বর ২০২৬)।
 *
 * - খালি সময়: লিংকের দিন আর ঘণ্টা, কত ঘণ্টা আগে, কত দিন সামনে; মালিকের খোলা কাজের সময় বাদ।
 * - নেওয়া: লিড (Sales-এর LeadService, মালিকের নামে), মালিকের meeting কাজ, সময়টা আর খালি নয়; একই সময় দুবার নয়;
 *   ফাঁদের ঘর ভরা হলে কিছুই নয়।
 * - বাতিল: চাবিতে, কাজও বাতিল, সময় আবার খালি।
 * - অতিথির পাতা: বন্ধ লিংক বা CRM বন্ধে ৪০৪। কর্মীর পাতা: নিজের লিংকই, অন্যেরটা ৪০৪; অন্যের নামে লিংক কেবল manage চাবিতে।
 */
final class ACustomerPicksATimeToMeetTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branch;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->seller = $this->person(['sales.lead.view', 'crm.booking.view']);
        $this->actingAs($this->seller);
        // রবিবার সকাল ৯টা
        $t0 = CarbonImmutable::parse('2026-12-20 09:00:00');
        CarbonImmutable::setTestNow($t0);
        \Illuminate\Support\Carbon::setTestNow($t0);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  list<string>  $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branch]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function page(?User $owner = null): BookingPage
    {
        return app(Bookings::class)->createPage($this->company->id, $this->branch, [
            'owner_user_id' => ($owner ?? $this->seller)->id, 'title' => 'Demo call', 'duration_minutes' => 30, 'buffer_minutes' => 0,
            'weekdays' => [0, 1], 'day_start' => '10:00', 'day_end' => '12:00', 'notice_hours' => 4, 'horizon_days' => 1, 'per_day_limit' => 8,
        ]);
    }

    /** @return list<string> */
    private function free(BookingPage $page): array
    {
        return array_map(fn ($s) => $s->format('Y-m-d H:i'), app(Bookings::class)->freeSlots($page->fresh()));
    }

    public function test_free_times_keep_to_the_days_the_notice_the_horizon_and_the_owners_own_open_work(): void
    {
        $page = $this->page();
        app(Activities::class)->schedule(['kind' => 'call', 'call_direction' => 'out', 'subject' => 'Own call', 'owner_user_id' => $this->seller->id,
            'due_at' => CarbonImmutable::parse('2026-12-21 10:30'), 'duration_minutes' => 30,
            'lead_id' => app(LeadService::class)->create(['name' => 'Walk-in X', 'phone' => '01711999999', 'source' => 'other'], $this->seller)->id,
        ], $this->seller->id);

        // রবিবারের ১০–১২ চার ঘণ্টার নোটিশে পড়ে না; সোমবার ১০:৩০ নিজের কাজে ঢাকা
        $this->assertSame(['2026-12-21 10:00', '2026-12-21 11:00', '2026-12-21 11:30'], $this->free($page));
    }

    public function test_booking_makes_a_lead_and_a_meeting_for_the_owner_takes_the_time_and_cancelling_gives_it_back(): void
    {
        $page = $this->page();
        [$booking, $cancel] = app(Bookings::class)->book($page, ['slot' => '2026-12-21 10:00', 'name' => 'Rahim', 'phone' => '01711000111', 'note' => 'Price list']);

        $lead = Lead::query()->withoutGlobalScopes()->findOrFail($booking->lead_id);
        $this->assertSame('web_form', $lead->source);
        $this->assertSame($this->seller->id, (int) $lead->owner_user_id);
        $meeting = Activity::query()->withoutGlobalScopes()->findOrFail($booking->activity_id);
        $this->assertSame(['meeting', 'open', $this->seller->id, 30], [$meeting->kind, $meeting->status, (int) $meeting->owner_user_id, (int) $meeting->duration_minutes]);
        $this->assertNotContains('2026-12-21 10:00', $this->free($page));
        $this->assertSame(hash('sha256', $cancel), $booking->cancel_token_hash);

        try {
            app(Bookings::class)->book($page, ['slot' => '2026-12-21 10:00', 'name' => 'Karim', 'phone' => '01711000222']);
            $this->fail('The same time was taken twice.');
        } catch (InvalidArgumentException) {
        }

        // একই ফোন আবার — নতুন লিড নয়
        [$again] = app(Bookings::class)->book($page, ['slot' => '2026-12-21 11:00', 'name' => 'Rahim', 'phone' => '01711000111']);
        $this->assertSame((int) $booking->lead_id, (int) $again->lead_id);

        app(Bookings::class)->cancel(app(Bookings::class)->findByCancelToken($cancel), 'Busy');
        $this->assertSame(Booking::CANCELLED, $booking->fresh()->status);
        $this->assertSame('cancelled', $meeting->fresh()->status);
        $this->assertContains('2026-12-21 10:00', $this->free($page));
    }

    public function test_the_trap_field_books_nothing(): void
    {
        $page = $this->page();
        $this->expectException(LogicException::class);
        try {
            app(Bookings::class)->book($page, ['slot' => '2026-12-21 10:00', 'name' => 'Bot', 'phone' => '01711000333', 'website' => 'x']);
        } finally {
            $this->assertSame(0, Booking::query()->withoutGlobalScopes()->count());
        }
    }

    public function test_the_guest_pages_book_and_cancel_and_close_with_the_link_or_crm(): void
    {
        $page = $this->page();
        $token = BookingPage::query()->whereKey($page->id)->value('token');
        auth()->logout();

        $this->get(route('crm.book.public', $token))->assertOk()->assertSee('10:00')->assertDontSee('Rahim');
        $response = $this->post(route('crm.book.take', $token), ['slot' => '2026-12-21 10:00', 'name' => 'Rahim', 'phone' => '01711000111']);
        $booking = Booking::query()->withoutGlobalScopes()->firstOrFail();
        $response->assertRedirect();
        $mine = $response->headers->get('Location');
        $this->get($mine)->assertOk()->assertSee('21 Dec 2026');
        $this->post($mine)->assertRedirect();
        $this->assertSame(Booking::CANCELLED, $booking->fresh()->status);

        app(Bookings::class)->close($page);
        $this->get(route('crm.book.public', $token))->assertNotFound();

        $other = $this->page();
        $otherToken = BookingPage::query()->whereKey($other->id)->value('token');
        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('crm.enabled', false));
        $this->get(route('crm.book.public', $otherToken))->assertNotFound();
    }

    public function test_staff_see_only_their_own_links_and_make_links_for_others_only_with_the_manage_key(): void
    {
        $mine = $this->page();
        $colleague = $this->person(['sales.lead.view', 'crm.booking.view']);
        $theirs = $this->page($colleague);

        $this->get(route('crm.booking.index'))->assertOk()->assertSee(route('crm.book.public', BookingPage::query()->whereKey($mine->id)->value('token')), false)
            ->assertDontSee(route('crm.book.public', BookingPage::query()->whereKey($theirs->id)->value('token')), false);
        $this->post(route('crm.booking.close', $theirs->id))->assertNotFound();

        $this->post(route('crm.booking.store'), ['owner_user_id' => $colleague->id, 'title' => 'Mine anyway', 'duration_minutes' => 30,
            'weekdays' => [1], 'day_start' => '10:00', 'day_end' => '11:00'])->assertSessionHasNoErrors();
        $this->assertSame($this->seller->id, (int) BookingPage::query()->where('title', 'Mine anyway')->value('owner_user_id'));

        $this->actingAs($this->person(['sales.lead.view']));
        $this->get(route('crm.booking.index'))->assertForbidden();
    }
}
