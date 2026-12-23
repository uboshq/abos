<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\CreateMenu;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ মেনু ছাঁটাই (নিয়ম ক, ২২ ডিসেম্বর ২০২৬) — "ভিজিটিং কার্ড থেকে লিড" আর "একসাথে অনেক ডিভাইস" মেনু থেকে সরে "+"-এ গেল, কিন্তু
 *   "+"-এর সারি কেবল কিছু ধরনে: কার্ড ডিপো আর অনলাইন দোকানে, অনেক ডিভাইস কেবল সার্ভিস সেন্টারে। Managio-র "সব খোলা"
 *   কোম্পানি (দোকানের তালিকা) বা ABOS ডিপোতে সার্ভিস চালালে পাতা দুটোয় যাওয়ার কোনো পথ থাকত না (পর্যালোচনা)।
 *   ⭐ এখন নিজের তালিকায় বোতাম — লিডের তালিকায় কার্ড, জবের তালিকায় অনেক ডিভাইস — "+"-এর একই পাহারায় ([[CreateMenu::href()]])।
 */
final class ARowLeftOutOfThePlusStillHasItsListButtonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        // ⓘ সব-খোলা ধরন, Managio — "+" দোকানের তালিকা, তাতে কার্ড বা অনেক ডিভাইস নেই
        $company->forceFill(['business_kinds' => ['full']])->save();
        config(['abos.edition' => 'managio']);
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_plus_does_not_carry_them_here(): void
    {
        $ids = app(CreateMenu::class)->ids();

        $this->assertNotContains('crm_card', $ids, 'ⓘ পরীক্ষার শর্ত: এই ধরনের "+"-এ কার্ড নেই');
        $this->assertNotContains('repair_batch', $ids, 'ⓘ পরীক্ষার শর্ত: এই ধরনের "+"-এ অনেক ডিভাইস নেই');
    }

    public function test_the_lead_list_offers_the_business_card(): void
    {
        $href = app(CreateMenu::class)->href(auth()->user(), 'crm_card');
        $this->assertSame(route('crm.card.create'), $href);

        $this->get(route('sales.lead.index'))->assertOk()
            ->assertSee('data-lead-card-scan', false)
            ->assertSee('href="'.route('crm.card.create').'"', false);
    }

    public function test_the_job_list_offers_many_devices_at_once(): void
    {
        // ⓘ পরীক্ষার শর্ত: কোম্পানি সার্ভিস চালায় (ডকব্লকের "সার্ভিস চালালে") — `service.enabled` ডিফল্টে বন্ধ, আর ধরন জোর করে বসালে
        //   ধরনের setup চলে না; বন্ধ থাকলে জবের তালিকাটাই নেই (i24C, ২৪ ডিসেম্বর ২০২৬: href null ছিল এই কারণেই)
        app(SettingsService::class)->set('service.enabled', true);

        $this->assertSame(route('service.batch.create'), app(CreateMenu::class)->href(auth()->user(), 'repair_batch'));

        $this->get(route('service.job.index'))->assertOk()
            ->assertSee('data-job-batch-intake', false)
            ->assertSee('href="'.route('service.batch.create').'"', false);
    }

    public function test_a_depot_finds_the_endless_aisle_on_the_online_order_list(): void
    {
        // ⓘ ABOS-এর সব-খোলা কোম্পানি — "+" ডিপোর তালিকা (ধরন full, সংস্করণ abos), তাতে endless aisle নেই; অনলাইন অর্ডারের তালিকায় বোতাম
        config(['abos.edition' => 'abos']);
        $this->assertSame('depot', app(CreateMenu::class)->kind());
        $this->assertNotContains('endless_aisle', app(CreateMenu::class)->ids(), 'ⓘ পরীক্ষার শর্ত: ডিপোর "+"-এ নেই');

        $href = app(CreateMenu::class)->href(auth()->user(), 'endless_aisle');
        $this->assertSame(route('commerce.aisle.create'), $href);
        $this->get(route('commerce.order.index'))->assertOk()
            ->assertSee('data-order-endless-aisle', false)
            ->assertSee('href="'.route('commerce.aisle.create').'"', false);
    }

    public function test_no_button_for_one_who_may_not(): void
    {
        // ⓘ "+"-এর একই পাহারা — চাবি চাওয়া সারি অচেনা কারও জন্য নয়, আর অজানা সারির ঠিকানা নেই
        $this->assertNull(app(CreateMenu::class)->href(null, 'crm_card'));
        $this->assertNull(app(CreateMenu::class)->href(auth()->user(), 'no_such_row'));
    }
}
