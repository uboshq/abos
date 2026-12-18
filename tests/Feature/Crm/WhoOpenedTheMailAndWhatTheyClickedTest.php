<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\CampaignClick;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Services\Campaigns;
use App\Modules\Crm\Services\CampaignTracking;
use App\Modules\Crm\Services\Segments;
use App\Modules\Customer\Models\Customer;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Services\FakeMailServer;
use App\Modules\Mail\Services\MailCustomerMailbox;
use App\Modules\Mail\Services\MailServer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * ⭐ মেইল-প্রচারণার খোলা আর ক্লিক ([[CampaignTracking]], [[MailCustomerMailbox::linked()]])।
 *
 * - মাপা চালু: মেইলে খোলার ছবি; লিংক ক্লিকযোগ্য, দেখানো লেখা আসল ঠিকানা, href ঘুরপথ; প্রতি মেইলের নিজের চাবি।
 * - ছবি খুললে খোলা গোনে (প্রথম সময় একবার); ক্লিকে আসল ঠিকানায় পাঠায়, খোলাও ধরে; অচেনা চাবি বা নম্বরে ৪০৪ — অন্য ঠিকানায় নয়।
 * - মাপা বন্ধ: মেইলে ছবিও নেই, ঘুরপথও নেই, চাবিও নেই।
 */
final class WhoOpenedTheMailAndWhatTheyClickedTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branchId;

    private User $owner;

    private FakeMailServer $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->fake = new FakeMailServer;
        $this->app->instance(MailServer::class, $this->fake);
        Sleep::fake();
    }

    /** @return list<Customer> দুজন এই শাখার, দুজনেরই মেইল আছে */
    private function two(): array
    {
        $all = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->take(2)->get();
        foreach ($all->values() as $i => $customer) {
            $customer->forceFill(['branch_id' => $this->branchId, 'email' => 'buyer'.($i + 1).'@example.com', 'is_active' => true])->saveQuietly();
        }

        return $all->values()->all();
    }

    private function campaign(array $people, string $body = "See https://shop.test/winter?a=1&b=2. Or https://shop.test/help", bool $track = true): \App\Modules\Crm\Models\Campaign
    {
        $segments = app(Segments::class);
        $picked = $segments->save($this->company->id, 'Mail people', 'static');
        $segments->add($picked, array_map(fn (Customer $c) => (int) $c->id, $people));

        return app(Campaigns::class)->draft($this->company->id, ['branch_id' => $this->branchId, 'segment_id' => $picked->id,
            'name' => 'Winter mail', 'road' => 'email', 'subject' => 'Winter deals', 'body' => $body, 'track' => $track], $this->owner->id);
    }

    private function autoBox(): MailAccount
    {
        $box = MailAccount::query()->create([
            'user_id' => null, 'kind' => MailAccount::SHARED, 'provider' => 'company', 'email' => 'offers@depot.test',
            'imap_host' => 'mail.depot.test', 'imap_port' => 993, 'imap_secure' => 'ssl',
            'smtp_host' => 'mail.depot.test', 'smtp_port' => 465, 'smtp_secure' => 'ssl',
            'secret' => 'x', 'status' => MailAccount::ACTIVE,
        ]);
        app(SettingsService::class)->set('mail.auto_from', $box->public_id);

        return $box;
    }

    private function sendTo(\App\Modules\Crm\Models\Campaign $campaign): void
    {
        $campaigns = app(Campaigns::class);
        $campaigns->submit($campaign, null, $this->owner->id);
        $campaigns->send($campaign->fresh());
    }

    public function test_the_mail_carries_a_picture_and_detours_while_showing_the_real_links(): void
    {
        $this->autoBox();
        [$one] = $this->two();
        $campaign = $this->campaign([$one]);
        $this->sendTo($campaign);

        $send = CampaignSend::query()->where('campaign_id', $campaign->id)->firstOrFail();
        $this->assertSame(40, strlen((string) $send->track_token));
        $html = $this->fake->sent[0]['html'];
        $this->assertStringContainsString(route('crm.track.open', $send->track_token), $html);
        $this->assertStringContainsString('<a href="'.e(route('crm.track.click', [$send->track_token, 0])).'">https://shop.test/winter?a=1&amp;b=2</a>.', $html);
        $this->assertStringContainsString('<a href="'.e(route('crm.track.click', [$send->track_token, 1])).'">https://shop.test/help</a>', $html);
    }

    public function test_opening_and_clicking_are_counted_and_the_click_goes_only_to_the_campaigns_own_link(): void
    {
        $this->autoBox();
        [$one, $two] = $this->two();
        $campaign = $this->campaign([$one, $two]);
        $this->sendTo($campaign);
        [$a, $b] = CampaignSend::query()->where('campaign_id', $campaign->id)->orderBy('id')->get()->all();

        $this->get(route('crm.track.open', $a->track_token))->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->get(route('crm.track.open', $a->track_token))->assertOk();
        $this->assertSame(2, (int) $a->fresh()->open_count);
        $this->assertNotNull($a->fresh()->opened_at);

        $this->get(route('crm.track.click', [$b->track_token, 0]))->assertRedirect('https://shop.test/winter?a=1&b=2');
        $this->assertSame(1, (int) $b->fresh()->click_count);
        $this->assertNotNull($b->fresh()->opened_at, 'ⓘ ক্লিক মানে খোলাও');
        $this->assertSame(1, CampaignClick::query()->where('send_id', $b->id)->count());

        $this->get(route('crm.track.click', [$b->track_token, 7]))->assertNotFound();
        $this->get(route('crm.track.click', [str_repeat('x', 40), 0]))->assertNotFound();
        // ⓘ ১৯ ডিসেম্বর — অচেনা চাবির খোলা-ছবি এখন টোকেন-দরজায় 404 (আগে খালি gif); কিছুই গোনা হয় না, আগের মতোই
        $this->get(route('crm.track.open', str_repeat('x', 40)))->assertNotFound();

        $stats = app(CampaignTracking::class)->stats($campaign);
        $this->assertSame([2, 2, 1, 100.0, 50.0], [$stats['sent'], $stats['opened'], $stats['clicked'], $stats['open_pct'], $stats['click_pct']]);
        $this->assertSame('https://shop.test/winter?a=1&b=2', $stats['by_link'][0]['url']);

        $this->get(route('crm.campaign.show', $campaign->id))->assertOk()->assertSee('100%');
    }

    public function test_with_counting_off_the_mail_has_no_picture_no_detour_and_no_key(): void
    {
        $this->autoBox();
        [$one] = $this->two();
        $campaign = $this->campaign([$one], 'See https://shop.test/x', false);
        $this->sendTo($campaign);

        $this->assertNull(CampaignSend::query()->where('campaign_id', $campaign->id)->value('track_token'));
        $html = $this->fake->sent[0]['html'];
        $this->assertStringNotContainsString('/crm/t/', $html);
        $this->assertStringContainsString('<a href="https://shop.test/x">https://shop.test/x</a>', $html);
    }

    public function test_the_link_maker_keeps_the_sentence_mark_outside_the_link(): void
    {
        $this->assertSame('Go <a href="https://a.test/p">https://a.test/p</a>).', MailCustomerMailbox::linked(e('Go https://a.test/p).'), []));
        $this->assertSame(['https://a.test/p'], CampaignTracking::links('Go https://a.test/p).'));
    }
}
