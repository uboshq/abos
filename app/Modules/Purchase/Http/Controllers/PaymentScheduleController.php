<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\DateFormat;
use App\Core\Support\DocumentStatus;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\User;
use App\Modules\Purchase\Models\Payment;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Services\PaymentProposalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * পরিশোধের সময়সূচি — কোন সরবরাহকারীকে কবে কত দিতে হবে (অর্থের মানচিত্র §৬)।
 *
 * ── কেন ক্রয়ে, অর্থে নয় ──────────────────────────────────────────────
 * বিলের শেষ তারিখ (`due_on`) থাকে কেবল ক্রয়ের বিলে, আর অর্থ ক্রয়কে চেনে
 * না (`depends_on`: হিসাব আর মাস্টার ডেটা)। ⓘ মানচিত্রের লাইনটা যেকোনো
 * মডিউলের রুটে যেতে পারে — পাশের "দেনার তালিকা" আর "দেনার বয়স"ও অর্থের নয়।
 *
 * ── কী দেখায় ─────────────────────────────────────────────────────────
 * পাকা বিল, যার এখনো কিছু বাকি — শেষ তারিখ ধরে সাজানো, চার ভাগে:
 * মেয়াদ পেরোনো · ৭ দিনের মধ্যে · ৩০ দিনের মধ্যে · পরে। ⓘ শেষ তারিখ না
 * থাকলে বিলের তারিখটাই — নগদের বিল, সেদিনই দেওয়ার কথা ছিল।
 * প্রতিটা সারিতে "পরিশোধ" — পরিশোধের পর্দা ঐ বিলটা বাছা অবস্থায় খোলে।
 *
 * ── ⚠️ ছাঁকা, সাজানো আর যোগ — তিনটাই ডাটাবেজে ───────────────────────
 * প্রথম লেখায় পুরো টেবিল টেনে এনে PHP-তে ছাঁকা হচ্ছিল, আর
 * [[Tests\Feature\Architecture\EveryListScreenPaginatesTest]] ঠিকই ধরেছে:
 * ছয় মাস পরে পাতাটা খুলতে সময় লাগত, আর মেমরি শেষ হলে ৫০০ আসত।
 * ⓘ উপরের ভাগগুলোর সংখ্যা ও যোগফল আসে **আলাদা একটা সমষ্টি-প্রশ্ন থেকে**,
 * তালিকার সারি গুনে নয় — নাহলে পাতা ভাগ করার সাথে সাথে "মোট" হয়ে যেত
 * এই পাতার মোট, আর লেবেল বলত পুরোটার।
 */
class PaymentScheduleController extends Controller implements HasMiddleware
{
    use GrandTotals;

    /** @var list<string> */
    public const TABS = ['all', 'overdue', 'week', 'month', 'later'];

    /**
     * এখনো বাকি — বিলের মোট বাদ পাকা পরিশোধ।
     *
     * ⓘ শর্তগুলো [[PurchaseBill::scopeWithPaid()]]-এর হুবহু নকল, আর সেটা
     * ইচ্ছাকৃত ঝুঁকি: একটা বদলালে অন্যটাও বদলাতে হবে। ⚠️ বিকল্পটা ছিল
     * অ্যালিয়াসের উপর `HAVING`, আর `ONLY_FULL_GROUP_BY` চালু থাকলে সেটা
     * ভেঙে পড়ত।
     *
     * ⛔ আর অবস্থার তালিকাটা এখানে **হাতে লেখা** ছিল — ২১ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ `'confirmed', 'closed'` — অর্থাৎ *"কোন কাগজ হিসাবে গোনা হবে"*
     * প্রশ্নের উত্তরটা [[DocumentStatus::POSTED]]-এর বাইরে আরেকবার লেখা,
     * আর এবার SQL-এর ভিতরে, যেখানে কোনো পাহারা তাকাত না। ⚠️ কেউ
     * তালিকাটা বদলালে এই পর্দাটা নীরবে পুরনো নিয়মে চলত।
     *
     * ⭐ এখন ধ্রুবকটা থেকেই বোনা হয়, তাই দুই জায়গায় দুই উত্তর অসম্ভব।
     */
    private static function due(): string
    {
        $posted = implode(', ', array_map(
            fn (string $status) => "'".$status."'",
            DocumentStatus::POSTED,
        ));

        /*
         * ⭐ ভাউচারে দেওয়া টাকা আর পাকা ফেরতও বাদ — [[PurchaseBill::dueAmount()]]-এর হুবহু (৭ অক্টোবর ২০২৬)। ⛔ আগে কেবল
         * পরিশোধের কাগজ বাদ যেত: কাউন্টারে ভাউচারে পুরো শোধ বা পুরো ফেরত হওয়া বিলও "বাকি" তালিকায় থাকত — আর পরিশোধের
         * প্রস্তাবে ওঠার ঝুঁকি।
         */
        $voucherPosted = "'".DocumentStatus::CONFIRMED."'";

        return "(pur_bills.total - pur_bills.ait_amount - pur_bills.vds_amount - (
            select COALESCE(SUM(pl.amount), 0) from pur_payment_lines pl
            join pur_payments p on p.id = pl.payment_id
            where pl.purchase_bill_id = pur_bills.id and p.status in ({$posted})
        ) - (
            select COALESCE(SUM(v.amount), 0) from vouchers v
            where v.type = 'payment' and v.against_type = 'purchase_bill' and v.against_id = pur_bills.id and v.status = {$voucherPosted}
        ) - (
            select COALESCE(SUM(r.total), 0) from pur_returns r
            where r.purchase_bill_id = pur_bills.id and r.status in ({$posted})
        ))";
    }

    /** শেষ তারিখ — না থাকলে বিলের তারিখ */
    private const WHEN = 'COALESCE(pur_bills.due_on, pur_bills.trx_date)';

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:purchase.payment.view')];
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'all';
        $today = Carbon::today();

        $find = is_string($request->query('q')) ? trim(PhoneInput::text($request, 'q')) : '';
        $like = '%'.addcslashes($find, '%_\\').'%';

        $list = $this->outstanding($tab, $today)
            ->with('supplier')
            ->withPaid()
            // ⭐ পুরো বার — বিলের নম্বর বা সরবরাহকারী খোঁজা, শেষ দিনের পরিসর, সাজানো (মালিক, ২৪ নভেম্বর ২০২৬)
            ->when($find !== '', fn ($q) => $q->where(fn ($w) => $w->where('pur_bills.document_no', 'like', $like)
                ->orWhere('pur_bills.supplier_bill_no', 'like', $like)
                ->orWhereHas('supplier', fn ($s) => $s->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like)->orWhere('code', 'like', $like))))
            ->when(DateFormat::plainDay($request->query('from')), fn ($q, $d) => $q->whereRaw(self::WHEN.' >= ?', [$d]))
            ->when(DateFormat::plainDay($request->query('to')), fn ($q, $d) => $q->whereRaw(self::WHEN.' <= ?', [$d]))
            ->when($request->query('sort') === 'largest', fn ($q) => $q->orderByDesc('pur_bills.total'))
            ->orderByRaw(self::WHEN)
            ->orderBy('pur_bills.id')
            ->tap(Standard::on(branch: 'branch_id', of: ['supplier_id', 'warehouse_id'], by: 'created_by', money: 'total'));

        // ⭐ সর্বমোট — ট্যাবের সব পাতা মিলে, বিলের তালিকার হুবহু হিসাবে ([[GrandTotals]])
        $grand = $this->grandTotals($list, ['total' => 't.total', 'amount' => 'GREATEST(t.total - t.ait_amount - t.vds_amount - COALESCE(t.paid_total, 0) - COALESCE(t.voucher_paid_total, 0) - COALESCE(t.returned_total, 0), 0)']);
        $rows = $list->paginate(PerPage::of())->withQueryString();

        return view('purchase::payment-schedule.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'today' => $today,
            'buckets' => $this->buckets($today),
            'rows' => $rows,
            'grand' => $grand,
            // ⭐ পরিশোধের প্রস্তাব — কেবল যাঁর পরিশোধ লেখার চাবি আছে (টাকা আসা-যাওয়ার পরিকল্পনা, ধাপ খ ১১, ৭ অক্টোবর ২০২৬)
            'accounts' => $request->user()?->can('purchase.payment.create') ? PaymentController::moneyAccounts() : collect(),
        ]);
    }

    /**
     * ⭐ পরিশোধের প্রস্তাব — বাছা বিল আর অঙ্ক থেকে সরবরাহকারী প্রতি একটা খসড়া পরিশোধ ([[PaymentProposalService]])।
     * ⓘ খাতায় কিছু নয়; অনুমোদন আর টাকা দেওয়া আজকের পথে, পরিশোধের তালিকা থেকে।
     */
    public function propose(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('purchase.payment.create'), 403);

        $data = $request->validate([
            'picks' => ['required', 'array'],
            'picks.*' => ['nullable', 'numeric', 'min:0'],
            'account_id' => ['required', 'integer', Rule::in(PaymentController::moneyAccounts()->pluck('id')->all())],
            'trx_date' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        $made = app(PaymentProposalService::class)
            ->propose((array) $data['picks'], (int) $data['account_id'], $data['trx_date'] ?? null);

        return redirect()->route('purchase.payment_schedule.proposal', ['no' => (string) $made[0]->proposal_no])
            ->with('saved', __('purchase::schedule.proposed', [
                'count' => count($made),
                'numbers' => collect($made)->pluck('document_no')->implode(', '),
            ]));
    }

    /**
     * ⭐ প্রস্তাবের পাতা — কোন কোন খসড়া, কার অনুমোদন বাকি, কোনগুলো পরিশোধ হয়েছে (ধাপ খ ১১, ৭ অক্টোবর ২০২৬)।
     * ⓘ প্রস্তাব আলাদা টেবিলে নয় — তার পরিশোধগুলোই প্রস্তাব (`proposal_no`); না থাকলে ৪০৪।
     */
    public function proposal(Request $request, string $no): View
    {
        [$payments, $approvalOf, $mine] = $this->proposalFor($no, $request->user());

        return view('purchase::payment-schedule.proposal', [
            'menu' => $this->menu->forUser($request->user()),
            'no' => $no,
            'payments' => $payments,
            'approvalOf' => $approvalOf,
            'signAll' => $mine['ids'],
            'signAllTotal' => $mine['total'],
        ]);
    }

    /**
     * ⭐ ভা-২৩ — প্রস্তাবের সব সরবরাহকারীকে এক সইয়ে (মালিকের চেকলিস্ট, ২৪ অক্টোবর ২০২৬; SAP F110-এর পেমেন্ট-রান অনুমোদন)।
     *
     * ⛔ ইনবক্সের "একসাথে সই" টাকার কাগজ নেয় না (মালিক, ২৪ সেপ্টেম্বর ২০২৬: "টাকা নড়ার কাজে bulk নিষিদ্ধ" — চোখ না বুলিয়ে
     * অনেক টাকা) — সেটা বদলায়নি ([[BulkApproval]])। এই দরজা কেবল প্রস্তাবের পাতার: পাতাটাই প্রতিটা সরবরাহকারী, বিল আর
     * টাকা সারি ধরে দেখায়, আর সই সেই দেখা তালিকারই — পাঠানো তালিকা আর মোট এখনকার সাথে না মিললে কিছুই হয় না, "আবার দেখুন"।
     * ⓘ প্রতিটা কাগজ ইঞ্জিনের নিজের সইয়ে যায় — পালা, টাকার সীমা, নিজের কাগজে নয় (ভা-১৪) — একক সইয়ের হুবহু নিয়ম, এক লেনদেনে।
     */
    public function signAll(Request $request, string $no): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
            'total' => ['required', 'string', 'max:30'],
        ]);

        [, $approvalOf, $mine] = $this->proposalFor($no, $request->user());
        $seen = array_map('intval', $data['ids']);
        sort($seen);
        $now = $mine['ids'];
        sort($now);

        if ($seen !== $now || bccomp((string) $data['total'], $mine['total'], 4) !== 0) {
            return back()->withErrors(['ids' => __('purchase::schedule.sign_all_changed')]);
        }

        $engine = app(ApprovalEngine::class);
        $byId = $approvalOf->filter()->keyBy('id');

        DB::transaction(function () use ($now, $byId, $engine, $request): void {
            foreach ($now as $id) {
                $engine->approve($byId[$id], $request->user(), __('purchase::schedule.sign_all_remark'));
            }
        });

        return back()->with('saved', __('purchase::schedule.sign_all_done', ['count' => count($now)]));
    }

    /**
     * প্রস্তাবের কাগজ, প্রতিটার শেষ অনুমোদন, আর এই মানুষের সইয়ের অপেক্ষায় যেগুলো (আইডি আর মোট)।
     *
     * @return array{0: Collection<int, Payment>, 1: Collection<int, ?Approval>, 2: array{ids: list<int>, total: string}}
     */
    private function proposalFor(string $no, User $user): array
    {
        $payments = Payment::query()->where('proposal_no', $no)
            ->with(['supplier', 'creator', 'lines.bill'])->orderBy('id')->get();

        abort_if($payments->isEmpty(), 404);

        $approvals = app(ApprovalEngine::class);
        $approvalOf = $payments->mapWithKeys(fn ($p) => [$p->id => $approvals->latestFor($p, 'payment')]);

        // ⓘ নতুন নিয়ম নেই — যে কাগজে এই মানুষ একা সই দিতে পারতেন, কেবল সেগুলো ([[ApprovalEngine::canDecide()]])
        $mine = $payments->filter(fn ($p) => ($a = $approvalOf[$p->id] ?? null) !== null
            && $a->status === Approval::PENDING && $approvals->canDecide($a, $user));

        return [$payments, $approvalOf, [
            'ids' => $mine->map(fn ($p) => (int) $approvalOf[$p->id]->id)->values()->all(),
            'total' => $mine->reduce(fn (string $sum, $p) => bcadd($sum, (string) $p->amount, 4), '0'),
        ]];
    }

    /**
     * পাকা, এখনো বাকি থাকা বিল — চাইলে একটা ভাগের।
     *
     * @return Builder<PurchaseBill>
     */
    private function outstanding(string $tab, Carbon $today): Builder
    {
        $query = PurchaseBill::query()
            ->where('status', DocumentStatus::CONFIRMED)
            ->whereRaw(self::due().' > 0');

        $when = self::WHEN;

        return match ($tab) {
            'overdue' => $query->whereRaw("{$when} < ?", [$today->toDateString()]),
            'week' => $query->whereRaw("{$when} between ? and ?",
                [$today->toDateString(), $today->copy()->addDays(7)->toDateString()]),
            'month' => $query->whereRaw("{$when} between ? and ?",
                [$today->copy()->addDays(8)->toDateString(), $today->copy()->addDays(30)->toDateString()]),
            'later' => $query->whereRaw("{$when} > ?", [$today->copy()->addDays(30)->toDateString()]),
            default => $query,
        };
    }

    /**
     * ভাগগুলোর সংখ্যা ও টাকা — একটাই প্রশ্নে, পুরো তালিকার উপর।
     *
     * @return array<string, array{count: int, amount: string}>
     */
    private function buckets(Carbon $today): array
    {
        $when = self::WHEN;
        $due = self::due();

        $row = $this->outstanding('all', $today)
            ->toBase()
            ->selectRaw("
                COUNT(*) as all_n, COALESCE(SUM({$due}), 0) as all_t,
                SUM({$when} < ?) as overdue_n, COALESCE(SUM(case when {$when} < ? then {$due} else 0 end), 0) as overdue_t,
                SUM({$when} between ? and ?) as week_n,
                COALESCE(SUM(case when {$when} between ? and ? then {$due} else 0 end), 0) as week_t,
                SUM({$when} between ? and ?) as month_n,
                COALESCE(SUM(case when {$when} between ? and ? then {$due} else 0 end), 0) as month_t,
                SUM({$when} > ?) as later_n, COALESCE(SUM(case when {$when} > ? then {$due} else 0 end), 0) as later_t
            ", $this->bounds($today))
            ->first();

        return collect(self::TABS)
            ->mapWithKeys(fn (string $tab) => [$tab => [
                'count' => (int) ($row?->{$tab.'_n'} ?? 0),
                'amount' => (string) ($row?->{$tab.'_t'} ?? '0'),
            ]])
            ->all();
    }

    /**
     * উপরের প্রশ্নের তারিখগুলো, ঠিক যে ক্রমে `?` বসেছে।
     *
     * @return list<string>
     */
    private function bounds(Carbon $today): array
    {
        $now = $today->toDateString();
        $week = $today->copy()->addDays(7)->toDateString();
        $weekEnd = $today->copy()->addDays(8)->toDateString();
        $month = $today->copy()->addDays(30)->toDateString();

        return [$now, $now, $now, $week, $now, $week, $weekEnd, $month, $weekEnd, $month, $month, $month];
    }
}
