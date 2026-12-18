<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\PipelineFacts;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Sales\Models\Opportunity;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ পাইপলাইন পরিদর্শনের তথ্য — খোলা সুযোগ আর তাদের মূল্য ও শেষ-তারিখের বদল ([[PipelineFacts]], CRM চতুর্থ ফাঁক ২১)।
 *
 * ⓘ বদল আসে অডিটের ঘর-বদল থেকে (`audit_field_changes`) — আলাদা খাতা নয়, ইঞ্জিন একটাই। কেবল যে সুযোগ মানুষটি দেখেন।
 */
final class SalesPipelineFacts implements PipelineFacts
{
    private const FIELDS = ['estimated_value' => 'value', 'expected_close_date' => 'close_on'];

    public function __construct(private readonly OpportunityService $deals) {}

    public function openDeals(User $user, ?int $ownerId = null): array
    {
        return $this->deals->visibleTo($user)
            ->whereHas('stage', fn ($q) => $q->where('is_won', false)->where('is_lost', false))
            ->when($ownerId !== null, fn ($q) => $q->where('sal_opportunities.salesperson_user_id', $ownerId))
            ->with('salesperson:id,name')
            ->orderBy('sal_opportunities.expected_close_date')->orderBy('sal_opportunities.id')
            ->limit(self::MOST)
            ->get(['sal_opportunities.id', 'sal_opportunities.document_no', 'sal_opportunities.title', 'sal_opportunities.stage_id',
                'sal_opportunities.estimated_value', 'sal_opportunities.expected_close_date', 'sal_opportunities.salesperson_user_id'])
            ->map(fn (Opportunity $o) => [
                'id' => (int) $o->id,
                'document_no' => (string) $o->document_no,
                'title' => (string) $o->title,
                'stage_id' => $o->stage_id !== null ? (int) $o->stage_id : null,
                'value' => (string) ($o->getRawOriginal('estimated_value') ?? '0'),
                'close_on' => $o->expected_close_date !== null ? substr((string) $o->getRawOriginal('expected_close_date'), 0, 10) : null,
                'owner_id' => $o->salesperson_user_id !== null ? (int) $o->salesperson_user_id : null,
                'owner' => $o->salesperson?->name,
            ])->values()->all();
    }

    public function changes(User $user, string $from, string $to, ?int $ownerId = null): array
    {
        $rows = DB::table('audit_field_changes as f')
            ->join('audit_trails as t', 't.id', '=', 'f.audit_trail_id')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->where('t.company_id', CompanyContext::id())
            ->where('t.auditable_type', Opportunity::class)
            ->whereIn('f.field', array_keys(self::FIELDS))
            ->whereBetween('t.created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->orderByDesc('t.created_at')->orderByDesc('f.id')
            ->limit(self::MOST)
            ->get(['t.auditable_id as id', 'f.field', 'f.old_value', 'f.new_value', 't.created_at as at', 'u.name as by']);
        if ($rows->isEmpty()) {
            return [];
        }

        /* ⛔ কেবল যে সুযোগ মানুষটি দেখেন — অডিটের সারি দেয়াল মানে না, তাই এখানে মেলানো */
        $seen = $this->deals->visibleTo($user)
            ->whereIn('sal_opportunities.id', $rows->pluck('id')->map(fn ($v) => (int) $v)->unique()->all())
            ->when($ownerId !== null, fn ($q) => $q->where('sal_opportunities.salesperson_user_id', $ownerId))
            ->get(['sal_opportunities.id', 'sal_opportunities.document_no', 'sal_opportunities.title'])
            ->keyBy('id');

        return $rows->filter(fn ($r) => $seen->has((int) $r->id))->map(fn ($r) => [
            'id' => (int) $r->id,
            'document_no' => (string) $seen[(int) $r->id]->document_no,
            'title' => (string) $seen[(int) $r->id]->title,
            'field' => self::FIELDS[$r->field],
            'old' => $this->clean($r->field, $r->old_value),
            'new' => $this->clean($r->field, $r->new_value),
            'at' => (string) $r->at,
            'by' => $r->by !== null ? (string) $r->by : null,
        ])->values()->all();
    }

    /** তারিখ কেবল দিন; ফাঁকা = null */
    private function clean(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $field === 'expected_close_date' ? substr((string) $value, 0, 10) : (string) $value;
    }
}
