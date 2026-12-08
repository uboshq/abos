<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\AuditTrail;
use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\ExpiryNotice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ডকুমেন্ট ইনবক্স — আমার কাছে আসা চার রকম খবর এক জায়গায় (§২, §১০, §১১, §২৩; নমুনা, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 *   approve — কাগজের অনুমোদন আমার কাছে ([[DocumentWorkflow::ACTION]], অনুমোদন ইঞ্জিনের নিজের "আমার অপেক্ষায়")
 *   sign    — আমার সই চাওয়া ([[DocumentSignatures::ACTION]], একই ইঞ্জিন)
 *   shared  — কেউ আমাকে শেয়ার করেছেন; শেয়ারের পরে আমি না খোলা পর্যন্ত অপেক্ষায় (খোলা = অডিটে আমার দেখা)
 *   expiry  — মেয়াদের খবর আমার কাছে এসেছে ([[ExpiryNotice::sent_to]]); কাগজের মেয়াদ না বদলানো পর্যন্ত অপেক্ষায়
 *
 * ⛔ কোনো নতুন খাতা নয় — সবটা যা আছে তা থেকে পড়া: ইঞ্জিন, শেয়ারের অধিকার, অডিট, মেয়াদের নোটিশ।
 * ⛔ শেয়ার আর মেয়াদের কাগজ দেখার দেয়ালের ভিতর দিয়ে ([[DocumentFinder]]-এর একই গোড়া) — দেখার অনুমতি গেলে খবরও যায়।
 *    অনুমোদন আর সই ইঞ্জিন যাঁকে দিয়েছে তিনিই পান — অনুমোদনের সারির একই নিয়ম ([[DocumentWorkflowController::queue()]])।
 * ⓘ "শেষ করা" — গত ৩০ দিনে আমার সিদ্ধান্ত দেওয়া অনুমোদন/সই, খোলা শেয়ার, নবায়ন হওয়া মেয়াদ।
 *
 * ⓘ একটা খবরের ঘর: {key: string, kind: string, document: Document, approval: Approval|null, from: string|null, at: Carbon|null, due: Carbon|null, late: bool, note: string|null, done: bool}
 * @phpstan-type InboxItem array<string, mixed>
 */
final class DocumentInbox
{
    public const KINDS = ['approve', 'sign', 'shared', 'expiry'];

    public const DONE_DAYS = 30;

    public function __construct(
        private readonly ApprovalEngine $engine,
        private readonly DocumentAccess $access,
    ) {}

    /** @return Collection<int, InboxItem> */
    public function items(User $user): Collection
    {
        return collect($this->approvals($user))->concat($this->shares($user))->concat($this->expiries($user))->values();
    }

    /** @return list<InboxItem> */
    private function approvals(User $user): array
    {
        $pending = $this->engine->pendingQueryFor($user)->where('approvals.module', DocumentWorkflow::MODULE)
            ->whereIn('approvals.action', [DocumentWorkflow::ACTION, DocumentSignatures::ACTION])
            ->with('requester')->get();

        $decided = Approval::query()->where('approvals.module', DocumentWorkflow::MODULE)
            ->whereIn('approvals.action', [DocumentWorkflow::ACTION, DocumentSignatures::ACTION])
            ->whereHas('decisions', fn ($q) => $q->where('user_id', $user->getKey())
                ->where('decided_at', '>=', now()->subDays(self::DONE_DAYS)->toDateTimeString()))
            ->with('requester')->latest('id')->limit(100)->get();

        $all = $pending->concat($decided->reject(fn (Approval $a) => $pending->contains('id', $a->id)));
        $documents = Document::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->whereNull('deleted_at')->whereIn('id', $all->pluck('approvable_id'))
            ->with(['owner:id,name', 'currentVersion', 'department'])->get()->keyBy('id');
        $pendingIds = $pending->pluck('id')->flip();

        $out = [];
        foreach ($all as $approval) {
            $document = $documents->get((int) $approval->approvable_id);
            if ($document === null) {
                continue;
            }
            $due = self::date($approval->due_at);
            $out[] = [
                'key' => 'a'.$approval->id,
                'kind' => $approval->action === DocumentSignatures::ACTION ? 'sign' : 'approve',
                'document' => $document,
                'approval' => $approval,
                'from' => $approval->requesterName(),
                'at' => self::date($approval->requested_at),
                'due' => $due,
                'late' => $pendingIds->has($approval->id) && $due !== null && $due->isPast(),
                'note' => $approval->requested_reason,
                'done' => ! $pendingIds->has($approval->id),
            ];
        }

        return $out;
    }

    /** @return list<InboxItem> */
    private function shares(User $user): array
    {
        $shares = $this->access->sharesFor($user);
        if ($shares === []) {
            return [];
        }

        $documents = $this->visible($user)->whereIn('dms_documents.id', array_keys($shares))->get()->keyBy('id');
        $names = User::query()->whereIn('id', array_filter(array_column($shares, 'by')))->pluck('name', 'id');
        // ⓘ শেয়ারের পরে আমি খুলেছি কিনা — অডিটে আমার শেষ ছোঁয়া কাগজ ধরে, একবারে
        $touched = AuditTrail::query()->where('auditable_type', Document::class)->where('user_id', $user->getKey())
            ->whereIn('auditable_id', $documents->keys())
            ->selectRaw('auditable_id, MAX(created_at) AS last_at')->groupBy('auditable_id')->pluck('last_at', 'auditable_id');

        $out = [];
        foreach ($shares as $id => $share) {
            $document = $documents->get($id);
            if ($document === null) {
                continue;
            }
            $at = $share['at'] ? Carbon::parse($share['at']) : null;
            $seen = isset($touched[$id]) && ($at === null || Carbon::parse($touched[$id])->greaterThanOrEqualTo($at));
            if ($seen && $at !== null && $at->lt(now()->subDays(self::DONE_DAYS))) {
                continue;
            }
            $out[] = [
                'key' => 's'.$id,
                'kind' => 'shared',
                'document' => $document,
                'approval' => null,
                'from' => $share['by'] ? ($names[$share['by']] ?? null) : null,
                'at' => $at,
                'due' => null,
                'late' => false,
                'note' => null,
                'done' => $seen,
            ];
        }

        return $out;
    }

    /** @return list<InboxItem> */
    private function expiries(User $user): array
    {
        $notices = ExpiryNotice::query()->where('sent_to', $user->getKey())
            ->where('created_at', '>=', now()->subDays(120)->toDateTimeString())
            ->orderByDesc('id')->get()->unique('document_id');

        if ($notices->isEmpty()) {
            return [];
        }

        $documents = $this->visible($user)->whereIn('dms_documents.id', $notices->pluck('document_id'))->get()->keyBy('id');

        $out = [];
        foreach ($notices as $notice) {
            $document = $documents->get((int) $notice->document_id);
            if ($document === null) {
                continue;
            }
            // ⓘ মেয়াদ বদলে গেছে (নবায়ন) — খবরের কাজ শেষ
            $expires = self::date($document->expiry_date);
            $noticed = self::date($notice->expiry_date);
            $renewed = $expires === null || $noticed === null || ! $expires->isSameDay($noticed);
            $out[] = [
                'key' => 'e'.$notice->id,
                'kind' => 'expiry',
                'document' => $document,
                'approval' => null,
                'from' => null,
                'at' => self::date($notice->created_at),
                'due' => $expires,
                'late' => ! $renewed && $expires->isPast(),
                'note' => null,
                'done' => $renewed,
            ];
        }

        return $out;
    }

    /** তারিখের ঘর এক রকমে — মডেল যা-ই ফেরাক (Carbon, লেখা, বা খালি) */
    private static function date(mixed $value): ?Carbon
    {
        return $value instanceof \DateTimeInterface || (is_string($value) && $value !== '') ? Carbon::parse($value) : null;
    }

    /**
     * দেখার দেয়ালের ভিতরের, আর্কাইভ নয় এমন কাগজ — সেন্টারের একই গোড়া
     *
     * @return \Illuminate\Database\Eloquent\Builder<Document>
     */
    private function visible(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return Document::query()->inViewedBranch()->visibleTo($user)->notArchived()->with(['owner:id,name', 'currentVersion', 'department']);
    }
}
