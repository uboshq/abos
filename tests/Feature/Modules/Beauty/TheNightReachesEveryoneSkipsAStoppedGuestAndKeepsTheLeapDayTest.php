<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Contracts\PrepaidStore;
use App\Core\Engines\Retention\Contracts\RetentionSource;
use App\Core\Engines\Retention\RetentionEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ abos-64-এর review ৫, ৬, ৮, ৯ (CO, ১৯ ডিসেম্বর ২০২৬):
 * - আবার বুকিংয়ের খোঁজে পুরোনো সীমা (দফার ৪ গুণ জোড়া) আর নেই — তার পরের গ্রাহকও তাগিদ পান;
 * - রাতের ঘড়ি (আগাম, ধরে রাখা) এক কোম্পানির ভুলে থামে না;
 * - ২৯ ফেব্রুয়ারির জন্মদিন অ-লিপ-বছরে ২৮ ফেব্রুয়ারি;
 * - SMS বন্ধ করা গ্রাহক মতামতের লিংকও পান না (সেবার খবর, তবু "না" মানা)।
 */
final class TheNightReachesEveryoneSkipsAStoppedGuestAndKeepsTheLeapDayTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private User $owner;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('beauty.enabled', true);

        $product = Product::query()->create(['code' => 'BW-CUT-NGT', 'name_en' => 'Haircut NGT', 'is_service' => true, 'sale_price' => '800',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT-NGT', 'name_en' => 'Haircut NGT',
            'duration_min' => 45, 'price' => '800', 'product_id' => $product->id, 'rebook_days' => 30]);
    }

    private function guest(string $phone, string $name): Customer
    {
        return Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), $phone, $name, $this->branch));
    }

    private function visit(Customer $guest, Carbon $at, bool $billed = false): Appointment
    {
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => $billed ? BookingFlow::IN_SERVICE : BookingFlow::COMPLETED, 'customer_id' => $guest->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(45),
        ]);
        AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(45), 'price' => '800']);
        if ($billed) {
            app(BeautyCheckout::class)->billBooking((int) $booking->id, (int) Warehouse::query()->where('is_default', true)->value('id'));
        }

        return $booking->fresh();
    }

    public function test_the_rebooking_search_reaches_past_the_old_cap(): void
    {
        // ⓘ দফা ১ — পুরোনো কোড প্রথম ৪টা জোড়াই দেখত; প্রথম ৫ জনের পরে আবার বুকিং আছে, তাই তাগিদ নয়; ৬ষ্ঠ জনের পাওনা
        // ⓘ ডেমোর অন্য বুকিং থাকলে ক্রম গুলিয়ে যায় — এই কোম্পানিতে কেবল এই টেস্টের বুকিং
        \Illuminate\Support\Facades\DB::table('bw_appointment_lines')->where('company_id', CompanyContext::id())->delete();
        \Illuminate\Support\Facades\DB::table('bw_appointments')->where('company_id', CompanyContext::id())->delete();
        for ($i = 1; $i <= 5; $i++) {
            $g = $this->guest('0171900070'.$i, 'Booked NGT '.$i);
            $this->visit($g, Carbon::now()->subDays(31));
            $this->visit($g, Carbon::now()->addDays(3));
        }
        $due = $this->guest('01719000709', 'Due NGT');
        $this->visit($due, Carbon::now()->subDays(31));

        $found = app(RetentionSource::class)->candidates(RetentionEngine::REBOOK, CarbonImmutable::today()->setTime(12, 0), 1);

        $this->assertCount(1, $found);
        $this->assertSame((int) $due->id, $found[0]->customerId);
    }

    public function test_a_birthday_on_29_february_is_greeted_on_28_february_when_the_year_has_no_29th(): void
    {
        app(SettingsService::class)->set('beauty.retention.greet', true);
        $guest = $this->guest('01719000711', 'Leap NGT');
        $guest->forceFill(['birth_date' => '2000-02-29'])->save();
        $this->visit($guest, Carbon::now()->subDays(60));
        app(CustomerProfiles::class)->consent((int) $guest->id, 'sms', true, 'reception', $this->branch, $this->owner->id);
        $source = app(RetentionSource::class);

        $this->assertCount(1, $source->candidates(RetentionEngine::GREETING, CarbonImmutable::parse('2027-02-28 12:00'), 10), '2027 has no 29th');
        $this->assertCount(0, $source->candidates(RetentionEngine::GREETING, CarbonImmutable::parse('2028-02-28 12:00'), 10), '2028 has its own 29th');
        $this->assertCount(1, $source->candidates(RetentionEngine::GREETING, CarbonImmutable::parse('2028-02-29 12:00'), 10));
    }

    public function test_a_guest_who_stopped_sms_gets_no_review_link(): void
    {
        app(SettingsService::class)->set('beauty.retention.review', true);
        $guest = $this->guest('01719000721', 'Stop NGT');
        $this->visit($guest, Carbon::now()->subHour(), billed: true);
        app(CustomerProfiles::class)->consent((int) $guest->id, 'sms', false, 'reception', $this->branch, $this->owner->id);

        $this->assertSame(['skipped' => 1], app(RetentionEngine::class)->run(RetentionEngine::REVIEW, CarbonImmutable::now()->addHours(4)));
        $this->assertSame(0, SmsOutbox::query()->where('source', 'ret.review')->count());
    }

    public function test_one_companys_failure_does_not_stop_the_nightly_prepaid_work(): void
    {
        $companies = Company::query()->count();
        $this->assertGreaterThan(1, $companies, 'the demo has more than one company');
        $calls = 0;
        $this->mock(PrepaidStore::class, function ($m) use (&$calls): void {
            $m->shouldReceive('accruing')->andReturnUsing(function () use (&$calls): array {
                if ($calls++ === 0) {
                    throw new \RuntimeException('first company breaks');
                }

                return [];
            });
            $m->shouldReceive('dueToExpire')->andReturn([]);
            $m->shouldReceive('breakageRule')->andReturn('on_expiry');
        });

        $this->artisan('prepaid:nightly')->expectsOutputToContain('failed companies: 1')->assertSuccessful();
        $this->assertSame($companies, $calls, 'every company was reached');
    }

    public function test_one_companys_failure_does_not_stop_the_retention_clock(): void
    {
        $asked = 0;
        $this->mock(RetentionSource::class, function ($m) use (&$asked): void {
            $m->shouldReceive('on')->andReturnUsing(function () use (&$asked): bool {
                if ($asked++ === 0) {
                    throw new \RuntimeException('first kind breaks');
                }

                return false;
            });
        });

        $this->artisan('retention:run')->expectsOutputToContain('.failed')->assertSuccessful();
        $this->assertGreaterThan(1, $asked, 'the clock went on after the failure');
    }
}
