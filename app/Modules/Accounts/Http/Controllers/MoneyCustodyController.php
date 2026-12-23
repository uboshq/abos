<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Http\Controllers;

use App\Core\Services\DataScope;
use App\Core\Services\LedgerBalances;
use App\Core\Services\MenuBuilder;
use App\Core\Support\Money;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\MoneyTransfer;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;

/**
 * টাকা ও হেফাজত — কোন টাকা কার কাছে আছে।
 *
 * ── কেন এই পর্দাটা লাগে ─────────────────────────────────────────────
 * ব্যবস্থায় টাকার সংখ্যা অনেক জায়গায় ছড়ানো: নগদ কাউন্টারের তালিকায়
 * এক রকম, হিসাবের ছকে আরেক রকম, ড্যাশবোর্ডে যোগফল। কিন্তু মালিকের
 * প্রশ্নটা এই তিনটার কোনোটাই নয় — প্রশ্নটা **"কার কাছে কত"**।
 *
 * ওই প্রশ্নের উত্তর আজ পর্যন্ত কোথাও এক পর্দায় ছিল না। কেউ চলে গেলে,
 * কাউকে ছাঁটাই করতে হলে, বা রাতে সিন্দুক মেলাতে গেলে হিসাবরক্ষককে
 * তিন-চার জায়গা ঘুরে কাগজে যোগ করতে হত।
 *
 * ── ছকটা Ava-র /money থেকে ─────────────────────────────────────────
 * একই মালিকের আরেক পণ্যে এই পর্দাটা আছে, আর তার কলামগুলো পরীক্ষিত:
 * কোড · নাম · ধরন · হেফাজতকারী · ব্যালেন্স · পথে · শিফট। উপরে
 * "আপনার গ্রহণের অপেক্ষায়" — কারণ হাতে হাতে দেওয়া টাকা কেউ না জানলে
 * সপ্তাহখানেক অগৃহীত পড়ে থাকে, আর তখন দুই ধাপের হস্তান্তর নিছক একটা
 * বাড়তি বোতাম।
 *
 * ── ABOS-এ যেটা আলাদা ───────────────────────────────────────────────
 * "পথে" এখানে একটা সারি, কেবল কলাম নয়। ABOS-এ পথের টাকার নিজের খাত
 * আছে (১১০৩), আর সেটাই একমাত্র টাকা যেটা **কারও হাতে নেই** — তাই সে
 * তালিকার শেষে নিজের সারিতে বসে, কারও নামের পাশে নয়।
 */
class MoneyCustodyController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        /*
         * নগদ কাউন্টার দেখার যে চাবি, এটারও সেই চাবি।
         *
         * এই পর্দা নতুন কোনো তথ্য দেয় না — যা যা আলাদা আলাদা পর্দায়
         * আছে সেগুলোই এক জায়গায় সাজায়। আলাদা অনুমতি রাখলে কেউ
         * টিলের তালিকা দেখতে পেতেন অথচ যোগফলটা নয়, যেটা অর্থহীন।
         */
        return [new Middleware('can:accounts.till.view')];
    }

    public function __invoke(Request $request): View
    {
        /*
         * ⭐ হেডারে বাছা শাখায় (৩০ সেপ্টেম্বর ২০২৬) — কোন টিল, অফিস-নগদ আর ব্যাংকের
         * জের, পথের টাকা, সব একই শাখায়। ⓘ টিলের জের পুরো ড্রয়ারের ([[CashTill::balance()]]
         * যাচাইয়ের উপকরণ, গোটা থাকে)।
         */
        $branch = ViewedBranch::one();

        $tills = CashTill::query() /* ⭐ শাখার দেয়াল মডেলেই — বাছা শাখার আর শাখাহীন টিল (মালিক, ৬ অক্টোবর ২০২৬) */
            ->with(['account', 'holder'])
            ->orderByDesc('is_primary')
            ->orderBy('code')
            ->get();

        /*
         * ⭐ নগদ খাত যেগুলোর কোনো কাউন্টার নেই — অফিসের সিন্দুক।
         *
         * ── মালিকের সংশোধন, ১৩ সেপ্টেম্বর ২০২৬ ────────────────────────
         * *"টিল তো POS-এর জন্য। অফিসে অ্যাকাউন্টসের ক্যাশ কীভাবে হবে?
         *   কাউন্টার আর ক্যাশ অ্যাকাউন্ট এক না।"*
         *
         * ⛔ এই পর্দাটা এতদিন **কেবল টিল** গুনত। তাই অফিসের সিন্দুকের
         * টাকা নগদ বইয়ে দেখাত, অথচ "কার কাছে কত" পর্দায় কোথাও থাকত
         * না — আর দিনশেষে মেলানোর সময় ওটাই সবচেয়ে দরকারি সারি।
         *
         * ⓘ যেগুলোর টিল আছে সেগুলো বাদ, নাহলে একই টাকা দুইবার দেখাত।
         */
        /*
         * ⚠️ বাদ দেওয়ার তালিকা **সব** টিলের — কেবল দেখানোগুলোর নয়। নাহলে অন্য
         * শাখার টিলের খাত এখানে "অফিসের সিন্দুক" হয়ে ফিরে আসত।
         */
        $tillAccounts = CashTill::query()->pluck('account_id')->filter()->all();

        $officeCash = Account::query()
            ->ofMoneyKind(Account::CASH)
            ->when($tillAccounts !== [], fn ($q) => $q->whereNotIn('id', $tillAccounts))
            ->with('keeper')
            ->orderBy('code')
            ->get();

        // ⛔ কেবল ব্যাংক — MFS নয়; `ofMoneyKind()` নিজেই দল ছাঁকে
        $banks = Account::query()
            ->ofMoneyKind(Account::BANK)
            ->orderBy('code')
            ->get();

        /*
         * পথে কার কাছে কত — দলিল থেকে, খাত থেকে নয়।
         *
         * খাতের ব্যালেন্স বলে মোট কত পথে আছে, কিন্তু "কে পাঠিয়েছেন,
         * কার কাছে যাচ্ছে" প্রশ্নের উত্তর কেবল দলিলেই আছে। আর ওই
         * প্রশ্নটাই এই পর্দার কারণ।
         */
        $onTheRoad = ViewedBranch::narrow(MoneyTransfer::query(), 'money_transfers.branch_id')
            ->with(['fromTill', 'toTill', 'toAccount', 'giver'])
            ->pending()
            ->orderBy('trx_date')
            ->get();

        $transit = StandardChart::find(StandardChart::CASH_IN_TRANSIT);
        $this->preloadBalances($tills, $officeCash, $banks, $transit);

        // ⓘ পথে থাকা টাকা — কাঁচা অঙ্কটা সর্বমোটে যায়, লেখা অঙ্কটা ফুটারের সারিতে
        $transitAmount = (string) ($transit?->balanceInView() ?? '0');

        /*
         * ⭐ খোঁজা আর প্যানেলের ছাঁকনি (ধরন, কার কাছে) — গোনা সারির উপর, তাই জেরের হিসাব অটুট (মালিক, ২৪ নভেম্বর ২০২৬: সব তালিকায় ছাঁকনি)।
         * ⓘ নিচের সর্বমোট পাতাই দেখানো সারি থেকে যোগ করে; পথের টাকার সারি ছাঁকনিতে ধরা পড়ে না — ওটা কারও কাছে নেই।
         */
        $all = $this->rows($tills, $officeCash, $banks, $branch);
        $q = mb_strtolower(trim(PhoneInput::text($request, 'q')));
        $text = fn (array $row, string $key): string => trim(strip_tags((string) ($row[$key] ?? '')));
        $choices = fn (string $key): array => collect($all)->map(fn (array $r) => $text($r, $key))->filter()->unique()->sort()->mapWithKeys(fn (string $v) => [$v => $v])->all();
        $rows = array_values(array_filter(is_array($all) ? $all : collect($all)->all(), fn (array $row): bool => ($q === '' || str_contains(mb_strtolower($text($row, 'code').' '.$text($row, 'name').' '.$text($row, 'holder')), $q))
            && (! filled($request->query('kind')) || $text($row, 'kind') === $request->query('kind'))
            && (! filled($request->query('holder')) || $text($row, 'holder') === $request->query('holder'))));

        return view('accounts::custody.index', [
            'menu' => $this->menu->forUser($request->user()),
            'kindChoices' => $choices('kind'),
            'holderChoices' => $choices('holder'),
            'rows' => $rows,
            'onTheRoad' => $onTheRoad,
            'transit' => Money::format($transitAmount),
            'transitAmount' => $transitAmount,

            /*
             * আমার গ্রহণের অপেক্ষায় — ইনবক্স।
             *
             * টিলের মালিক ধরে ছাঁকা: যে হস্তান্তরগুলো আমার টিলে আসছে
             * সেগুলোই আমার কাজ। ওপরে না দেখালে হাতে হাতে দেওয়া টাকা
             * দিনের পর দিন অগৃহীত পড়ে থাকে।
             */
            'waitingForMe' => $onTheRoad->filter(
                fn (MoneyTransfer $t) => $t->toTill?->holder_id === $request->user()?->id
            )->values(),
        ]);
    }

    /**
     * ⭐ সব সারির জের একবারে — প্রতি সারিতে একটা করে খাতা-পড়া নয় (ম্যাক, ১৯ নভেম্বর ২০২৬:
     * TheBillTagWroteThousandsAndTheCustodyPageReadTwiceTest — ১.৩.৪-এর দিন বন্ধের পপআপ প্রতিটা পাতায় খাতা পড়ে, তাই এই পাতার
     * সারি-প্রতি পড়া সীমা পেরোল)।
     *
     * ⓘ উত্তর হুবহু এক: [[LedgerBalances]] কেবল কাঁচা ডেবিট-ক্রেডিট তুলে রাখে, আর [[Account::balanceOn()]] সেটা পেলে নিজের
     * কোয়েরির বদলে সেটাই নেয়; চিহ্ন বসে আগের জায়গায়। টিলের জের গোটা ড্রয়ারের ([[CashTill::balance()]] — শাখা ছাড়া), সিন্দুক,
     * ব্যাংক আর পথের টাকা দেখার শাখায় ([[Account::balanceInView()]] — "সব শাখা" সীমাহীন, বা একটা শাখা বাছা থাকলে সেই শাখা)।
     * ⚠️ নাগালে-আটকানো কর্মীর "সব শাখা" [[DataScope::inView()]]-এর পথে যায়, আগের মতো সারি ধরে — তাঁর জন্য তোলা হয় না।
     *
     * @param  Collection<int, CashTill>  $tills
     * @param  Collection<int, Account>  $officeCash
     * @param  Collection<int, Account>  $banks
     */
    private function preloadBalances($tills, $officeCash, $banks, ?Account $transit): void
    {
        $balances = app(LedgerBalances::class);
        $tillAccounts = $tills->map(fn (CashTill $t) => $t->account?->id)->filter()->map(fn ($id) => (int) $id)->values()->all();
        $viewed = $officeCash->concat($banks)->push($transit)->filter()->map(fn (Account $a) => (int) $a->id)->values()->all();

        $scope = app(DataScope::class);
        $user = auth()->user();
        $ids = $scope->viewBranchIds($user);

        if ($ids === null) {
            // ⓘ সীমাহীন "সব শাখা" — টিল আর বাকি সারি একই শর্তে, তাই একটাই প্রশ্ন
            $balances->preload(array_values(array_unique([...$tillAccounts, ...$viewed])));

            return;
        }

        $balances->preload($tillAccounts);

        if ($scope->viewsOneBranch($user)) {
            $balances->preload($viewed, null, $ids[0] ?? null);
        }
    }

    /**
     * প্রতিটা টাকার জায়গা, এক ছকে।
     *
     * টিল ও ব্যাংক দুইটা আলাদা মডেল, কিন্তু পর্দায় প্রশ্নটা এক — তাই
     * এখানে একই আকারে আনা হয়। ভিউ-তে দুইটা লুপ লিখলে একটায় কলাম যোগ
     * করে অন্যটায় ভুলে যাওয়া নিশ্চিত।
     *
     * @param  Collection<int, CashTill>  $tills
     * @param  Collection<int, Account>  $banks
     * @return list<array<string, mixed>>
     */
    private function rows($tills, $officeCash, $banks, ?int $branch = null): array
    {
        $sentFrom = ViewedBranch::narrow(MoneyTransfer::query(), 'money_transfers.branch_id')
            ->pending()
            ->selectRaw('from_till_id, COALESCE(SUM(amount), 0) as total')
            ->groupBy('from_till_id')
            ->pluck('total', 'from_till_id');

        $rows = [];

        /*
         * ⛔ প্রতিটা সারির জের একবারই — পুনঃঅডিট, ৯ অক্টোবর ২০২৬ (হিসাব, ঠিক ৯)। ⚠️ আগে কাঁচা অঙ্ক আর লেখা অঙ্ক দুইবার আলাদা
         * করে খাতা পড়ত: প্রতিটা টিল, সিন্দুক আর ব্যাংকে দুইটা একই কোয়েরি।
         */
        foreach ($tills as $till) {
            $amount = (string) $till->balance();
            $rows[] = [
                'code' => $till->code,
                'name' => $till->name(),
                'kind' => __('accounts::custody.kind_till'),
                'holder' => $till->holder?->name,
                'amount' => $amount,
                'balance' => Money::format($amount),
                'sent' => Money::format((string) ($sentFrom[$till->id] ?? '0')),
                'url' => route('accounts.till.index'),
                'active' => $till->is_active,
                'primary' => $till->is_primary,
            ];
        }

        /*
         * অফিসের সিন্দুক — টিল নয়, কিন্তু হেফাজতের প্রশ্ন একই।
         *
         * ⚠️ নিয়ন্ত্রকের ঘর ফাঁকা হতে পারে কেবল পুরনো সারিতে (এই
         * নিয়মটা বসার আগে বানানো)। নতুন কোনো নগদ খাত নাম ছাড়া জন্মাতে
         * পারে না, আর ফাঁকা ঘরটা তাই একটা সতর্কতা — সত্য নয়।
         */
        foreach ($officeCash as $cash) {
            $amount = (string) $cash->balanceInView();
            $rows[] = [
                'code' => $cash->code,
                'name' => $cash->name(),
                'kind' => __('accounts::custody.kind_office_cash'),
                'holder' => $cash->keeper?->name,
                'amount' => $amount,
                'balance' => Money::format($amount),
                'sent' => Money::format('0'),
                'url' => route('accounts.coa.show', $cash),
                'active' => $cash->is_active,
                'primary' => false,
            ];
        }

        foreach ($banks as $bank) {
            $amount = (string) $bank->balanceInView();
            $rows[] = [
                'code' => $bank->code,
                'name' => $bank->label(),
                'kind' => __('accounts::custody.kind_bank'),

                /*
                 * ব্যাংকের কোনো হেফাজতকারী নেই, আর সেটা ফাঁক নয়।
                 *
                 * ব্যাংকের টাকা কারও ড্রয়ারে থাকে না; ওটা ব্যাংকের
                 * কাছে। খালি ঘরটা তাই সত্যি কথাই বলে — নিচের সতর্কতাটা
                 * কেবল নগদ কাউন্টারের জন্য।
                 */
                'holder' => null,
                'amount' => $amount,
                'balance' => Money::format($amount),
                'sent' => Money::format('0'),
                'url' => route('accounts.coa.index'),
                'active' => $bank->is_active,
                'primary' => false,
            ];
        }

        return $rows;
    }
}
