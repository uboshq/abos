<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\ShiftMovement;
use App\Modules\Sales\Services\CounterRefunds;
use App\Modules\Sales\Services\ShiftMovements;
use App\Modules\Sales\Services\ShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * কাউন্টারের শিফট — খোলা, বন্ধ, আর Z-রিপোর্ট।
 *
 * ── কেন কাউন্টারের অনুমতিতেই ─────────────────────────────────────────
 * যিনি বেচেন তিনিই শিফট খোলেন ও বন্ধ করেন। আলাদা অনুমতির পেছনে রাখলে
 * প্রতিদিন সকালে ক্যাশিয়ারকে মালিকের জন্য অপেক্ষা করতে হত, আর তার
 * ফল হত শিফট না খুলেই বেচা শুরু করা — অর্থাৎ পুরো ব্যবস্থাটা বাদ।
 */
class ShiftController extends Controller implements HasMiddleware
{
    public function __construct(private readonly ShiftService $shifts) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales.pos')];
    }

    /**
     * ⛔ পাতা ভাগ নেই, ইচ্ছাকৃত — দুইটা তালিকাই দিনে বাঁধা।
     *
     * `tills` হলো এখন খালি পড়ে থাকা ড্রয়ারগুলো — সংখ্যাটা কাউন্টারের
     * সংখ্যায় বাঁধা, আর কাউন্টার বসানো হয়, জমে না।
     *
     * `closed` হলো **আজ** বন্ধ হওয়া শিফট (`whereDate(opened_at, আজ)`)।
     * সারি বড়জোর ড্রয়ার × শিফট — কাল আবার শূন্য থেকে শুরু। ছয় মাস
     * পরেও এই পর্দায় সারির সংখ্যা আজকের সমান।
     *
     * কারণটা `EveryListScreenPaginatesTest`-এর ছাড়ের তালিকাতেও আছে।
     */
    public function index(Request $request): View
    {
        $mine = $this->shifts->openFor((int) $request->user()->id);

        return view('sales::shift.index', [
            'menu' => app(MenuBuilder::class)->forUser($request->user()),
            'shift' => $mine,
            'figures' => $mine === null ? null : $this->shifts->figures($mine),

            /*
             * বাছার তালিকায় কেবল সেই ড্রয়ারগুলো যেগুলোয় এখন কেউ বসেনি।
             *
             * দখলে থাকা ড্রয়ার তালিকায় রাখলে ক্যাশিয়ার ওটা বেছে
             * "খুলুন" চাপতেন, আর একটা ভুলের বার্তা পেতেন — অথচ
             * তালিকাটাই আগে থেকে জানত।
             */
            // ⭐ হেডারে বাছা শাখার টিল (৩০ সেপ্টেম্বর ২০২৬) — [[ViewedBranch]]
            'tills' => CashTill::query() /* ⭐ শাখার দেয়াল মডেলেই — বাছা শাখার আর শাখাহীন টিল (মালিক, ৬ অক্টোবর ২০২৬) */
                ->active()
                ->whereNotIn('id', CounterShift::query()->open()->pluck('cash_till_id'))
                ->orderBy('code')
                ->get(),

            // আজকের বন্ধ হওয়া শিফটগুলো — মালিকের চোখে দিনের ছবি; ⭐ যেকোনো দিনের আর এক কাউন্টারের (মালিক, ২১ ডিসেম্বর ২০২৬)
            'day' => $day = (preg_match('/^\d{4}-\d{2}-\d{2}$/', PhoneInput::text($request, 'day')) === 1 ? PhoneInput::text($request, 'day') : now()->toDateString()),
            'tillPick' => $tillPick = (ctype_digit(PhoneInput::text($request, 'till')) ? (int) $request->query('till') : null),
            // ⭐ যেকোনো দিনের বন্ধ শিফট, কাউন্টার ধরে — একই চাবি (`day`, `till`), এখন সব তালিকার মতো ডান পাশের প্যানেলে
            'filters' => Facets::panel([
                Facets::day('day', (string) __('sales::message.shift_day'), $day),
                Facets::pick('till', (string) __('sales::message.shift_till'), CashTill::query()->orderBy('code')->get()->mapWithKeys(fn (CashTill $t) => [$t->id => $t->name()])->all(), (string) __('sales::message.shift_all_tills')),
            ], $request),
            'closed' => CounterShift::query()
                ->whereDate('opened_at', $day)
                ->when($tillPick !== null, fn ($q) => $q->where('cash_till_id', $tillPick))
                ->where('status', CounterShift::CLOSED)
                ->with(['till', 'user'])
                ->orderByDesc('closed_at')
                ->get(),
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cash_till_id' => ['required', 'integer',
                Rule::exists((new CashTill)->getTable(), 'id')->where('company_id', CompanyContext::id())],
            'opening_counted' => ['required', 'numeric', 'min:0'],
            'narration' => ['nullable', 'string', 'max:500'],
        ]);

        $till = CashTill::query()->findOrFail($data['cash_till_id']);

        $this->shifts->open($till, (string) $data['opening_counted'], $data['narration'] ?? null);

        return redirect()
            ->route('sales.shift.index')
            ->with('saved', __('sales::message.shift_opened', ['till' => $till->name()]));
    }

    public function close(Request $request, CounterShift $shift): RedirectResponse
    {
        /*
         * নিজের শিফটই বন্ধ করা যায়।
         *
         * অন্যের ড্রয়ার বন্ধ করতে পারলে গোনা সংখ্যাটা এমন কেউ বসাতেন
         * যিনি টাকাটা গোনেনইনি, আর দায়টা কার তা আবার ঘোলা হয়ে যেত।
         */
        abort_unless((int) $shift->user_id === (int) $request->user()->id, 403);

        $data = $request->validate([
            'closing_counted' => ['required', 'numeric', 'min:0'],
            'narration' => ['nullable', 'string', 'max:500'],
        ]);

        $closed = $this->shifts->close($shift, (string) $data['closing_counted'], $data['narration'] ?? null);

        return redirect()
            ->route('sales.shift.show', ['shift' => $closed->id])
            ->with('saved', __('sales::message.shift_closed'));
    }

    /** Z-রিপোর্ট — বন্ধ হওয়া শিফটের হিসাব, ছাপার মতো করে। */
    public function show(Request $request, CounterShift $shift): View
    {
        /*
         * নিজের শিফট, নাহলে টিল দেখার অনুমতি।
         *
         * ক্যাশিয়ার নিজেরটা দেখবেন; মালিক বা হিসাবরক্ষক সবারটা। দুইটা
         * এক করলে হয় ক্যাশিয়ার নিজের হিসাবই দেখতে পেতেন না, নয়তো সবাই
         * সবার ড্রয়ারের ঘাটতি দেখত।
         */
        abort_unless(
            (int) $shift->user_id === (int) $request->user()->id
                || $request->user()->can('accounts.till.view'),
            403,
        );

        return view('sales::shift.show', [
            'menu' => app(MenuBuilder::class)->forUser($request->user()),
            'shift' => $shift->load(['till', 'user']),
            'figures' => $this->shifts->figures($shift),
            /*
             * ⭐ Z-এর পরে ব্যাংকে জমা (মালিকের ok ১০ ডিসেম্বর ২০২৬, নমুনা "Z-এর-পরে-ব্যাংকে-জমা", প্রস্তাব ক): গোনা / জমা / বাকি, জমার তালিকা,
             *   আর বোতাম কেবল এই শিফটের ক্যাশিয়ারের — নিয়ম [[ShiftMovements::bankDeposit()]]-এ (নিজের ড্রয়ার, বাকির বেশি নয়, স্লিপ, সাক্ষীর পিন)।
             * ⓘ খোলা শিফটে এই অংশ নেই — তখন জমা কাউন্টারের Alt+B পর্দায়।
             */
            'deposit' => $shift->isOpen() ? null : $this->depositPart($request, $shift),
            // ⭐ এই দিনের টাকা ফেরত — কে, কত, মালিক নিজে না অনুমতি নিয়ে (CO, ২১ ডিসেম্বর ২০২৬; [[CounterRefunds::onDay()]])
            'refundsToday' => app(CounterRefunds::class)->onDay(
                ($shift->opened_at ?? now())->toDateString(),
                $shift->branch_id !== null ? (int) $shift->branch_id : null,
            ),
        ]);
    }

    /**
     * @return array{counted: string, deposited: string, left: string, rows: Collection<int, ShiftMovement>, mine: bool,
     *               banks: Collection<int, Account>, witnesses: Collection<int, User>}
     */
    private function depositPart(Request $request, CounterShift $shift): array
    {
        $movements = app(ShiftMovements::class);
        $rows = ShiftMovement::query()->where('counter_shift_id', $shift->id)->where('kind', ShiftMovement::BANK_DEPOSIT)
            ->with(['toAccount', 'witness:id,name', 'voucher:id,document_no'])->orderBy('id')->get();
        $mine = (int) $shift->user_id === (int) $request->user()->id;

        return [
            'counted' => (string) ($shift->closing_counted ?? '0'),
            'deposited' => $rows->reduce(fn (string $sum, ShiftMovement $m): string => bcadd($sum, (string) $m->amount, 4), '0'),
            'left' => $movements->leftInDrawer($shift),
            'rows' => $rows,
            'mine' => $mine,
            // ⓘ তালিকা কেবল যিনি জমা দিতে পারেন তাঁর জন্য — অন্যদের পাতায় ফর্মই নেই
            'banks' => $mine ? $movements->accountsFor($shift, Account::BANK) : collect(),
            'witnesses' => $mine ? $movements->witnessesFor((int) $request->user()->id) : collect(),
        ];
    }
}
