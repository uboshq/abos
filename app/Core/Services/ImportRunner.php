<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\GathersItsRows;
use App\Core\Contracts\Importer;
use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Contracts\PrefillsItsTemplate;
use App\Core\Contracts\PreviewsARow;
use App\Core\Contracts\RefusesAPartialImport;
use App\Core\Contracts\SetsItsOwnRowLimit;
use App\Core\Module\ModuleRegistry;
use App\Core\Support\SpreadsheetCell;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;
use ZipArchive;

/**
 * CSV পড়া, যাচাই করা, তারপর বসানো।
 *
 * কোন কোন জিনিস আনা যায় তা এখানে লেখা নেই — প্রতিটা মডিউল নিজের
 * `module.php`-তে ঘোষণা করে (সেকশন ১৯.৭)। তাই Inventory যেদিন আসবে,
 * সেদিন এই ফাইলটা ছুঁতে হবে না।
 */
final class ImportRunner
{
    /**
     * একবারে কত সারি।
     *
     * সীমা না থাকলে কেউ দশ হাজার সারির ফাইল দিয়ে সার্ভারটা আটকে দিত,
     * আর অফিসের মেশিনে সেটা মানে সবার কাজ বন্ধ। সীমা ছাড়ালে চুপচাপ কেটে
     * দেওয়া হয় না — বলা হয়, কারণ কাটলে ব্যবহারকারী ভাবতেন সব ঢুকেছে।
     */
    public const MAX_ROWS = 2000;

    /**
     * ⭐ যাচাইয়ের পাতায় বড়জোর কয়টা সারি — আগে-পরে দেখানো ইমপোর্টে ([[PreviewsARow]]) কেবল বদল আর ভুলের সারি যায়, তাও এই অবধি;
     *   বাকিটা গুনে বলা হয় (MRG, ২১ ডিসেম্বর ২০২৬: ২,৭৫৮ পণ্যের দামের ফাইল এক পাতায় ভারী, আর সেশনেও বসে)।
     */
    public const SHOWN_ROWS = 500;

    /**
     * এই ধরনের সারির সীমা — ইমপোর্টার নিজে বললে সেটা ([[SetsItsOwnRowLimit]]), নইলে [[MAX_ROWS]]।
     *
     * @param  class-string  $class
     */
    public static function maxRowsFor(string $class): int
    {
        return is_subclass_of($class, SetsItsOwnRowLimit::class) ? $class::maxRows() : self::MAX_ROWS;
    }

    public function __construct(private readonly ModuleRegistry $registry) {}

    /**
     * সব মডিউলের ঘোষিত ইমপোর্টার।
     *
     * @return array<string, class-string<Importer>>
     */
    public function available(): array
    {
        $all = [];

        /*
         * ⛔ লগইন করা মানুষের বেলায় কেবল যা তিনি পর্দাতেও পারেন — পুরো ERP অডিট, ৬ অক্টোবর ২০২৬ (SystemAdmin ⛔৫)।
         * ⓘ মডিউল বন্ধ থাকলে তার ইমপোর্টও নয়; ইমপোর্টারের প্রতিটা চাবি ([[ImportNeedsKeys]]) লাগে, আর চাবি না ঘোষণা করা
         * ইমপোর্টার আসেই না। ⓘ কনসোলে মানুষ নেই — সেখানে আগের মতো সব।
         */
        $user = auth()->user();
        $settings = app(SettingsService::class);

        foreach ($this->registry->all() as $module) {
            if ($user !== null && ! (bool) $settings->get($module->code.'.enabled', true)) {
                continue;
            }

            foreach ($module->imports as $key => $class) {
                if ($user !== null && ! self::mayRun($class, $user)) {
                    continue;
                }

                $all[$key] = $class;
            }
        }

        return $all;
    }

    /** @param  class-string  $class */
    private static function mayRun(string $class, Authenticatable $user): bool
    {
        if (! is_subclass_of($class, ImportNeedsKeys::class)) {
            return false;
        }

        $keys = $class::requiredPermissions();

        return $keys !== [] && collect($keys)->every(fn (string $key): bool => $user->can($key));
    }

    /**
     * @return class-string<Importer>
     */
    public function importerFor(string $key): string
    {
        $all = $this->available();

        if (! isset($all[$key])) {
            throw new RuntimeException("No importer registered for '{$key}'.");
        }

        return $all[$key];
    }

    /**
     * ফাইলটা পড়ে প্রতিটা সারি যাচাই — কিছু সেভ না করে।
     *
     * ⓘ ফাইল সারি ধরে স্ট্রিমে পড়া হয় ([[rows()]]) — পুরোটা মেমরিতে তোলা হয় না।
     * ⭐ আগে-পরে দেখানো ইমপোর্টে ([[PreviewsARow]]) কেবল বদল হওয়া আর ভুলের সারি ফেরে, বড়জোর [[SHOWN_ROWS]]টা; বদলহীন সারি
     *   `unchanged`-এ গোনা, না-দেখানো সারি `hidden`-এ।
     *
     * @return array{rows: list<array{line: int, data: array<string, string>, errors: list<string>, preview?: string}>, ok: int, bad: int, truncated: bool, max: int, unchanged: int, hidden: int}
     */
    public function check(string $key, UploadedFile $file): array
    {
        $class = $this->importerFor($key);
        $importer = app($class);
        $max = self::maxRowsFor($class);
        $previews = $importer instanceof PreviewsARow;

        $rows = [];
        $ok = 0;
        $bad = 0;
        $unchanged = 0;
        $hidden = 0;
        $truncated = false;
        $seen = 0;

        foreach ($this->rows($file, $class::columns()) as $line => $data) {
            if (++$seen > $max) {
                $truncated = true;
                break;
            }

            $errors = $this->missingRequired($class::columns(), $data);

            if ($errors === []) {
                $errors = $importer->check($data);
            }

            $errors === [] ? $ok++ : $bad++;
            $row = ['line' => $line, 'data' => $data, 'errors' => $errors];

            if ($previews) {
                // ⭐ "আগে → পরে" — কেবল ভুলহীন সারিতে; ফাঁকা মানে বদল নেই, তাই পাতায় নয়
                if ($errors === [] && $importer instanceof PreviewsARow) {
                    $row['preview'] = $importer->preview($data);
                    if ($row['preview'] === '') {
                        $unchanged++;

                        continue;
                    }
                }
                if (count($rows) >= self::SHOWN_ROWS) {
                    $hidden++;

                    continue;
                }
            }

            $rows[] = $row;
        }

        return ['rows' => $rows, 'ok' => $ok, 'bad' => $bad, 'truncated' => $truncated, 'max' => $max,
            'unchanged' => $unchanged, 'hidden' => $hidden];
    }

    /**
     * ঠিক সারিগুলো বসানো।
     *
     * ভুল সারিগুলো বাদ যায়, পুরো ফাইল নয়। তিনশো সারির মধ্যে দুইটা ভুল
     * থাকলে বাকি ২৯৮টা আটকে রাখার কোনো কারণ নেই — ব্যবহারকারী ওই দুইটা
     * ঠিক করে আবার পাঠাবেন।
     *
     * প্রতিটা সারি নিজের ট্রানজেকশনে: একটা সারি ভাঙলে আগের সারিগুলো
     * ফিরিয়ে নেওয়ার মানে হয় না, আর পুরোটা এক ট্রানজেকশনে রাখলে দুই
     * হাজার সারির লক অনেকক্ষণ ধরে থাকত।
     *
     * ── একটা ব্যতিক্রম, আর কেন ───────────────────────────────────────
     * ইমপোর্টার [[RefusesAPartialImport]] ঘোষণা করলে উপরের যুক্তিটা
     * উল্টে যায়: সেখানে ফাইলটা তালিকা নয়, **দলিল**। খোলার জেরের অর্ধেক
     * বসলে বই নীরবে ভুল হয়ে যায়, আর কোন সারিগুলো ঢুকেছিল সেটা পরে বের
     * করাই আসল কষ্ট। তাই ওদের জন্য **সব, নয়তো কিছুই না**।
     *
     * @return array{imported: int, failed: list<array{line: int, error: string}>, refused?: string}
     */
    public function run(string $key, UploadedFile $file): array
    {
        $class = $this->importerFor($key);
        $importer = app($class);

        $max = self::maxRowsFor($class);
        $columns = $class::columns();

        /*
         * ⛔ সীমার বেশি সারি — কিছুই বসে না, আর স্পষ্ট বলা হয় (পুরো-ERP অডিট, নিরাপত্তা ও সিস্টেম; fe, ১০ অক্টোবর ২০২৬;
         * [[AnImportOverTheLimitSaysSoTest]])। ⚠️ আগে প্রথম [[MAX_ROWS]] সারি বসত আর বাকিটা নীরবে বাদ — "২,০০০ বসেছে" দেখে
         * কেউ বুঝতেন না যে ২,৫০০-র শেষ ৫০০ পড়েই নেই, আর অর্ধেক পণ্য-তালিকা বা অর্ধেক ব্যাংক বিবরণী সত্যি বলে ধরা হত।
         */
        // ⓘ আগে কেবল গোনা (স্ট্রিমে, কিছু না রেখে) — সীমা ছাড়ালে একটা সারিও বসার আগেই থামা
        $count = 0;
        foreach ($this->rows($file, $columns) as $ignored) {
            if (++$count > $max) {
                throw ValidationException::withMessages([
                    'file' => __('core.import.too_many_rows', ['max' => number_format($max)]),
                ]);
            }
        }

        if ($importer instanceof RefusesAPartialImport) {
            return $this->runAllOrNothing($importer, $class, fn (): \Generator => $this->rows($file, $columns));
        }

        $imported = 0;
        $failed = [];

        foreach ($this->rows($file, $columns) as $line => $data) {
            $errors = $this->missingRequired($class::columns(), $data);

            if ($errors === []) {
                $errors = $importer->check($data);
            }

            if ($errors !== []) {
                $failed[] = ['line' => $line, 'error' => implode(' · ', $errors)];

                continue;
            }

            try {
                DB::transaction(fn () => $importer->import($data));
                $imported++;
            } catch (\Throwable $e) {
                $failed[] = ['line' => $line, 'error' => $e->getMessage()];
            }
        }

        // ⭐ জমানো সারি শেষে ([[GathersItsRows]]) — সারি-ধরা পথেও
        if ($importer instanceof GathersItsRows) {
            try {
                DB::transaction(fn () => $importer->finish());
            } catch (\Throwable $e) {
                $failed[] = ['line' => 0, 'error' => $e->getMessage()];
            }
        }

        return ['imported' => $imported, 'failed' => $failed];
    }

    /**
     * সব বসে, নয়তো একটাও না।
     *
     * ── দুই ধাপ, আর কেন একটা নয় ──────────────────────────────────────
     * প্রথমে **গোটা ফাইলটা যাচাই**, কিছু না লিখে। তারপর, সব ঠিক থাকলে,
     * একটাই ট্রানজেকশনে বসানো।
     *
     * ধাপ দুইটা আলাদা রাখার একটাই কারণ, আর সেটা ব্যবহারকারীর: যাচাই
     * থামিয়ে দিলে তিনি **প্রথম** ভুলটা জানতেন, তারপর সেটা শুধরে আবার
     * পাঠাতেন, আর দ্বিতীয়টা জানতেন। পাঁচটা ভুলের ফাইল মানে পাঁচবার।
     * এখানে পুরো তালিকাটা একবারেই আসে — ঠিক যেমন শুকনো দৌড়
     * ([[ImportRunner::check()]]) দেয়।
     *
     * ⚠️ লেখার ধাপে কেউ ব্যর্থ হলে (যাচাই যা ধরতে পারে না — লক, বিদেশি
     * চাবি, একই সাথে অন্য কেউ) **পুরোটা ফিরে যায়**। তখন `imported` শূন্য,
     * আর ব্যর্থ সারিটার নাম বলা থাকে।
     *
     * ⓘ ফাইল দুইবার স্ট্রিমে পড়া হয় — প্রথমবার যাচাই, তারপর বসানো; সারিগুলো মেমরিতে জমে না (MRG, ২১ ডিসেম্বর ২০২৬, ১০,০০০ সারির
     *   দামের ফাইল)। ⛔ বসানো তবু **একটাই** লেনদেনে — বড় ফাইলে সময় বেশি লাগলেও ভাগ করা হয় না, নইলে সব-বা-কিছুই-না থাকত না।
     *
     * @param  class-string<Importer>  $class
     * @param  \Closure(): \Generator<int, array<string, string>>  $rows  প্রতিবার নতুন করে ফাইলের সারি
     * @return array{imported: int, failed: list<array{line: int, error: string}>, refused?: string}
     */
    private function runAllOrNothing(
        Importer&RefusesAPartialImport $importer,
        string $class,
        \Closure $rows,
    ): array {
        $failed = [];

        foreach ($rows() as $line => $data) {
            $errors = $this->missingRequired($class::columns(), $data);

            if ($errors === []) {
                $errors = $importer->check($data);
            }

            if ($errors !== []) {
                $failed[] = ['line' => $line, 'error' => implode(' · ', $errors)];
            }
        }

        if ($failed !== []) {
            return ['imported' => 0, 'failed' => $failed, 'refused' => $importer->refusalNotice()];
        }

        try {
            $imported = DB::transaction(function () use ($importer, $rows): int {
                $done = 0;

                foreach ($rows() as $data) {
                    $importer->import($data);
                    $done++;
                }

                // ⭐ জমানো সারি একবারে — একই লেনদেনে ([[GathersItsRows]])
                if ($importer instanceof GathersItsRows) {
                    $importer->finish();
                }

                return $done;
            });
        } catch (\Throwable $e) {
            /*
             * একটা সারি ভাঙল, তাই ট্রানজেকশনটা নিজেই সব ফিরিয়ে নিয়েছে।
             * কোন সারিতে ভাঙল সেটা আর জানা যায় না — লুপটা ভেতরে, আর
             * গণনাটাও ফিরে গেছে। ⚠️ তাই বার্তায় সারির নম্বর দাবি করা
             * হয় না: ভুল নম্বর বলার চেয়ে না বলা ভালো।
             */
            return [
                'imported' => 0,
                'failed' => [['line' => 0, 'error' => $e->getMessage()]],
                'refused' => $importer->refusalNotice(),
            ];
        }

        return ['imported' => $imported, 'failed' => []];
    }

    /**
     * ⭐ CRM ষষ্ঠ তালিকা ৫০ — ভুল সারিগুলোর ফাইল: আসল কলাম, তারপর `line` আর `error`। ঠিক করে আবার পাঠানোর জন্য।
     * ⓘ শুধু যে সারির ভুল আছে; BOM সহ, যাতে Excel বাংলা ঠিক দেখায়। কোনো ভুল না থাকলে null।
     *
     * @param  array<int, string>  $errorsByLine  ফাইলের লাইন => ভুলের লেখা
     */
    public function errorRows(string $key, UploadedFile $file, array $errorsByLine): ?string
    {
        if ($errorsByLine === []) {
            return null;
        }
        $columns = $this->importerFor($key)::columns();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, [...array_keys($columns), 'line', 'error']);
        foreach ($this->rows($file, $columns) as $line => $data) { // ⓘ the streaming reader (2e37296c8) — read() is gone
            if (isset($errorsByLine[$line])) {
                fputcsv($out, [...array_map(fn ($v) => self::safeCell((string) $v), array_values($data)), $line, self::safeCell($errorsByLine[$line])]);
            }
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return "\u{FEFF}".$csv;
    }

    /** ⛔ ফাইলটা Excel-এ খোলে — = + - @ দিয়ে শুরু ঘর সূত্র হয়ে চলত (CSV injection); সামনে ' বসে */
    private static function safeCell(string $value): string
    {
        return SpreadsheetCell::text($value);
    }

    /**
     * নমুনা ফাইল — যে ক্রমে কলাম, সেই ক্রমেই।
     *
     * ⭐ শিরোনাম দুই ভাষায় আর শেষে বন্ধনীতে চাবি — "পণ্যের কোড / Code (product_code)" (MRG, ২১ ডিসেম্বর ২০২৬): দোকানের মানুষ
     *   ইংরেজি চাবি দেখে বুঝতেন না কোন ঘরে কী। পড়ার সময় চাবি, বন্ধনীর চাবি, বা যেকোনো ভাষার নাম — তিনটাই চেনা ([[rows()]])।
     * ⓘ দ্বিতীয় সারি "# " দিয়ে শুরু নোট — পড়ার সময় বাদ যায়; সেখানে লেখা IMEI-র মতো লম্বা নম্বরের কলাম Text রাখতে,
     *   নইলে Excel 3.57E+14 বানিয়ে শেষ অঙ্কগুলো হারায় (আর আমদানি সেটা ধরে থামে)।
     * ⓘ BOM — নাহলে Excel বাংলা লেখা ভেঙে দেখায়, আর ব্যবহারকারী ভাবেন ফাইলটাই নষ্ট।
     *
     * @param  array<string, mixed>  $filters  নমুনার ছাঁকনি — কেবল [[PrefillsItsTemplate]]-এ, তার নিজের নামগুলো
     */
    public function template(string $key, array $filters = []): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new RuntimeException('The template could not be written.');
        }
        $this->templateTo($key, $filters, $out);
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * ⭐ নমুনা সোজা একটা স্ট্রিমে — ডাউনলোডে php://output, পুরো ফাইল মেমরিতে তোলা হয় না (MRG, ২১ ডিসেম্বর ২০২৬: আগে-ভরা নমুনায়
     *   হাজারো সারি; সারিগুলো ইমপোর্টার দেয় খণ্ডে খণ্ডে, [[PrefillsItsTemplate::templateRows()]])।
     *
     * @param  array<string, mixed>  $filters
     * @param  resource  $out
     */
    public function templateTo(string $key, array $filters, $out): void
    {
        $class = $this->importerFor($key);
        $columns = $class::columns();

        $header = [];
        foreach ($columns as $name => $spec) {
            $header[] = self::headerOf($name, $spec);
        }

        $note = array_fill(0, count($header), '');
        $note[0] = '# '.__('core.import.note_row', [], 'bn').' / '.__('core.import.note_row', [], 'en');

        fwrite($out, "\u{FEFF}");
        fputcsv($out, $header, ',', '"', '');
        fputcsv($out, $note, ',', '"', '');

        // ⭐ এখনকার সারি আগে থেকেই ভরা — কেবল ইমপোর্টারের নিজের ছাঁকনিগুলো যায় ([[PrefillsItsTemplate]])
        $importer = app($class);
        if ($importer instanceof PrefillsItsTemplate) {
            $allowed = array_intersect_key(array_map(fn ($v): string => is_scalar($v) ? trim((string) $v) : '', $filters), $importer->templateFilters());
            foreach ($importer->templateRows(array_filter($allowed, fn (string $v): bool => $v !== '')) as $row) {
                // ⛔ আগে-ভরা সারিতে দোকানের নিজের লেখা (পণ্যের নাম, নোট) — সূত্র হয়ে চলে না; ফেরত এলে ' ওঠে ([[rows()]])
                fputcsv($out, array_map(fn (string $k): string => SpreadsheetCell::text((string) ($row[$k] ?? '')), array_keys($columns)), ',', '"', '');
            }
        }
    }

    /**
     * নমুনার শিরোনাম: "বাংলা / English (key)" — দুই ভাষা এক হলে একবার।
     *
     * @param  array{label: string, required: bool}  $spec
     */
    public static function headerOf(string $name, array $spec): string
    {
        $bn = trim((string) __($spec['label'], [], 'bn'));
        $en = trim((string) __($spec['label'], [], 'en'));
        $words = $bn === $en ? $bn : $bn.' / '.$en;

        return $words === '' || $words === $spec['label'] ? $name : $words.' ('.$name.')';
    }

    /**
     * ফাইলের শিরোনামের ঘর কোন কলামের — চাবি নিজে, শেষে "(চাবি)", পুরো নমুনা-শিরোনাম, বা বাংলা/ইংরেজি নাম।
     *
     * @param  array<string, array{label: string, required: bool}>  $columns
     * @param  list<string>  $header
     * @return array<string, int|false>
     */
    private function headerMap(array $columns, array $header): array
    {
        $plain = static fn (string $v): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $v) ?? ''));
        $cells = array_map($plain, $header);
        $map = [];

        foreach ($columns as $name => $spec) {
            $index = array_search($name, $header, true);

            if ($index === false) {
                $wanted = array_values(array_filter(array_unique([
                    $plain($name),
                    $plain(self::headerOf($name, $spec)),
                    $plain((string) __($spec['label'], [], 'bn')),
                    $plain((string) __($spec['label'], [], 'en')),
                ]), fn (string $w): bool => $w !== '' && $w !== $plain($spec['label'])));

                foreach ($cells as $i => $cell) {
                    if (preg_match('/\(([^()]+)\)\s*$/u', $cell, $m) === 1 && trim($m[1]) === $plain($name)) {
                        $index = $i;
                        break;
                    }
                }

                if ($index === false) {
                    foreach ($cells as $i => $cell) {
                        if (in_array($cell, $wanted, true)) {
                            $index = $i;
                            break;
                        }
                    }
                }
            }

            $map[$name] = $index;
        }

        return $map;
    }

    /**
     * ফাইলের সারি, একটা একটা করে — সারির নম্বর → কলাম ধরে মান।
     *
     * ⓘ স্ট্রিম: CSV fgetcsv-এ, Excel OpenSpout-এর সারি ধরে ([[lines()]]); কিছু জমিয়ে রাখা হয় না। সীমা গোনা ডাকার জায়গায়।
     *
     * @param  array<string, array{label: string, required: bool}>  $columns
     * @return \Generator<int, array<string, string>>
     */
    private function rows(UploadedFile $file, array $columns): \Generator
    {
        $header = null;
        $map = [];
        $line = 0;

        foreach ($this->lines($file) as $values) {
            $line++;

            if ($header === null) {
                // Excel-এর BOM প্রথম কলামের নামে লেগে থাকে, আর তখন কলামটা "নেই" বলে ধরা পড়ত
                $header = array_map(fn ($h) => trim(str_replace("\u{FEFF}", '', (string) $h)), $values);
                $map = $this->headerMap($columns, $header);

                continue;
            }

            // পুরো খালি সারি বাদ — Excel প্রায়ই ফাইলের শেষে কয়েকটা খালি সারি রেখে দেয়
            if (count(array_filter($values, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            // ⓘ নমুনার নোট সারি ("# ...") — পড়ার জিনিস নয়
            if (str_starts_with(ltrim((string) ($values[0] ?? '')), '# ')) {
                continue;
            }

            $data = [];

            foreach ($map as $name => $index) {
                // ⓘ আমাদের নমুনায় বসানো ' ([[SpreadsheetCell::text()]]) ফেরার পথে উঠে যায়
                $data[$name] = $index === false ? '' : SpreadsheetCell::unguard(trim((string) ($values[$index] ?? '')));
            }

            yield $line => $data;
        }

        if ($header === null) {
            throw new RuntimeException(__('core.import.empty_file'));
        }
    }

    /**
     * ফাইলের সারিগুলো — CSV, বা Excel (.xlsx)-এর প্রথম শিট।
     *
     * @return \Generator<int, list<string>>
     */
    private function lines(UploadedFile $file): \Generator
    {
        if (self::isXlsx($file)) {
            yield from $this->xlsxLines((string) $file->getRealPath());

            return;
        }

        $handle = fopen((string) $file->getRealPath(), 'r');

        if ($handle === false) {
            throw new RuntimeException('The uploaded file could not be opened.');
        }

        try {
            /*
             * ⛔ BOM ফাইলের বাইট থেকেই বাদ — ঘর থেকে নয় (mgo-তে হাঁটা, ২১ ডিসেম্বর ২০২৬): নমুনার প্রথম শিরোনাম উদ্ধৃতিতে
             *   ("কোড / Code (code)"), আর BOM তার আগে বসলে fgetcsv উদ্ধৃতিটা চেনে না — ঘরে উদ্ধৃতি-চিহ্নসহ লেখা থাকে, শেষের
             *   "(code)" আর মেলে না, আর কোডের কলামটা চুপচাপ বাদ: তোলা পণ্য সিরিজের কোড পেল।
             */
            if (fread($handle, 3) !== "\u{FEFF}") {
                rewind($handle);
            }

            while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                yield array_map(fn ($v): string => (string) $v, $values);
            }
        } finally {
            fclose($handle);
        }
    }

    private static function isXlsx(UploadedFile $file): bool
    {
        if (strtolower($file->getClientOriginalExtension()) === 'xlsx') {
            return true;
        }

        $handle = fopen((string) $file->getRealPath(), 'r');
        if ($handle === false) {
            return false;
        }
        $head = (string) fread($handle, 4);
        fclose($handle);

        // ⓘ zip-এর শুরু — নাম যা-ই হোক, ভেতরটা Excel
        return $head === "PK\x03\x04";
    }

    /**
     * Excel-এর প্রথম শিট, প্রতিটা ঘর লেখা হিসেবে।
     *
     * ⓘ পূর্ণসংখ্যার ঘর পুরো অঙ্কে ("%.0f") — নইলে ১৫ অঙ্কের IMEI 3.57E+14 হয়ে যেত; তারিখ Y-m-d।
     * ⛔ ম্যাক্রো বা সূত্রের ঘর থাকলে ফাইলটাই ফেরে — সূত্রের ফল আমদানির সময় কেউ দেখেননি।
     *
     * @return \Generator<int, list<string>>
     */
    private function xlsxLines(string $path): \Generator
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw $this->fileRefused('xlsx_unreadable');
        }
        $macro = $zip->locateName('xl/vbaProject.bin', ZipArchive::FL_NOCASE) !== false;
        $zip->close();
        if ($macro) {
            throw $this->fileRefused('xlsx_macro');
        }

        $options = new Options;
        // ⓘ খালি সারিও গোনা — নইলে ভুলের "সারি" নম্বর Excel-এর সারির সঙ্গে মিলত না
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    yield array_values(array_map(fn (Cell $cell): string => $this->cellText($cell), $row->getCells()));
                }

                // ⓘ কেবল প্রথম শিট
                return;
            }
        } catch (OpenSpoutException) {
            throw $this->fileRefused('xlsx_unreadable');
        } finally {
            $reader->close();
        }
    }

    private function cellText(Cell $cell): string
    {
        if ($cell instanceof FormulaCell) {
            throw $this->fileRefused('xlsx_formula');
        }

        $value = $cell->getValue();

        if ($cell instanceof NumericCell && is_float($value) && floor($value) === $value && abs($value) < 1e16) {
            return sprintf('%.0f', $value);
        }

        if ($cell instanceof DateTimeCell && $value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function fileRefused(string $key): ValidationException
    {
        return ValidationException::withMessages(['file' => __('core.import.'.$key)]);
    }

    /**
     * @param  array<string, array{label: string, required: bool}>  $columns
     * @param  array<string, string>  $data
     * @return list<string>
     */
    private function missingRequired(array $columns, array $data): array
    {
        $errors = [];

        foreach ($columns as $name => $spec) {
            if ($spec['required'] && ($data[$name] ?? '') === '') {
                $errors[] = __('core.import.missing_column', ['column' => $name]);
            }
        }

        return $errors;
    }
}
