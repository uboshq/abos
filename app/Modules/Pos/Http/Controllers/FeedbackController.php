<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Pos\Models\Feedback;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ গ্রাহকের মতামত — বিল নম্বর দিয়ে ১–৫ তারা আর একটা কথা লেখা, আর গড় তারা (মালিক, ১৭ ডিসেম্বর ২০২৬)।
 * ⭐ ২০ ডিসেম্বর ২০২৬ (CO): তালিকা নিয়মের ছাঁচে — তারার ছাঁকনি (ভালো/মাঝারি/খারাপ), কথা আছে কি না, খোঁজা (বিল, কথা, গ্রাহক),
 *   সাজানো, প্রতি সারিতে ⋮ (বিল, গ্রাহক, ইতিহাস)।
 * ⓘ গ্রাহক বিলের সাথেই বাঁধা — বিলের গ্রাহক; বিল না দিলে নামহীন মতামত।
 */
final class FeedbackController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = fn () => Feedback::query()->inViewedBranch()->with(['invoice:id,document_no', 'customer', 'creator:id,name'])
            ->when($q !== '', function (Builder $w) use ($q): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $w->where(fn (Builder $any) => $any->where('comment', 'like', $like)
                    ->orWhereHas('invoice', fn (Builder $i) => $i->where('document_no', 'like', $like))
                    ->orWhereHas('customer', fn (Builder $c) => $c->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like)->orWhere('phone', 'like', $like)));
            });

        $filters = Columns::set([
            (new ChoiceFacet('stars', __('pos::feedback.col.rating'), [
                'good' => ['label' => __('pos::feedback.band.good'), 'tone' => 'success', 'apply' => fn (Builder $w) => $w->where('rating', '>=', 4)],
                'middle' => ['label' => __('pos::feedback.band.middle'), 'tone' => 'warning', 'apply' => fn (Builder $w) => $w->where('rating', 3)],
                'bad' => ['label' => __('pos::feedback.band.bad'), 'tone' => 'danger', 'apply' => fn (Builder $w) => $w->where('rating', '<=', 2)],
            ]))->look('amber', '★'),
            (new ChoiceFacet('said', __('pos::feedback.col.comment'), [
                'with' => ['label' => __('pos::feedback.band.with_comment'), 'apply' => fn (Builder $w) => $w->whereNotNull('comment')->where('comment', '!=', '')],
                'without' => ['label' => __('pos::feedback.band.no_comment'), 'apply' => fn (Builder $w) => $w->where(fn (Builder $e) => $e->whereNull('comment')->orWhere('comment', ''))],
            ]))->look('teal', '●'),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', of: ['customer_id'], by: 'created_by'));
        $filters->apply($query, $request);
        ListSort::apply($query, $request, [
            'newest' => ['id', 'desc'],
            'oldest' => ['id', 'asc'],
            // ⓘ "অঙ্ক" = তারা
            'amount_high' => [['rating', 'desc'], ['id', 'desc']],
            'amount_low' => [['rating', 'asc'], ['id', 'desc']],
        ]);
        $rows = $query->paginate(PerPage::of())->withQueryString();
        $base = Feedback::query()->inViewedBranch()->where('created_at', '>=', now()->subDays(30));

        return view('pos::feedback', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => Panel::of($filters, $list, $request),
            // ⓘ abos-64 (fc20) — গড় তারা bcmath-এ, এক দশমিকে (float নয়)
            'average' => ($n = (clone $base)->count()) > 0 ? bcdiv((string) (clone $base)->sum('rating'), (string) $n, 1) : '0',
            'count' => (clone $base)->count(),
            'stars' => (clone $base)->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bill_no' => ['nullable', 'string', 'max:60'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $invoice = null;
        if (filled($data['bill_no'] ?? null)) {
            $invoice = SalesInvoice::query()->where('document_no', trim((string) $data['bill_no']))->first();
            if ($invoice === null) {
                throw ValidationException::withMessages(['bill_no' => __('pos::feedback.no_bill')]);
            }
            // ⛔ এক বিলে একটাই মতামত — দ্বিতীয়টা প্রথমটাকে ঢাকত আর গড় নম্বর ফোলাত (abos-64-এর টেস্ট, ১৮ ডিসেম্বর ২০২৬)
            if (Feedback::query()->where('invoice_id', $invoice->id)->exists()) {
                throw ValidationException::withMessages(['bill_no' => __('pos::feedback.already')]);
            }
        }

        Feedback::query()->create([
            'company_id' => CompanyContext::id(),
            'branch_id' => $invoice?->branch_id ?? CompanyContext::branchId(),
            'invoice_id' => $invoice?->id,
            'customer_id' => $invoice?->customer_id,
            'rating' => (int) $data['rating'],
            'comment' => $data['comment'] ?? null,
            'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('pos.feedback')->with('status', __('pos::feedback.saved'));
    }
}
