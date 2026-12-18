<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\OpensByToken;
use App\Modules\Crm\TokenDoors\BookingCancelDoor;
use App\Modules\Crm\TokenDoors\BookingPageDoor;
use App\Modules\Crm\TokenDoors\CalendarFeedDoor;
use App\Modules\Crm\TokenDoors\ChatWidgetDoor;
use App\Modules\Crm\TokenDoors\EventCancelDoor;
use App\Modules\Crm\TokenDoors\EventLinkDoor;
use App\Modules\Crm\TokenDoors\LandingPageDoor;
use App\Modules\Crm\TokenDoors\MailTrackDoor;
use App\Modules\Crm\TokenDoors\PartnerDoor;
use App\Modules\Crm\TokenDoors\QuoteLinkDoor;
use App\Modules\Crm\TokenDoors\SharedDocDoor;
use App\Modules\Crm\TokenDoors\SurveyLinkDoor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — CRM-এর ১২ টোকেন-দরজার প্রমাণ (২০ ডিসেম্বর: পার্টনার আর ল্যান্ডিং পেজ যোগ) (CO-র কাজ "খ"; [[EveryRouteIsGuardedTest::test_every_token_door_kind_is_proved()]]).
 *
 * ⓘ যা ধরে: প্রতিটা ধরনের কারণ লেখা আর মডিউল crm; অচেনা চাবি আর ভুল আকার দরজার পেছনের ২১টা পথের প্রতিটায় 404, আর ধরন নিজে
 *   কিছু খোলে না। চালু চাবি, বন্ধ বুকিং-পাতা, বাতিল কোটেশন-লিংক, শুরু হয়ে যাওয়া সাক্ষাৎ — মডিউলের নিজের টেস্টগুলো একই
 *   পথে দেখে (ACustomerPicksATimeToMeetTest, AnEventPeopleSignUpForTest, WhoOpenedTheMailAndWhatTheyClickedTest…)।
 */
final class ACrmTokenDoorShutsDeadLinksTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<class-string<OpensByToken>, int> ধরন => চাবির দৈর্ঘ্য */
    private const KINDS = [
        QuoteLinkDoor::class => 48, SurveyLinkDoor::class => 40, BookingPageDoor::class => 40, BookingCancelDoor::class => 40,
        EventLinkDoor::class => 40, EventCancelDoor::class => 40, SharedDocDoor::class => 40, MailTrackDoor::class => 40,
        CalendarFeedDoor::class => 48, ChatWidgetDoor::class => 40,
        PartnerDoor::class => 40, LandingPageDoor::class => 12,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function test_every_crm_door_says_why_and_opens_nothing_for_an_unknown_key(): void
    {
        foreach (self::KINDS as $kind => $length) {
            $door = app($kind);
            $this->assertSame('crm', $door->module(), $kind);
            $this->assertNotSame('', trim($door->reason()), $kind);
            $this->assertSame(1, preg_match($door->shape(), str_repeat('a', $length)), $kind);
            $this->assertSame(0, preg_match($door->shape(), str_repeat('a', $length - 1).'!'), $kind);
            $this->assertNull($door->open(str_repeat('Z', $length)), $kind);
        }
    }

    public function test_an_unknown_key_is_404_on_every_path_behind_a_crm_door(): void
    {
        $q = str_repeat('Q', 48);
        $k = str_repeat('K', 40);
        // QuoteLinkDoor
        $this->get('/crm/quote/'.$q)->assertNotFound();
        $this->post('/crm/quote/'.$q, ['answer' => 'accept', 'name' => 'X', 'agree' => '1'])->assertStatus(404);
        $this->post('/crm/quote/'.$q.'/beat')->assertStatus(404);
        // SurveyLinkDoor
        $this->get('/crm/survey/'.$k)->assertNotFound();
        $this->post('/crm/survey/'.$k, ['score' => 9])->assertStatus(404);
        // BookingPageDoor, BookingCancelDoor
        $this->get('/crm/book/'.$k)->assertNotFound();
        $this->post('/crm/book/'.$k, ['slot' => '2027-01-05 10:00', 'name' => 'X', 'phone' => '01711000111'])->assertStatus(404);
        $this->get('/crm/book/mine/'.$k)->assertNotFound();
        $this->post('/crm/book/mine/'.$k)->assertStatus(404);
        // EventLinkDoor, EventCancelDoor
        $this->get('/crm/event/'.$k)->assertNotFound();
        $this->post('/crm/event/'.$k, ['name' => 'X', 'phone' => '01711000112'])->assertStatus(404);
        $this->get('/crm/event/mine/'.$k)->assertNotFound();
        $this->post('/crm/event/mine/'.$k)->assertStatus(404);
        // SharedDocDoor
        $this->get('/crm/doc/'.$k)->assertNotFound();
        $this->get('/crm/doc/'.$k.'/file')->assertNotFound();
        $this->post('/crm/doc/'.$k.'/beat')->assertStatus(404);
        // MailTrackDoor
        $this->get('/crm/t/o/'.$k.'.gif')->assertNotFound();
        $this->get('/crm/t/c/'.$k.'/0')->assertNotFound();
        // CalendarFeedDoor
        $this->get('/crm/calendar/'.$q.'.ics')->assertNotFound();
        // ChatWidgetDoor
        $this->get('/crm/chat/'.$k.'?v='.$k)->assertNotFound();
        $this->getJson('/api/v1/crm/chat/'.$k.'/messages?v='.$k)->assertStatus(404);
        // PartnerDoor — অচেনা লিংকে দরজার ৬টা পথের প্রতিটায় 404 (বন্ধ পার্টনার: APartnerRegistersADealTest)
        $this->get('/crm/partner/'.$k)->assertNotFound();
        $this->post('/crm/partner/'.$k.'/password', ['password' => 'a-long-pass-9', 'password_confirmation' => 'a-long-pass-9'])->assertStatus(404);
        $this->post('/crm/partner/'.$k.'/login', ['password' => 'a-long-pass-9'])->assertStatus(404);
        $this->get('/crm/partner/'.$k.'/home')->assertNotFound();
        $this->post('/crm/partner/'.$k.'/deals', ['prospect' => 'X', 'phone' => '01711000113'])->assertStatus(404);
        $this->post('/crm/partner/'.$k.'/logout')->assertStatus(404);
        // LandingPageDoor — অচেনা ঠিকানায় দেখা আর জমা দুটোতেই 404, কোনো লিড বসে না (বন্ধ পাতা: APageThatBringsLeadsTest)
        $leads = \Illuminate\Support\Facades\DB::table('sal_leads')->count();
        $this->get('/crm/p/no-such-page-zz9z9z')->assertNotFound();
        $this->post('/crm/p/no-such-page-zz9z9z', ['name' => 'X', 'phone' => '01711000114'])->assertStatus(404);
        $this->assertSame($leads, \Illuminate\Support\Facades\DB::table('sal_leads')->count());
    }
}
