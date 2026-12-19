<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\DuplicateGuard;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\ProfileMerge;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Beauty digital review fixes (Tab4, 19 Dec 2026), the customer's own page:
 * - a booking still on a profile that was merged into the signed-in one shows, and can be cancelled (not 404);
 * - a new time moves the paid deposit: counted on the new booking only, the old one keeps none, the links follow;
 * - code guesses are counted one at a time: a guess that cannot get the phone's lock is refused and spends no try.
 */
final class AMergedCustomerSeesEveryBookingAndAMovedDepositCountsOnceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Service $cut;

    private CarbonImmutable $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30, 'cancel_window_min' => 240]);
        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '15:00']);
    }

    public function test_a_booking_left_on_a_merged_profile_shows_and_can_be_cancelled(): void
    {
        // the old profile's booking (made after the merge, so the merge did not move it)
        $old = $this->book('01719800041');
        // the kept profile signs this browser in
        $kept = $this->book('01719800042');
        $this->assertNotSame((int) $old->customer_id, (int) $kept->customer_id);

        ProfileMerge::query()->create(['kept_customer_id' => $kept->customer_id, 'merged_customer_id' => $old->customer_id,
            'moved' => [], 'reason' => 'same person, two phones', 'merged_by' => User::query()->where('email', 'owner@abos.test')->value('id')]);

        $this->get(route('beauty.public.me', 'glow'))->assertOk()
            ->assertSee('data-my-booking="'.$kept->public_id.'"', false)
            ->assertSee('data-my-booking="'.$old->public_id.'"', false);

        $this->post(route('beauty.public.me.cancel', ['glow', $old->public_id]))->assertRedirect(route('beauty.public.me', 'glow'));
        $this->assertSame('cancelled', $old->fresh()?->state);
    }

    public function test_a_new_time_moves_the_paid_deposit_once_and_its_link_follows(): void
    {
        $mine = $this->book('01719800043');
        Appointment::query()->whereKey($mine->id)->update(['deposit_due' => '200', 'deposit_paid' => '200']);
        $link = PayLink::query()->forceCreate(['company_id' => $mine->company_id, 'branch_id' => $mine->branch_id, 'appointment_id' => $mine->id,
            'customer_id' => $mine->customer_id, 'purpose' => PayLink::DEPOSIT, 'amount' => '200.00', 'currency' => 'BDT',
            'token_hash' => hash('sha256', Str::random(40)), 'expires_at' => now()->addDays(7), 'paid_at' => now()]);

        $html = (string) $this->get(route('beauty.public.me.move', ['glow', $mine->public_id, 'day' => $this->day->toDateString()]))->assertOk()->getContent();
        $this->assertGreaterThan(0, (int) preg_match_all('/name="starts" value="([^"]+)"/', $html, $m));
        $this->post(route('beauty.public.me.move_to', ['glow', $mine->public_id]), ['starts' => html_entity_decode(end($m[1]))])
            ->assertRedirect(route('beauty.public.me', 'glow'));

        $new = Appointment::query()->where('customer_id', $mine->customer_id)->where('state', 'confirmed')->sole();
        $this->assertSame('rescheduled', $mine->fresh()?->state);
        $this->assertSame('200.0000', (string) $new->deposit_paid, 'the deposit is on the new booking');
        $this->assertSame(0, bccomp((string) $mine->fresh()?->deposit_paid, '0', 4), 'and no longer on the old one');
        $this->assertSame('200.0000', bcadd((string) Appointment::query()->where('customer_id', $mine->customer_id)->sum('deposit_paid'), '0', 4), 'counted once');
        $this->assertSame((int) $new->id, (int) $link->fresh()?->appointment_id, 'the link follows the booking');
    }

    public function test_a_guess_that_cannot_take_the_phones_lock_is_refused_and_spends_no_try(): void
    {
        $this->book('01719800044');
        $this->flushSession();
        $this->post(route('beauty.public.me.ask', 'glow'), ['phone' => '01719800044']);
        $code = (string) $this->portalCode();

        $key = 'beauty.portal.code.'.CompanyContext::id().'.'.DuplicateGuard::normalisePhone('01719800044');
        $this->assertSame(0, (int) Cache::get($key)['tries']);

        // another guess holds the lock: this one waits, then is refused like a wrong code - and the try is not spent
        $other = Cache::lock($key.'.lock', 30);
        $this->assertTrue($other->get());
        $this->post(route('beauty.public.me.prove', 'glow'), ['code' => '000001'])->assertSessionHasErrors('code');
        $this->assertSame(0, (int) Cache::get($key)['tries']);
        $other->release();

        // one at a time, each wrong guess counts
        $this->post(route('beauty.public.me.prove', 'glow'), ['code' => '000002'])->assertSessionHasErrors('code');
        $this->assertSame(1, (int) Cache::get($key)['tries']);
        $this->post(route('beauty.public.me.prove', 'glow'), ['code' => $code])->assertRedirect(route('beauty.public.me', 'glow'));
    }

    private function book(string $phone): Appointment
    {
        $this->flushSession();
        $html = (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="starts" value="([^"]+)"/', $html, $m));
        $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => '', 'starts' => html_entity_decode($m[1]), 'name' => 'Sadia', 'phone' => $phone, 'policy' => '1',
        ])->assertRedirect();
        $booking = Appointment::query()->latest('id')->firstOrFail();
        $body = (string) SmsOutbox::query()->where('source', 'beauty_booking_code')->where('source_id', $booking->id)->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $c));
        $this->post(route('beauty.public.book.prove', ['glow', $this->branch->public_id, $booking->public_id]), ['code' => $c[1]]);

        $fresh = $booking->fresh() ?? $booking;
        $this->assertSame('confirmed', $fresh->state);

        return $fresh;
    }

    private function portalCode(): string
    {
        $body = (string) SmsOutbox::query()->where('source', 'beauty_portal_code')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $m), 'the sign-in code SMS went out');

        return $m[1];
    }
}
