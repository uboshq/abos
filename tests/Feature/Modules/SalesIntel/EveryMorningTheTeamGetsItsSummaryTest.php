<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\MorningMail;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Notifications\MorningSummaryMail;
use App\Modules\SalesIntel\Services\MorningSummary;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * ⭐ রোজ সকালের সারাংশ — পরিকল্পনার গ-১০ (নমুনা v6: "রোজ সকালে ইমেইলে সারাংশ"; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - প্রত্যেকে কেবল নিজের দল: AM নিজের SR-দের, NSM (শিকলের মাথা) সবার; উপরে কেউ নেই এমন AM সারা দেশ নয়।
 * - গতকাল = খসড়া আর বাতিল ছাড়া; এ মাস = কেবল অনুমোদিত; ধরন একসাথে যোগ নয়; কে দেয়নি নাম ধরে।
 * - সুইচ বন্ধ (ডিফল্ট) = কিছু যায় না; সময়ের আগে কিছু যায় না; একই দিন দুবার নয়; SR পান না।
 */
final class EveryMorningTheTeamGetsItsSummaryTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Distributor $distributor;

    private TeamMember $nsm;

    private TeamMember $am;

    private TeamMember $rafiq;

    private TeamMember $sakib;

    private TeamMember $other;

    private User $amUser;

    private User $nsmUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-08 08:00:00');

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->distributor = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);

        $this->nsmUser = $this->person('nsm@si.test', 'en');
        $this->amUser = $this->person('am@si.test', 'bn');
        $this->nsm = TeamMember::query()->create(['code' => 'T-001', 'name' => 'মাহমুদ হাসান', 'position' => 'nsm', 'user_id' => $this->nsmUser->id]);
        $this->am = TeamMember::query()->create(['code' => 'T-041', 'name' => 'কামাল', 'position' => 'am', 'reports_to_id' => $this->nsm->id, 'user_id' => $this->amUser->id]);
        $lonelyAm = TeamMember::query()->create(['code' => 'T-042', 'name' => 'জামাল', 'position' => 'am']);
        $this->rafiq = TeamMember::query()->create(['code' => 'T-101', 'name' => 'রফিকুল', 'position' => 'sr', 'reports_to_id' => $this->am->id, 'user_id' => $this->person('sr@si.test', 'bn')->id]);
        $this->sakib = TeamMember::query()->create(['code' => 'T-102', 'name' => 'সাকিব', 'position' => 'sr', 'reports_to_id' => $this->am->id]);
        $this->other = TeamMember::query()->create(['code' => 'T-201', 'name' => 'অন্য SR', 'position' => 'sr', 'reports_to_id' => $lonelyAm->id]);

        // গতকাল (৭ ডিসেম্বর): রফিকুল IMS জমা 1000.50 + আদায় 300; সাকিব খসড়া (গোনা নয়); অন্য SR IMS 5000 (কামালের নয়); বাতিল 999 (গোনা নয়)
        $this->entry($this->rafiq, 'submitted', '1000.50', 'secondary', '2026-12-07');
        $this->entry($this->rafiq, 'approved', '300.00', 'collection', '2026-12-07');
        $this->entry($this->sakib, 'draft', '700.00', 'secondary', '2026-12-07');
        $this->entry($this->other, 'approved', '5000.00', 'secondary', '2026-12-07');
        $this->entry($this->sakib, 'rejected', '999.00', 'secondary', '2026-12-07');
        // এ মাসে অনুমোদিত IMS: রফিকুল ৩ ডিসেম্বর 2000 (+ গতকালেরটা অপেক্ষায়, তাই মাসে নয়)
        $this->entry($this->rafiq, 'approved', '2000.00', 'secondary', '2026-12-03');
        // গত মাসের — এ মাসে নয়
        $this->entry($this->rafiq, 'approved', '8000.00', 'secondary', '2026-11-30');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function person(string $email, string $locale): User
    {
        $user = User::factory()->create(['email' => $email, 'locale' => $locale, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);

        return $user;
    }

    private function entry(TeamMember $sr, string $status, string $amount, string $kind, string $date): void
    {
        $e = new Entry(['kind' => $kind, 'mode' => 'value', 'entry_date' => $date, 'distributor_id' => $this->distributor->id,
            'sr_member_id' => $sr->id, 'source' => 'sr']);
        $e->forceFill(['status' => $status, 'gross_amount' => $amount, 'net_amount' => $amount, 'created_by' => $this->amUser->id,
            'submitted_at' => $status === 'draft' ? null : $date.' 10:00', 'match_status' => $kind === 'collection' ? 'matched' : null])->save();
    }

    private function switchOn(string $at = '07:30'): void
    {
        app(SettingsService::class)->set('sales_intel.morning_mail', true);
        app(SettingsService::class)->set('sales_intel.morning_mail_at', $at);
    }

    public function test_the_am_sees_only_his_own_team_with_the_numbers_checked_by_hand(): void
    {
        $s = app(MorningSummary::class)->for($this->am, Carbon::parse('2026-12-07'));

        // হাতে: IMS গতকাল = রফিকুল 1000.50 (সাকিবের খসড়া 700 আর বাতিল 999 নয়, অন্য SR-এর 5000 নয়)
        $this->assertSame('1000.50', $s['sent']['secondary']);
        $this->assertSame('300.00', $s['sent']['collection']);
        $this->assertSame('0.00', $s['sent']['primary']);
        // হাতে: এ মাসে অনুমোদিত IMS = ৩ ডিসেম্বরের 2000 (৩০ নভেম্বরের 8000 আর অপেক্ষার 1000.50 নয়)
        $this->assertSame('2000.00', $s['month_secondary']);
        $this->assertSame(1, $s['waiting']);
        $this->assertSame('1000.50', $s['waiting_amount']);
        $this->assertSame(2, $s['srs']);
        $this->assertSame(1, $s['reported']);
        $this->assertSame(['সাকিব'], $s['missing'], '⛔ খসড়া বা বাতিল দেওয়া SR "দিয়েছেন" গোনা হল');
    }

    public function test_the_nsm_at_the_top_sees_everyone_but_a_lonely_am_does_not(): void
    {
        $s = app(MorningSummary::class)->for($this->nsm, Carbon::parse('2026-12-07'));
        $this->assertSame('6000.50', $s['sent']['secondary']);
        $this->assertSame(3, $s['srs']);

        $lonely = TeamMember::query()->where('code', 'T-042')->firstOrFail();
        $mine = app(MorningSummary::class)->for($lonely, Carbon::parse('2026-12-07'));
        $this->assertSame('5000.00', $mine['sent']['secondary'], '⛔ উপরে কেউ নেই এমন AM সারা দেশের হিসাব পেলেন');
    }

    public function test_switched_off_by_default_nothing_goes(): void
    {
        Notification::fake();

        $this->artisan('abos:si-morning-mail')->assertSuccessful();

        Notification::assertNothingSent();
        $this->assertSame(0, MorningMail::query()->count());
    }

    public function test_after_the_time_the_am_and_nsm_get_it_once_and_the_sr_never(): void
    {
        Notification::fake();
        $this->switchOn();

        $this->artisan('abos:si-morning-mail')->assertSuccessful();
        $this->artisan('abos:si-morning-mail')->assertSuccessful();

        Notification::assertSentToTimes($this->amUser, MorningSummaryMail::class, 1);
        Notification::assertSentToTimes($this->nsmUser, MorningSummaryMail::class, 1);
        $this->assertSame(2, MorningMail::query()->whereDate('for_date', '2026-12-07')->count(), '⛔ একই দিনের সারাংশ দুবার, বা SR-কেও গেল');

        Notification::assertSentTo($this->amUser, MorningSummaryMail::class, function (MorningSummaryMail $n) {
            $text = implode("\n", array_map('strval', $n->toMail($this->amUser)->introLines));

            return str_contains($text, '1,000.50') && str_contains($text, 'সাকিব') && ! str_contains($text, '5,000.00');
        });
        Notification::assertSentTo($this->nsmUser, MorningSummaryMail::class,
            fn (MorningSummaryMail $n) => str_contains((string) $n->toMail($this->nsmUser)->subject, 'sales summary, 07-12-2026'));
    }

    public function test_before_the_time_nothing_goes(): void
    {
        Notification::fake();
        $this->switchOn('09:00');

        $this->artisan('abos:si-morning-mail')->assertSuccessful();

        Notification::assertNothingSent();
    }
}
