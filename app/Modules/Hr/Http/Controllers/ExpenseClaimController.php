<?php

declare(strict_types=1);

namespace App\Modules\Hr\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\Engines\Approval\PaperSigningFacts;
use App\Core\ListFilter\ListDates;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Hr\Models\ExpenseClaim;
use App\Modules\Hr\Services\ExpenseClaimService;
use App\Modules\Hr\Support\BranchReach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ খরচের দাবি আর অগ্রিম অনুরোধ — পর্দা আর ফোনের দরজা (মালিকের আদেশ, ৭ অক্টোবর ২০২৬; [[ExpenseClaimService]])।
 *
 * ⓘ নিজের দাবি `hr.claim.self`-এ; সবার দাবির তালিকা `hr.claim.view`-এ, নাগালের কর্মী ধরে ([[BranchReach]])। সই হয় সইয়ের
 * বাক্সে (ওয়েব আর ফোন দুটোতেই আগে থেকে আছে), আর টাকা দেন ক্যাশিয়ার ভাউচারের পর্দা থেকে।
 */
class ExpenseClaimController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(
        private readonly ExpenseClaimService $claims,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            // ⓘ তালিকা — নিজের দাবি; "সবার" ট্যাব নিজে `hr.claim.view` দেখে। একটা দাবির পাতা নীতি দেখে ([[ExpenseClaimPolicy]])
            new Middleware('can:hr.claim.self', only: ['index', 'create', 'store', 'apiIndex', 'apiStore', 'apiHeads']),
        ];
    }

    public function index(Request $request): View
    {
        $all = $request->query('tab') === 'all' && $request->user()->can('hr.claim.view');

        $query = ExpenseClaim::query()->with(['employee', 'expenseAccount'])
            // ⛔ সবার দাবির মোট এই কোম্পানির খাতার — নিজের দাবি যে কোম্পানিরই হোক
            ->when($all, fn ($q) => $q->where('company_id', CompanyContext::id()))
            ->when(
                $all,
                fn ($q) => app(BranchReach::class)->throughEmployee($q, $request->user()),
                fn ($q) => $q->where('requested_by', $request->user()->id),
            )
            ->when(in_array($request->query('status'), ExpenseClaim::STATES, true), fn ($q) => $q->where('status', $request->query('status')))
            ->when(is_string($request->query('q')) && trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('document_no', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'))
            // ⭐ খরচের তারিখ থেকে–পর্যন্ত (মালিক, ২১ ডিসেম্বর ২০২৬)
            ->tap(fn ($q) => ListDates::narrow($q, $request, 'spent_on'))
            ->orderBy('id', $request->query('sort') === 'oldest' ? 'asc' : 'desc')
            ->tap(Standard::on(branch: 'branch_id', of: ['employee_id'], money: 'amount'));

        $employee = $this->claims->employeeOf($request->user());

        return view('hr::claim.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $all ? 'all' : 'mine',
            // ⛔ মোট কেবল অনুমোদিত বা দেওয়া দাবির — অপেক্ষার বা প্রত্যাখ্যাত নয় (মালিক, ২৪ অক্টোবর ২০২৬)
            'grand' => $this->grandTotals($query, ['amount' => "CASE WHEN t.status IN ('".ExpenseClaim::APPROVED."', '".ExpenseClaim::PAID."') THEN t.amount ELSE 0 END"]),
            'claims' => $query->paginate(PerPage::of())->withQueryString(),
            'openAdvance' => $employee === null ? null : $this->claims->openAdvance($employee),
        ]);
    }

    public function create(Request $request): View
    {
        return view('hr::claim.create', [
            'menu' => $this->menu->forUser($request->user()),
            'heads' => $this->heads(),
            'employee' => $this->claims->employeeOf($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $claim = $this->claims->submit($request->user(), $this->validated($request), $request->file('receipt'));

        $redirect = redirect()->route('hr.claim.show', $claim)->with('saved', __('hr::claim.sent_'.$claim->status, ['no' => $claim->document_no]));

        // ⚠️ একই রসিদ/স্লিপ আগে অন্য কাগজে — দাবির পাতার সতর্কতার বাক্সে, লিংকসহ ([[ExpenseClaimService::seenBefore()]], ২০ নভেম্বর ২০২৬)
        $seen = $request->hasFile('receipt') ? $this->claims->seenBefore($claim) : null;

        return $seen === null ? $redirect : $redirect->with('warning', $seen['message'])->with('warning_link', $seen['url']);
    }

    public function show(Request $request, ExpenseClaim $claim): View
    {
        $this->authorize('view', $claim);

        $claim->load(['employee', 'expenseAccount', 'paymentVoucher', 'settleVoucher', 'requester']);

        return view('hr::claim.show', [
            'menu' => $this->menu->forUser($request->user()),
            'claim' => $claim,
            // ⓘ অগ্রিমের পাতায় — বাকি অগ্রিম নগদে ফেরতের ঘরের জন্য ([[ExpenseClaimService::takeBackAdvance()]])
            'openAdvance' => $claim->kind === ExpenseClaim::ADVANCE && $claim->employee !== null ? $this->claims->openAdvance($claim->employee) : null,
        ]);
    }

    /** ⭐ বাকি অগ্রিম নগদে ফেরত — খসড়া আদায় ভাউচার, ক্যাশিয়ার নিজের টিলে পাকা করেন (টাকার পরিকল্পনা দফা ১৩, ধাপ ৪) */
    public function takeBackAdvance(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        // ⛔ decimal:0,2 — "1e5"-এর মতো লেখা `numeric` পেরোয়, bcmath-এ ভেঙে ৫০০ (পুরো-ERP পুনঃঅডিট, ৯ অক্টোবর ২০২৬, HR ৪)
        $data = $request->validate(['amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999999999']]);

        $voucher = $this->claims->takeBackAdvance($claim, (string) $data['amount']);

        return redirect()->route('accounts.voucher.show', $voucher)
            ->with('saved', __('hr::claim.return_drafted', ['no' => $voucher->document_no]));
    }

    // ── ফোন ─────────────────────────────────────────────────────────────

    /** নিজের দাবিগুলো, সাথে খোলা অগ্রিম */
    public function apiIndex(Request $request): JsonResponse
    {
        $employee = $this->claims->employeeOf($request->user());

        $claims = ExpenseClaim::query()->with('expenseAccount')->where('requested_by', $request->user()->id)
            ->orderByDesc('id')->limit(50)->get();
        // ⭐ সইয়ের ধাপ — পাতায় এক ডাকে, সারি ধরে নয় ([[standingOf()]])
        $standing = $this->standingOf($claims);

        return response()->json([
            'open_advance' => $employee === null ? null : $this->claims->openAdvance($employee),
            'claims' => $claims->map(fn (ExpenseClaim $c) => $this->facts($c, $standing))->values(),
        ]);
    }

    /** খরচের খাতের তালিকা — দাবির ফর্মের জন্য */
    public function apiHeads(): JsonResponse
    {
        return response()->json(['heads' => $this->heads()->map(fn (Account $a) => [
            'id' => (int) $a->id, 'code' => (string) $a->code, 'name' => $a->name(),
        ])->values()]);
    }

    public function apiStore(Request $request): JsonResponse
    {
        $claim = $this->claims->submit($request->user(), $this->validated($request), $request->file('receipt'));

        $claim = $claim->fresh('expenseAccount');

        /*
         * ⭐ ফোনেও একই সতর্কতা — জমার খবরের উত্তরের একই চাবি `seen_before` ([[DepositRequestController::apiStore()]]); পুরনো অ্যাপ না
         *   চিনলে উপেক্ষা করে। ⛔ সতর্কতা — দাবি জমা, ২০১ (২০ নভেম্বর ২০২৬)।
         */
        $seen = $request->hasFile('receipt') ? $this->claims->seenBefore($claim) : null;

        return response()->json($this->facts($claim, $this->standingOf(collect([$claim]))) + ['seen_before' => $seen === null ? null : [
            'paper' => $seen['paper'],
            'date' => $seen['date'],
            'url' => $seen['url'],
            'message' => $seen['message'],
        ]], 201);
    }

    public function apiShow(Request $request, ExpenseClaim $claim): JsonResponse
    {
        $this->authorize('view', $claim);

        $claim->load('expenseAccount');

        return response()->json($this->facts($claim, $this->standingOf(collect([$claim]))));
    }

    // ── ভিতরের ─────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'kind' => ['required', Rule::in(ExpenseClaim::KINDS)],
            // ⛔ decimal:0,2 — "1e5"-এর মতো লেখা `numeric` পেরোয়, bcmath-এ ভেঙে ৫০০; ওয়েব আর ফোন দুই দরজাই এখান দিয়ে (HR ৪)
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999999999'],
            'expense_account_id' => ['nullable', 'integer'],
            'spent_on' => ['nullable', 'date', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'],
            'receipt' => ['nullable', 'file'],
        ]);
    }

    /** @return Collection<int, Account> */
    private function heads()
    {
        return Account::query()->postable()->active()->where('type', Account::EXPENSE)->orderBy('code')->get();
    }

    /**
     * ⭐ সইয়ের অপেক্ষার দাবিগুলোর ধাপ — দাবি → "২-এর ১" (a6, ২০ অক্টোবর ২০২৬; [[PaperSigningFacts::standing()]])।
     *
     * ⓘ কেবল `submitted` দাবি সইয়ের অপেক্ষায় থাকে; অনুমোদিত, দেওয়া বা ফেরানো দাবির কোনো ধাপ নেই।
     *
     * @param  Collection<int, ExpenseClaim>  $claims
     * @return array<int, array{level: int, levels: int}>
     */
    private function standingOf(Collection $claims): array
    {
        $waiting = $claims->filter(fn (ExpenseClaim $c) => $c->status === ExpenseClaim::SUBMITTED)
            ->map(fn (ExpenseClaim $c) => (int) $c->id)->values()->all();

        return app(PaperSigningFacts::class)->standing(ExpenseClaim::class, $waiting, ExpenseClaimService::MODULE);
    }

    /**
     * ফোনের আকার — একই সব জায়গায়।
     *
     * ⭐ চিপের কথা (a6, ২০ অক্টোবর ২০২৬): `approval_level` / `approval_levels` — সইয়ের অপেক্ষায় (`submitted`) কোন ধাপে, কয় ধাপের
     * মধ্যে; নইলে দুটোই null। ⓘ `posting_failed` / `post_problem` ভাউচারের ফোন-সারির একই আকারে, কিন্তু দাবিতে সবসময় false/null:
     * দাবির শেষ সই নিজেই দাবিটাকে "অনুমোদিত" করে আর খসড়া ভাউচার বানায় ([[FinishTheClaimOnTheLastSignature]]) — পোস্ট বলে কোনো ধাপ
     * দাবির নেই, তাই "সই হয়েছে, পোস্ট হয়নি" তালিকাতেও দাবি আসে না ([[SignedButNotPosted]]: অবস্থা খসড়া নয়)। টাকা দেওয়ার
     * ভাউচারটা আটকালে সেটা ভাউচারের সারিতে দেখা যায়।
     *
     * @param  array<int, array{level: int, levels: int}>  $standing
     * @return array<string, mixed>
     */
    private function facts(ExpenseClaim $claim, array $standing = []): array
    {
        $waiting = $claim->status === ExpenseClaim::SUBMITTED;

        return [
            'id' => (string) $claim->public_id,
            'number' => (string) $claim->document_no,
            'kind' => (string) $claim->kind,
            'status' => (string) $claim->status,
            'status_label' => __('hr::claim.state_'.$claim->status),
            'approval_level' => $waiting ? ($standing[(int) $claim->id]['level'] ?? null) : null,
            'approval_levels' => $waiting ? ($standing[(int) $claim->id]['levels'] ?? null) : null,
            'posting_failed' => false,
            'post_problem' => null,
            'amount' => (string) $claim->amount,
            'from_advance' => (string) $claim->from_advance,
            'cash' => $claim->cashPart(),
            'head' => $claim->expenseAccount === null ? null : ['id' => (int) $claim->expenseAccount->id, 'name' => $claim->expenseAccount->name()],
            'spent_on' => $claim->spent_on?->toDateString(),
            'reason' => (string) $claim->reason,
            'submitted_at' => $claim->created_at?->toIso8601String(),
            'decided_at' => $claim->decided_at?->toIso8601String(),
            'paid_at' => $claim->paid_at?->toIso8601String(),
        ];
    }
}
