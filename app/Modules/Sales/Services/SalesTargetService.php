<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Services\DealerScope;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\User;
use App\Modules\Sales\Http\Requests\PlainNumber;
use App\Modules\Sales\Metrics\SalesMetrics;
use App\Modules\Sales\Models\SalesTarget;
use App\Modules\Sales\Reports\LineNetSale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * লক্ষ্যমাত্রা বসানো, আর অর্জনের সাথে মেলানো।
 *
 * ── অর্জন কোথা থেকে গোনা হয়, আর কেন ─────────────────────────────────
 * নিশ্চিত ও সম্পন্ন বিল, লেনদেনের তারিখ ধরে, আর **ভ্যাট বাদ দিয়ে** —
 * ভ্যাট সরকারের টাকা, কারও বিক্রয় নয়। ⭐ কে বিক্রি করলেন তা আসে বিলের
 * `sales_person_id` থেকে — নিশ্চিতের মুহূর্তে বসা দায়িত্বপ্রাপ্ত জন (মালিক,
 * ২৩ নভেম্বর ২০২৬)। ⛔ `created_by` কেবল কে কাগজটা লিখেছেন — বিক্রি নয়।
 *
 * ── কেন খসড়া বিল গোনা হয় না ────────────────────────────────────────
 * খসড়া মানে বিক্রিটা এখনো হয়নি — টাকা কেউ দেয়নি, খাতায় কিছু বসেনি।
 * গুনলে মাসের শেষ দিনে কয়েকটা খসড়া বিল লিখে টার্গেট পূরণ দেখানো যেত,
 * আর সেটাই সবচেয়ে সহজ ফাঁকি।
 */
final class SalesTargetService
{
    /**
     * একটা মাসের টার্গেটগুলো বসানো — একবারে সবার।
     *
     * ── কেন শূন্য মানে "টার্গেট নেই", "শূন্য টাকার টার্গেট" নয় ──────
     * পর্দায় প্রতিটা মানুষের একটা করে ঘর থাকে, আর বেশিরভাগ ঘর খালি
     * থাকে। খালি ঘরকে শূন্য টার্গেট ধরলে প্রত্যেকের অর্জন সাথে সাথেই
     * অসীম শতাংশ দেখাত।
     *
     * @param  array<int, string>  $amounts  user_id => টাকা
     */
    public function setForMonth(Carbon|string $month, array $amounts): int
    {
        $first = SalesTarget::monthOf($month);

        /*
         * ⛔ টার্গেট কেবল এই কোম্পানির কর্মীর — চূড়ান্ত অডিট ⚠️, ১ অক্টোবর ২০২৬।
         *
         * ⓘ ফর্মের চাবিটাই কর্মীর নম্বর (`amount[৪২]`), আর আগে কেউ দেখত না নম্বরটা কার: বানানো নম্বর বা অন্য
         * কোম্পানির লোকের নামে টার্গেট বসত, আর স্কোরবোর্ডে ভূতুড়ে সারি। ⭐ কেবল এই কোম্পানির সদস্য; নাহলে পুরো
         * ফর্ম ফেরে — আধা-বসানো মাস নয়।
         */
        $ids = array_map('intval', array_keys($amounts));
        $members = User::query()
            ->whereIn('id', $ids)
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (array_diff($ids, $members) !== []) {
            throw ValidationException::withMessages(['amount' => __('sales::validation.target_unknown_staff')]);
        }

        // ⛔ কেবল সাধারণ দশমিক — `1e5` is_numeric পাশ করে, অথচ bcmath ValueError ছোড়ে, ৫০০ (১৩ অক্টোবর ২০২৬, Sales লাইন-ধরা নিরীক্ষা)
        foreach ($amounts as $amount) {
            $amount = trim((string) $amount);

            if ($amount !== '' && ! PlainNumber::is($amount)) {
                throw ValidationException::withMessages(['amount' => __('sales::validation.not_a_number')]);
            }
        }

        return DB::transaction(function () use ($first, $amounts) {
            $saved = 0;

            foreach ($amounts as $userId => $amount) {
                $amount = trim((string) $amount);

                if ($amount === '' || bccomp($amount, '0', 4) <= 0) {
                    // খালি বা শূন্য মানে টার্গেট তুলে নেওয়া
                    // ⓘ টার্গেট কোম্পানি-মানুষ-মাসে একটাই (ইউনিক) — অন্য শাখায় বসানোটাও এটাই; দেয়ালে খুঁজলে মুছত না আর নতুন বসাতে ৫০০
                    SalesTarget::acrossBranches()
                        ->where('user_id', (int) $userId)
                        ->whereDate('month', $first)
                        ->delete();

                    continue;
                }

                SalesTarget::acrossBranches()->updateOrCreate(
                    [
                        'company_id' => CompanyContext::id(),
                        'user_id' => (int) $userId,
                        'month' => $first,
                    ],
                    [
                        'branch_id' => CompanyContext::branchId(),
                        'amount' => $amount,
                        'created_by' => auth()->id(),
                    ],
                );

                $saved++;
            }

            return $saved;
        });
    }

    /**
     * এক মাসের ছবি — কার টার্গেট কত, অর্জন কত, শতাংশ কত।
     *
     * ── কেন যাঁদের টার্গেট নেই তাঁরাও তালিকায় ───────────────────────
     * টার্গেট না বসানো মানে ওই মাসে তাঁর কাজ মাপা হচ্ছে না — কিন্তু
     * তিনি বিক্রি করেছেন কি না সেটা জানা দরকার। বাদ দিলে মালিক দেখতেন
     * না যে একজন সারা মাস বিক্রি করেছেন অথচ কেউ তাঁকে কোনো টার্গেটই
     * দেয়নি।
     *
     * @return list<array{user: User, target: ?string, achieved: string, percent: ?string}>
     */
    public function scoreboard(Carbon|string $month): array
    {
        $first = Carbon::parse(SalesTarget::monthOf($month));
        $last = $first->copy()->endOfMonth();

        // ⓘ টার্গেট কোম্পানি-মানুষ-মাসে একটাই — জনের সারিটা কোন শাখায় বসানো তা দেখার কথা নয়; সারির তালিকা ঠিক করে sellers()
        $targets = SalesTarget::acrossBranches()->forMonth($first)->get()->keyBy('user_id');
        $achieved = $this->achievedByUser($first, $last);

        $rows = [];

        foreach ($this->sellers() as $user) {
            $target = $targets->get($user->id)?->amount;
            $done = (string) ($achieved[$user->id] ?? '0');

            $rows[] = [
                'user' => $user,
                'target' => $target === null ? null : (string) $target,
                'achieved' => $done,
                'percent' => $this->percent($done, $target === null ? null : (string) $target),
            ];
        }

        return $rows;
    }

    /**
     * কার নামে কত বিক্রয় — এক কোয়েরিতে।
     *
     * ⭐ CRM ৪৫ — $branchIds দিলে কেবল সেই শাখার বিল আর ফেরত (শাখার দেয়াল); null = আগের মতো সব।
     *
     * @param  list<int>|null  $branchIds
     * @return array<int, string>
     */
    public function achievedByUser(Carbon $from, Carbon $to, ?array $branchIds = null): array
    {
        /*
         * `selectRaw` + `get`, `pluck(DB::raw(...))` নয়।
         *
         * pluck কাঁচা এক্সপ্রেশনকে কলামের **নাম** ধরে নেয়, তাই
         * "SUM(il.amount - il.tax)" খুঁজতে গিয়ে `$row->{'tax)'}` পড়ার
         * চেষ্টা করত আর পর্দাটা ৫০০ দিত। ভুলটা লিখতে সহজ, কারণ কোডটা
         * পড়তে ঠিকই লাগে।
         */
        $perLine = DB::table('sal_invoices as i')
            ->join('sal_invoice_lines as il', 'il.sales_invoice_id', '=', 'i.id')
            ->tap(fn ($q) => LineNetSale::joinBasis($q, (int) CompanyContext::id(), $from->toDateString(), $to->toDateString()))
            ->where('i.company_id', CompanyContext::id())
            ->whereNull('i.deleted_at')
            ->whereIn('i.status', DocumentStatus::POSTED)
            ->whereBetween('i.trx_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            /*
             * ⭐ কার বিক্রি — বিলে লেখা **দায়িত্বপ্রাপ্ত জন** (`i.sales_person_id`), বিল যিনি কেটেছেন (`created_by`) কখনো নন
             * (মালিক, ২৩ নভেম্বর ২০২৬)। ⓘ জনটা নিশ্চিত করার মুহূর্তে বিলে বসে ([[SalesResponsibility::forInvoice()]]) — তাই পরে
             * বাঁধন বদলালেও পুরনো বিল পুরনো জনেরই থাকে, আর দেয়াল চালু-বন্ধে উত্তর বদলায় না।
             * ⛔ আগে দেয়াল বন্ধ থাকলে `created_by` — বিল লেখা কম্পিউটার-অপারেটর বিক্রির কৃতিত্ব পেতেন। সেই পথ আর নেই।
             * ⛔ জন বসানো নেই (NULL) এমন বিল কারো ঘরে ওঠে না। ⓘ ভিতরে সারি-প্রতি বিক্রেতা, বাইরে যোগ — ONLY_FULL_GROUP_BY-তে নিরাপদ।
             */
            ->selectRaw('i.sales_person_id as seller_id')

            // ভ্যাট বাদ — ওটা সরকারের টাকা, কারও বিক্রয় নয়; ⛔ বিলের ছাড়ের ভাগও বাদ ([[LineNetSale]], ১৩ অক্টোবর ২০২৬, Sales লাইন-ধরা নিরীক্ষা)
            ->selectRaw(LineNetSale::sql().' as line_amount');

        /*
         * ⭐ অর্জন নিট বিক্রিতে — ভ্যাট বাদে **আর ফেরত বাদে** (IFRS 15; fe, ২০ অক্টোবর ২০২৬)। ফেরত **নিজের তারিখে**, নিজের
         * নিট অঙ্কে ([[SalesMetrics::returnNetSql()]] — ফেরতের `total − tax`, হোম আর ফোনের নিট বিক্রির একই সংজ্ঞা), আর
         * বিক্রির একই নিয়মে কার ঘরে: ফেরতে লেখা দায়িত্বপ্রাপ্ত জন (মালিক, ২৩ নভেম্বর ২০২৬)। ⓘ বিয়োগ হিসেবে একই যোগফলে, তাই
         * সারির যোগ = বিক্রি − ফেরত।
         */
        $perReturn = DB::table('sal_returns as r')
            ->where('r.company_id', CompanyContext::id())
            ->whereNull('r.deleted_at')
            ->whereIn('r.status', DocumentStatus::POSTED)
            ->whereBetween('r.trx_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('r.branch_id', $branchIds))
            // ⭐ ফেরতের নিজের দায়িত্বপ্রাপ্ত জন (`r.sales_person_id`, ফেরত নিশ্চিতের মুহূর্তে বসা; মালিক, ২৩ নভেম্বর ২০২৬) — বিলের বা ফেরতের লেখক নন
            ->selectRaw('r.sales_person_id as seller_id')
            ->selectRaw('0 - '.SalesMetrics::returnNetSql('r').' as line_amount');

        $rows = DB::query()->fromSub($perLine->unionAll($perReturn), 'x')
            ->whereNotNull('x.seller_id')
            ->groupBy('x.seller_id')
            ->selectRaw('x.seller_id, SUM(x.line_amount) as achieved')
            ->get();

        $byUser = [];

        foreach ($rows as $row) {
            $byUser[(int) $row->seller_id] = (string) $row->achieved;
        }

        return $byUser;
    }

    /**
     * যাঁদের টার্গেট থাকতে পারে।
     *
     * ── কেন অনুমতি ধরে, রোলের নাম ধরে নয় ────────────────────────────
     * রোলের নাম কোম্পানিভেদে আলাদা হতে পারে — কেউ "salesman" না লিখে
     * "মাঠকর্মী" বানান। নাম ধরে খুঁজলে ওই ডিপোতে তালিকাটা খালি আসত।
     * প্রশ্নটা আসলে "কে বিল কাটতে পারেন", আর ওটার উত্তর অনুমতিতে।
     *
     * ── ⛔ কিন্তু অনুমতিই একমাত্র ছাঁকনি ছিল (৬ সেপ্টেম্বর ২০২৬) ──────
     * `User`-এ কোম্পানির গ্লোবাল স্কোপ **নেই**, আর থাকার কথাও নয় —
     * একজন মানুষ একাধিক কোম্পানিতে কাজ করতে পারেন। তাই ছাঁকনিটা হাতে
     * বসাতে হয়, আর এখানে বসানো হয়নি।
     *
     * ⚠️ ফল মেপে দেখা হয়েছে: কোম্পানি ৪৬-এ দাঁড়িয়ে টার্গেটের
     * স্কোরবোর্ডে **কোম্পানি ৪৫-এর বিক্রয়কর্মী** দেখা যেত। আর তালিকাই
     * শুধু নয় — [[setForMonth()]] এই তালিকাটাই ধরে, অর্থাৎ **অন্য
     * কোম্পানির কর্মীর নামে টার্গেটও বসানো যেত**।
     *
     * ⓘ ছাঁচটা নতুন নয়, রিপোতে পাঁচ জায়গায় আগে থেকেই ঠিক লেখা আছে —
     * [[CashTillController]] · [[MoneyTransferController]] ·
     * [[LocationController]] · [[CounterApproval]] ·
     * [[ApprovalFlowController]]। এখানে সেই একটা লাইনই বাদ ছিল।
     *
     * @return Collection<int, User>
     */
    public function sellers()
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            /*
             * ⓘ দেয়ালের ভিতরের বিক্রয়কর্মী বিল কাটেন না (কেবল অর্ডার — ⛔১৬), তবু তিনিই বিক্রেতা:
             * তাঁকে তালিকা থেকে ফেলা চলবে না। ⛔ আর তিনি নিজে পাতাটা খুললে কেবল নিজে আর নিচের গাছ —
             * অন্য বিক্রয়কর্মীর অর্জন তাঁর এলাকার বাইরে (মালিকের উত্তর ২)।
             */
            ->filter(fn (User $user) => $user->can('sales.invoice.create') || app(DealerScope::class)->walled($user))
            ->filter(function (User $user): bool {
                $viewer = auth()->user();
                $scope = app(DealerScope::class);

                return ! $viewer instanceof User || ! $scope->walled($viewer) || in_array((int) $user->id, $scope->reachOf($viewer), true);
            })
            ->values();
    }

    /**
     * অর্জনের শতাংশ — টার্গেট না থাকলে কিছুই নয়।
     *
     * শূন্য দিয়ে ভাগ করলে PHP চুপ করে থাকে না, কিন্তু bcdiv-ও উত্তর
     * দেয় না; আর "টার্গেট নেই" আর "০% হয়েছে" দুইটা আলাদা কথা।
     */
    public function percent(string $achieved, ?string $target): ?string
    {
        if ($target === null || bccomp($target, '0', 4) <= 0) {
            return null;
        }

        return bcdiv(bcmul($achieved, '100', 6), $target, 1);
    }

    /**
     * মাসটা পড়া — আজে-বাজে লেখা এলে চলতি মাস।
     *
     * ভাঙার কোনো কারণ নেই: পুরনো বুকমার্ক বা হাতে বদলানো ঠিকানার জন্য
     * একটা পর্দা ৫০০ দেখানো অতিরিক্ত।
     */
    public function readMonth(?string $raw): Carbon
    {
        if ($raw === null || trim($raw) === '') {
            return Carbon::today()->startOfMonth();
        }

        try {
            return Carbon::parse($raw)->startOfMonth();
        } catch (\Throwable) {
            return Carbon::today()->startOfMonth();
        }
    }

    /** টার্গেট বসানোর আগে মাসটা খোলা অর্থবছরে পড়ে কি না। */
    public function assertMonthIsSane(Carbon $month): void
    {
        if ($month->greaterThan(Carbon::today()->startOfMonth()->addYears(2))) {
            throw ValidationException::withMessages([
                'month' => __('sales::validation.target_month_too_far'),
            ]);
        }
    }
}
