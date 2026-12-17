<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Tests\TestCase;

/**
 * টাকা কখনো float নয় — প্ল্যান WP-0.2, §৯.৪-এর সাত নম্বর।
 *
 * ── কেন এটাই সবচেয়ে জরুরি পাহারা ─────────────────────────────────────
 * `0.1 + 0.2 === 0.3` মিথ্যা, প্রতিটা ভাষায়, প্রতিটা যন্ত্রে। ব্যবসার
 * হিসাবে এর ফল একরকম দেখতে হয় সবসময়: **একটা ট্রায়াল ব্যালেন্স যেখানে
 * ডেবিট আর ক্রেডিটের পার্থক্য ০.০১ টাকা।**
 *
 * ওই এক পয়সাটা কোনো এন্ট্রির ভুল নয়, তাই খুঁজে পাওয়া যায় না। হিসাবরক্ষক
 * সারাদিন খোঁজেন, শেষে "সমন্বয়" নামে একটা এন্ট্রি দিয়ে মিলিয়ে দেন — আর
 * তখন খাতাটা মিলল ঠিকই, কিন্তু সত্যি বলা বন্ধ করল।
 *
 * তাই ABOS-এ টাকা DECIMAL(18,4), আর অঙ্ক bcmath দিয়ে। এই পরীক্ষাটা
 * দুইটা দিক থেকে সেটা পাহারা দেয়:
 *
 *   ১. ডাটাবেজে কোথাও float/double কলাম নেই
 *   ২. প্রতিটা decimal কলাম মডেলে decimal হিসেবেই ফেরে
 *
 * দ্বিতীয়টা ছাড়া প্রথমটা যথেষ্ট নয়: কলামটা DECIMAL হলেও PHP-তে cast না
 * থাকলে PDO ওটা string দেয় আর কেউ `(float)` করে ফেললে ক্ষতিটা ঠিক
 * একই — শুধু ডাটাবেজের বদলে মেমোরিতে।
 */
class MoneyIsNeverAFloatTest extends TestCase
{
    use RefreshDatabase;

    /**
     * যেসব decimal কলাম টাকা নয়।
     *
     * পরিমাণ ও হারও DECIMAL, আর ওগুলোতেও cast থাকা উচিত — তাই তালিকাটা
     * খালি। কোনোদিন সত্যিই ব্যতিক্রম লাগলে কারণসহ এখানে লিখতে হবে,
     * আর সেটাই উদ্দেশ্য: ব্যতিক্রমটা একটা সিদ্ধান্ত হোক, অভ্যাস নয়।
     *
     * @return array<string, string> "table.column" => কারণ
     */
    private static function notMoney(): array
    {
        return [];
    }

    /**
     * ডাটাবেজে একটাও ভাসমান সংখ্যা নেই।
     *
     * মাইগ্রেশনের কোড না পড়ে সত্যিকারের স্কিমা দেখা হয় — কারণ প্রশ্নটা
     * "কেউ কী লিখেছিল" নয়, "টেবিলে আসলে কী আছে"। একটা মাইগ্রেশন পরে
     * আরেকটা কলাম বদলে দিলে কোড পড়ে সেটা ধরা যেত না।
     */
    public function test_no_column_anywhere_is_a_floating_point_number(): void
    {
        $floats = [];

        foreach ($this->columns() as $column) {
            if (in_array(strtolower($column->data_type), ['float', 'double', 'real'], true)) {
                $floats[] = "{$column->table_name}.{$column->column_name} ({$column->data_type})";
            }
        }

        sort($floats);

        // ⓘ কলামই না পড়লে উপরের খোঁজাটা অর্থহীন — খালি হাতে সবুজ।
        $this->assertGreaterThan(100, count($this->columns()),
            'ডাটাবেজের কলামই পড়া হয়নি — এই পরীক্ষাটা তখন কিছুই দেখছে না।');

        $this->assertSame([], $floats, implode("\n", [
            'এই কলামগুলো ভাসমান সংখ্যা। টাকা হলে একদিন ট্রায়াল ব্যালেন্সে',
            'এক পয়সার পার্থক্য আসবে, আর সেটা কোনো এন্ট্রি ধরে খুঁজে পাওয়া যাবে না।',
            'DECIMAL(18,4) ব্যবহার করুন।',
            ...$floats,
        ]));
    }

    /**
     * প্রতিটা decimal কলাম মডেলেও decimal।
     *
     * ── কেন cast না থাকলে সমস্যা ─────────────────────────────────────
     * cast ছাড়া মানটা string হয়ে আসে ("1200.0000")। বেশিরভাগ জায়গায়
     * সেটা ঠিকই চলে, কারণ bcmath string-ই চায়। কিন্তু একটা জায়গায়
     * কেউ `+` লিখলে PHP নিজে থেকেই float বানিয়ে ফেলে — আর তখন ভুলটা
     * নীরবে ঢোকে, ঠিক যে দুইটা সংখ্যা যোগ করা হচ্ছিল সেখানেই।
     *
     * cast থাকলে মানটা সবসময় নির্দিষ্ট দশমিক ঘরের string হয়ে ফেরে,
     * আর তুলনা ও যোগ দুইটাই অনুমান করা যায়।
     */
    public function test_every_decimal_column_is_cast_as_a_decimal_on_its_model(): void
    {
        $tables = [];

        foreach ($this->columns() as $column) {
            if (strtolower($column->data_type) === 'decimal') {
                $tables[$column->table_name][] = $column->column_name;
            }
        }

        $uncast = [];
        $modelled = 0;

        foreach ($this->models() as $model) {
            $table = $model->getTable();

            if (! isset($tables[$table])) {
                continue;
            }

            $modelled++;
            $casts = $model->getCasts();

            foreach ($tables[$table] as $column) {
                if (array_key_exists("{$table}.{$column}", self::notMoney())) {
                    continue;
                }

                $cast = $casts[$column] ?? null;

                if ($cast === null || ! str_starts_with((string) $cast, 'decimal:')) {
                    $uncast[] = $table.'.'.$column
                        .'  ('.$model::class.' — '.($cast === null ? 'কোনো cast নেই' : "cast: {$cast}").')';
                }
            }
        }

        sort($uncast);

        $this->assertGreaterThan(10, $modelled,
            'মডেলগুলোই পড়া হয়নি — এই পরীক্ষাটা তখন কিছুই দেখছে না।');

        $this->assertSame([], $uncast, implode("\n", [
            'এই কলামগুলো ডাটাবেজে DECIMAL, কিন্তু মডেলে decimal নয়।',
            "মান string হয়ে ফেরে, আর কেউ '+' লিখলেই PHP float বানিয়ে ফেলে।",
            "মডেলের \$casts-এ 'decimal:4' যোগ করুন।",
            ...$uncast,
        ]));
    }

    /**
     * চলতি স্কিমার সব কলাম — অ্যাপের নিজের টেবিলগুলোর।
     *
     * @return list<object>
     */
    private function columns(): array
    {
        $columns = DB::select(
            'SELECT table_name, column_name, data_type
               FROM information_schema.columns
              WHERE table_schema = DATABASE()
              ORDER BY table_name, column_name'
        );

        /*
         * MySQL-এর ড্রাইভারভেদে কলামের নাম বড়/ছোট হাতের হয়, তাই
         * নামগুলো এখানেই এক করে নেওয়া — নাহলে পরীক্ষাটা এক যন্ত্রে
         * চলত আর অন্যটায় নীরবে খালি তালিকা দেখাত।
         */
        return array_map(function (object $row): object {
            $values = array_change_key_case((array) $row);

            return (object) [
                'table_name' => $values['table_name'],
                'column_name' => $values['column_name'],
                'data_type' => $values['data_type'],
            ];
        }, $columns);
    }

    /**
     * অ্যাপের প্রতিটা Eloquent মডেল — হাতে লেখা তালিকা নয়।
     *
     * @return list<Model>
     */
    private function models(): array
    {
        $models = [];

        foreach ([app_path('Models'), ...glob(app_path('Modules').DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'Models') ?: []] as $directory) {
            foreach (glob($directory.DIRECTORY_SEPARATOR.'*.php') ?: [] as $file) {
                $class = $this->classFor($file);

                if ($class === null || ! is_subclass_of($class, Model::class)) {
                    continue;
                }

                $reflection = new ReflectionClass($class);

                if ($reflection->isAbstract()) {
                    continue;
                }

                $models[] = new $class;
            }
        }

        return $models;
    }

    /** ফাইলের পথ থেকে ক্লাসের পুরো নাম — namespace লাইনটা পড়ে। */
    private function classFor(string $file): ?string
    {
        $source = file_get_contents($file);

        if ($source === false || preg_match('/^namespace\s+([^;]+);/m', $source, $matches) !== 1) {
            return null;
        }

        $class = trim($matches[1]).'\\'.basename($file, '.php');

        return class_exists($class) ? $class : null;
    }

    /**
     * যেখানে `(float)` ইচ্ছাকৃত, আর কেন।
     *
     * ── কেন তালিকা, কেন নিষেধ নয় ────────────────────────────────────
     * সব cast ক্ষতিকর নয়। তিন রকম ব্যবহার বৈধ:
     *
     *   ১. **তুলনা** — `(float) $line['qty'] > 0` কেবল ছাঁকে, যোগ করে
     *      না। ভুল হলে সারিটা বাদ পড়ত, সংখ্যা ভুল হত না।
     *   ২. **ব্রাউজারে পাঠানো** — JSON-এ যাওয়ার পর ওটা JavaScript-এর
     *      সংখ্যা হবেই; ওখানে bcmath বলে কিছু নেই। খাতায় বসার সংখ্যা
     *      সবসময় সার্ভারে আবার হিসাব হয়।
     *   ৩. **টাকা নয়** — ফাইলের আকার, সাজানোর চাবি।
     *
     * তালিকাটা নিষেধের চেয়ে ভালো: প্রতিটা ব্যতিক্রম একটা **সিদ্ধান্ত**
     * হয়ে থাকে, অভ্যাস নয়। নতুন কোনো cast এলে এই পরীক্ষা ভাঙে, আর
     * যিনি লিখেছেন তাঁকে এখানে কারণ লিখতে হয়।
     *
     * @var array<string, string> ফাইল => কারণ
     */
    /** চার বোর্ডের একই কারণ — একবার লেখা, প্রতিটা ফাইলে একই সত্য */
    private const BOARD_FIGURES = 'বোর্ডের দেখানো অঙ্ক — ভাগ, বৃদ্ধি %, চার্টের মাপ, ছোট করে দেখানো টাকা (৳ লাখ/কোটি); জমা বা পোস্ট হয় না, সমান-কিনা মেলানো হয় না';

    private const FLOAT_IS_DELIBERATE = [
        'app/Modules/Pos/Dashboard/RetailDashboard.php' => 'রিটেইল ড্যাশবোর্ডের চার্টের আঁকার মাপ (বারের উচ্চতা, পাইয়ের ভাগ) — টাকা bcmath স্ট্রিং-এ থাকে, float কেবল ছবির জন্য; কোথাও জমা, খাতা বা মেলানোয় যায় না',
        'app/Modules/Mail/Http/Controllers/MailAdminController.php' => 'মেইলবক্সের জায়গার যোগ MB থেকে GB — দেখানোর মাপ, টাকা নয়',
        'app/Modules/Mail/Services/CpanelMailHost.php' => 'মেইলবক্সের ব্যবহৃত জায়গা (MB) — সার্ভারের মাপ, টাকা নয়',
        'app/Modules/Mail/Resources/views/admin/index.blade.php' => 'মেইলবক্সের জায়গা GB-তে আর ভরা % — দেখানোর মাপ, টাকা নয়',
        // ⭐ বার্তা ও কল (মালিক "ok", ২১ নভেম্বর ২০২৬) — টাকা বা পরিমাণ নয়; কোথাও জমা, খাতা বা মেলানোয় যায় না
        'app/Modules/Messaging/Services/MessengerService.php' => 'ভয়েস বার্তার ঢেউয়ের দাগ — ০ থেকে ১-এর মাঝে, বড়জোর ৬৪টা, কেবল আঁকার মাপ',
        'app/Modules/Messaging/Services/MessengerPresenter.php' => 'পাঠানো অবস্থানের অক্ষাংশ/দ্রাঘিমাংশ — মানচিত্রের বিন্দু, টাকা নয়',
        // ⭐ লেখার চওড়া মিলিমিটারে (লেজারের পাতা ভাগ, ১৫ নভেম্বর ২০২৬) — কাগজের মাপ, টাকা নয়; কোথাও জমা বা মেলানো হয় না
        'app/Core/Engines/Print/PrintEngine.php' => 'mPDF-এর GetStringWidth মিলিমিটার দেয় — পাতায় কোন সারি কয় লাইনে ভাঙবে তার মাপ',
        // ⭐ চার মডিউলের বোর্ড (মালিকের চূড়ান্ত নমুনা, ১০ নভেম্বর ২০২৬ রাত) — ভাগ, বৃদ্ধি %, চার্টের মাপ আর ছোট করে দেখানো অঙ্ক (৳ লাখ/কোটি, এক দশমিক);
        //   কোথাও জমা হয় না, খাতায় ওঠে না, সমান-কিনা মেলানো হয় না; বইয়ের সাথে মেলার অঙ্ক (নিট, সম্পদ, জের) bcmath-এ। ⓘ পরের ধাপে bcmath-এ আনা — fe-র তালিকায়
        'app/Modules/Accounts/Dashboard/AccountsBoard.php' => self::BOARD_FIGURES,
        // ⭐ নতুন "ABOS"-এর গোটা-ব্যবসার বোর্ড (মালিকের নমুনা v11, ১৯ নভেম্বর ২০২৬) — চার্টের দণ্ড-রেখার মাপ, ভাগের %, স্পার্কলাইন;
        //   দেখানো টাকার অঙ্ক নিজে bcmath-এ আসে (Money), float কেবল আঁকার মাপে — জমা, খাতা বা মেলানোয় যায় না
        'app/Modules/Executive/Services/HomeBoard.php' => self::BOARD_FIGURES,
        'app/Modules/Accounts/Resources/views/dashboard/board-pipeline.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Accounts/Resources/views/dashboard/board-review.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Accounts/Resources/views/dashboard/board-statements.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Accounts/Resources/views/dashboard/board-trends.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Finance/Dashboard/FinanceBoard.php' => self::BOARD_FIGURES,
        'app/Modules/Finance/Resources/views/dashboard/board-capital.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Finance/Resources/views/dashboard/board-holdings.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Finance/Resources/views/dashboard/board-liquidity.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Finance/Resources/views/dashboard/board-overview.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Finance/Resources/views/dashboard/board-performance.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Finance/Resources/views/dashboard/board-position.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Finance/Services/FinanceCharts.php' => self::BOARD_FIGURES,
        'app/Modules/Inventory/Dashboard/InventoryBoard.php' => self::BOARD_FIGURES,
        'app/Modules/Inventory/Resources/views/dashboard/board-flow.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Inventory/Resources/views/dashboard/board-intake.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Inventory/Resources/views/dashboard/board-trend.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Inventory/Resources/views/dashboard/board-watch.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Inventory/Resources/views/dashboard/board-yard.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Sales/Dashboard/SalesBoard.php' => self::BOARD_FIGURES,
        'app/Modules/Sales/Resources/views/dashboard/board-customers.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Sales/Resources/views/dashboard/board-mix.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Sales/Resources/views/dashboard/board-path.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Sales/Resources/views/dashboard/board-profit.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Sales/Resources/views/dashboard/board-reach.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Sales/Resources/views/dashboard/board-team.blade.php' => self::BOARD_FIGURES,
        'app/Modules/Sales/Resources/views/dashboard/board-top.blade.php' => self::BOARD_FIGURES,
        // ⭐ সব মডিউলের ড্যাশবোর্ডের গ্রাফ (মালিকের নমুনা RoPEayT7, ২০ নভেম্বর ২০২৬) — SVG-র দণ্ড, বৃত্তচাপ আর বিন্দুর মাপ; টাকা আসে
        //   স্ট্রিং বা পূর্ণসংখ্যা হয়ে, এখানে কেবল আঁকার জন্য float — জমা, খাতা বা মেলানোয় যায় না
        'app/Core/Dashboard/Viz/Svg.php' => self::BOARD_FIGURES,
        'app/Modules/Sales/Assistant/ProductNeedTool.php' => 'কোপাইলটের উত্তরে পরিমাণ দেখানো — পূর্ণ সংখ্যায় কমা বসানো (number_format), হিসাব ForecastEngine-এ',
        'app/Core/Engines/Forecast/ForecastEngine.php' => 'পূর্বাভাস — দিনের গড় হার, সপ্তাহের দিনের গুণক, মজুদ কত দিন চলবে; আনুমানিক সংখ্যা, কোথাও জমা হয় না, খাতায় ওঠে না (কোপাইলট, ১১ নভেম্বর ২০২৬)',
        // ⓘ ৬ অক্টোবর ২০২৬ (ec, পাহারার মিথ্যা লাল): চারটাই টাকা জমা বা গোনা নয় — পড়ে মিলিয়ে দেখা
        'app/Core/Services/LoginPlace.php' => 'লগইনের জায়গা — অক্ষাংশ/দ্রাঘিমাংশ আর নির্ভুলতার মিটার, টাকা নয়',
        'app/Modules/Sales/Http/Requests/DirectSaleRules.php' => 'তুলনা — খরচ শূন্যের বেশি কি না, গোল করার সীমা পেরোল কি না; টাকা জমা হয় সেবায়, bcmath-এ',
        'app/Modules/Sales/Services/DirectSaleOptions.php' => 'কাউন্টারের পর্দার জাভাস্ক্রিপ্টে পাঠানো ভ্যাটের হার আর কেনা দর — দেখানোর সংখ্যা; বিলের সব হিসাব সেবায়, bcmath-এ',
        'app/Core/Engines/Print/PaperLook.php' => 'কাগজের মাপ (মিমি, pt) — A5-এ ×০.৭২/×০.৮৫, টাকা নয় (৩০ সেপ্টেম্বর ২০২৬)',
        'app/Models/Attachment.php' => 'ফাইলের আকার, টাকা নয়',
        'app/Modules/Sales/Resources/views/print/partials/invoice-thermal.blade.php' => 'থার্মালের অক্ষরের মাপ (pt), টাকা নয় (৩০ সেপ্টেম্বর ২০২৬)',
        'app/Modules/Purchase/Http/Controllers/DirectPurchaseController.php' => 'তুলনা — শূন্যের বেশি কি না',
        'app/Modules/Purchase/Http/Controllers/PurchaseBillController.php' => 'তুলনা — দর শূন্যের বেশি কি না (২১ সেপ্টেম্বর ২০২৬)',
        'app/Modules/Purchase/Http/Requests/PaymentRequest.php' => 'তুলনা — খালি সারি ছাঁকা',
        'app/Modules/Purchase/Http/Requests/PurchaseReturnRequest.php' => 'তুলনা — খালি সারি ছাঁকা',
        'app/Modules/Purchase/Services/DirectPurchaseService.php' => 'তুলনা, আর ব্রাউজারে পাঠানো মান',
        'app/Modules/Sales/Http/Controllers/DirectSaleController.php' => 'ব্রাউজারে পাঠানো মান — POS পর্দার JS',
        'app/Modules/Sales/Http/Requests/CollectionRequest.php' => 'তুলনা — খালি সারি ছাঁকা',
        'app/Modules/Sales/Http/Requests/SalesReturnRequest.php' => 'তুলনা — খালি সারি ছাঁকা',

        /*
         * ── ছবি আঁকার সংখ্যা, খাতার নয় (৪ সেপ্টেম্বর ২০২৬) ───────────
         *
         * নিচের প্রতিটা `(float)` একটা **ভাগ করার হর** বা **শতাংশ**
         * তৈরি করে, যেটা শেষে একটা বারের উচ্চতা হয়। কোনোটাই কোনো
         * কাগজে, খাতায় বা রিপোর্টে বসে না।
         *
         * ⭐ চিনে নেওয়ার সহজ চিহ্ন: **তিনটাই শূন্য হলে ১ ফেরায়।** টাকার
         * কোনো মোট কখনো "শূন্য হলে ১" হয় না — কিন্তু ভাগ করার হর হতেই
         * হয়, নাহলে সব মান শূন্যের দিনে পর্দাটা ৫০০ দিত। ⓘ "কিছুই
         * নড়েনি" একটা বৈধ অবস্থা, ত্রুটি নয়।
         *
         * ⚠️ আর এখানে bcmath বসানো ভুল হত: bcmath দেয় স্ট্রিং, আর
         * `max()` ও CSS-এর শতাংশের অঙ্কে ওটা আবার float-এ ফিরত —
         * অর্থাৎ একই কাজ, কেবল এক ধাপ ঘুরে, আর কোডটা পড়া কঠিন হত।
         *
         * ⓘ একই ফাইলগুলোর টাকার ঘরগুলো float ছোঁয় না — মজুদের মূল্য
         * এখন `Money::format()` দিয়ে ছাপা হয় (৪ সেপ্টেম্বর, এই কাজেই)।
         */
        'app/Core/Engines/Dashboard/Breakdown.php' => 'ভাগের মোট — বারের প্রস্থের হর, শূন্য হলে ১',
        'app/Core/Engines/Dashboard/Series.php' => 'গ্রাফের সর্বোচ্চ — মাপনির হর, শূন্য হলে ১',
        'app/Core/Engines/Dashboard/Stat.php' => 'শতাংশ বদল — দেখানোর সংখ্যা, আর গতকাল ০ হলে null',
        'app/Core/Engines/Dashboard/DashboardEngine.php' => 'তুলনা — লেখাটায় সব সংখ্যা শূন্য কি না',
        'app/Modules/Inventory/Resources/views/stock/overview.blade.php' => 'বারের উচ্চতা ও শতাংশ — CSS-এর জন্য',
        // ⭐ লিকুইড গ্লাসের নিয়ন্ত্রণ (মালিক, ২ ডিসেম্বর ২০২৬) — স্বচ্ছতা ০–০.৪, চকচকে ০–১.৫: পর্দার CSS মান, টাকা নয়; কোথাও খাতা বা মেলানোয় যায় না
        'app/Core/Support/GlassPrefs.php' => 'কাচের স্বচ্ছতা আর চকচকের মাপ (০–১.৫) — CSS-এর মান, টাকা নয়',
        // ⓘ কমার্স (fe/commerce-floats, ১৯ ডিসেম্বর ২০২৬) — বাকি সব float সরানো হয়েছে; এই চারটা টাকার হিসাব নয়, বা বাইরের API-র সংখ্যার দাবি
        'app/Modules/Commerce/Couriers/Steadfast.php' => 'Steadfast-এর API cod_amount JSON সংখ্যা হিসেবে চায় — পাঠানোর মুহূর্তের রূপ; হিসাব আর খাতা string-এ, এখানে কিছু যোগ-বিয়োগ হয় না',
        'app/Modules/Commerce/Services/SocialEvents.php' => 'বিজ্ঞাপনের পিক্সেল/Conversions API value, qty, price JSON সংখ্যা চায় — কেবল বাইরে পাঠানোর রূপ, খাতায় ফেরে না',
        'app/Modules/Commerce/Models/Storefront.php' => 'পিকআপের অক্ষাংশ/দ্রাঘিমাংশ — ম্যাপের লিংক, টাকা নয়',
        'app/Modules/Commerce/Services/Reviews.php' => 'রিভিউর গড় তারা (১–৫, এক দশমিক) — দেখানোর মাপ, টাকা নয়',
    ];

    /**
     * কোডের ভেতরে নতুন কোনো `(float)` ঢুকল কি না।
     *
     * ── কেন উপরের দুইটা পরীক্ষা যথেষ্ট ছিল না ───────────────────────
     * ওগুলো **স্কিমা ও cast** পাহারা দেয় — কলামটা DECIMAL কি না, মডেলে
     * decimal হিসেবে ফেরে কি না। কিন্তু কলাম ঠিক থাকলেও কোডের ভেতরে
     * `(float)` লিখে ফেলা যায়, আর তখন ক্ষতিটা হুবহু একই।
     *
     * ঠিক সেটাই ঘটেছিল লট-ট্রেসে: `$recipients->sum(fn ($r) => (float)
     * $r->qty)` — রিকলের মোট পরিমাণটা float-এ যোগ হত। একশো সারিতে
     * ০.১ কেজি করে যোগ করলে ফল ১০ হয় না, আর রিকলে ওই ভুলের মানে হলো
     * কিছু মাল হিসাবের বাইরে থেকে যাওয়া — যে ভুলটা কেউ ধরতেও পারে না,
     * কারণ তালিকাটা দেখে মনে হয় সবাই ধরা পড়েছে।
     *
     * তিনটা পরীক্ষা মিলে তাই তিনটা স্তর: ডাটাবেজ, মডেল, কোড।
     */
    public function test_no_new_float_cast_creeps_into_the_code(): void
    {
        $offenders = [];
        $swept = 0;

        foreach ($this->phpAndBladeFiles() as $path) {
            $swept++;
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen(base_path()) + 1));

            // নিজের ঘরে bcmath-এর মোড়ক লেখা হয়, ওখানে ব্যতিক্রম স্বাভাবিক
            if ($relative === 'app/Core/Support/Money.php') {
                continue;
            }

            $body = $this->withoutComments(file_get_contents($path));

            if (! $this->castsToFloat($body)) {
                continue;
            }

            if (! array_key_exists($relative, self::FLOAT_IS_DELIBERATE)) {
                $offenders[] = $relative;
            }
        }

        $this->assertGreaterThan(500, $swept,
            'ফাইলই পড়া হয়নি — জাল খালি, তাই কিছু ধরা পড়েনি।');

        $this->assertSame([], $offenders, 'টাকা বা পরিমাণ float-এ নেওয়া হয়েছে। ইচ্ছাকৃত হলে FLOAT_IS_DELIBERATE-এ '
            .'কারণসহ লিখুন:
'.implode('
', $offenders));
    }

    /**
     * তালিকাটা যেন পুরনো না হয়।
     *
     * কোনো ফাইল থেকে cast সরে গেলে তালিকার সারিটাও যাওয়া উচিত —
     * নাহলে ছাড়পত্রটা থেকে যায়, আর পরের বার ওই ফাইলে নতুন একটা cast
     * ঢুকলে কেউ ধরতে পারে না।
     */
    public function test_the_deliberate_list_has_no_stale_rows(): void
    {
        $stale = [];

        foreach (self::FLOAT_IS_DELIBERATE as $relative => $why) {
            $path = base_path($relative);

            if (! is_file($path)) {
                $stale[] = $relative.' (ফাইলটাই নেই)';

                continue;
            }

            if (! $this->castsToFloat($this->withoutComments((string) file_get_contents($path)))) {
                $stale[] = $relative.' (cast আর নেই)';
            }
        }

        $this->assertSame([], $stale,
            'FLOAT_IS_DELIBERATE-এ পুরনো সারি:
'.implode('
', $stale));
    }

    /** @return list<string> app-এর প্রতিটা PHP ও Blade ফাইল */
    /**
     * ⭐ নিয়মটা এক জায়গায় — সুইপ আর নিজের পরীক্ষা দুইটাই এটাই ডাকে।
     *
     * ⚠️ দুইবার লিখলে দুইটা আলাদা হয়ে যেত, আর তখন নিজের পরীক্ষাটা
     * সবুজ থাকত অথচ সুইপ চুপচাপ কিছু খুঁজে পাওয়া বন্ধ করে দিত।
     */
    private function castsToFloat(string $code): bool
    {
        return preg_match('/\(float\)|floatval\s*\(|\(double\)/', $code) === 1;
    }

    /**
     * ⭐ পাহারাটা সত্যিই একটা ধরতে পারে — ২১ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ কেন এটা লাগল ─────────────────────────────────────────────
     * একটা নিরপেক্ষ পাঠে দেখা গেল আমাদের কাঠামো-পাহারাগুলোর একটা বড়
     * অংশ **কখনো প্রমাণ করে না যে তারা কিছু ধরতে পারে**। ⚠️ তারা
     * কেবল বলে "কোনো অপরাধী পাইনি" — আর জালটা ছেঁড়া হলেও ঠিক ঐ কথাই
     * বলত।
     *
     * ⓘ তাই জালটাকে একটা **জানা মাছ** খাওয়ানো হয়। ধরতে না পারলে এই
     * পরীক্ষাটা লাল হয়, আর উপরের সুইপের সবুজটা তখন আর বিশ্বাসযোগ্য নয়।
     */
    public function test_the_float_detector_actually_finds_one(): void
    {
        foreach (['$x = (float) $row->amount;', '$x = floatval($y);', '$x = (double) $y;'] as $bad) {
            $this->assertTrue($this->castsToFloat($bad),
                'এই লেখাটায় float cast আছে, অথচ পাহারা ধরতে পারল না: '.$bad);
        }

        /*
         * ⓘ উল্টো দিকটাও — নাহলে একটা পাহারা যা সব কিছুকে অপরাধী বলে,
         * সেও উপরের তিনটা দাবি পাস করে ফেলত।
         */
        foreach (['$x = (int) $y;', '$x = bcadd($a, $b, 4);', '// (float) পুরনো কথা'] as $fine) {
            $this->assertFalse($this->castsToFloat($this->withoutComments($fine)),
                'এখানে float cast নেই, তবু পাহারা অপরাধী বলছে: '.$fine);
        }
    }

    private function phpAndBladeFiles(): array
    {
        $out = [];

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if (in_array($file->getExtension(), ['php'], true)) {
                $out[] = $file->getPathname();
            }
        }

        return $out;
    }

    /**
     * মন্তব্য বাদ — সেখানে cast-এর নাম লেখা থাকতেই পারে।
     *
     * "এখানে আগে `(float)` ছিল, কেন সরানো হলো" — ওটা ব্যাখ্যা, অপরাধ
     * নয়। না ছাঁটলে এই পরীক্ষা নিজের ব্যাখ্যাটাকেই ধরত, আর তখন লেখা
     * বন্ধ করে দিতে হত।
     */
    private function withoutComments(string $code): string
    {
        $code = preg_replace('/\{\{--.*?--\}\}/su', '', $code);
        $code = preg_replace('!/\*.*?\*/!su', '', $code);

        return preg_replace('!//.*!', '', $code);
    }
}
