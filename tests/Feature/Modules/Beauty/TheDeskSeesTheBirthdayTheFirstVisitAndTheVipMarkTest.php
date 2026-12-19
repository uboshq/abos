<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Customers\GuestFlags;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Crm\Models\Mark;
use App\Modules\Crm\Services\CustomerMarks;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ পরিকল্পনা ৪৪ (CO, ১৯ ডিসেম্বর ২০২৬; [[GuestFlags]]): জন্মদিন সাত দিনের মধ্যে, প্রথমবার (আগে শেষ-হওয়া বুকিং নেই), CRM-এর
 *   চিহ্ন (VIP) — আজকের তালিকায় আর গ্রাহকের পাতায়; ২৯ ফেব্রুয়ারির জন্মদিন অ-অধিবর্ষে ২৮-এ।
 */
final class TheDeskSeesTheBirthdayTheFirstVisitAndTheVipMarkTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    private function booking(Customer $c, CarbonImmutable $at, string $state): Appointment
    {
        return Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => $state,
            'customer_id' => $c->id, 'starts_at' => $at, 'ends_at' => $at->addHour(),
        ]);
    }

    public function test_birthday_first_visit_and_vip_are_flagged(): void
    {
        $today = CarbonImmutable::today();
        [$new, $old] = Customer::acrossDealers()->where('company_id', CompanyContext::id())->orderBy('id')->take(2)->get()->all();
        $new->forceFill(['birth_date' => $today->addDays(3)->subYears(30)->toDateString()])->saveQuietly();
        $old->forceFill(['birth_date' => $today->addDays(20)->subYears(30)->toDateString()])->saveQuietly();
        $this->booking($old, $today->subDays(30)->setTime(11, 0), BookingFlow::COMPLETED);
        $vip = Mark::query()->create(['code' => 'VIP', 'name_en' => 'VIP', 'is_active' => true]);
        app(CustomerMarks::class)->give($old, $vip);

        $flags = app(GuestFlags::class)->for([(int) $new->id, (int) $old->id], $today);
        $this->assertSame($today->addDays(3)->toDateString(), $flags[(int) $new->id]['birthday']);
        $this->assertTrue($flags[(int) $new->id]['first']);
        $this->assertSame([], $flags[(int) $new->id]['marks']);
        $this->assertNull($flags[(int) $old->id]['birthday'], 'twenty days away is not this week');
        $this->assertFalse($flags[(int) $old->id]['first']);
        $this->assertSame('VIP', $flags[(int) $old->id]['marks'][0]['name']);

        $this->booking($new, $today->setTime(15, 0), BookingFlow::CONFIRMED);
        $this->get(route('beauty.today'))->assertOk()->assertSee('data-guest-flag="birthday"', false)->assertSee('data-guest-flag="first"', false);
        $this->get(route('beauty.customer.show', $old))->assertOk()->assertSee('data-guest-flag="mark"', false)->assertSee('VIP');
    }

    public function test_a_leap_day_birthday_is_kept_on_28_february(): void
    {
        $c = Customer::acrossDealers()->where('company_id', CompanyContext::id())->orderBy('id')->firstOrFail();
        $c->forceFill(['birth_date' => '2000-02-29'])->saveQuietly();

        $flags = app(GuestFlags::class)->for([(int) $c->id], CarbonImmutable::create(2027, 2, 25));
        $this->assertSame('2027-02-28', $flags[(int) $c->id]['birthday']);
    }
}
