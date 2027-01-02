<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Sales\Models\DepositClaim;
use App\Modules\Sales\Services\DepositClaimService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ডিপোর দিক — গ্রাহকদের তোলা দাবিগুলো।
 *
 * তালিকাটা ডিফল্টে কেবল অপেক্ষমাণ দেখায়, কারণ এই পাতাটার একটাই কাজ:
 * আজ কোন দাবিগুলো যাচাই করা বাকি। গৃহীত ও প্রত্যাখ্যাত দাবি ইতিহাস,
 * আর ইতিহাস রোজ চোখের সামনে থাকলে আজকের কাজটা হারিয়ে যায়।
 */
class DepositClaimController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(
        private readonly DepositClaimService $claims,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales.claim.view', only: ['index']),
            new Middleware('can:sales.claim.decide', only: ['accept', 'reject', 'verify']),
        ];
    }

    public function index(Request $request): View
    {
        $status = $request->query('status', DepositClaim::PENDING);

        $query = DepositClaim::query()->inViewedBranch()
            ->with(['customer.location.parent', 'customer.branch', 'bankAccount', 'decider', 'statementLine.bankAccount', 'collection', 'voucher'])
            // ⓘ "অপেক্ষমাণ" ট্যাব = সিদ্ধান্ত বাকি সব — যাচাই চলছে এমনগুলোও (টাকার পরিকল্পনা ১, ৭ অক্টোবর ২০২৬)
            ->when($status === DepositClaim::PENDING, fn ($q) => $q->open())
            ->when($status !== 'all' && $status !== DepositClaim::PENDING, fn ($q) => $q->where('status', $status))
            // ⭐ একটা জমার খবর একা — "একই স্লিপ আগে এসেছে"-র লিংক এখানে আনে (`?status=all&claim=১২`; ২০ নভেম্বর ২০২৬)। দেখার শাখা বহাল।
            ->when(is_string($request->query('claim')) && ctype_digit($request->query('claim')), fn ($q) => $q->whereKey((int) $request->query('claim')))
            /*
             * ⭐ খোঁজা — টুলবারের ঘরটা সত্যিই কাজ করে (১৯ সেপ্টেম্বর ২০২৬)।
             * ⓘ রেফারেন্স, নোট, আর গ্রাহকের নাম/কোড।
             */
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($q, $term) => $q->where(
                fn ($w) => $w->where('reference', 'like', "%{$term}%")
                    ->orWhere('note', 'like', "%{$term}%")
                    // ⭐ গ্রাহকের নিজের খোঁজার নিয়ম — নাম, মোবাইল, ঠিকানা, পয়েন্ট (মালিক, ২৩ নভেম্বর ২০২৬; [[PartySearch]])
                    ->orWhereHas('customer', fn ($c) => $c->search($term)),
            ))
            // ⭐ পুরো বারের সাজানো ([[ListSort]], ২৭ নভেম্বর ২০২৬) — প্রথমটা আগের ক্রম
            ->tap(fn ($q) => ListSort::apply($q, $request, ['newest' => ['claimed_on', 'desc'], 'oldest' => ['claimed_on', 'asc'], 'amount_high' => ['amount', 'desc'], 'amount_low' => ['amount', 'asc']]));

        // ⭐ সব তালিকার একই ছাঁকনি, ডান পাশের প্যানেলে (মালিকের অডিট, ২৫ নভেম্বর ২০২৬; [[Columns]])
        $filters = Columns::set([
            Columns::between(__('core.table.date'), 'claimed_on'),
            Columns::is('bank', __('sales::portal.bank_account'), 'bank_account_id', Account::query()->postable()
                ->whereIn('id', DepositClaim::query()->select('bank_account_id'))->get()->mapWithKeys(fn ($a) => [$a->id => $a->code.' — '.$a->name()])->all()),
        ]);
        $whole = clone $query;
        $base = fn () => clone $whole;
        $filters = $filters->plus(Standard::facets($base(), branch: 'branch_id', of: ['customer_id'], money: 'amount'));
        $filters->apply($query, $request);

        return view('sales::claim.index', [
            'filters' => Panel::of($filters, $base, $request),
            'menu' => $this->menu->forUser($request->user()),
            'claims' => (clone $query)->paginate(PerPage::of())->withQueryString(),
            // ⭐ যোগফলের পট্টি — গোটা ছাঁকনির দাবির অঙ্ক, পাতার নয় (মালিক, ৫ অক্টোবর ২০২৬)
            'grand' => $this->grandTotals($query, ['amount' => 't.amount']),
            'status' => $status,
            'pendingCount' => DepositClaim::query()->inViewedBranch()->open()->count(),
            // `money()` নিজেই দল ছাঁকে, তাই আলাদা `postable()` লাগে না
            // ⭐ অন্য শাখার টিলের খাত বাদ (৩০ সেপ্টেম্বর ২০২৬) — [[Account::scopeNotAnotherBranchsTill()]]
            'moneyAccounts' => Account::query()->notAnotherBranchsTill()
                ->money()->active()->orderBy('code')->get(),
        ]);
    }

    public function accept(Request $request, DepositClaim $claim): RedirectResponse
    {
        $data = $request->validate([
            // ⓘ ব্যাংকে মেলানো খবরে খাত ব্যাংকের সারি থেকে — তখন ঘরটা ফাঁকা আসে ([[DepositClaimService::accept()]])
            'account_id' => [Rule::requiredIf($claim->statement_line_id === null), 'nullable', 'integer',
                Rule::exists('accounts', 'id')->where('company_id', CompanyContext::id())],

            /*
             * অঙ্ক ও তারিখ সংশোধনযোগ্য।
             *
             * গ্রাহক ৫০,০০০ লিখেছেন, ব্যাংকে এসেছে ৪৯,৯৫০ (চার্জ কাটা)।
             * খাতায় বসবে যা সত্যিই এসেছে। দাবির সারিটা অক্ষত থাকে,
             * তাই তফাতটাও পরে দেখা যায়।
             */
            'amount' => ['nullable', 'numeric', 'gt:0'],
            // ⭐ ব্যাংক যা কেটে রেখেছে — নিজের খাতে, ডিলারের পাওনা কমে পুরো অঙ্কে (টাকার পরিকল্পনা ৫)
            'bank_charge' => ['nullable', 'numeric', 'min:0'],
            'trx_date' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        $claim = $this->claims->accept($claim, isset($data['account_id']) ? (int) $data['account_id'] : null, [
            'amount' => $data['amount'] ?? null,
            'bank_charge' => $data['bank_charge'] ?? null,
            'trx_date' => $data['trx_date'] ?? null,
        ]);

        // ⓘ আদায়ের ছক সই চাইলে খবর খোলা থাকে — "অনুমোদনের অপেক্ষায়", শেষ সইয়ে নিজে খাতায় ([[DepositClaimService::accept()]])
        return back()->with('status', __($claim->isAccepted() ? 'sales::portal.accepted' : 'sales::deposit.sent_for_approval'));
    }

    public function reject(Request $request, DepositClaim $claim): RedirectResponse
    {
        $data = $request->validate([
            'decision_reason' => ['required', 'string', 'max:500'],
        ]);

        $this->claims->reject($claim, $data['decision_reason']);

        return back()->with('status', __('sales::portal.rejected'));
    }

    /** ⭐ যাচাই শুরু — Submitted → Under Verification (টাকার পরিকল্পনা ১, ৭ অক্টোবর ২০২৬; [[DepositClaimService::startVerifying()]]) */
    public function verify(DepositClaim $claim): RedirectResponse
    {
        $this->claims->startVerifying($claim);

        return back()->with('status', __('sales::portal.verifying'));
    }
}
