<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\User;
use App\Modules\Crm\Models\DocView;
use App\Modules\Crm\Models\QuoteLink;
use App\Modules\Crm\Models\SharedDoc;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৭ (২০ ডিসেম্বর ২০২৬) — পাঠানো কাগজ কে কখন খুলল, কতক্ষণ দেখল (HubSpot Documents, Zoho)।
 *
 * - দুই ধরনের কাগজ: কোটেশনের অনলাইন লিংক ([[QuoteLinks]], আগে থেকেই আছে) আর বিক্রয়কর্মীর ভাগ করা PDF (এখানে)।
 * - প্রতিটি খোলা এক সারি; পাতা খোলা থাকলে ১৫ সেকেন্ডে একবার "এখনো দেখছি" — সময় জমে, এক দেখায় সর্বোচ্চ ৪ ঘণ্টা; IP কেবল sha256।
 * - খবর: যিনি পাঠিয়েছেন তাঁর ঘণ্টায় — একই কাগজে ঘণ্টায় একবার।
 * - PDF ভাগ: রেকর্ড দেখার দেয়ালের ভিতরে ([[SalesEmails::record()]]), ফাইল এক দরজায় ([[AttachmentEngine]], কেবল PDF, ২০ MB), লিংকের
 *   চাবি একবারই দেখানো, মেয়াদ ১–৯০ দিন, বাতিল করা যায়।
 */
final class DocViews
{
    public const MODULE = 'crm';

    public const ENTITY = 'crm_shared_doc';

    public const PDF = ['application/pdf' => ['pdf']];

    public const MAX_BYTES = 20 * 1024 * 1024;

    public const BEAT_SECONDS = 15;

    public const MAX_SECONDS = 4 * 3600;

    public function __construct(
        private readonly AttachmentEngine $files,
        private readonly NotificationService $notifications,
        private readonly SalesEmails $records,
    ) {}

    /** @return array{0: SharedDoc, 1: string} সারি আর আসল চাবি (একবারই) */
    public function share(User $user, string $type, int $id, string $title, UploadedFile $file, int $days = 30): array
    {
        $record = $this->records->record($user, $type, $id);
        $token = Str::random(40);

        return DB::transaction(function () use ($user, $record, $title, $file, $days, $token) {
            $doc = SharedDoc::create([
                'company_id' => CompanyContext::id(),
                'branch_id' => CompanyContext::branchId(),
                'title' => Str::limit(trim($title), 160, ''),
                'lead_id' => $record['lead_id'],
                'customer_id' => $record['customer_id'],
                'opportunity_id' => $record['opportunity_id'],
                'token_hash' => hash('sha256', $token),
                'expires_at' => CarbonImmutable::now()->addDays(max(1, min(90, $days))),
                'created_by' => $user->id,
            ]);
            $this->files->store($file, self::MODULE, self::ENTITY, (int) $doc->id, userId: $user->id, maxBytes: self::MAX_BYTES, only: self::PDF);

            return [$doc, $token];
        });
    }

    /** চালু কাগজ চাবি ধরে — কোম্পানির প্রসঙ্গ বসিয়ে; না থাকলে null */
    public function findDoc(string $token): ?SharedDoc
    {
        $doc = SharedDoc::query()->withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first();
        if ($doc === null || ! $doc->isLive()) {
            return null;
        }
        CompanyContext::set((int) $doc->company_id, $doc->branch_id === null ? null : (int) $doc->branch_id);

        return $doc;
    }

    public function fileOf(SharedDoc $doc): ?Attachment
    {
        return Attachment::query()->withoutGlobalScopes()->where('source_module', self::MODULE)->where('source_entity', self::ENTITY)
            ->where('source_entity_id', $doc->id)->orderByDesc('id')->first();
    }

    public function revoke(SharedDoc $doc): void
    {
        $doc->update(['revoked_at' => CarbonImmutable::now()]);
    }

    /** একটা খোলা — সারি, আর পাঠানো মানুষের ঘণ্টায় খবর (কাগজে ঘণ্টায় একবার) */
    public function viewed(QuoteLink|SharedDoc $paper, ?string $ip, ?string $agent, ?CarbonImmutable $now = null): DocView
    {
        $now ??= CarbonImmutable::now();
        $isQuote = $paper instanceof QuoteLink;

        $view = DocView::create([
            'company_id' => $paper->company_id,
            'quote_link_id' => $isQuote ? $paper->id : null,
            'shared_doc_id' => $isQuote ? null : $paper->id,
            'viewed_at' => $now,
            'ip_hash' => $ip !== null && $ip !== '' ? hash('sha256', $paper->company_id.'|'.$ip) : null,
            'agent' => $agent !== null ? Str::limit($agent, 120, '') : null,
        ]);

        $to = (int) ($paper->created_by ?? 0);
        if ($to > 0) {
            $what = $isQuote ? __('crm::doc.a_quote') : $paper->title;
            $this->notifications->send($to, 'crm.doc_viewed', __('crm::doc.viewed_title', ['what' => $what]), null,
                $isQuote ? route('sales.quotation.show', $paper->quotation_id) : $this->recordUrl($paper),
                evenToSelf: true,
                key: 'crm.doc_viewed:'.($isQuote ? 'q' : 'd').':'.$paper->id.':'.$now->format('Y-m-d-H'));
        }

        return $view;
    }

    /** "এখনো দেখছি" — ১০ সেকেন্ডের কম ফাঁকে এলে গোনা হয় না; এক দেখায় সর্বোচ্চ ৪ ঘণ্টা */
    public function beat(QuoteLink|SharedDoc $paper, string $viewPublicId, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        $column = $paper instanceof QuoteLink ? 'quote_link_id' : 'shared_doc_id';

        return DB::transaction(function () use ($paper, $viewPublicId, $now, $column) {
            $view = DocView::query()->withoutGlobalScopes()->where('public_id', $viewPublicId)->where($column, $paper->id)
                ->lockForUpdate()->first();
            if ($view === null || ($view->last_beat_at !== null && $view->last_beat_at->diffInSeconds($now) < 10)
                || $view->viewed_at->diffInHours($now) >= 4) {
                return false;
            }
            $view->seconds = min(self::MAX_SECONDS, (int) $view->seconds + self::BEAT_SECONDS);
            $view->last_beat_at = $now;
            $view->save();

            return true;
        });
    }

    /** @return array{views: int, seconds: int, last: ?CarbonImmutable} */
    public function summary(string $column, int $id): array
    {
        $row = DocView::query()->withoutGlobalScopes()->where($column, $id)
            ->selectRaw('COUNT(*) as v, COALESCE(SUM(seconds), 0) as s, MAX(viewed_at) as l')->first();

        return ['views' => (int) $row->v, 'seconds' => (int) $row->s, 'last' => $row->l ? CarbonImmutable::parse($row->l) : null];
    }

    /**
     * একটা কোটেশনের সব লিংক মিলিয়ে — কতবার খোলা, মোট কতক্ষণ, শেষ কবে।
     *
     * @return array{views: int, seconds: int, last: ?CarbonImmutable}
     */
    public function forQuotation(int $quotationId): array
    {
        $row = DocView::query()->withoutGlobalScopes()
            ->whereIn('quote_link_id', QuoteLink::query()->withoutGlobalScopes()->where('quotation_id', $quotationId)->select('id'))
            ->selectRaw('COUNT(*) as v, COALESCE(SUM(seconds), 0) as s, MAX(viewed_at) as l')->first();

        return ['views' => (int) $row->v, 'seconds' => (int) $row->s, 'last' => $row->l ? CarbonImmutable::parse($row->l) : null];
    }

    private function recordUrl(SharedDoc $doc): string
    {
        return match (true) {
            $doc->opportunity_id !== null => route('sales.opportunity.show', $doc->opportunity_id),
            $doc->customer_id !== null => route('customer.show', $doc->customer_id),
            $doc->lead_id !== null => route('sales.lead.show', $doc->lead_id),
            default => route('dashboard'),
        };
    }
}
