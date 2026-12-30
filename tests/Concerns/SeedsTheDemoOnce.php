<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Core\Support\CompanyContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\DatabaseTransactionsManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

/**
 * ⭐ ডেমোর বীজ প্রতি পরীক্ষায় নয়, একবার — Mac-এর পরীক্ষার গতি (CO-র OK, ২২ ডিসেম্বর ২০২৬)।
 *
 * ── কেন ───────────────────────────────────────────────────────────────
 * ২,৮৯৬টা পরীক্ষা-ফাইল setUp-এ `$this->seed(DemoSeeder::class)` ডাকে। মাপে (abos_test_prof): বীজ প্রতিবার ৭.২–৮.৭ সে,
 * ১১,৭৫৮টা query; পরীক্ষার আসল কাজ ~৭০ ms। ⛔ অর্থাৎ সময়ের ~৮০% একই বীজ বসিয়ে লেনদেন শেষে মুছে ফেলা — লেনে মিনিটে ~৬টা পরীক্ষা।
 *
 * ── কী করে ────────────────────────────────────────────────────────────
 * পাশে একটা কপি ডাটাবেজ (`<নাম>_seeded`): মূলের স্কিমা + মাইগ্রেশনের সারি, তার উপর DemoSeeder — ঠিক পরীক্ষার মতোই
 * একটা লেনদেনে, পরীক্ষার লেনদেন-ব্যবস্থাপক বসিয়ে — তারপর commit। যোগ্য পরীক্ষা লেনদেন খোলার আগে ঐ কপিতে বসে, আর তার
 * প্রথম `seed(DemoSeeder)` কিছু করে না; পরীক্ষা নিজের লেনদেনে চলে আর শেষে rollback — আগের মতোই।
 *
 * ── ⛔ পাহারা ──────────────────────────────────────────────────────────
 *  ১. কেবল চাইলে: `ABOS_TEST_SEED_ONCE=1` (Mac-এর treerun2.sh)। না থাকলে কিছুই বদলায় না।
 *  ২. কেবল যেখানে বীজই প্রথম কাজ — setUp-এ `parent::setUp()`-এর পরে, বা (নিজের setUp না থাকলে) পরীক্ষা-পদ্ধতির প্রথম লাইন —
 *     আর ফাইলে দ্বিতীয় সংযোগ / DDL / migrate / বাইরের প্রসেস / #[Before] নেই; নইলে পুরনো পথ ([[seedsTheDemoFirst()]])।
 *  ৩. সময় বসানো থাকলে (Carbon test-now) পুরনো পথ; দিন বদলালে বা কপি ১৫ মিনিটের বেশি পুরনো হলে নতুন করে বানানো —
 *     বীজের তারিখ "আজ" ধরে বসে।
 *  ৪. প্রতিটা পরীক্ষার পরে: লেনদেন হারালে (DDL-এর implicit commit) বা কপির সারির সংখ্যা বদলালে কপি বাতিল, পরেরটা নতুন
 *     বানায়, আর STDERR-এ সতর্কবার্তা।
 */
trait SeedsTheDemoOnce
{
    /** কপির নাম|দিন — কোন কপি কবে বানানো */
    private static ?string $seededFor = null;

    private static int $seededAt = 0;

    /** কপির প্রতিটা টেবিলের সারি — বানানোর ঠিক পরে */
    private static string $seededMarks = '';

    private static string $markQuery = '';

    /** @var array<class-string, bool> */
    private static array $seedEligible = [];

    /** এই পরীক্ষা কপিতে বসেছে — প্রথম seed(DemoSeeder) কিছু করবে না */
    private bool $seedAlreadyThere = false;

    private const SEED_FRESH_FOR = 900;

    /** এই প্রসেসে কয়টা পরীক্ষা শুরু হয়েছে — আগে-বসানো স্কিমা কেবল প্রথমটাই মানে */
    private static int $testsStarted = 0;

    /**
     * ⭐ আগে-বসানো স্কিমা (Mac-এর treerun2.sh, ABOS_TEST_PREMIGRATED=1) — migrate:fresh-এর ~১১৫ সে বাঁচানো।
     *
     * ⓘ treerun2 একই কোডের (app/database/config-এর git tree) migrate:fresh-এর ফল mysqldump রাখে আর রানের আগে মূল
     *   ডাটাবেজে বসায়। ⛔ মানা হয় কেবল তখন: (ক) এটা প্রসেসের প্রথম পরীক্ষা — আগের কোনো পরীক্ষা কিছু লিখে যায়নি; (খ) চালানো
     *   মাইগ্রেশনের তালিকা হুবহু মাইগ্রেশন-ফাইলের তালিকা। নইলে RefreshDatabase আগের মতোই migrate:fresh চালায়।
     */
    protected function trustTheLoadedSchema(): void
    {
        if (self::$testsStarted++ > 0 || getenv('ABOS_TEST_PREMIGRATED') !== '1' || RefreshDatabaseState::$migrated
            || ! in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            return;
        }

        if ($this->everyMigrationFileHasRun()) {
            RefreshDatabaseState::$migrated = true;
        }
    }

    /**
     * ⓘ চালানো মাইগ্রেশনের তালিকা হুবহু মাইগ্রেশন-ফাইলের তালিকা কি না — আগে-বানানো স্কিমা মানার একমাত্র শর্ত।
     */
    private function everyMigrationFileHasRun(): bool
    {
        try {
            $migrator = $this->app['migrator'];

            if (! $migrator->repositoryExists()) {
                return false;
            }

            $files = array_keys($migrator->getMigrationFiles(array_merge([$this->app->databasePath('migrations')], $migrator->paths())));
            $ran = $migrator->getRepository()->getRan();
            sort($files);
            sort($ran);
        } catch (\Throwable) {
            return false;
        }

        if ($files === $ran) {
            return true;
        }

        fwrite(STDERR, "\n⚠️ আগে-বসানো স্কিমা মেলে না (ফাইল ".count($files).', চালানো '.count($ran)."), migrate:fresh চলছে।\n");

        return false;
    }

    /**
     * ⭐ রানের মাঝের `migrate:fresh`-ও আগে-বানানো কপি থেকে (৩০ ডিসেম্বর ২০২৬)।
     *
     * ⛔ "দুইজন একসাথে" পরীক্ষা আসল কমিট করে, তাই নিজে একবার আর পরের পরীক্ষা আরেকবার গোড়া থেকে বানায় — প্রতিবার ~২ মিনিট,
     *   ২০টার বেশি ফাইলে। ⓘ ABOS_TEST_SCHEMA_DUMP = একই কোডের migrate:fresh-এর mysqldump (treerun2.sh)।
     * ⓘ ফল একই: ডাটাবেজ পুরো ফেলে নতুন, একই স্কিমা আর মাইগ্রেশনের নিজের বসানো সারি। তালিকা না মিললে বা বসানো না গেলে
     *   false — তখন আসল migrate:fresh চলে।
     */
    private function loadTheSchemaDump(): bool
    {
        $dump = (string) getenv('ABOS_TEST_SCHEMA_DUMP');
        $name = (string) config('database.default');
        $settings = (array) config("database.connections.{$name}");
        $database = (string) ($settings['database'] ?? '');

        if ($dump === '' || ! is_file($dump) || ($settings['driver'] ?? '') !== 'mysql' || ! str_starts_with($database, 'abos_test')) {
            return false;
        }

        $this->refuseToTouchRealData();

        $db = DB::connection($name);
        $db->unprepared("DROP DATABASE IF EXISTS `{$database}`");
        $db->unprepared("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $db->unprepared("USE `{$database}`");

        $client = proc_open(
            ['mysql', '-h'.$settings['host'], '-P'.$settings['port'], '-u'.$settings['username'], $database],
            [0 => ['file', $dump, 'r'], 1 => ['file', '/dev/null', 'w'], 2 => STDERR],
            $pipes,
            null,
            ['MYSQL_PWD' => (string) $settings['password']] + getenv(),
        );

        return is_resource($client) && proc_close($client) === 0 && $this->everyMigrationFileHasRun();
    }

    public function artisan($command, $parameters = [])
    {
        // ⓘ কেবল খালি `migrate:fresh` — --seed বা অন্য কিছু চাইলে আসলটাই
        if ($command === 'migrate:fresh' && array_filter($parameters) === [] && $this->loadTheSchemaDump()) {
            return 0;
        }

        return parent::artisan($command, $parameters);
    }

    /**
     * ⓘ setUpTraits()-এ, RefreshDatabase লেনদেন খোলার আগে।
     */
    protected function sitOnTheSeededCopy(): void
    {
        if (getenv('ABOS_TEST_SEED_ONCE') !== '1' || ! $this->seedsTheDemoFirst()) {
            return;
        }

        if (Carbon::hasTestNow() || CarbonImmutable::hasTestNow()) {
            return;
        }

        $name = (string) config('database.default');

        if (config("database.connections.{$name}.driver") !== 'mysql') {
            return;
        }

        $main = (string) config("database.connections.{$name}.database");

        if (! str_starts_with($main, 'abos_test')) {
            return;
        }

        // ⓘ মূল ডাটাবেজ এখনো মাইগ্রেট হয়নি (প্রসেসের প্রথম, বা লেনদেন হারানোর পরে) — এই পরীক্ষা পুরনো পথে, RefreshDatabase
        //   নিজেই migrate:fresh চালায়; কপি বানায় পরের যোগ্য পরীক্ষা। ⓘ মাইগ্রেশন এখানে নয় — একটাই জায়গায় থাকুক।
        if (! RefreshDatabaseState::$migrated) {
            return;
        }

        $copy = $main.'_seeded';

        if (self::$seededFor !== $copy.'|'.date('Ymd')
            || time() - self::$seededAt > self::SEED_FRESH_FOR) {
            $this->buildTheSeededCopy($name, $main, $copy);
        }

        $this->onDatabase($name, $copy);
        $this->seedAlreadyThere = true;

        // ⓘ RefreshDatabase-এর rollback-এর আগে — লেনদেন বেঁচে আছে কি না
        $this->beforeApplicationDestroyed(function () use ($name): void {
            try {
                $alive = DB::connection($name)->getPdo()->inTransaction();
            } catch (\Throwable) {
                $alive = false;
            }

            if (! $alive) {
                $this->dropTheSeededCopy('লেনদেন হারিয়েছে (DDL-এর implicit commit?)');
            }
        });
    }

    /**
     * ⓘ parent::setUpTraits()-এর পরে ডাকা — RefreshDatabase-এর rollback-এর পরে চলে, কপি অক্ষত কি না।
     */
    protected function checkTheSeededCopyAfterwards(): void
    {
        if (! $this->seedAlreadyThere) {
            return;
        }

        $name = (string) config('database.default');

        $this->beforeApplicationDestroyed(function () use ($name): void {
            if (self::$seededFor === null) {
                return;
            }

            try {
                $now = $this->seededMarks($name);
            } catch (\Throwable $e) {
                $this->dropTheSeededCopy('গোনা গেল না: '.$e->getMessage());

                return;
            }

            if ($now !== self::$seededMarks) {
                $this->dropTheSeededCopy('সারির সংখ্যা বদলেছে');
            }
        });
    }

    public function seed($class = 'Database\\Seeders\\DatabaseSeeder')
    {
        if ($this->seedAlreadyThere && is_string($class) && ltrim($class, '\\') === DemoSeeder::class) {
            $this->seedAlreadyThere = false;

            // ⛔ বীজ শেষে যা রেখে যায়, তা-ই — DemoSeeder-এর শেষ কাজ CompanyContext::clear()। না মুছলে আগের পরীক্ষার
            //   কোম্পানি (static) থেকে যায়, আর কোম্পানির দেয়াল অন্য কোম্পানির সারি লুকায় (nL3: ৯১টা "Branch নেই")।
            CompanyContext::clear();

            return $this;
        }

        return parent::seed($class);
    }

    private function buildTheSeededCopy(string $name, string $main, string $copy): void
    {
        $this->onDatabase($name, $main);

        if (! str_starts_with($copy, 'abos_test') || $copy === $main) {
            throw new RuntimeException("⛔ বীজের কপির নাম '{$copy}' — abos_test… নয়।");
        }

        $db = DB::connection($name);
        $db->unprepared("DROP DATABASE IF EXISTS `{$copy}`");
        $db->unprepared("CREATE DATABASE `{$copy}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $tables = array_map(fn ($r) => (string) array_values((array) $r)[0],
            $db->select("SHOW FULL TABLES FROM `{$main}` WHERE Table_type = 'BASE TABLE'"));

        $db->unprepared('SET FOREIGN_KEY_CHECKS = 0');
        $db->unprepared("USE `{$copy}`");

        try {
            foreach ($tables as $t) {
                $create = (string) array_values((array) $db->selectOne("SHOW CREATE TABLE `{$main}`.`{$t}`"))[1];
                $db->unprepared($create);

                // ⓘ মাইগ্রেশন যে সারি বসায় (migrations, ডিফল্ট তালিকা …) — তৈরি-করা কলাম বাদে
                if ($db->selectOne("SELECT 1 AS x FROM `{$main}`.`{$t}` LIMIT 1") !== null) {
                    $cols = array_map(fn ($c) => '`'.$c->COLUMN_NAME.'`', $db->select(
                        "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND EXTRA NOT LIKE '%GENERATED%' ORDER BY ORDINAL_POSITION",
                        [$main, $t]
                    ));
                    $list = implode(', ', $cols);
                    $db->statement("INSERT INTO `{$copy}`.`{$t}` ({$list}) SELECT {$list} FROM `{$main}`.`{$t}`");
                }
            }
        } finally {
            $db->unprepared('SET FOREIGN_KEY_CHECKS = 1');
        }

        $this->onDatabase($name, $copy);

        // ⓘ পরীক্ষার setUp যা বসায় (Http-এর নকল, config) — বীজ ঠিক সেই অবস্থায়, যেমন আগে পরীক্ষার ভেতরে বসত
        $this->theTestDefaults();

        $db = DB::connection($name);
        $manager = new DatabaseTransactionsManager([$name]);
        $this->app->instance('db.transactions', $manager);
        $db->setTransactionManager($manager);
        $dispatcher = $db->getEventDispatcher();
        $db->unsetEventDispatcher();
        $db->beginTransaction();
        $db->setEventDispatcher($dispatcher);

        try {
            parent::seed(DemoSeeder::class);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            self::$seededFor = null;

            throw $e;
        }

        $this->app->forgetInstance('db.transactions');

        $this->spreadTheNextIds($db, $copy);

        self::$markQuery = 'SELECT CONCAT_WS(\',\', '.implode(', ', array_map(
            fn ($t) => "(SELECT COUNT(*) FROM `{$t}`)", $tables)).') AS m';
        self::$seededMarks = $this->seededMarks($name);
        self::$seededFor = $copy.'|'.date('Ymd');
        self::$seededAt = time();

        // ⓘ পরীক্ষাটা নতুন সংযোগে শুরু করে — বীজের সময়ের অবস্থা বয়ে না নিয়ে
        DB::purge($name);
    }

    /**
     * ⭐ প্রতিটা টেবিলের পরের id আলাদা উঁচু সংখ্যা থেকে (Tab3-র প্রস্তাব ক, CO-র "হ্যাঁ", ২২ ডিসেম্বর ২০২৬) — পরীক্ষায় নতুন সারির
     *   id "1" বা অন্য টেবিলের id-র সমান ধরে নেওয়ার ভুল তখন চুপচাপ পাস করে না: k-তম টেবিল শুরু করে (k+1) × ১০ লাখ থেকে।
     * ⓘ কেবল `ABOS_TEST_ID_GAP=1` হলে — নইলে পুরনো পথের সাথে ফল মেলানো (নতুন পথ যাচাই) আর এক থাকে না। বীজের পরে, কমিটের পরে:
     *   ডেমোর নিজের id আগের মতোই, শুধু পরীক্ষায় বানানো সারি উঁচু id পায়; রোলব্যাক InnoDB-তে id ফেরায় না, তাই সারা প্রক্রিয়ায় আলাদা থাকে।
     * ⛔ কেবল int/bigint — tinyint/smallint/mediumint-এ এত বড় সংখ্যা ধরে না।
     */
    private function spreadTheNextIds(ConnectionInterface $db, string $copy): void
    {
        if (getenv('ABOS_TEST_ID_GAP') !== '1') {
            return;
        }

        $tables = array_map(fn ($r) => (string) $r->TABLE_NAME, $db->select(
            "SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND EXTRA LIKE '%auto_increment%' AND DATA_TYPE IN ('int', 'bigint') ORDER BY TABLE_NAME",
            [$copy]
        ));

        foreach ($tables as $k => $t) {
            $db->unprepared("ALTER TABLE `{$copy}`.`{$t}` AUTO_INCREMENT = ".(($k + 1) * 1000000));
        }
    }

    /**
     * ⓘ শত শত টেবিলের এক SELECT — prepared হলে MySQL টেবিলের সংজ্ঞার ক্যাশ (table_definition_cache) ছাপিয়ে 1615
     *   "Prepared statement needs to be re-prepared" দেয় (nL2, ২৩ ডিসেম্বর ২০২৬: লম্বা লেনে ৪টা পরীক্ষা এখানে লাল)।
     *   সরাসরি টেক্সট কোয়েরিতে (PDO::query) prepare নেই, তাই re-prepare-ও নেই; ⓘ তবু 1615 এলে আরও দুইবার।
     */
    private function seededMarks(string $name): string
    {
        // ⓘ কোনো পরীক্ষা শেষে সংযোগ ছেড়ে দিলে (disconnect) getPdo() খালি — তখন "গোনা গেল না" বলে কপিটাই ফেলা হত, আর পরের
        //   পরীক্ষা পুরো বীজ আবার বানাত (i23d, ২৩ ডিসেম্বর ২০২৬: Shell-এ ২০৪ বার, রান কয়েক ঘণ্টা ধীর)। আবার জুড়ে নিয়ে গোনা।
        if (DB::connection($name)->getPdo() === null) {
            DB::reconnect($name);
        }
        $pdo = DB::connection($name)->getPdo();

        // ⓘ PDO::query-ও সার্ভারে prepare করে যদি ATTR_EMULATE_PREPARES বন্ধ থাকে (লারাভেলের নিজের মান) — dw2, ২৩ ডিসেম্বর ২০২৬:
        //   ৪৯টা পরীক্ষা এখানেই 1615। এই এক কোয়েরির জন্য নকল-prepare চালু = খাঁটি টেক্সট কোয়েরি (COM_QUERY), পরে আগের মান ফেরত।
        $emulated = (bool) $pdo->getAttribute(\PDO::ATTR_EMULATE_PREPARES);
        $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, true);

        try {
            for ($try = 1; ; $try++) {
                try {
                    $stmt = $pdo->query(self::$markQuery);

                    return (string) ($stmt === false ? '' : $stmt->fetchColumn());
                } catch (\PDOException $e) {
                    if ($try >= 3 || ! str_contains($e->getMessage(), '1615')) {
                        throw $e;
                    }
                }
            }
        } finally {
            $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, $emulated);
        }
    }

    private function onDatabase(string $name, string $database): void
    {
        config(["database.connections.{$name}.database" => $database]);
        DB::purge($name);
    }

    private function dropTheSeededCopy(string $why): void
    {
        self::$seededFor = null;
        fwrite(STDERR, "\n⚠️ বীজের কপি বাতিল — ".static::class.'::'.$this->name().": {$why}। পরের পরীক্ষা নতুন কপি বানাবে।\n");
    }

    /**
     * ⓘ যোগ্য কি না। ⛔ সন্দেহ হলেই "না" (পুরনো পথ, যা আজ চলে)। দুই রূপ:
     *   · ক্লাসের নিজের setUp: `parent::setUp();`-এর পরে (কেবল `Storage::fake('local');` থাকতে পারে — বীজ লেখে 'public'-এ)
     *     প্রথম কাজই `$this->seed(DemoSeeder::class);`
     *   · নিজের setUp নেই: এই পরীক্ষা-পদ্ধতির প্রথম লাইনই `$this->seed(DemoSeeder::class);`
     */
    private function seedsTheDemoFirst(): bool
    {
        // ⓘ জেনেশুনে পুরনো পথে — কারণসহ তালিকা ([[SeedOnceOldPath]])
        if (isset(SeedOnceOldPath::LIST[static::class]) || ! $this->classIsSafeForTheSeededCopy()) {
            return false;
        }

        $setUp = new ReflectionMethod($this, 'setUp');
        $declaring = $setUp->getDeclaringClass()->getName();
        $seed = '\$this->seed\(\s*\\\\?(Database\\\\Seeders\\\\)?DemoSeeder::class\s*\);';

        if ($declaring === TestCase::class) {
            try {
                $method = new ReflectionMethod($this, $this->name());
            } catch (\Throwable) {
                return false;
            }

            return self::$seedEligible[static::class.'::'.$this->name()] ??=
                (bool) preg_match('#^[^{]*\{\s*'.$seed.'#', $this->sourceOf($method));
        }

        return self::$seedEligible[static::class.'::setUp'] ??= (function () use ($setUp, $seed): bool {
            // ⓘ মাঝের কোনো ক্লাসের নিজের setUp নয় — সোজা Tests\TestCase-এর
            $parent = $setUp->getDeclaringClass()->getParentClass();
            if (! $parent || (new ReflectionMethod($parent->getName(), 'setUp'))->getDeclaringClass()->getName() !== TestCase::class) {
                return false;
            }

            return (bool) preg_match('#^[^{]*\{\s*parent::setUp\(\);\s*(Storage::fake\(\'local\'\);\s*)?'.$seed.'#', $this->sourceOf($setUp));
        })();
    }

    /** ⓘ পদ্ধতির লেখা, মন্তব্য ছাড়া */
    private function sourceOf(ReflectionMethod $method): string
    {
        $source = @file_get_contents((string) $method->getFileName());
        if ($source === false) {
            return '';
        }

        $lines = array_slice(explode("\n", $source), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);

        return (string) preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m'], '', implode("\n", $lines));
    }

    /** ⓘ ক্লাসপ্রতি একবার: RefreshDatabase, আর ফাইলে বা নিজের Tests\ trait-এ দ্বিতীয় সংযোগ / DDL / বাইরের প্রসেস নেই */
    private function classIsSafeForTheSeededCopy(): bool
    {
        return self::$seedEligible[static::class] ??= (function (): bool {
            if (! in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)
                || property_exists($this, 'connectionsToTransact')) {
                return false;
            }

            $class = new ReflectionClass(static::class);

            for ($c = $class; $c && $c->getName() !== TestCase::class; $c = $c->getParentClass()) {
                $source = @file_get_contents((string) $c->getFileName());
                if ($source === false) {
                    return false;
                }

                foreach ([
                    "DB::connection('", 'DB::connection("', 'Schema::create', 'Schema::table', 'Schema::drop', 'Schema::rename',
                    'DB::statement', 'DB::unprepared', "artisan('migrate", "artisan('db:", 'Artisan::call', 'Process::', 'proc_open',
                    'shell_exec', 'exec(', 'new \PDO', 'new PDO', 'RefreshDatabaseState', 'RefreshingDatabase', 'DB::purge',
                    'DB::reconnect', 'database.connections', 'DB::disconnect', 'getPdo()', '#[Before', '@before', 'beforeApplicationDestroyed',
                ] as $risky) {
                    if (str_contains($source, $risky)) {
                        return false;
                    }
                }

                foreach ($c->getTraits() as $trait) {
                    $traitSource = @file_get_contents((string) $trait->getFileName());
                    if (str_starts_with($trait->getName(), 'Tests\\') && ($traitSource === false
                        || preg_match('#DB::connection\(|Schema::|DB::statement|DB::unprepared|Artisan::call|proc_open|new \\\\?PDO|getPdo\(#', $traitSource))) {
                        return false;
                    }
                }
            }

            return true;
        })();
    }
}
