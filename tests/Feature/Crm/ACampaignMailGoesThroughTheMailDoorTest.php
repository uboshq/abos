<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Services\Campaigns;
use App\Modules\Crm\Services\Segments;
use App\Modules\Customer\Models\Customer;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Models\MailSend;
use App\Modules\Mail\Services\FakeMailServer;
use App\Modules\Mail\Services\MailOptOuts;
use App\Modules\Mail\Services\MailServer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ মেইলের প্রচারণা Mail মডিউলের দরজায় ([[Campaigns]] → [[CustomerMailbox]] → [[MailCustomerMailbox]])।
 *
 * ⓘ যা ধরে: Mail বন্ধ বা নিজে-পাঠানোর বাক্স ঠিক করা নেই — মেইলের প্রচারণা জমাই হয় না, আর অনুমোদিতটাও পাঠানো হয় না
 *   (আগে প্রতিজনের নামে মিথ্যা "queued" জমত, অথচ কোথাও যেত না); চালু থাকলে প্রতিজনকে একবার যায়, নিচে বন্ধের লিংক আর
 *   এক-ক্লিকে বন্ধের header, Mail-এর খাতায় "নিজে থেকে"; মেইলে যিনি প্রচারণা বন্ধ করেছেন তাঁকে যায় না ("unsubscribed")।
 */
final class ACampaignMailGoesThroughTheMailDoorTest extends TestCase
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

    private function campaign(array $people): \App\Modules\Crm\Models\Campaign
    {
        $segments = app(Segments::class);
        $picked = $segments->save($this->company->id, 'Mail people', 'static');
        $segments->add($picked, array_map(fn (Customer $c) => (int) $c->id, $people));

        return app(Campaigns::class)->draft($this->company->id, ['branch_id' => $this->branchId, 'segment_id' => $picked->id,
            'name' => 'Winter mail', 'road' => 'email', 'subject' => 'Winter deals', 'body' => 'Warm deals this week'], $this->owner->id);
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

    public function test_with_no_automatic_mailbox_an_email_campaign_is_not_even_submitted(): void
    {
        $campaign = $this->campaign($this->two());

        $this->expectException(InvalidArgumentException::class);
        app(Campaigns::class)->submit($campaign);
    }

    public function test_an_approved_email_campaign_does_not_go_once_mail_is_switched_off(): void
    {
        $this->autoBox();
        $campaigns = app(Campaigns::class);
        $campaign = $this->campaign($this->two());
        $campaigns->submit($campaign, null, $this->owner->id);
        $this->assertSame('approved', $campaign->fresh()->status, 'ⓘ সইয়ের ছক নেই — জমা দেওয়াই অনুমোদন');

        app(SettingsService::class)->set('mail.enabled', false);
        try {
            $campaigns->send($campaign);
            $this->fail('⛔ Mail বন্ধ, অথচ মেইলের প্রচারণা চলল।');
        } catch (LogicException) {
        }

        $this->assertSame(0, CampaignSend::query()->where('campaign_id', $campaign->id)->count(), '⛔ না-যাওয়া মেইলের সারি জমল।');
        $this->assertSame('approved', $campaign->fresh()->status);
        $this->assertSame([], $this->fake->sent);
    }

    public function test_each_person_gets_one_mail_with_the_stop_link_and_who_stopped_is_skipped(): void
    {
        $box = $this->autoBox();
        [$one, $two] = $this->two();
        app(MailOptOuts::class)->stop($this->company->id, 'buyer2@example.com', 'earlier', 'link');

        $campaigns = app(Campaigns::class);
        $campaign = $this->campaign([$one, $two]);
        $campaigns->submit($campaign, null, $this->owner->id);
        $this->assertSame('approved', $campaign->fresh()->status, 'ⓘ সইয়ের ছক নেই — জমা দেওয়াই অনুমোদন');
        $this->assertSame(2, $campaigns->send($campaign));

        $this->assertCount(1, $this->fake->sent, '⛔ বন্ধ করা ঠিকানায়ও প্রচারণার মেইল গেল, বা কেউ দুবার পেলেন।');
        $mail = $this->fake->sent[0];
        $this->assertSame(['buyer1@example.com'], $mail['to']);
        $this->assertSame('Winter deals', $mail['subject']);
        $this->assertStringContainsString('Warm deals this week', $mail['html']);
        $this->assertArrayHasKey('List-Unsubscribe', $mail['headers'], '⛔ প্রচারণার মেইলে বন্ধের header নেই।');
        $this->assertSame('List-Unsubscribe=One-Click', $mail['headers']['List-Unsubscribe-Post']);

        $results = $campaigns->results($campaign);
        $this->assertSame(1, $results['sent']);
        $this->assertSame(0, $results['queued'], '⛔ মেইলের সারি আবার মিথ্যা "queued"।');
        $this->assertSame(1, $results['unsubscribed']);
        $this->assertTrue(MailSend::query()->where('mail_account_id', $box->id)->where('to', 'buyer1@example.com')->where('auto', true)->exists(),
            '⛔ Mail-এর খাতায় পাঠানোটা নেই।');

        // ⓘ আবার চালালে কেউ দ্বিতীয়বার পান না
        $this->fake->sent = [];
        $campaign->refresh()->forceFill(['status' => 'approved'])->save(); // ⓘ আগে refresh — মেমরিতে আগেই 'approved', তাই save কিছুই লিখত না (rt21v2)
        $this->assertSame(0, $campaigns->send($campaign));
        $this->assertSame([], $this->fake->sent);
    }
}
