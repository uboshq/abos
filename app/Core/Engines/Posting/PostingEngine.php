<?php

declare(strict_types=1);

namespace App\Core\Engines\Posting;

use App\Core\Services\LedgerBalances;
use App\Core\Services\OpenPeriod;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\FinancialYear;
use App\Models\LedgerEntry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * হিসাবের খাতায় লেখার একমাত্র পথ — প্ল্যান সেকশন ২.২, প্রথম engine।
 *
 * প্রতিটা মডিউল এখানে আসে। বিক্রয়, ক্রয়, বেতন, ঋণের সুদ — সবাই নিজের
 * source_type নিয়ে একই দরজা দিয়ে ঢোকে। এই এক দরজার কারণেই ট্রায়াল ব্যালেন্স
 * সবসময় মেলে, ড্রিল-ডাউন সবসময় কাজ করে, আর নতুন মডিউল যোগ হলে হিসাবের
 * রিপোর্টে কিছু বদলাতে হয় না।
 */
final class PostingEngine
{
    /**
     * ⭐ খাতার শিকলের মাথায় ([[\App\Core\Security\LedgerChain::next()]]) দুই পোস্ট একসাথে এলে MySQL একটাকে deadlock (1213) বা
     *   lock-wait (1205) দিয়ে ফেরায় — আন্তর্জাতিক নিয়মে পুরো লেনদেনটা আবার চালানো। Laravel কেবল সবচেয়ে বাইরের লেনদেনে আবার চালায়;
     *   ভেতরে থাকলে বাইরেরটায় ছুড়ে দেয় (savepoint-এ ফেরা নয়, কারণ MySQL পুরোটাই ফিরিয়ে দিয়েছে)। ⓘ কেবল আবার চেষ্টা — নিয়ম,
     *   অঙ্ক, সিল কিছুই বদলায় না; আগের চেষ্টার সব সারি ফিরে গেছে, তাই খাতায় একবারই।
     */
    public const DEADLOCK_ATTEMPTS = 3;

    /** ⓘ বছর বন্ধের দাখিলার উৎস — মাসের তালা আর পেছনের সীমা পেরোয় (হিসাব ⚠️৯; [[YearEndService::CLOSE_SOURCE]] একই নাম) */
    public const YEAR_CLOSE = 'year_close';

    /** ⓘ খাতার ঘরে সবচেয়ে বড় যে অঙ্ক ধরে — `ledger_entries.debit/credit` decimal(18,4) */
    public const LARGEST_AMOUNT = '99999999999999.9999';

    public function __construct(
        private readonly OpenPeriod $period,
    ) {}

    /**
     * একটা ডকুমেন্টের সব হিসাব একসাথে বসানো।
     *
     * @param  list<array{account_id: int, debit?: string|float|int, credit?: string|float|int, party_type?: string, party_id?: int, cost_center_id?: int, narration?: string, source_line_id?: int, branch_id?: int}>  $lines
     * @return list<LedgerEntry>
     */
    public function post(
        string $sourceType,
        int $sourceId,
        Carbon|string $trxDate,
        array $lines,
        ?string $documentNo = null,
        ?int $branchId = null,
        ?int $userId = null,
    ): array {
        if ($lines === []) {
            throw PostingException::said('Nothing to post — a document with no ledger lines has no effect on the books.', 'core.posting.nothing_to_post');
        }

        $trxDate = $trxDate instanceof Carbon ? $trxDate : Carbon::parse($trxDate);

        /*
         * বন্ধ মাস ও পেছনের জানালা — এক দরজার ঠিক ভেতরে।
         *
         * ── কেন এখানে, প্রতিটা সার্ভিসে নয় ──────────────────────────
         * খতিয়ানে লেখার পথ একটাই, আর সেটাই এই ফাংশন। প্রতিটা মডিউলে
         * আলাদা করে পাহারা বসালে একদিন কোনো একটা নতুন কাগজ ওটা বসাতে
         * ভুলে যেত — আর ভুলটা ধরা পড়ত বছর শেষে, বন্ধ মাসে একটা এন্ট্রি
         * দেখে।
         *
         * অর্থবছরের তালাটা ঠিক নিচেই (`resolveFinancialYear`), আর
         * তিনটা স্তর একসাথেই সত্যি: বছর, মাস, আর কত দিন পেছনে।
         *
         * ⛔ বছর বন্ধের দাখিলা বাদ — পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬ (হিসাব ⚠️৯; [[TheYearClosesPastTheMonthLockTest]])। ⓘ সেটা বসে
         * বছরের শেষ দিনে, আর স্বাভাবিক ক্রমে সেই মাস ততদিনে তালাবন্ধ, তারিখটাও পেছনের সীমার বাইরে — তাই বছর বন্ধ কখনো হত না।
         * বছরের তালা নিচে আগের মতোই খাটে: বন্ধ বছরে কিছুই বসে না।
         */
        if ($sourceType !== self::YEAR_CLOSE) {
            $this->period->assertOpen($trxDate);
        }

        $financialYear = $this->resolveFinancialYear($trxDate);
        $this->assertBalanced($lines, $sourceType, $sourceId);
        $this->assertAccountsCanHoldMoney($lines, $sourceType, $sourceId);
        $claimKey = $this->assertNotAlreadyPosted($sourceType, $sourceId);

        $branchId = $branchId ?? CompanyContext::branchId();
        $userId = $userId ?? \App\Core\Support\Actor::userId();

        $lines = $this->placePartiesInTheirBranch($lines, $branchId, $sourceType, $sourceId);

        /*
         * ⛔ খতিয়ান বদলাচ্ছে — আগে তোলা জের আর সত্যি নয় ([[LedgerBalances]]), Mac-রান ২১ নভেম্বর ২০২৬: নতুন ড্যাশবোর্ড
         * (ABOS_DASHBOARDS_V2, লাইভে চালু) জেরগুলো আগে তুলে রাখে, আর একই অনুরোধে পরে দাখিলা হলে হোমের "বকেয়া আদায়" পুরনো
         * অঙ্কই দেখাত। ⓘ মোছা দাখিলার আগে — তার পরের যেকোনো তোলা একই লেনদেনের নতুন সারিও দেখে।
         */
        app(LedgerBalances::class)->forget();

        return DB::transaction(function () use ($lines, $sourceType, $sourceId, $trxDate, $documentNo, $branchId, $userId, $financialYear, $claimKey) {
            $this->assertYearStillOpen($financialYear);

            /*
             * উপরের `assertNotAlreadyPosted()` ভদ্রতা; আসল পাহারা এটা।
             *
             * ওটা লেনদেনের বাইরে চলে, তাই দুইটা রিকোয়েস্ট একসাথে এলে
             * দুইজনেই "বসেনি" দেখে। এই সারিটা লেনদেনের ভেতরে বসে, আর
             * দ্বিতীয়জন unique key-তে ধাক্কা খেয়ে পুরো লেনদেন ফিরিয়ে দেয়।
             */
            $this->claim($claimKey, $sourceId, $userId);

            $created = [];

            foreach ($lines as $index => $line) {
                $debit = $this->normalise($line['debit'] ?? 0);
                $credit = $this->normalise($line['credit'] ?? 0);

                /*
                 * ⛔ ঋণাত্মক অঙ্ক মানে অন্য পাশ — অডিট গ১৭, ৪ অক্টোবর ২০২৬।
                 * আগে "ডেবিট −৫০০" যেমন ছিল তেমনই খাতায় বসত: যোগফল মিলত, কিন্তু খাতের চলাচলে একটা ঋণাত্মক
                 * সারি — কোনো হিসাবরক্ষক যা পড়তে পারেন না, আর প্রতিটা রিপোর্ট ধরে নেয় সারি ধনাত্মক।
                 * ⭐ এখন উল্টো পাশে ধনাত্মক হয়ে বসে (ডেবিট −৫০০ = ক্রেডিট ৫০০) — দুই পাশের যোগফল একই থাকে।
                 */
                if (bccomp($debit, '0', 4) < 0) {
                    [$debit, $credit] = ['0.0000', bcadd($credit, bcmul($debit, '-1', 4), 4)];
                }

                if (bccomp($credit, '0', 4) < 0) {
                    [$debit, $credit] = [bcadd($debit, bcmul($credit, '-1', 4), 4), '0.0000'];
                }

                // ⛔ ঘরে ধরে না এমন অঙ্ক — আগে ডাটাবেসের ইংরেজি ত্রুটিতে পর্দা ভাঙত (Managio, ৩০ ডিসেম্বর ২০২৬: দরের ঘরে বারকোড)
                if (bccomp($debit, self::LARGEST_AMOUNT, 4) > 0 || bccomp($credit, self::LARGEST_AMOUNT, 4) > 0) {
                    throw PostingException::said(
                        "Line {$index} of {$sourceType}#{$sourceId} is larger than the books can hold.",
                        'core.posting.too_large',
                        ['line' => $index + 1],
                    );
                }

                // একই লাইনে ডেবিট ও ক্রেডিট দুটোই থাকলে সেটা আসলে দুইটা লাইন।
                // মিলিয়ে লিখলে লেজারে ওই খাতের প্রকৃত চলাচল আর দেখা যায় না।
                if (bccomp($debit, '0', 4) > 0 && bccomp($credit, '0', 4) > 0) {
                    throw PostingException::said(
                        "Line {$index} of {$sourceType}#{$sourceId} carries both a debit and a credit. "
                        .'Split it into two lines so the account movement stays readable.',
                        'core.posting.both_sides',
                        ['line' => $index + 1],
                    );
                }

                if (bccomp($debit, '0', 4) === 0 && bccomp($credit, '0', 4) === 0) {
                    throw PostingException::said(
                        "Line {$index} of {$sourceType}#{$sourceId} is zero on both sides.",
                        'core.posting.zero_line',
                        ['line' => $index + 1],
                    );
                }

                $created[] = LedgerEntry::create([
                    'company_id' => CompanyContext::id(),
                    /*
                     * ⛔ সারি নিজে শাখা বললে সেটাই — "শাখা নেই" (null) বললেও — পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬ (হিসাব ⚠️৬;
                     * [[AnUnbranchedIncomeClosesWhereItSitsTest]])। ⓘ আগে `??` স্পষ্ট null-কেও "বলেনি" ধরত: বছর বন্ধে শাখাহীন আয়-ব্যয়
                     * বন্ধকারীর শাখায় শূন্য হত — শাখাহীন খাত খোলা থেকে যেত, আর বন্ধকারীর শাখায় উল্টো জের জমত। সারিতে ঘরটা না থাকলে
                     * আগের মতোই কাগজের শাখা।
                     */
                    'branch_id' => array_key_exists('branch_id', $line) ? $line['branch_id'] : $branchId,
                    'financial_year_id' => $financialYear->id,
                    'account_id' => $line['account_id'],
                    'party_type' => $line['party_type'] ?? null,
                    'party_id' => $line['party_id'] ?? null,

                    /*
                     * খরচের কেন্দ্র — সারিতে, ডকুমেন্টের মাথায় নয়।
                     *
                     * একটা ভাউচারে দুই রুটের খরচ থাকতে পারে। মাথায়
                     * রাখলে ওটা লিখতে দুইটা ভাউচার লাগত, আর মানুষ তখন
                     * একটাতেই লিখে দিতেন — আর রুট ধরে খরচের হিসাব
                     * নীরবে ভুল হত।
                     */
                    'cost_center_id' => $line['cost_center_id'] ?? null,

                    'trx_date' => $trxDate->toDateString(),
                    'debit' => $debit,
                    'credit' => $credit,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'source_line_id' => $line['source_line_id'] ?? null,
                    'document_no' => $documentNo,
                    'narration' => $line['narration'] ?? null,
                    'created_by' => $userId,
                ]);
            }

            return $created;
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * ⛔ এক শাখার পক্ষের লেনদেন অন্য শাখায় নয় — কোনো পথেই। মালিক, ১৯ অক্টোবর ২০২৬:
     * *"kono vabei zate ek saka r party r ek sakay na zay kono lenden na hoy jast report dekha zay taw maliker jonno"*।
     *
     * ⓘ লাইভে ADI-র Super শাখার গ্রাহক Muskan Enterprise-এর রসিদ RCV-0143 লেখকের উপরের শাখা ধরে Lion-এ বসেছিল: Super দেখলে
     * ৪৭,৮৩৫.৫৭ বাকি, আসলে (Cr) ৬৮.৪৩। ⭐ পাহারা এই এক দরজায়, যাতে বিক্রি, ক্রয়, POS, ফোন, অর্থ, ভাউচার — নতুন কোনো কাগজও —
     * ভুলে না যায় ([[post()]]-এর বন্ধ মাসের পাহারার একই যুক্তি)। ⓘ সারির শাখা = সারি নিজে বললে সেটা, নইলে কাগজের। পক্ষের শাখা না
     * থাকলে (বা পক্ষের ধরনে শাখাই নেই — ব্যক্তি) কিছু বলার নেই; কর্মীর শাখা আছে, তাই বেতন/দাবির সারিও কর্মীর শাখায় (বেতন তাই করে)। ⓘ উল্টো দাখিলা ([[reverse()]]) মূল সারির শাখাতেই বসে, তাই
     * নিয়মের আগের ভুল সারিও উল্টানো যায়। দেখা (রিপোর্ট) সব শাখা জুড়ে আগের মতোই।
     *
     * ⭐ শাখাহীন কাগজ (কোম্পানি-স্তরের স্থায়ী সম্পদ, শাখা ছাড়া প্রসঙ্গ) — পক্ষের সারি নিজের শাখায় বসে, থামে না: কাগজ কোনো শাখার
     * কথা বলেনি, তাই "অন্য শাখা" নেই; পক্ষের সারি পক্ষের শাখায় — মালিকের নিয়মের সাথেই মেলে ([[ANoteNamedAPartyFromAnotherCompanyTest]]-এর
     * বাকিতে কেনা সম্পদ)। থামে কেবল যখন কাগজ বা সারি স্পষ্ট **অন্য** শাখা বলে।
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function placePartiesInTheirBranch(array $lines, ?int $branchId, string $sourceType, int $sourceId): array
    {
        $pairs = [];

        foreach ($lines as $line) {
            if (filled($line['party_type'] ?? null) && (int) ($line['party_id'] ?? 0) > 0) {
                $pairs[] = [(string) $line['party_type'], (int) $line['party_id']];
            }
        }

        if ($pairs === []) {
            return $lines;
        }

        $theirs = app(\App\Core\Services\PartyRegistry::class)->branchesOf($pairs);

        foreach ($lines as $index => $line) {
            $key = ($line['party_type'] ?? '').':'.(int) ($line['party_id'] ?? 0);

            if (! isset($theirs[$key])) {
                continue;
            }

            $rowBranch = array_key_exists('branch_id', $line) ? $line['branch_id'] : $branchId;

            if ($rowBranch === null) {
                $lines[$index]['branch_id'] = $theirs[$key];

                continue;
            }

            if ((int) $rowBranch !== $theirs[$key]) {
                $name = fn (?int $id): string => $id === null ? '—'
                    : (\App\Models\Branch::query()->withoutGlobalScopes()->find($id)?->name() ?? '#'.$id);

                throw PostingException::said(
                    "{$sourceType}#{$sourceId}: party {$key} belongs to branch #{$theirs[$key]}, not #".($rowBranch ?? 'none').'.',
                    'core.posting.party_in_other_branch',
                    ['branch' => $name($theirs[$key]), 'here' => $name((int) $rowBranch)],
                );
            }
        }

        return $lines;
    }

    /**
     * একটা ডকুমেন্ট বাতিল — পুরনো এন্ট্রি মোছা হয় না, উল্টো এন্ট্রি বসে।
     *
     * মুছে ফেললে নিরীক্ষায় "৪৭ নম্বর ভাউচারটা কোথায়" প্রশ্নের উত্তর থাকে না।
     * উল্টো এন্ট্রি রাখলে দুটোই দেখা যায়: কী হয়েছিল, আর কীভাবে ফেরানো হলো।
     *
     * @return list<LedgerEntry>
     */
    public function reverse(
        string $sourceType,
        int $sourceId,
        Carbon|string $reversalDate,
        ?string $reason = null,
        ?int $userId = null,
        /*
         * ⓘ উল্টো সারির কাগজ-নম্বর — না দিলে মূলটারই (আগের আচরণ)। ⭐ বাতিল-ইনভয়েস নিজের নম্বরে (CXL-…) উল্টায়,
         * যাতে খতিয়ানে "কোন কাগজ বিলটা উল্টাল" দেখা যায় ([[SalesInvoiceCancellationService]], ৪ অক্টোবর ২০২৬)।
         */
        ?string $documentNo = null,
    ): array {
        $reversalType = $sourceType.':reversal';
        $lastReversal = $this->lastRowId($reversalType, $sourceId);

        /*
         * ⭐ কেবল যা এখনো উল্টানো হয়নি — ১৯ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ আগে এখানে কাগজের **সব** সারি তোলা হত। একবারের বাতিলে সেটাই
         * ঠিক, কিন্তু নিশ্চিত বিল সম্পাদনার পর (উল্টানো → আবার বসানো)
         * দ্বিতীয়বার উল্টালে প্রথম দাখিলাটাও আবার উল্টাত — খাতায় বিলটা
         * দুইবার বিয়োগ হত, আর রেওয়ামিল তবু মিলত, তাই কেউ টের পেত না।
         *
         * ⓘ উল্টো সারি সবসময় যা উল্টায় তার **পরে** বসে, তাই শেষ উল্টো
         * সারির id-র পরের সারিগুলোই এখনো খোলা দাখিলা। প্রথমবার উল্টো
         * সারি নেই, তাই সব — অর্থাৎ আগের আচরণ অবিকল।
         */
        $original = LedgerEntry::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->when($lastReversal !== null, fn ($q) => $q->where('id', '>', $lastReversal))
            ->orderBy('id')
            ->get();

        // সব দাখিলা আগেই উল্টানো — দ্বিতীয় বাতিল। বার্তাটা আগের মতোই।
        if ($original->isEmpty() && $lastReversal !== null) {
            throw PostingException::said(
                "{$reversalType}#{$sourceId} is already in the ledger. Reverse it before posting again.",
                'core.posting.already_posted',
                [],
            );
        }

        if ($original->isEmpty()) {
            throw PostingException::said(
                "Nothing to reverse — {$sourceType}#{$sourceId} has no ledger entries.",
                'core.posting.nothing_to_reverse',
                [],
            );
        }

        $reversalDate = $reversalDate instanceof Carbon ? $reversalDate : Carbon::parse($reversalDate);

        /*
         * উল্টো এন্ট্রিও বন্ধ মাসে বসে না।
         *
         * এটা বাতিল করাকে আটকায় না — বাতিলের তারিখ সাধারণত আজ, আর আজকের
         * মাস খোলা। আটকায় কেবল **বন্ধ মাসের ভেতরে** উল্টো এন্ট্রি বসানো,
         * কারণ সেটা ছাপা হয়ে যাওয়া হিসাব বদলে দিত — আর তালার পুরো
         * উদ্দেশ্যই তাই।
         *
         * ⓘ বছর আবার খোলার উল্টো দাখিলা বাদ — একই কারণে (হিসাব ⚠️৯): সেটাও বছরের শেষ দিনে বসে।
         */
        if ($sourceType !== self::YEAR_CLOSE) {
            $this->period->assertOpen($reversalDate);
        }

        $financialYear = $this->resolveFinancialYear($reversalDate);
        $userId = $userId ?? \App\Core\Support\Actor::userId();

        /*
         * উল্টো এন্ট্রিও প্রতিটা দাখিলার জন্য একবারই — দুইবার বাতিল করলে
         * হিসাব উল্টোদিকে দ্বিগুণ হত, আর সেটাও রেওয়ামিল মেলা অবস্থাতেই।
         *
         * ⓘ প্রথম উল্টানোর পাহারার নাম আগের মতোই `<উৎস>:reversal`। পরেরগুলো
         * যে দাখিলা উল্টায় তার শেষ সারির id বহন করে — তাই একই দাখিলা
         * দুইবার উল্টাতে গেলে (দুইবার ক্লিক) দুজনেই একই নাম চায়, আর
         * টেবিলের unique দ্বিতীয়জনকে থামায়।
         */
        $claimKey = $lastReversal === null
            ? $reversalType
            : $reversalType.'@'.$original->last()->id;

        app(LedgerBalances::class)->forget(); // ⛔ উল্টো দাখিলাও খতিয়ান বদলায় — আগে তোলা জের বাদ ([[post()]]-এর একই কারণ)

        return DB::transaction(function () use ($original, $reversalType, $sourceId, $reversalDate, $financialYear, $reason, $userId, $claimKey, $documentNo) {
            $this->assertYearStillOpen($financialYear);

            $this->claim($claimKey, $sourceId, $userId);

            $created = [];

            foreach ($original as $entry) {
                $created[] = LedgerEntry::create([
                    'company_id' => $entry->company_id,
                    'branch_id' => $entry->branch_id,
                    'financial_year_id' => $financialYear->id,
                    'account_id' => $entry->account_id,
                    'party_type' => $entry->party_type,
                    'party_id' => $entry->party_id,
                    'cost_center_id' => $entry->cost_center_id,
                    'trx_date' => $reversalDate->toDateString(),
                    // পক্ষ উল্টে যায় — যা ডেবিট ছিল তা ক্রেডিট হয়
                    'debit' => $entry->credit,
                    'credit' => $entry->debit,
                    'source_type' => $reversalType,
                    'source_id' => $sourceId,
                    'source_line_id' => $entry->source_line_id,
                    'document_no' => $documentNo ?? $entry->document_no,
                    'narration' => $reason ?? __('core.posting.reversal_of', ['document' => $entry->document_no]),
                    'created_by' => $userId,
                ]);
            }

            return $created;
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * ডেবিটের যোগফল = ক্রেডিটের যোগফল — নাহলে কিছুই বসবে না।
     *
     * bcmath দিয়ে মেলানো হয়, float দিয়ে নয়: 0.1 + 0.2 float-এ 0.3 হয় না,
     * আর দশ হাজার লাইনের পর সেই ভুলটা টাকায় দেখা দেয়।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function assertBalanced(array $lines, string $sourceType, int $sourceId): void
    {
        $debit = '0';
        $credit = '0';

        foreach ($lines as $line) {
            $debit = bcadd($debit, $this->normalise($line['debit'] ?? 0), 4);
            $credit = bcadd($credit, $this->normalise($line['credit'] ?? 0), 4);
        }

        if (bccomp($debit, $credit, 4) !== 0) {
            $difference = bcsub($debit, $credit, 4);

            throw PostingException::said(
                "{$sourceType}#{$sourceId} does not balance: debit {$debit} against credit {$credit}, "
                ."a difference of {$difference}. Nothing was written.",
                'core.posting.unbalanced_amounts',
                ['debit' => \App\Core\Support\Money::format($debit), 'credit' => \App\Core\Support\Money::format($credit), 'difference' => \App\Core\Support\Money::format($difference)],
            );
        }
    }

    /**
     * প্রতিটা সারির খাতটা সত্যিই টাকা ধরতে পারে কি না।
     *
     * ⛔ ── কী ভাঙা ছিল ───────────────────────────────────────────────
     * এই ইঞ্জিন খাতটা নিয়ে **কিছুই দেখত না** — `account_id` যা আসত,
     * হুবহু বসে যেত। তিনটা প্রশ্নের একটারও উত্তর নেওয়া হত না: খাতটা
     * আছে কি · এই কোম্পানির কি · **দাখিলা ধরতে পারে কি**।
     *
     * ── কেন তৃতীয়টা সবচেয়ে বিপজ্জনক ─────────────────────────────────
     * `Account::balanceOn()` একটা **দলের** ক্ষেত্রে কেবল সন্তানদের যোগ
     * করে, দলের নিজের সারিগুলো নয়। তাই একটা দলে বসে যাওয়া টাকা —
     *
     *     খতিয়ানে সারিটা থাকে ✅   ·   কোনো যোগফলে আসে না ⛔
     *
     * ⚠️ **আর কোনো পাহারা এটা ধরত না।** `EveryVoucherBalances` সবুজ
     * থাকে, কারণ **ডেবিট আর ক্রেডিট তো মিলছেই** — কেবল টাকাটা কোনো
     * রিপোর্টে নেই। ⓘ নীরব ক্ষতির এর চেয়ে নিখুঁত রূপ কম।
     *
     * ── কেন ব্যতিক্রম, কেবল একটা টেস্ট-গার্ড নয় ─────────────────────
     * টেস্ট **আমাদের কোড** পাহারা দেয়, **ক্রেতার চার্ট** নয়। একজন
     * ক্রেতা নিজের ছকে একটা খাতকে দল বানিয়ে ফেললে আমাদের কোনো টেস্ট
     * সেটা জানবে না — কিন্তু টাকাটা ঠিকই উধাও হবে।
     *
     * ── আর এটা কারো কাজ থামাবে না ───────────────────────────────────
     * মেপে দেখা হয়েছে: **আজ কোনো বৈধ পথ দলে পোস্ট করে না।** প্রতিটা
     * পোস্টিং-পথ হয় `->postable()` ছাঁকা তালিকা থেকে খাত নেয়, নয়
     * `StandardChart::find(<পোস্টিং কোড>)` থেকে। ⭐ তাই ব্যতিক্রমটা
     * কেবল **ভুল** কাজ থামায়, বৈধ কোনোটা নয়।
     *
     * ── কেন এক কোয়েরিতে ────────────────────────────────────────────
     * সারিপ্রতি একটা করে খোঁজা মানে বিশ লাইনের ভাউচারে বিশটা কোয়েরি।
     * ⓘ আজই আমরা ঠিক এই ধরনের একটা N+1 সারিয়েছি, তাই দ্বিতীয়টা
     * বানানো হয়নি।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function assertAccountsCanHoldMoney(array $lines, string $sourceType, int $sourceId): void
    {
        $wanted = array_values(array_unique(array_map(
            static fn (array $line): int => (int) ($line['account_id'] ?? 0),
            $lines,
        )));

        /*
         * খাতগুলো এক কোয়েরিতে — আর টেবিলটা নাম ধরে, মডেল ধরে নয়।
         *
         * ⚠️ ── কেন `Account` মডেল ব্যবহার করা যায় না ─────────────────
         * `Account` থাকে `App\Modules\Accounts`-এ, আর **কোর কোনো
         * মডিউলের নাম জানে না** — নিয়মটা `BoundariesTest`-এ বাঁধা।
         * ⓘ মডেলটা import করলে খতিয়ানের ইঞ্জিন চিরকাল Accounts মডিউল
         * ছাড়া চলত না, অথচ ওটা কোরের সবচেয়ে নিচের স্তর।
         *
         * ⓘ `ledger_entries` টেবিলটাও এখানে নাম ধরেই লেখা হয় — একই কারণে।
         *
         * ── আর কোম্পানির সীমাটা স্পষ্ট, স্কোপের ভরসায় নয় ────────────
         * মডেল ব্যবহার করলে global scope এমনিতেই ছাঁকত। কোয়েরি বিল্ডারে
         * সেটা নেই, **আর সেটাই এখানে ভালো**: এই পাহারার একটা কাজই হলো
         * *"খাতটা এই কোম্পানির তো?"* — আর ওই প্রশ্নের উত্তর একটা নীরব
         * স্কোপের হাতে ছেড়ে দেওয়া চলে না।
         */
        $found = DB::table('accounts')
            ->whereIn('id', $wanted)
            ->where('company_id', CompanyContext::id())
            ->get(['id', 'code', 'is_group', 'is_active', 'money_kind', 'party_types'])
            ->keyBy('id');

        foreach ($lines as $index => $line) {
            $id = (int) ($line['account_id'] ?? 0);
            $account = $found->get($id);

            if ($account === null) {
                throw PostingException::said(
                    "Line {$index} of {$sourceType}#{$sourceId} points at account {$id}, which does not "
                    .'exist in this company. Nothing was written.',
                    'core.posting.unknown_account',
                    ['line' => $index + 1],
                );
            }

            /*
             * ⛔ পক্ষ কেবল পক্ষ-রাখা খাতে, আর ধরন মিলিয়ে — পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬ (হিসাব ⚠️১২; সমন্বয়কের সিদ্ধান্ত,
             * ৭ অক্টোবর ২০২৬; [[AnAccountSaysWhichPartiesItHoldsTest]])। ⓘ আগে যেকোনো সারিতে যেকোনো পক্ষ বসত, আর পক্ষের খাতা ও বকেয়া
             * পক্ষের নামের সব সারি যোগ করে — খরচের সারিতে গ্রাহকের নাম দিলে তাঁর বকেয়া বদলাত, পাওনার খাত নয়। কেবল নতুন সারি;
             * উল্টো দাখিলা পুরনো সারি হুবহু নকল করে ([[reverse()]]), তাই আগের কাগজ আগের মতোই ফেরানো যায়।
             */
            $partyType = $line['party_type'] ?? null;

            /*
             * ⛔ টাকার খাতে কোনো পক্ষ নয় — লাইভের রাতের যাচাই, ১৩ অক্টোবর ২০২৬ (UB-র দুই টিলে JRN-0110/0111 গ্রাহক আর সরবরাহকারী
             * বসিয়েছিল; [[NoPartySitsOnAMoneyAccountTest]])। ⓘ নগদ, ব্যাংক বা মোবাইল-ব্যাংকিং কারও পাওনা-দেনা রাখে না: সেখানে পক্ষের
             * নাম বসালে পক্ষের খাতা বদলায়, অথচ পাওনা বা দেনার খাত নয়। খাতের সেটিং যা-ই বলুক, এখানে থামে।
             */
            if ($partyType !== null && $partyType !== '' && $account->money_kind !== null) {
                throw PostingException::said(
                    "Line {$index} of {$sourceType}#{$sourceId} names a {$partyType} on money account {$account->code}. "
                    .'Cash, bank and mobile money hold no party dues — put the party on its receivable or payable instead. Nothing was written.',
                    'core.posting.party_on_money',
                    ['line' => $index + 1, 'code' => $account->code],
                );
            }

            if ($partyType !== null && $partyType !== '') {
                $holds = json_decode((string) ($account->party_types ?? '[]'), true) ?: [];

                if (! in_array($partyType, $holds, true)) {
                    throw PostingException::said(
                        "Line {$index} of {$sourceType}#{$sourceId} names a {$partyType} on account {$account->code}, which "
                        .($holds === [] ? 'holds no party' : 'holds only '.implode(', ', $holds)).'. A party sits only on the '
                        .'control account that keeps its balance — otherwise its dues change while the account does not. Nothing was written.',
                        'core.posting.wrong_party',
                        ['line' => $index + 1, 'code' => $account->code],
                    );
                }
            }

            if ($account->is_group) {
                throw PostingException::said(
                    "Line {$index} of {$sourceType}#{$sourceId} posts to {$account->code}, which is a group. "
                    .'A group holds no entries of its own — its balance is the sum of its children — so the '
                    .'money would sit in the ledger and appear in no report at all. Post to one of its '
                    .'children instead. Nothing was written.',
                    'core.posting.group_account',
                    ['line' => $index + 1, 'code' => $account->code],
                );
            }

            /*
             * ⛔ নিষ্ক্রিয় খাতে নতুন সারি নয় — অডিট ম২০, ১০ অক্টোবর ২০২৬ ([[AnInactiveAccountTakesNoNewMoneyTest]])। ⓘ খাত বন্ধ করা
             * মানে "আর লেনদেন নয়", অথচ ইঞ্জিন দেখত না — পুরনো ফর্ম বা সেটিংসে বসে থাকা খাতে টাকা চুপচাপ বসত। ⓘ বছর বন্ধ বাদ:
             * সমাপনী প্রতিটা আয়-ব্যয় খাতের জের শূন্য করে, নিষ্ক্রিয়টারও — নাহলে বছর বন্ধই হত না।
             */
            if (! $account->is_active && $sourceType !== self::YEAR_CLOSE) {
                throw PostingException::said(
                    "Line {$index} of {$sourceType}#{$sourceId} posts to {$account->code}, which is inactive. "
                    .'An inactive account takes no new entries — activate it or pick another. Nothing was written.',
                    'core.posting.inactive_account',
                    ['line' => $index + 1, 'code' => $account->code],
                );
            }
        }
    }

    /**
     * একই ডকুমেন্ট দুইবার পোস্ট হলে হিসাব দ্বিগুণ দেখাবে।
     *
     * বাস্তবে এটা ঘটে সরল কারণে: ব্যবহারকারী Save-এ দুইবার ক্লিক করে, বা
     * নেটওয়ার্ক ধীর হলে রিকোয়েস্ট দুইবার যায়।
     */
    /**
     * ডকুমেন্টটার নাম প্রহরী-টেবিলে লিখে রাখা — লেনদেনের ভেতরে।
     *
     * ── কেন এটা লাগল ────────────────────────────────────────────────
     * `assertNotAlreadyPosted()` একটা check-then-act: দেখা আর বসানোর
     * মাঝখানে অন্য কেউ ঢুকে পড়তে পারে। সেটা কল্পনা নয় — Save-এ দুইবার
     * ক্লিক বা ব্রাউজারের পুনরায় পাঠানোই যথেষ্ট।
     *
     * এই সারিটা বসে ঠিক ওই লেনদেনে যেটা খতিয়ানের সারিগুলো বসায়, আর
     * টেবিলে `(company_id, source_type, source_id)` unique। তাই
     * দ্বিতীয়জন এখানেই থামে, আর তার কিছুই বসে না।
     *
     * ── কেন ব্যতিক্রমটা অনুবাদ করা হয় ───────────────────────────────
     * কাঁচা duplicate-key বার্তাটা ডাকা কোডের কাছে অর্থহীন। একই
     * PostingException ছুঁড়লে দুইটা পথই — ভদ্র চেক আর ডাটাবেজের
     * পাহারা — ডাকা কোডের কাছে একরকম দেখায়।
     */
    private function claim(string $sourceType, int $sourceId, ?int $userId): void
    {
        try {
            DB::table('posted_documents')->insert([
                'public_id' => (string) Str::uuid(),
                'company_id' => CompanyContext::id(),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'posted_at' => now(),
                'posted_by' => $userId,
            ]);
        } catch (UniqueConstraintViolationException) {
            $type = Str::before($sourceType, '@');

            throw PostingException::said(
                "{$type}#{$sourceId} is already in the ledger. Reverse it before posting again.",
                'core.posting.already_posted',
                [],
            );
        }
    }

    /**
     * খাতায় এই কাগজের কোনো **খোলা** দাখিলা আছে কি না — আর থাকলে থামা।
     *
     * ── ⛔ কেন "আছে কি না" আর যথেষ্ট নয়, ১৯ সেপ্টেম্বর ২০২৬ ─────────────
     * আগে প্রশ্নটা ছিল *"এই কাগজের কোনো সারি খাতায় আছে?"*। ⓘ কিন্তু
     * উল্টো সারিগুলো মূল সারি মোছে না (নিয়ম ৫), তাই একবার বসানো কাগজ
     * উল্টানোর পরেও উত্তর থাকত "হ্যাঁ"। ⛔ ফল: নিশ্চিত ক্রয় বিল সম্পাদনা
     * (উল্টানো → বদলানো → আবার বসানো) **প্রতিবার** এখানে ভাঙত —
     * `PurchaseBillService::updatePosted()`। ধরা পড়ল অন্য একটা পরীক্ষায়
     * বিল বানাতে গিয়ে; সম্পাদনার পথের নিজের কোনো পরীক্ষা ছিল না।
     *
     * ⭐ এখন প্রশ্ন: শেষ উল্টানোর পরে কোনো সারি বসেছে কি? বসে থাকলে
     * দাখিলাটা খোলা — আবার বসানো মানে দ্বিগুণ, তাই থামা। না বসলে (সব
     * উল্টানো) নতুন দাখিলা বসতে পারে।
     *
     * @return string প্রহরী-টেবিলে যে নামে দাবি বসবে — প্রথম দাখিলায়
     *                কাগজের ধরন নিজেই (আগের মতো), পরেরগুলোয় যে উল্টানোর
     *                পরে বসছে তার id সহ, যাতে একই মুহূর্তের দুইটা চেষ্টা
     *                একই নাম চায় আর দ্বিতীয়টা থামে।
     */
    private function assertNotAlreadyPosted(string $sourceType, int $sourceId): string
    {
        $lastReversal = $this->lastRowId($sourceType.':reversal', $sourceId);

        $open = LedgerEntry::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->when($lastReversal !== null, fn ($q) => $q->where('id', '>', $lastReversal))
            ->exists();

        if ($open) {
            throw PostingException::said(
                "{$sourceType}#{$sourceId} is already in the ledger. Reverse it before posting again.",
                'core.posting.already_posted',
                [],
            );
        }

        return $lastReversal === null ? $sourceType : $sourceType.'@'.$lastReversal;
    }

    /** এই ধরনের এই কাগজের খাতায় শেষ সারিটার id — না থাকলে null। */
    private function lastRowId(string $sourceType, int $sourceId): ?int
    {
        $id = LedgerEntry::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->max('id');

        return $id === null ? null : (int) $id;
    }

    private function resolveFinancialYear(Carbon $date): FinancialYear
    {
        $year = FinancialYear::forDate($date);

        if ($year === null) {
            throw PostingException::said(
                "No financial year covers {$date->toDateString()}. Create one before posting to that date.",
                'core.posting.no_year',
                ['date' => $date->toDateString()],
            );
        }

        if ($year->is_closed) {
            throw PostingException::said(
                "Financial year {$year->name} is closed. Reopening it is an approved action, not a side effect of posting.",
                'core.posting.year_closed',
                ['name' => $year->name],
            );
        }

        return $year;
    }

    /**
     * ⛔ বছরটা লেনদেনের ভিতরে, ভাগের তালায় আবার পড়া — অডিট ম১৭/স১২/ছ৮, ১০ অক্টোবর ২০২৬ ([[TheYearWaitsForEveryOpenPaperTest]])।
     *
     * ⓘ [[resolveFinancialYear()]] লেনদেনের বাইরে পড়ে: ঠিক তখন কেউ বছর বন্ধ করলে এই দাখিলা বন্ধ বছরে বসে যেত, সমাপনীর বাইরে।
     * ভাগের তালায় [[YearEndService::close()]]-এর একক তালা অপেক্ষা করে, আর বন্ধ শেষ হলে এখানে টাটকা `is_closed` দেখা যায়।
     */
    private function assertYearStillOpen(FinancialYear $year): void
    {
        $closed = FinancialYear::query()->whereKey($year->getKey())->sharedLock()->value('is_closed');

        if ((bool) $closed) {
            throw PostingException::said(
                "Financial year {$year->name} is closed. Reopening it is an approved action, not a side effect of posting.",
                'core.posting.year_closed',
                ['name' => $year->name],
            );
        }
    }

    /**
     * ⛔ টাকার অঙ্ক চার ঘরে, গোল করে — কেটে নয় (পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬, হিসাব ⓘ১৯; [[TheEngineRoundsAmountsInsteadOfCuttingThemTest]])।
     *
     * ⓘ আগে `bcadd((string) $amount, '0', 4)`: float-এর রূপ "1.0E-5" হলে bcmath ValueError ছুড়ত, আর পঞ্চম ঘর কেটে ফেলত —
     * ১০০০.০০০০৫-এর ডেবিট ১০০০.০০০০ হয়ে বসত, অথচ ক্রেডিট ১০০০.০০০১, আর দাখিলাটা "মেলে না" বলে থামত। এখন [[Money::round()]]:
     * অর্ধেকে উপরে; বৈজ্ঞানিক রূপের সংখ্যা-লেখাও আগে সংখ্যায়।
     *
     * ⓘ float সোজা [[Money::round()]]-এ দিলে চলে না: সে আগে `%.4F` করে, আর ১০০০.০০০০৫ বাইনারিতে ১০০০.০০০০৪৯৯… — চার ঘরে
     * আগেই ১০০০.০০০০। তাই float আগে তার সবচেয়ে ছোট সঠিক রূপে ("1000.00005"); সেটা বৈজ্ঞানিক হলে (খুব ছোট বা খুব বড়) দশ ঘরে।
     * ⓘ বৈজ্ঞানিক রূপের লেখা ("5.0E-5") float-এ না নিয়ে bcmath-এই — অংশ × ১০^ঘাত ([[MoneyIsNeverAFloatTest]])।
     */
    private function normalise(string|float|int $amount): string
    {
        if (is_string($amount) && is_numeric($amount) && stripos($amount, 'e') !== false) {
            [$mantissa, $exponent] = explode('e', strtolower(trim($amount)));
            $amount = bcmul($mantissa, bcpow('10', (string) (int) $exponent, 20), 20);
        }

        if (is_float($amount)) {
            $shortest = var_export($amount, true);
            $amount = stripos($shortest, 'e') === false ? $shortest : sprintf('%.10F', $amount);
        }

        return Money::round($amount, 4);
    }
}
