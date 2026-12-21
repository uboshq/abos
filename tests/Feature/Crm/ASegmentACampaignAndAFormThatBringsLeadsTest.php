<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\ContactConsent;
use App\Modules\Crm\Models\WebFormEntry;
use App\Modules\Crm\Services\Campaigns;
use App\Modules\Crm\Services\ConsentRegister;
use App\Modules\Crm\Services\Segments;
use App\Modules\Crm\Services\WebForms;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentSource;
use App\Modules\Crm\Support\ConsentState;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ CRM ধাপ C5 (১৭ ডিসেম্বর ২০২৬): ভাগ, প্রচারণা (A/B, সম্মতি, প্রতি জনে একবার), ওয়েবসাইটের ফর্ম থেকে লিড।
 *
 * ⓘ নিয়মগুলো NEXUS-এর CrmSegments / CrmCampaigns / CrmWebForms থেকে — ABOS-এর নিজের মডেলে নতুন করে লেখা।
 */
final class ASegmentACampaignAndAFormThatBringsLeadsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branchId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 10:00:00'));
        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00:00'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return list<Customer> তিনজন এই শাখার: দুজনের ফোন আছে, একজনের নেই */
    private function three(): array
    {
        $all = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->take(3)->get();
        $this->assertCount(3, $all, 'the demo company has at least three customers');
        Customer::acrossDealers()->where('company_id', $this->company->id)->whereNotIn('id', $all->pluck('id'))->update(['phone' => null]);
        $phones = ['01711000001', '01711000002', null];
        foreach ($all->values() as $i => $customer) {
            $customer->forceFill(['branch_id' => $this->branchId, 'phone' => $phones[$i], 'customer_type' => 'retail'])->saveQuietly();
        }

        return $all->values()->all();
    }

    public function test_a_segment_takes_only_known_rules_and_counts_its_people(): void
    {
        [$a, $b, $c] = $this->three();
        $segments = app(Segments::class);
        $withPhone = $segments->save($this->company->id, 'Has a phone', 'dynamic', [['rule' => 'has_phone'], ['rule' => 'branch', 'value' => $this->branchId]]);
        $this->assertSame(2, $segments->count($withPhone));
        $this->assertSame(2, $withPhone->fresh()->last_count);

        $picked = $segments->save($this->company->id, 'Picked', 'static');
        $this->assertSame(2, $segments->add($picked, [$a->id, $c->id, $c->id]));
        $this->assertSame(2, $segments->count($picked));

        try {
            $segments->save($this->company->id, 'Everybody', 'dynamic', []);
            $this->fail('a dynamic segment with no rule would take everybody');
        } catch (InvalidArgumentException) {
        }
        $this->expectException(InvalidArgumentException::class);
        $segments->save($this->company->id, 'Raw', 'dynamic', [['rule' => 'DROP TABLE customers']]);
    }

    public function test_a_campaign_reaches_each_person_once_and_skips_who_said_no(): void
    {
        [$a, $b, $c] = $this->three();
        app(ConsentRegister::class)->record(ConsentChannel::SMS, ConsentState::OPT_OUT, ConsentSource::STOP_REPLY, $b);

        $segments = app(Segments::class);
        $everyone = $segments->save($this->company->id, 'The three', 'static');
        $segments->add($everyone, [$a->id, $b->id, $c->id]);
        $campaigns = app(Campaigns::class);
        $campaign = $campaigns->draft($this->company->id, ['branch_id' => $this->branchId, 'segment_id' => $everyone->id, 'name' => 'Winter offer', 'body' => 'Warm deals this week'], $this->owner->id);
        $this->assertSame('CMP-000001', $campaign->document_no);

        try {
            $campaigns->send($campaign);
            $this->fail('a draft is not sent');
        } catch (LogicException) {
        }

        $campaigns->submit($campaign, null, $this->owner->id);
        $this->assertSame(3, $campaign->planned);
        // ⓘ ১৭ ডিসেম্বর ২০২৬ থেকে অনুমোদন সইয়ে; এই কোম্পানিতে প্রচারণার ছক নেই — জমা দেওয়াই অনুমোদন, জমাদাতার নামে
        $this->assertSame('approved', $campaign->fresh()->status);
        $this->assertSame((int) $this->owner->id, (int) $campaign->fresh()->approved_by);
        $this->assertSame(3, $campaigns->send($campaign));

        $results = $campaigns->results($campaign);
        $this->assertSame(1, $results['queued']);
        $this->assertSame(1, $results['no_consent'], 'who said no is not written to — and the reason stays');
        $this->assertSame(1, $results['no_address']);
        $this->assertSame(1, SmsOutbox::query()->where('source', 'crm_campaign')->where('phone', '01711000001')->count());
        $this->assertSame('done', $campaign->fresh()->status);

        // আবার চালালে কাউকে দ্বিতীয়বার নয়
        $campaign->forceFill(['status' => 'sending'])->save();
        $this->assertSame(0, $campaigns->send($campaign->fresh()));
        $this->assertSame(3, CampaignSend::query()->where('campaign_id', $campaign->id)->count());
        $this->assertSame(1, SmsOutbox::query()->where('source', 'crm_campaign')->count());
    }

    public function test_two_texts_split_the_same_way_every_time(): void
    {
        $this->three();
        $segment = app(Segments::class)->save($this->company->id, 'Phones', 'dynamic', [['rule' => 'has_phone']]);
        $campaigns = app(Campaigns::class);

        try {
            $campaigns->draft($this->company->id, ['branch_id' => $this->branchId, 'segment_id' => $segment->id, 'name' => 'AB', 'body' => 'A', 'body_b' => 'B', 'ab_share' => 80]);
            $this->fail('B is at most half');
        } catch (InvalidArgumentException) {
        }

        $campaign = $campaigns->draft($this->company->id, ['branch_id' => $this->branchId, 'segment_id' => $segment->id, 'name' => 'AB', 'body' => 'Text A', 'body_b' => 'Text B', 'ab_share' => 50]);
        $campaigns->submit($campaign, null, $this->owner->id);
        $campaigns->send($campaign);

        foreach (CampaignSend::query()->where('campaign_id', $campaign->id)->where('status', 'queued')->get() as $send) {
            $expected = (crc32($campaign->id.'-'.$send->customer_id) % 100) < 50 ? 'b' : 'a';
            $this->assertSame($expected, $send->variant);
            $this->assertSame($expected === 'b' ? 'Text B' : 'Text A', SmsOutbox::query()->findOrFail($send->sms_outbox_id)->body);
        }
        $campaigns->pickWinner($campaign, 'b');
        $this->assertSame('b', $campaign->fresh()->ab_winner);
    }

    public function test_a_website_form_brings_one_lead_and_keeps_the_rest_on_the_books(): void
    {
        $forms = app(WebForms::class);
        $form = $forms->create($this->company->id, ['branch_id' => $this->branchId, 'name' => 'Contact us', 'owner_user_id' => $this->owner->id, 'consent_text' => 'Send me offers by SMS', 'per_hour_limit' => 2]); // ⓘ সীমার বেশি হলে তবেই limited — এই IP-র তৃতীয়টা (rt21v2: ৩-এ তৃতীয়টা সীমার ভেতরে)
        CompanyContext::clear();

        $first = $forms->submit($form->token, ['name' => 'Karim', 'phone' => '+8801811000999', 'message' => 'Need 20 fridges', 'consent' => 'on'], '203.0.113.7');
        $this->assertSame('lead', $first->status);
        $lead = Lead::query()->withoutGlobalScopes()->findOrFail($first->lead_id);
        $this->assertSame('web_form', $lead->source);
        $this->assertSame('01811000999', $lead->phone);
        $this->assertSame((int) $this->company->id, (int) $lead->company_id);
        $this->assertSame(1, ContactConsent::query()->withoutGlobalScopes()->where('phone', '01811000999')->where('state', ConsentState::OPT_IN)->count(), 'the ticked box is the proof');

        $again = $forms->submit($form->token, ['name' => 'Karim', 'phone' => '01811-000999'], '203.0.113.7');
        $this->assertSame('duplicate', $again->status);
        $this->assertSame($lead->id, (int) $again->lead_id);

        $this->assertSame('spam', $forms->submit($form->token, ['name' => 'Bot', 'phone' => '01900000000', 'website' => 'http://x'], '198.51.100.1')->status);
        $this->assertSame('limited', $forms->submit($form->token, ['name' => 'Fourth', 'phone' => '01900000001'], '203.0.113.7')->status);
        $this->assertSame('invalid', $forms->submit($form->token, ['name' => 'No way to reach'], '198.51.100.2')->status);

        $this->assertSame(1, Lead::query()->withoutGlobalScopes()->where('source', 'web_form')->count());
        $this->assertSame(5, WebFormEntry::query()->withoutGlobalScopes()->where('form_id', $form->id)->count());
        $this->assertNull(WebFormEntry::query()->withoutGlobalScopes()->where('form_id', $form->id)->whereNotNull('ip_hash')->where('ip_hash', '203.0.113.7')->first(), 'the address itself is never kept');

        $forms->close($form);
        $this->expectException(LogicException::class);
        $forms->submit($form->token, ['name' => 'Late', 'phone' => '01900000002']);
    }
}
