<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Finance\Services\HeadTotals;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * আয় — কোন খাতে কত এল, আর কতটা বিক্রয় ছাড়া।
 *
 * ── কেন এই পর্দাটা লাগল, ৩০ আগস্ট ২০২৬ ───────────────────────────────
 * খরচের পর্দা ছিল, আয়ের ছিল না। অথচ প্রশ্নটা একই রকম দরকারি, আর
 * ডিপোতে একটা বাড়তি প্রশ্ন আছে যা খরচে নেই: **কতটা টাকা বিক্রয় ছাড়া
 * এল?**
 *
 * ৪% মার্জিনের ব্যবসায় ভাড়া, কমিশন আর বাতিল মাল বিক্রির টাকা ছোট মনে
 * হয়, কিন্তু ওগুলোর কোনো ক্রয়মূল্য নেই — অর্থাৎ পুরোটাই মুনাফা।
 * বিক্রয়ের সাথে মিশিয়ে রাখলে সেটা কেউ কোনোদিন দেখত না।
 *
 * ── কেন লাভ-ক্ষতির রিপোর্ট যথেষ্ট নয় ─────────────────────────────────
 * ওটা একটা বিবৃতি — আয় বিয়োগ ব্যয় সমান মুনাফা। এখানকার প্রশ্ন
 * ব্যবস্থাপনার: কোন খাত বাড়ছে, কোনটা কমছে, আর আগের সমান সময়ের তুলনায়
 * কতটা।
 */
class IncomeController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly HeadTotals $heads,
    ) {}

    /** @return list<Middleware> */
    public static function middleware(): array
    {
        return [new Middleware('can:finance.income.view')];
    }

    /**
     * ⛔ পাতা ভাগ নেই, ইচ্ছাকৃত — খরচের পর্দার মতোই, সারি খাত ধরে।
     *
     * একটা সারি মানে ছকের `INCOME`-এর নিচের একটা খাত, আর ওই সংখ্যাটা
     * ছক ঠিক করে — ব্যবসা যত বড়ই হোক, আয়ের খাত হাতে গোনাই থাকে।
     *
     * ⚠️ আর নিচের `split()` — বিক্রয় কত, বিক্রয় ছাড়া কত — গোনা হয়
     * ঠিক এই সারিগুলোর উপর। পাতা ভাগ করলে ওই দুইটা সংখ্যা এই পাতার
     * হয়ে যেত, অথচ পুরো পর্দাটার আসল প্রশ্নই ওটা।
     *
     * কারণটা `EveryListScreenPaginatesTest`-এর ছাড়ের তালিকাতেও আছে।
     */
    public function index(Request $request): View
    {
        // ⛔ কেবল সত্যিকারের তারিখ — আগে "from=abc" সরাসরি খাতার প্রশ্নে যেত, আর পাতা ৫০০ দিত (লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬)
        $from = ExpenseController::day($request->query('from')) ?? now()->startOfMonth()->toDateString();
        $to = ExpenseController::day($request->query('to')) ?? now()->endOfMonth()->toDateString();

        $rows = $this->heads->forParent(
            StandardChart::INCOME,
            $from,
            $to,
            /* আয় ক্রেডিটে বাড়ে — খরচের ঠিক উল্টো */
            debitPositive: false,
        );

        return view('finance::income.index', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from,
            'to' => $to,
            'heads' => $this->matching($rows, trim(PhoneInput::text($request, 'q', ''))),

            /* ⚠️ ছাঁকার আগের সারি থেকে — খোঁজা যোগফল বদলায় না (নিচে `matching`) */
            'totals' => $this->split($rows),
        ]);
    }

    /**
     * খোঁজা — খাতের নাম (বাংলা বা ইংরেজি) বা কোড দিয়ে।
     *
     * ⓘ ১৯ সেপ্টেম্বর ২০২৬ — মালিক: *"সব পাতাতেই সমস্যা"*। পাতাটা এখন
     * বাকি তালিকার মতো টুলবার পায়, আর টুলবারের খোঁজার ঘর মৃত রাখা যায় না।
     *
     * ⓘ সস্তা: সারিগুলো আগেই মেমরিতে, আর খাত হাতে গোনা — নতুন কোয়েরি লাগে
     * না। দুই ভাষার নামই দেখা হয়, কারণ কারো পর্দা ইংরেজিতে চলে আর তিনি
     * বাংলা নামে খোঁজেন (বা উল্টোটা)।
     *
     * ⚠️ উপরের তিনটা যোগফল ছাঁকা হয় **না** — "কতটা বিক্রয় ছাড়া এল" পুরো
     * সময়ের প্রশ্ন; "ভাড়া" খুঁজলে মোট আয় ভাড়ার সমান দেখালে সংখ্যাটা মিথ্যা হত।
     *
     * @param  list<array{account: Account, now: string, before: string}>  $rows
     * @return list<array{account: Account, now: string, before: string}>
     */
    private function matching(array $rows, string $q): array
    {
        if ($q === '') {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            fn (array $row) => collect([$row['account']->code, $row['account']->name_en, $row['account']->name_bn])
                ->contains(fn ($text) => filled($text) && mb_stripos((string) $text, $q) !== false),
        ));
    }

    /**
     * বিক্রয় কত, বিক্রয় ছাড়া কত।
     *
     * ── কেন বিক্রয় ফেরত বিক্রয়ের সাথেই ─────────────────────────────
     * ফেরত বিক্রয়ের উল্টো দিক, আলাদা কোনো আয় নয়। "বিক্রয় ছাড়া কত এল"
     * সংখ্যাটায় ফেরত ঢুকলে ওটা ঋণাত্মক টেনে নামাত, আর প্রশ্নটার
     * উত্তরই মিথ্যা হত।
     *
     * @param  list<array{account: Account, now: string, before: string}>  $rows
     * @return array{sales: string, other: string, all: string}
     */
    private function split(array $rows): array
    {
        $sales = '0';
        $other = '0';

        foreach ($rows as $row) {
            $code = $row['account']->code;

            // ⓘ আদায়ে ছাড় (৪১২০) বিক্রয়েরই বিপরীত — নিট বিক্রয়ের ভিতরে ([[StandardChart::NET_SALES]])
            if (in_array($code, StandardChart::NET_SALES, true)) {
                $sales = bcadd($sales, $row['now'], 4);

                continue;
            }

            $other = bcadd($other, $row['now'], 4);
        }

        return ['sales' => $sales, 'other' => $other, 'all' => bcadd($sales, $other, 4)];
    }
}
