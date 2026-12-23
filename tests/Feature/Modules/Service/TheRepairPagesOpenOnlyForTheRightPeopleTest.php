<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\BookingDesk;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ সার্ভিস ধাপ ১–২-এর পাতা বাইরে থেকে — অনলাইন বুকিং, কাউন্টারের বুকিং তালিকা, লিংকের খোঁজ/সই পাতা।
 *
 * ⓘ যা ধরে: সার্ভিস বা বুকিং বন্ধ থাকলে পাতা নেই (৪০৪), বন্ধ পাতায় জমা দিলে কিছু লেখা হয় না; ভুল/অচেনা কোডে ৪০৪;
 *   ঘরের ভুল ধরা পড়ে; তালিকা লগইন আর চাবি ছাড়া নয়, খালি হলে "নেই" বলে, অবস্থা ধরে ছাঁকে; নেওয়া/না-বলা কেবল জব বানানোর চাবিতে;
 *   খোঁজ পাতায় ভুল ফোনে "পাওয়া যায়নি", ঠিক ফোনে লিংকে যায়; মতামত কেবল হাতে পাওয়ার পর।
 */
final class TheRepairPagesOpenOnlyForTheRightPeopleTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->code = strtolower((string) $this->company->code);
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_intake', false);
    }

    public function test_the_booking_page_needs_both_switches_and_a_real_shop_code(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.booking.enabled', true);
        $settings->set('service.enabled', false);
        $this->get(route('service.book.form', ['company' => $this->code]))->assertNotFound();

        $settings->set('service.enabled', true);
        $this->get(route('service.book.form', ['company' => $this->code]))->assertOk();

        foreach (['x', 'bad code', 'a$b', str_repeat('a', 31), 'zz-no-such'] as $bad) {
            $this->get('/repair/book/'.rawurlencode($bad))->assertNotFound();
        }
    }

    public function test_a_closed_page_keeps_nothing_sent_to_it(): void
    {
        $this->post(route('service.book.store', ['company' => $this->code]), ['name' => 'Rahim', 'phone' => '01711000000', 'problem' => 'No charging'])
            ->assertNotFound();
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_the_booking_form_catches_wrong_fields(): void
    {
        app(SettingsService::class)->set('service.booking.enabled', true);
        $url = route('service.book.store', ['company' => $this->code]);

        $this->post($url, [])->assertSessionHasErrors(['name', 'phone', 'problem']);
        $this->post($url, ['name' => 'Rahim', 'phone' => '01711000000', 'problem' => 'x', 'home_visit' => '1'])->assertSessionHasErrors('address');
        $this->post($url, ['name' => 'Rahim', 'phone' => '01711000000', 'problem' => 'x', 'preferred_slot' => 'midnight'])->assertSessionHasErrors('preferred_slot');
        $this->post($url, ['name' => 'Rahim', 'phone' => '01711000000', 'problem' => 'x', 'preferred_on' => now()->subDay()->toDateString()])
            ->assertSessionHasErrors('preferred_on');
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_the_booking_list_needs_a_login_and_the_view_key(): void
    {
        $this->get(route('service.booking.index'))->assertRedirect();

        $this->actingAs($this->person([]))->get(route('service.booking.index'))->assertForbidden();
        // ⓘ বাইরের ফর্মের লিংক কেবল অনলাইন অনুরোধ চালু থাকলে — বন্ধে ফর্মটাই ৪০৪ ([[TheDemoWalkFoundLinksThatOpenedNothingTest]])
        app(SettingsService::class)->set('service.booking.enabled', true);
        $this->actingAs($this->person(['service.job.view']))->get(route('service.booking.index'))->assertOk()
            ->assertSee(__('service::message.no_bookings'))
            ->assertSee(route('service.book.form', ['company' => $this->code]), false);
    }

    public function test_the_list_shows_one_state_at_a_time(): void
    {
        $desk = app(BookingDesk::class);
        $desk->submit(['name' => 'Fresh Fahim', 'phone' => '01711000001', 'problem' => 'Speaker'], null);
        $desk->decline($desk->submit(['name' => 'Gone Gani', 'phone' => '01711000002', 'problem' => 'Battery'], null), 'Model not repaired');

        $this->actingAs($this->owner());
        $this->get(route('service.booking.index'))->assertOk()->assertSee('Fresh Fahim')->assertDontSee('Gone Gani');
        $this->get(route('service.booking.index', ['state' => Booking::DECLINED]))->assertOk()
            ->assertSee('Gone Gani')->assertSee('Model not repaired')->assertDontSee('Fresh Fahim');
        $this->get(route('service.booking.index', ['state' => 'nonsense']))->assertOk()->assertSee('Fresh Fahim')->assertDontSee('Gone Gani');
    }

    public function test_taking_or_declining_needs_the_create_key(): void
    {
        $booking = app(BookingDesk::class)->submit(['name' => 'Karim', 'phone' => '01722000000', 'problem' => 'Cracked screen'], null);
        $viewer = $this->person(['service.job.view']);

        $this->actingAs($viewer)->post(route('service.booking.accept', ['booking' => $booking->id]))->assertForbidden();
        $this->actingAs($viewer)->post(route('service.booking.decline', ['booking' => $booking->id]), ['reason' => 'No'])->assertForbidden();
        $this->assertSame(Booking::NEW, $booking->fresh()->state);

        $this->actingAs($this->owner())->post(route('service.booking.accept', ['booking' => 999999]))->assertNotFound();
    }

    public function test_the_track_page_hides_behind_an_unguessable_link(): void
    {
        $this->get(route('service.track.form'))->assertOk();
        $this->get('/repair/not-a-uuid')->assertNotFound();
        $this->get(route('service.track.show', ['code' => (string) Str::uuid()]))->assertNotFound();
        $this->post(route('service.track.consent', ['code' => (string) Str::uuid()]), ['answer' => 'no'])->assertNotFound();
        $this->post(route('service.track.rate', ['code' => (string) Str::uuid()]), ['score' => 5])->assertNotFound();

        // ⓘ অতিথির অনুরোধে ResolveCompanyContext কোম্পানি-প্রসঙ্গ মুছে দেয়, আর পরীক্ষার প্রক্রিয়ায় সেটা থেকে যায় — আবার বসানো (ম্যাক ts19: company_id null)
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $job = $this->job(JobCard::DIAGNOSING);
        $this->get(route('service.track.show', ['code' => $job->public_id]))->assertOk()->assertSee($job->document_no);

        app(SettingsService::class)->set('service.enabled', false);
        $this->get(route('service.track.show', ['code' => $job->public_id]))->assertNotFound();
    }

    public function test_finding_a_job_needs_its_own_phone(): void
    {
        $job = $this->job(JobCard::DIAGNOSING);

        $this->post(route('service.track.find'), [])->assertSessionHasErrors(['job_no', 'phone']);
        $this->post(route('service.track.find'), ['job_no' => $job->document_no, 'phone' => '01899999999'])->assertOk()
            ->assertSee(__('service::field.track_not_found'));
        $this->post(route('service.track.find'), ['job_no' => 'JOB-NONE', 'phone' => '01700000000'])->assertOk()
            ->assertSee(__('service::field.track_not_found'));
        $this->post(route('service.track.find'), ['job_no' => ' '.$job->document_no.' ', 'phone' => '01700000000'])
            ->assertRedirect(route('service.track.show', ['code' => $job->public_id]));
    }

    public function test_the_link_takes_only_a_yes_or_no_and_a_rating_only_after_delivery(): void
    {
        $job = $this->job(JobCard::DIAGNOSING);

        $this->post(route('service.track.consent', ['code' => $job->public_id]), ['answer' => 'maybe'])->assertSessionHasErrors('answer');
        $this->post(route('service.track.rate', ['code' => $job->public_id]), ['score' => 6])->assertSessionHasErrors('score');
        $this->post(route('service.track.rate', ['code' => $job->public_id]), ['score' => 5])->assertStatus(409);
        $this->assertNull($job->fresh()->csat_score);
    }

    private function owner(): User
    {
        return User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    /** @param  list<string>  $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function job(string $status): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-T-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
