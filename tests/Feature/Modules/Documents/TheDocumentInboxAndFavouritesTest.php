<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Documents;

use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentFavourite;
use App\Modules\Documents\Models\DocumentGrant;
use App\Modules\Documents\Models\ExpiryNotice;
use App\Modules\Documents\Support\DocumentCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ডকুমেন্ট ইনবক্স আর প্রিয় ডকুমেন্ট — অষ্টম ধাপ (নমুনা, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - ★ দিলে প্রিয়-তালিকায় আসে, আবার চাপলে যায়; প্রত্যেকের নিজের তালিকা; যে কাগজ দেখা যায় না তাতে তারকা নয়,
 *   আর দেখার অনুমতি গেলে তালিকা থেকেও যায় (সারি থেকে গেলেও)।
 * - ইনবক্সে চার কাজ: অনুমোদন চাওয়া কেবল যাঁর পালা তাঁর কাছে; সিদ্ধান্ত অনুমোদন ইঞ্জিনের দরজায়, আর ফেরে ডকুমেন্ট ইনবক্সেই;
 *   "বদল চাই" মানে ফেরত (CHANGES_REQUESTED), বাতিল নয়; সিদ্ধান্তের পরে খবরটা "শেষ করা"-য়।
 * - শেয়ার করা কাগজ না খোলা পর্যন্ত অপেক্ষায়, খুললে "শেষ করা"; মেয়াদের খবর নবায়ন পর্যন্ত অপেক্ষায়।
 * - ⛔ ফেরার ঠিকানা (`back`) কেবল চেনা রুটের নাম — বাইরের ঠিকানা দিলে অনুমোদনের নিজের ইনবক্সে।
 */
final class TheDocumentInboxAndFavouritesTest extends TestCase
{
    use MakesDocuments;
    use RefreshDatabase;

    private const SIGNER = ['documents.view', 'approval.decide'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDocuments();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_star_puts_a_document_on_my_own_favourites_and_takes_it_off_again(): void
    {
        $document = $this->upload('Unilever price list');
        $other = $this->upload('Warehouse rent');

        $this->actingAs($this->owner)->post(route('documents.favourite.toggle', $document))->assertRedirect();
        $this->useCompany();

        $page = (string) $this->actingAs($this->owner)->get(route('documents.favourite'))->assertOk()->getContent();
        // ⓘ সারির লিংক ধরে — নামটা "প্রিয়তে রাখা হলো" বার্তাতেও থাকে, তাই নাম দেখে সারি প্রমাণ হয় না
        $this->assertStringContainsString('href="'.route('documents.show', $document).'"', $page, 'তারকা দেওয়া কাগজ প্রিয়-তালিকায় নেই।');
        $this->assertStringNotContainsString('Warehouse rent', $page, '⛔ তারকা না দেওয়া কাগজ প্রিয়-তালিকায়।');
        $this->assertStringContainsString('aria-pressed="true"', (string) $this->actingAs($this->owner)->get(route('documents.show', $document))->getContent(),
            'কাগজের পাতায় ★ চাপা দেখায় না।');

        // ⛔ প্রত্যেকের নিজের তালিকা
        $colleague = $this->person('star-colleague@abos.test', ['documents.view']);
        $this->assertStringNotContainsString('Unilever price list',
            (string) $this->actingAs($colleague)->get(route('documents.favourite'))->assertOk()->getContent(), '⛔ অন্যের প্রিয় আমার তালিকায়।');
        $this->useCompany();

        $this->actingAs($this->owner)->post(route('documents.favourite.toggle', $document))->assertRedirect();
        $this->useCompany();
        $this->assertSame(0, DocumentFavourite::query()->count(), 'আবার চাপলে তারকা উঠল না।');
        // ⓘ নাম নয়, সারির লিংক — "«…» প্রিয় থেকে সরানো হলো" বার্তায় নামটা থাকেই
        $this->assertStringNotContainsString('href="'.route('documents.show', $document).'"',
            (string) $this->actingAs($this->owner)->get(route('documents.favourite'))->getContent(), '⛔ তারকা তোলার পরেও সারি প্রিয়-তালিকায়।');
        unset($other);
    }

    public function test_a_document_you_cannot_see_takes_no_star_and_leaves_the_list_when_the_share_ends(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $secret = $this->upload('Board minutes', DocumentCatalog::CONFIDENTIAL);
        $guest = $this->person('star-guest@abos.test', ['documents.view']);

        $this->assertContains($this->actingAs($guest)->post(route('documents.favourite.toggle', $secret))->getStatusCode(), [403, 404],
            '⛔ না-দেখা কাগজে তারকা বসল।');
        $this->useCompany();

        $this->actingAs($this->owner)->post(route('documents.share.store', $secret), [
            'grantee_type' => DocumentGrant::USER, 'grantee_id' => $guest->id, 'expires_on' => '2026-12-03',
        ])->assertSessionHasNoErrors();
        $this->useCompany();

        $this->actingAs($guest)->post(route('documents.favourite.toggle', $secret))->assertRedirect();
        $this->useCompany();
        $this->assertStringContainsString('href="'.route('documents.show', $secret).'"', (string) $this->actingAs($guest)->get(route('documents.favourite'))->getContent(),
            'শেয়ার করা কাগজে তারকা দিয়েও প্রিয়-তালিকায় নেই।');
        $this->useCompany();

        Carbon::setTestNow('2026-12-04 09:00:00');
        $this->assertStringNotContainsString('href="'.route('documents.show', $secret).'"', (string) $this->actingAs($guest)->get(route('documents.favourite'))->assertOk()->getContent(),
            '⛔ শেয়ার শেষ, তবু প্রিয়-তালিকায় কাগজটা দেখা যায়।');
    }

    public function test_an_approval_waits_in_the_signers_inbox_and_the_decision_comes_back_here(): void
    {
        $signer = $this->oneLevelFlow();
        $document = $this->upload('Distributor agreement — Karim Traders');

        $this->actingAs($this->owner)->post(route('documents.submit', $document), ['note' => 'New credit limit'])->assertSessionHasNoErrors();
        $this->useCompany();
        $approval = Approval::query()->where('module', 'documents')->where('approvable_id', $document->id)->firstOrFail();

        $inbox = $this->actingAs($signer)->get(route('documents.inbox'))->assertOk();
        $html = (string) $inbox->getContent();
        $this->assertStringContainsString('Distributor agreement — Karim Traders', $html, 'অনুমোদন চাওয়া কাগজ সইকারীর ইনবক্সে নেই।');
        $this->assertStringContainsString('New credit limit', $html, 'অনুরোধের বার্তা ডানে নেই।');
        $this->assertSame(1, $inbox->viewData('counts')['approve']);
        $this->assertTrue($inbox->viewData('detail')['canDecide'], 'যাঁর পালা, তিনি সিদ্ধান্তের বোতাম পান না।');
        $this->useCompany();

        // ⛔ যাঁর পালা নয় তাঁর ইনবক্সে নেই
        $stranger = $this->person('inbox-stranger@abos.test', self::SIGNER);
        $this->assertSame(0, $this->actingAs($stranger)->get(route('documents.inbox'))->assertOk()->viewData('counts')['approve']);
        $this->useCompany();

        $this->actingAs($signer)->post(route('approval.inbox.approve', $approval->id), ['back' => 'documents.inbox', 'from' => 'tab=approve&evil=1'])
            ->assertRedirect(route('documents.inbox', ['tab' => 'approve']));
        $this->useCompany();

        $done = $this->actingAs($signer)->get(route('documents.inbox', ['tab' => 'done']))->assertOk();
        $this->assertSame(0, $done->viewData('counts')['approve'], 'সিদ্ধান্তের পরেও অনুমোদন অপেক্ষায়।');
        $this->assertStringContainsString('Distributor agreement — Karim Traders', (string) $done->getContent(), 'সিদ্ধান্ত দেওয়া কাগজ "শেষ করা"-য় নেই।');
    }

    public function test_asking_for_changes_from_the_inbox_returns_the_paper_and_does_not_reject_it(): void
    {
        $signer = $this->oneLevelFlow();
        $document = $this->upload('Fire safety report');

        $this->actingAs($this->owner)->post(route('documents.submit', $document))->assertSessionHasNoErrors();
        $this->useCompany();
        $approval = Approval::query()->where('module', 'documents')->where('approvable_id', $document->id)->firstOrFail();

        // ⓘ ইনবক্সের "বদল চাই" বোতাম যা পাঠায়: ফেরতের দরজা, কারণ "কাগজপত্র", মন্তব্য, আর ফেরার ঠিকানা
        $this->actingAs($signer)->post(route('approval.inbox.reject', $approval->id), [
            'remarks' => 'Page 2 is missing', 'reason_code' => 'document', 'back' => 'documents.inbox',
        ])->assertRedirect(route('documents.inbox'));
        $this->useCompany();

        $this->assertSame(DocumentCatalog::CHANGES_REQUESTED, $document->fresh()->status, '"বদল চাই" বাতিল হয়ে গেল।');
    }

    public function test_the_way_back_only_takes_a_known_inbox(): void
    {
        $signer = $this->oneLevelFlow();
        $document = $this->upload('House rules');
        $this->actingAs($this->owner)->post(route('documents.submit', $document))->assertSessionHasNoErrors();
        $this->useCompany();
        $approval = Approval::query()->where('module', 'documents')->where('approvable_id', $document->id)->firstOrFail();

        $to = $this->actingAs($signer)->post(route('approval.inbox.approve', $approval->id), ['back' => 'https://evil.example/'])->headers->get('Location');

        $this->assertStringStartsWith(route('approval.inbox.index'), (string) $to, '⛔ অচেনা ফেরার ঠিকানায় চলে গেল।');
    }

    public function test_a_share_waits_until_it_is_opened_and_an_expiry_notice_until_the_renewal(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $guest = $this->person('inbox-guest@abos.test', ['documents.view']);
        $shared = $this->upload('Vehicle fitness certificate');

        $this->actingAs($this->owner)->post(route('documents.share.store', $shared), [
            'grantee_type' => DocumentGrant::USER, 'grantee_id' => $guest->id,
        ])->assertSessionHasNoErrors();
        $this->useCompany();

        $inbox = $this->actingAs($guest)->get(route('documents.inbox'))->assertOk();
        $this->assertSame(1, $inbox->viewData('counts')['shared'], 'শেয়ার করা কাগজ ইনবক্সে নেই।');
        $this->useCompany();

        Carbon::setTestNow('2026-12-01 11:00:00');
        $this->actingAs($guest)->get(route('documents.show', $shared))->assertOk();
        $this->useCompany();
        $this->assertSame(0, $this->actingAs($guest)->get(route('documents.inbox'))->viewData('counts')['shared'], 'খোলার পরেও শেয়ার অপেক্ষায়।');
        $this->useCompany();

        // ⓘ মেয়াদের খবর — মালিকের কাছে পাঠানো; মেয়াদ বদলালে (নবায়ন) শেষ
        $licence = $this->upload('Trade licence 2026-27', extra: ['expiry_date' => '2026-12-31']);
        ExpiryNotice::query()->create(['document_id' => $licence->id, 'expiry_date' => '2026-12-31', 'threshold' => 30, 'sent_to' => $this->owner->id]);

        $this->assertSame(1, $this->actingAs($this->owner)->get(route('documents.inbox'))->assertOk()->viewData('counts')['expiry'], 'মেয়াদের খবর ইনবক্সে নেই।');
        $this->useCompany();

        Document::query()->withoutGlobalScopes()->whereKey($licence->id)->update(['expiry_date' => '2027-12-31']);
        $this->assertSame(0, $this->actingAs($this->owner)->get(route('documents.inbox'))->viewData('counts')['expiry'], 'নবায়নের পরেও মেয়াদের খবর অপেক্ষায়।');
    }

    private function oneLevelFlow(): User
    {
        $this->useCompany();

        $flow = ApprovalFlow::query()->create([
            'company_id' => $this->company->id, 'code' => 'DOCS', 'module' => 'documents', 'action' => 'document',
            'threshold_amount' => null, 'is_active' => true,
        ]);
        $signer = $this->person('inbox-signer@abos.test', self::SIGNER);
        $this->useCompany();

        ApprovalFlowStep::query()->create([
            'approval_flow_id' => $flow->id, 'level' => 1, 'step_name' => 'level 1',
            'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $signer->id,
        ]);

        return $signer;
    }
}
