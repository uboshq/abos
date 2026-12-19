<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Retention\RetentionEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\InboundReply;
use App\Modules\Beauty\Models\ProfileConsent;
use App\Modules\Beauty\Reports\BeautyReports;
use App\Modules\Beauty\Retention\BeautyRetentionSource;
use App\Modules\Beauty\Services\Digital\StopReplies;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটি B4 — ধরে রাখার বাকি তিন (আন্তর্জাতিক মানের সাথে মিল):
 * - অতিথি "STOP"/"বন্ধ" লিখলে SMS আর হোয়াটসঅ্যাপের বিজ্ঞাপন বন্ধ (সম্মতির নতুন "না" সারি, উৎস reply), উত্তরের খাতায় সারি;
 *   বিজ্ঞাপনী SMS-এর শেষে "বন্ধ করতে STOP লিখুন" — কেবল উত্তর আসার পথ চালু থাকলে ([[StopReplies]]);
 * - একজনকে দুটো বিজ্ঞাপনের মাঝে কমপক্ষে N দিন (সেটিং `beauty.retention.promo_gap_days`, ডিফল্ট ০ = সীমা নেই);
 * - রিপোর্টের "তাগিদের ফল": কোন ধরনে কতজনকে গেল, কতজন বাদ, আর পাঠানোর পরে কতজন বুকিং করে ফিরলেন ([[BeautyReports::nudges()]])।
 */
final class AGuestWhoSaysStopGetsNoMorePromotionsAndTheNudgesShowWhoCameBackTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private User $owner;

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
    }

    private function agreed(string $phone, string $name): Customer
    {
        $guest = Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), $phone, $name, $this->branch));
        app(CustomerProfiles::class)->consent((int) $guest->id, 'sms', true, 'reception', $this->branch, (int) $this->owner->id);

        return $guest;
    }

    /** @return array<string, int> */
    private function nudge(Customer $guest, CarbonImmutable $day): array
    {
        return app(RetentionEngine::class)->sendAll(app(BeautyRetentionSource::class)->lapsedNudges([(int) $guest->id], 'We miss you STP', $day));
    }

    public function test_stop_ends_promotions_and_each_promotion_says_how_only_when_replies_can_come_back(): void
    {
        $quiet = $this->agreed('01719000771', 'Quiet STP');
        $this->nudge($quiet, CarbonImmutable::today());
        $this->assertStringNotContainsString('STOP', (string) SmsOutbox::query()->where('source', 'ret.lapsed')->where('source_id', $quiet->id)->value('body'),
            'no "reply STOP" when no reply can come back');

        app(SettingsService::class)->set('beauty.two_way', true);
        $sadia = $this->agreed('01719000772', 'Sadia STP');
        $this->assertSame(['sent' => 1], $this->nudge($sadia, CarbonImmutable::today()));
        $this->assertStringEndsWith(__('beauty::retention.stop_line'), (string) SmsOutbox::query()->where('source', 'ret.lapsed')->where('source_id', $sadia->id)->value('body'));

        $stop = app(StopReplies::class);
        $this->assertFalse($stop->handles('01719000772', 'hello'), 'any other word is not ours');
        $this->assertFalse($stop->handles('01719000999', 'STOP'), 'an unknown phone is not ours');
        $this->assertTrue($stop->handles('+8801719000772', ' Stop. '));

        $profiles = app(CustomerProfiles::class);
        $this->assertFalse($profiles->may((int) $sadia->id, 'sms'));
        $this->assertTrue($profiles->optedOut((int) $sadia->id, 'whatsapp'));
        $this->assertSame(ProfileConsent::REPLY, ProfileConsent::query()->where('customer_id', $sadia->id)->latest('id')->value('source'));
        $reply = InboundReply::query()->sole();
        $this->assertSame([InboundReply::STOP, InboundReply::OPTED_OUT, (int) $sadia->id], [$reply->answer, $reply->outcome, (int) $reply->customer_id]);

        $this->assertSame(['no_consent' => 1], $this->nudge($sadia, CarbonImmutable::tomorrow()), 'after STOP no promotion goes');
        $this->assertSame(1, SmsOutbox::query()->where('source', 'ret.lapsed')->where('source_id', $sadia->id)->count());

        // ⓘ "বন্ধ" বাংলায়ও
        $this->assertTrue($stop->handles('01719000771', "\u{09AC}\u{09A8}\u{09CD}\u{09A7}"));
        $this->assertFalse($profiles->may((int) $quiet->id, 'sms'));

        // ⓘ হাতের পথে (API) "reply" উৎস বাছা যায় না
        $this->assertNotContains(ProfileConsent::REPLY, array_diff(ProfileConsent::SOURCES, [ProfileConsent::IMPORT, ProfileConsent::REPLY]));
    }

    public function test_one_promotion_in_the_gap_and_the_report_shows_who_came_back(): void
    {
        $rina = $this->agreed('01719000781', 'Rina STP');
        $mita = $this->agreed('01719000782', 'Mita STP');

        // ⓘ সীমা নেই (ডিফল্ট) — পরপর দুই দিনেই যায়
        $this->assertSame(['sent' => 1], $this->nudge($mita, CarbonImmutable::today()));
        $this->assertSame(['sent' => 1], $this->nudge($mita, CarbonImmutable::tomorrow()));

        app(SettingsService::class)->set('beauty.retention.promo_gap_days', 7);
        $this->assertSame(['sent' => 1], $this->nudge($rina, CarbonImmutable::today()));
        $this->assertSame(['skipped' => 1], $this->nudge($rina, CarbonImmutable::tomorrow()), 'a second promotion inside 7 days waits');
        $this->assertSame(1, SmsOutbox::query()->where('source', 'ret.lapsed')->where('source_id', $rina->id)->count());

        // ⓘ রিনা বার্তার পরে বুকিং করলেন — ফিরলেন; মিতা করেননি
        $this->travel(5)->minutes();
        $at = CarbonImmutable::tomorrow()->setTime(11, 0);
        Appointment::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::CONFIRMED, 'customer_id' => $rina->id, 'starts_at' => $at, 'ends_at' => $at->addHour()]);

        $rows = collect(app(BeautyReports::class)->nudges(CarbonImmutable::today()->subDay()->startOfDay(), CarbonImmutable::today()->addDay()->endOfDay(), null))->keyBy('kind');
        $lapsed = $rows->get(RetentionEngine::LAPSED);
        $this->assertNotNull($lapsed);
        $this->assertSame([3, 0, 1, 2, 1, '50.0'], [$lapsed['sent'], $lapsed['no_consent'], $lapsed['skipped'], $lapsed['guests'], $lapsed['came_back'], $lapsed['rate']]);

        $this->get(route('beauty.report.index', ['tab' => 'nudges']))->assertOk()
            ->assertSee('data-report-table="nudges"', false)->assertSee(__('beauty::retention.kind.lapsed'))->assertSee('50.0%');
    }
}
