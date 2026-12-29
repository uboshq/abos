<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Integrity\IntegrityRegistry;
use App\Core\Integrity\TellTheOwnersTheBooksBroke;
use App\Core\Security\LedgerChain;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use Illuminate\Console\Command;

/**
 * খাতা মেলে কি না — রোজ, কেউ না চাইলেও।
 *
 * ── কী ভাঙা ছিল, ৩১ আগস্ট ২০২৬ ───────────────────────────────────────
 * বইয়ের যাচাইগুলো তৈরিই ছিল ([[IntegrityRegistry]] — হিসাব, বিক্রয়, ক্রয়
 * ও শাসন, চারটা মডিউলের), কিন্তু ওখানে পৌঁছানোর পথ ছিল **একটাই**:
 * কেউ `/accounts/books-check` পর্দাটা খুললে।
 *
 * `routes/console.php`-এ নির্ধারিত কাজ ছিল **একটাই** — ব্যাকআপ। অর্থাৎ
 * খাতা মেলে কি না, সেই প্রশ্নটা কেউ মনে করে না-করা পর্যন্ত করাই হত না।
 *
 * ── কেন এটা ব্যাকআপের মতোই জরুরি ─────────────────────────────────────
 * ব্যাকআপের বেলায় এই শিক্ষাটা আগেই নেওয়া হয়েছে ([[BackupDue]]): যে
 * জিনিসটার অনুপস্থিতি নীরব, সেটা মানুষের মনে রাখার উপর ছেড়ে দেওয়া
 * যায় না। ভাঙা খাতাও ঠিক তেমন — রেওয়ামিল না মিললে পর্দায় কোনো লাল
 * বাতি জ্বলে না, শুধু একদিন কেউ একটা সংখ্যা মেলাতে গিয়ে আটকে যান, আর
 * ততদিনে ভুলটা কবেকার তা আর বলা যায় না।
 *
 * **আজ ভাঙল** জানা আর **কোনো এক সময় ভেঙেছিল** জানা — দুইটার মধ্যে
 * পার্থক্যটাই এই কমান্ড।
 *
 * ── কেন কোম্পানি ধরে ধরে ─────────────────────────────────────────────
 * যাচাইগুলো `CompanyContext` ধরে কোয়েরি করে, আর কনসোলে কোনো প্রসঙ্গ
 * থাকে না। প্রসঙ্গ না বসিয়ে চালালে [[BelongsToCompany]] ঠিক কাজটাই
 * করত — ব্যতিক্রম ছুঁড়ত। তাই প্রতিটা কোম্পানিতে আলাদা করে ঢুকে দেখা
 * হয়; একটার খাতা ভাঙা মানে অন্যটারও ভাঙা নয়।
 *
 * ── কেন ব্যর্থতা critical লগে ────────────────────────────────────────
 * ব্যাকআপ ব্যর্থ হলে যেভাবে চিৎকার করা হয়, ঠিক সেভাবেই। নীরব ব্যর্থতা
 * মানে সবাই ভাবে খাতা মিলছে, অথচ মিলছে না।
 */
class BooksCheck extends Command
{
    protected $signature = 'abos:books-check
        {--company= : কেবল একটা কোম্পানির কোড, খালি হলে সবগুলো}';

    protected $description = 'প্রতিটা কোম্পানির খাতা মেলে কি না দেখে, না মিললে চিৎকার করে';

    /** @var array<string, string> চলতি কোম্পানিতে যা যা মেলেনি — চাবি => নাম */
    private array $wrong = [];

    public function handle(IntegrityRegistry $registry): int
    {
        $companies = Company::query()
            ->when($this->option('company'), fn ($q, $code) => $q->where('code', $code))
            ->orderBy('code')
            ->get();

        if ($companies->isEmpty()) {
            $this->error('কোনো কোম্পানি পাওয়া যায়নি।');

            return self::FAILURE;
        }

        $broken = 0;

        foreach ($companies as $company) {
            $broken += $this->checkOne($registry, $company);
        }

        if ($broken > 0) {
            /*
             * ফেরত মান ব্যর্থতা — শিডিউলারের `onFailure()` তখনই কাজ করে,
             * আর ভবিষ্যতে কেউ একটা ইমেইল বা বার্তা জুড়তে চাইলে জায়গাটা
             * প্রস্তুত থাকে।
             */
            return self::FAILURE;
        }

        $this->info('সব কোম্পানির খাতা মিলেছে।');

        return self::SUCCESS;
    }

    /** কয়টা যাচাই ভাঙল। */
    private function checkOne(IntegrityRegistry $registry, Company $company): int
    {
        $this->wrong = [];
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        $broken = 0;

        /*
         * চেইনটা আগে — কারণ ওটা ভাঙা থাকলে বাকি সব যাচাই অর্থহীন।
         *
         * ── কেন এখানে, আলাদা কমান্ডে নয় ─────────────────────────────
         * `infra/deploy.sh` প্রতিবার `abos:books-check` চালায়। এখানে
         * বসালে **প্রতিটা ডিপ্লয়ে চেইনটা যাচাই হয়** — বিনামূল্যে।
         * আলাদা কমান্ডে রাখলে সেটা চালানো মনে রাখার উপর নির্ভর করত,
         * আর এই ধরনের কমান্ড ঠিক ততদিনই চলে যতদিন কেউ মনে রাখে।
         *
         * ── ভাঙা মানে কী ────────────────────────────────────────────
         * সারিগুলো একে অপরের ছাপ ধরে রাখে, তাই একটা ভাঙা মানে
         * **কেউ অ্যাপের বাইরে দিয়ে খতিয়ান বদলেছে**। আর তখন কোন
         * সারিতে ভেঙেছে সেটাই সবচেয়ে দামি তথ্য: তার আগেরগুলো অক্ষত।
         */
        /*
         * ⛔ একটা যাচাই ভুলে থামলে বাকি সব থামত — ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬।
         *
         * ⓘ আগে এখানে কোনো `catch` ছিল না: একটা কোম্পানির একটা যাচাই SQL
         * ভুলে থামলে ঐ কোম্পানির বাকি যাচাই **আর পরের সব কোম্পানি** সে
         * রাতে দেখাই হত না, আর লগে কেবল সাধারণ একটা লাইন। এখন ভুলটা
         * নিজেই একটা ভাঙা যাচাই — কোম্পানি ও যাচাইয়ের নাম ধরে লেখা —
         * আর কাজ চলতে থাকে ([[RentAccrue]], [[CreditDue]] যেভাবে করে)।
         */
        try {
            $chain = LedgerChain::verify($company->id);
        } catch (\Throwable $e) {
            $broken++;
            $this->didNotRun($company, 'ledger_chain', $e);
            $this->wrong['ledger_chain'] = __('core.books_broken.chain');
            $chain = ['ok' => true];
        }

        if (! $chain['ok']) {
            $broken++;
            $this->wrong['ledger_chain'] = __('core.books_broken.chain');

            /*
             * তিনটা আলাদা ঘটনা, তিনটা আলাদা বাক্য।
             *
             * একটায় একটা অঙ্ক বদলেছে আর কোথায় বদলেছে তা জানা যায়;
             * অন্যটায় **শেষ থেকে সারি সরানো হয়েছে**, আর তখন দেখানোর
             * মতো কোনো ভাঙা সারি নেই — যেটা নেই সেটাই ভাঙা। একই
             * বার্তা দিলে দ্বিতীয়টায় `#0` ছাপা হত, আর যিনি পড়তেন
             * তিনি ভুল জায়গায় খুঁজতেন।
             */
            /*
             * ⭐ তৃতীয় বাক্যটা — সিল ছাড়া সারি, ২১ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ এটা বাকি দুইটার চেয়ে **খারাপ খবর**: ঐ দুইটায় যা ছিল
             * তা বদলেছে, এখানে **যা ছিল না তা যোগ হয়েছে**। ⓘ তাই
             * বার্তাটা ব্যাকআপ মেলানোর কথা বলে না — বলে ঐ সারিটা
             * কোথা থেকে এল সেটা খুঁজতে।
             */
            $message = $chain['reason'] === LedgerChain::UNSEALED
                ? sprintf(
                    'খতিয়ানে সিল ছাড়া একটা সারি আছে — %s · সারি #%d। ইঞ্জিন দিয়ে বসানো '
                    .'প্রতিটা সারির সিল থাকে, তাই এটা অ্যাপের বাইরে দিয়ে ঢোকানো হয়েছে। '
                    .'ঐ সারিটা কে আর কীভাবে বসাল তা খুঁজুন — ব্যাকআপ ফেরানো এর উত্তর নয়।',
                    $company->code,
                    (int) $chain['broken_at'],
                )
                : ($chain['reason'] === LedgerChain::TAIL
                ? sprintf(
                    'খতিয়ানের শেষ দিক থেকে সারি সরানো হয়েছে — %s। বাকি সারিগুলো নিজেদের মধ্যে '
                    .'মেলে, কিন্তু সংখ্যাটা মেলে না: মাথায় %d, খতিয়ানে %d। ব্যাকআপের সাথে মিলিয়ে দেখুন।',
                    $company->code,
                    (int) $chain['expected'],
                    (int) $chain['checked'],
                )
                : sprintf(
                    'খতিয়ানের চেইন ভেঙেছে — %s · সারি #%d-এ। এর আগের সারিগুলো অক্ষত। '
                    .'কেউ অ্যাপের বাইরে দিয়ে খাতা বদলেছে, নাহলে APP_KEY বদলে গেছে।',
                    $company->code,
                    (int) $chain['broken_at'],
                ));

            $this->error($message);
            logger()->critical($message, ['company' => $company->code, 'entry' => $chain['broken_at']]);
        }

        try {
            foreach ($registry->all() as $check) {
                try {
                    $findings = $check->run();
                } catch (\Throwable $e) {
                    $broken++;
                    $this->didNotRun($company, $check->key, $e);
                    $this->wrong[$check->key] = $check->label;

                    continue;
                }

                if ($findings === []) {
                    continue;
                }

                $broken++;
                $this->wrong[$check->key] = $check->label;

                $message = sprintf(
                    'বইয়ের যাচাই ভেঙেছে — %s · %s · %d টি সারি। %s',
                    $company->code,
                    $check->label,
                    count($findings),
                    $check->whenBroken,
                );

                $this->error($message);
                logger()->critical($message, [
                    'company' => $company->code,
                    'check' => $check->key,
                    'findings' => count($findings),
                ]);
            }
        } finally {
            // প্রসঙ্গ রেখে বেরোলে পরের কোম্পানির যাচাই আগেরটার ডেটা দেখত
            CompanyContext::clear();
        }

        if ($broken === 0) {
            $this->line("  {$company->code} — মিলেছে।");
        }

        // ⛔ লগে লেখা যথেষ্ট ছিল না — কেউ লগ পড়েন না ([[TellTheOwnersTheBooksBroke]]); খবর পাঠাতে না পারলেও যাচাই থামে না
        try {
            app(TellTheOwnersTheBooksBroke::class)->tell($company, $this->wrong);
        } catch (\Throwable $e) {
            report($e);
        }

        return $broken;
    }

    /**
     * একটা যাচাই ভুলে থেমেছে — ভাঙা গোনা হয়, কোম্পানি ও যাচাইয়ের নাম ধরে চিৎকার।
     *
     * ⓘ "মিলেছে" নয়: ফল জানা নেই মানে মিলেছে নয় (ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬)।
     */
    private function didNotRun(Company $company, string $check, \Throwable $e): void
    {
        $message = sprintf(
            'বইয়ের যাচাই চলেনি — %s · %s · %s',
            $company->code,
            $check,
            $e->getMessage(),
        );

        $this->error($message);
        logger()->critical($message, [
            'company' => $company->code,
            'check' => $check,
            'error' => $e->getMessage(),
        ]);
    }
}
