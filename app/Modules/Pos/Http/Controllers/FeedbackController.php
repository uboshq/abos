<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Pos\Models\Feedback;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ গ্রাহকের মতামত — বিল নম্বর দিয়ে ১–৫ তারা আর একটা কথা লেখা, আর গড় তারা (মালিক, ১৭ ডিসেম্বর ২০২৬)।
 * ⓘ গ্রাহক বিলের সাথেই বাঁধা — বিলের গ্রাহক; বিল না দিলে নামহীন মতামত।
 */
final class FeedbackController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $rows = Feedback::query()->inViewedBranch()->with(['invoice:id,document_no', 'customer', 'creator:id,name'])
            ->latest('id')->paginate(\App\Core\Support\PerPage::of())->withQueryString();
        $base = Feedback::query()->inViewedBranch()->where('created_at', '>=', now()->subDays(30));

        return view('pos::feedback', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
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
