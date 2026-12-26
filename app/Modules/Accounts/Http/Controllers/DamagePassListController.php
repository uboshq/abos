<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\DateRangeFacet;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PartyRegistry;
use App\Core\Support\DocumentStatus;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Modules\Accounts\Models\DamagePass;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * ⭐ ড্যামেজ পাসের তালিকা — সব DMP (মালিক, ২৫ ডিসেম্বর ২০২৬; [[DamagePassService]])।
 *
 * ⛔ মোট কেবল পোস্ট হওয়া তালিকার — খসড়া আর অনুমোদনের অপেক্ষা আলাদা লাইনে ([[TradeVoucherListController]]-এর ছাঁচ)।
 * ⓘ খোঁজা: নম্বর, পাস নম্বর, মাস, বর্ণনা, আর সারির পার্টি (নাম, কোড, মোবাইল)।
 */
final class DamagePassListController extends Controller implements HasMiddleware
{
    use GrandTotals;
    use SortsLists;

    public function __construct(
        private readonly PartyRegistry $parties,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:accounts.note.view')];
    }

    public function __invoke(Request $request): View
    {
        $base = fn () => $this->listed($request);
        $filters = $this->filters();
        $query = $base();
        $filters->apply($query, $request);

        $this->applySort($query, $request, [
            'latest' => fn ($q) => $q->orderByDesc('acc_damage_passes.trx_date')->orderByDesc('acc_damage_passes.id'),
            'oldest' => fn ($q) => $q->orderBy('acc_damage_passes.trx_date')->orderBy('acc_damage_passes.id'),
            'amount' => fn ($q) => $q->orderByDesc('acc_damage_passes.total')->orderByDesc('acc_damage_passes.id'),
            'month' => fn ($q) => $q->orderByDesc('acc_damage_passes.claim_month')->orderByDesc('acc_damage_passes.id'),
        ]);

        $totalled = (clone $query)->reorder();
        $posted = (clone $totalled)->whereIn('acc_damage_passes.status', DocumentStatus::POSTED);
        $drafts = (clone $totalled)->where('acc_damage_passes.status', DocumentStatus::DRAFT);
        $waiting = (clone $drafts)->whereExists($this->signing());
        $plain = (clone $drafts)->whereNotExists($this->signing());

        $grand = $this->grandTotals(clone $posted, ['total' => 't.total']);
        $rows = $query->paginate(PerPage::of())->withQueryString();
        $ids = collect($rows->items())->map(fn (DamagePass $p) => (int) $p->id)->all();

        return view('accounts::damage-pass.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'grand' => $grand,
            'totals' => [
                'rows' => (clone $totalled)->count(),
                'money' => (string) ($grand['total'] ?? '0'),
                'drafts' => ['count' => (clone $plain)->count(), 'money' => (string) (clone $plain)->sum('acc_damage_passes.total')],
                'waiting' => ['count' => (clone $waiting)->count(), 'money' => (string) (clone $waiting)->sum('acc_damage_passes.total')],
            ],
            'waitingIds' => $ids === [] ? []
                : (clone $waiting)->whereIn('acc_damage_passes.id', $ids)->pluck('acc_damage_passes.id')->map(fn ($id) => (int) $id)->all(),
            'filters' => Panel::of($filters, $base, $request),
            'sortOptions' => [
                'latest' => __('accounts::sort.latest'),
                'oldest' => __('accounts::sort.oldest'),
                'amount' => __('accounts::sort.amount'),
                'month' => __('accounts::damage_pass.sort_month'),
            ],
            'q' => $request->query('q'),
        ]);
    }

    /** @return Builder<DamagePass> */
    private function listed(Request $request): Builder
    {
        $term = trim(PhoneInput::text($request, 'q', ''));
        $customers = $term !== '' ? ($this->parties->matching($term, ['customer'])['customer'] ?? []) : [];

        return DamagePass::query()
            ->when($term !== '', fn ($q) => $q->where(function ($w) use ($term, $customers) {
                $w->where('acc_damage_passes.document_no', 'like', "%{$term}%")
                    ->orWhere('acc_damage_passes.pass_ref', 'like', "%{$term}%")
                    ->orWhere('acc_damage_passes.claim_month', 'like', "%{$term}%")
                    ->orWhere('acc_damage_passes.narration', 'like', "%{$term}%");

                if ($customers !== []) {
                    $w->orWhereExists(fn ($l) => $l->select(DB::raw(1))->from('acc_damage_pass_lines')
                        ->whereColumn('acc_damage_pass_lines.damage_pass_id', 'acc_damage_passes.id')
                        ->whereIn('acc_damage_pass_lines.customer_id', $customers));
                }
            }));
    }

    private function signing(): \Closure
    {
        $morph = (new DamagePass)->getMorphClass();

        return fn ($q) => $q->select(DB::raw(1))->from('approvals')
            ->where('approvals.approvable_type', $morph)
            ->whereColumn('approvals.approvable_id', 'acc_damage_passes.id')
            ->where('approvals.status', Approval::PENDING);
    }

    private function filters(): FilterSet
    {
        $stages = [
            'posted' => ['label' => __('accounts::note_list.stage_posted'), 'tone' => 'green',
                'apply' => fn (Builder $q) => $q->whereIn('acc_damage_passes.status', DocumentStatus::POSTED)],
            'waiting' => ['label' => __('accounts::note_list.stage_waiting'), 'tone' => 'amber',
                'apply' => fn (Builder $q) => $q->where('acc_damage_passes.status', DocumentStatus::DRAFT)->whereExists($this->signing())],
            'draft' => ['label' => __('accounts::note_list.stage_draft'), 'tone' => 'slate',
                'apply' => fn (Builder $q) => $q->where('acc_damage_passes.status', DocumentStatus::DRAFT)->whereNotExists($this->signing())],
            'cancelled' => ['label' => __('accounts::note_list.stage_cancelled'), 'tone' => 'red',
                'apply' => fn (Builder $q) => $q->where('acc_damage_passes.status', DocumentStatus::CANCELLED)],
        ];

        return new FilterSet([
            (new ChoiceFacet('stage', __('accounts::note_list.filter_stage'), $stages))->look('blue', '●'),
            (new DateRangeFacet('date', __('accounts::note_list.filter_date'), function (Builder $q, ?string $from, ?string $to): void {
                if ($from !== null) {
                    $q->where('acc_damage_passes.trx_date', '>=', $from);
                }
                if ($to !== null) {
                    $q->where('acc_damage_passes.trx_date', '<=', $to);
                }
            }, fromKey: 'from', toKey: 'to'))->look('sky', '📅')->onTheBar(),
        ]);
    }
}
