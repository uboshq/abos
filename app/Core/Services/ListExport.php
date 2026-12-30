<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\ExportRules;
use App\Core\Support\PhoneInput;
use App\Core\Support\SpreadsheetCell;
use App\Models\User;
use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * পর্দায় যে তালিকাটা দেখা যাচ্ছে, সেটাই CSV হয়ে বেরোয়।
 *
 * ── কেন এভাবে, প্রতিটা কন্ট্রোলারে আলাদা export() নয় ────────────────
 * টুলবারে "Export CSV" লেখা ছিল, লিংকটা ছিল ?export=csv, আর পুরো
 * কোডবেসে কেউ ওই কোয়েরিটা পড়ত না — ক্লিক করলে একই HTML পাতা ফিরে
 * আসত। প্রতিটা তালিকা-পর্দায়। এটা সবচেয়ে খারাপ ধরনের স্টাব: কাজটা
 * আছে বলে দেখায়।
 *
 * প্রতিটা কন্ট্রোলারে একটা করে export() লিখলে কলামগুলো দুই জায়গায়
 * থাকত — একবার পর্দার টেবিলে, একবার CSV-তে — আর একদিন একটায় কলাম যোগ
 * হয়ে অন্যটায় হত না। তখন CSV আর পর্দা আলাদা কথা বলত, আর কোনটা সত্যি
 * তা নিয়ে দুইজন মানুষ তর্ক করত।
 *
 * তাই উৎস একটাই: x-ui.table নিজে যা আঁকছে সেটাই এখানে জমা দেয়, আর
 * ExportListing মিডলওয়্যার সেটাকে ফাইল বানায়। কলাম যোগ হলে দুই
 * জায়গাতেই যোগ হয়, কারণ জায়গা একটাই।
 */
class ListExport
{
    /** @var array{columns: list<array{key: string, label: string}>, values: list<list<string>>, total: ?int}|null */
    private ?array $table = null;

    /**
     * ⭐ সর্বমোটের সারি — গোটা ছাঁকা তালিকার, ফাইলের শেষে একবার (মালিক, ১ অক্টোবর ২০২৬: "kono list er niche grand total nai keno")।
     * ⓘ প্রতিটা পাতার আঁকায় একই সারি আসে, তাই শেষেরটাই রাখা হয় ([[x-ui.table]] দেয়)।
     *
     * @var list<string>|null
     */
    private ?array $footer = null;

    /** ⓘ মডিউলের নিয়মে কাটা হলে কত সারিতে ([[capRows()]]) — ফাইলের ভেতরেই লেখা থাকে, কেবল খাতায় নয় */
    private ?int $cutAt = null;

    /**
     * এই পর্দাটা রপ্তানি করতে দেয় না।
     *
     * ── কেন পতাকাটা লাগল ────────────────────────────────────────────
     * টুলবারে `:export="false"` লিখলে বোতামটা লুকাত, কিন্তু ঠিকানায়
     * `?export=csv` লাগিয়ে দিলে ফাইল ঠিকই নামত। অর্থাৎ সুইচটা ছিল
     * **আড়াল, বাধা নয়** — হুবহু সেই ভুল যেটা বন্ধ করা পর্দাগুলোয়
     * একবার ধরা পড়েছিল (৪০ নং)।
     *
     * ধরা পড়েছে রপ্তানির খাতা লিখতে গিয়ে: খাতাটা নিজেই নামানো যাচ্ছিল,
     * আর যিনি নিজের চিহ্ন ঢাকতে চান তাঁর প্রথম কাজই সেটা।
     */
    private bool $refused = false;

    /**
     * ⭐ পাতা ভাগ থাকলে মোট কয় পাতা আর পাতার নাম — রপ্তানি **সব** পাতা নেয় (৩০ সেপ্টেম্বর ২০২৬)।
     *
     * ⛔ আগে ফাইলে যেত কেবল চলতি পাতার ৫০টা সারি, আর বোতামের নিচে লেখা থাকত "এই পাতায়
     * যা দেখছেন"। মাস শেষে ৮০০ বিলের তালিকা নামিয়ে কেউ ৫০টা পেতেন, আর মোট মিলত না।
     * ⓘ পাতাগুলো জোড়া দেয় [[ExportListing]] — একই অনুরোধ প্রতিটা পাতার জন্য আবার চালিয়ে,
     * কারণ paginator নিজের কোয়েরি ধরে রাখে না।
     */
    private int $lastPage = 1;

    private string $pageName = 'page';

    /** এই পাতার আঁকায় টেবিল ইতিমধ্যে নেওয়া হয়েছে কি না — পাতাপিছু প্রথমটাই */
    private bool $takenThisPage = false;

    /**
     * ⭐ সংখ্যার কলাম (চাবি) — CSV আর xlsx-এ এগুলো খালি সংখ্যা, লাখের কমা ছাড়া; xlsx-এ সংখ্যার ঘর (ec, রিপোর্ট লাইন-নিরীক্ষা ⚠️৬,
     * ১৪ অক্টোবর ২০২৬)। ⓘ আগে প্রতিটা ঘর লেখা (inlineStr) আর টাকায় "1,23,456.00" — হিসাবরক্ষকের Excel-এ SUM শূন্য দিত।
     * ⓘ কেবল রিপোর্ট বলে ([[ReportExport::into()]]); ধরা-টেবিল, JSON আর PDF পর্দার রূপই রাখে।
     *
     * @var list<string>
     */
    private array $numeric = [];

    /** @param  array<array-key, string>  $keys  যে কলামগুলো সংখ্যা — রিপোর্টের Blade-ও পাঠায়, তাই তালিকা হওয়া ধরে নেওয়া হয় না; array_values তালিকা বানায় */
    public function numeric(array $keys): void
    {
        $this->numeric = array_values($keys);
    }

    /** এই পর্দায় রপ্তানি নেই — বোতামেও নয়, ঠিকানাতেও নয়। */
    public function refuse(): void
    {
        $this->refused = true;
    }

    /**
     * যে ফরম্যাটগুলো নামানো যায় — সবই এক ধরা-টেবিল থেকে।
     *
     * ⭐ `pdf` (ফাইল নামে) আর `print` (প্রিন্ট ভিউ — নতুন ট্যাবে সব পাতা, সেখান থেকেই ছাপা) — লেজারের ছাঁচে কাগজ ([[print.listing]];
     *   মালিক, ১৬ নভেম্বর ২০২৬: *"সবগুলাই প্রিন্ট ভিউ হয়, প্রিন্ট ভিউ এ দেখতে পারবো, আবার প্রিন্টও করতে পারবো"*)।
     */
    public const FORMATS = ['csv', 'xlsx', 'json', 'pdf', 'print'];

    /**
     * ⓘ ধরা টেবিল থেকে বানানো ফাইল — ফোনের রপ্তানি আর নির্ধারিত রিপোর্ট এগুলোই চেনে।
     * ⛔ `print` ব্রাউজারের প্রিন্ট ভিউ, ফাইল নয় — ফোনের দরজায় ঢুকলে CSV-র বাইট xlsx নামে যেত (১৬ নভেম্বর ২০২৬, ThePhoneCouldNotPrintWhatItSawTest)।
     */
    public const FILES = ['csv', 'xlsx', 'json'];

    /** কাগজের ফরম্যাট — টেবিলটা PDF হয়ে বেরোয় ([[ExportListing]]) */
    public const PAPER = ['pdf', 'print'];

    /**
     * ⭐ কাগজের মাথার তথ্য — শিরোনাম, ইংরেজি শিরোনাম, সময়কাল আর "যা দেখানো হচ্ছে"-র লাইন (চালু ছাঁকনি)।
     * ⓘ টুলবার দেয় (শিরোনাম + চিপ), রিপোর্ট দেয় (নাম + তারিখের সীমা); পরেরটা আগেরটার উপরে বসে।
     *
     * @var array{title?: string, title_en?: string, period?: string, facts?: list<string>}
     */
    private array $meta = [];

    /**
     * ⭐ প্রতিটা সারির ধরন — `row`, ভাগের মাথা `head`, ভাগের মোট `total`, সর্বমোট `grand` ([[ReportExport::rowsOf()]]-এর `__section`)।
     * ⓘ কাগজে মাথা আর মোট মোটা হরফে ও ছায়ায়; CSV/Excel-এ সব সারি একই।
     *
     * @var list<string>
     */
    private array $kinds = [];

    /** @var list<int> ধরা টেবিল থেকে বাদ পড়া কলামের জায়গা (অ্যাকশন) — সর্বমোটের সারিও সেগুলো বাদ দেয় */
    private array $droppedAt = [];

    /** @param  array{title?: string, title_en?: string, period?: string, facts?: list<string>}  $meta */
    public function describe(array $meta): void
    {
        $this->meta = array_merge($this->meta, array_filter($meta, fn ($v) => $v !== null && $v !== '' && $v !== []));
    }

    /** @return array{title?: string, title_en?: string, period?: string, facts?: list<string>} */
    public function meta(): array
    {
        return $this->meta;
    }

    /** @return list<string> সংখ্যার কলামের চাবি — রিপোর্ট বলে দেয় ([[numeric()]]) */
    public function numericKeys(): array
    {
        return $this->numeric;
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return $this->kinds;
    }

    public function isPaper(): bool
    {
        return in_array($this->format(), self::PAPER, true);
    }

    /**
     * এই অনুরোধে কোন ফরম্যাট — চাওয়া না হলে বা অচেনা হলে null।
     */
    public function format(): ?string
    {
        if ($this->refused) {
            return null;
        }

        $format = PhoneInput::text(request(), 'export');

        return in_array($format, self::FORMATS, true) ? $format : null;
    }

    /**
     * এই রিকোয়েস্টে রপ্তানি চাওয়া হয়েছে কি না — যেকোনো চেনা ফরম্যাটে।
     *
     * আগে ছিল কেবল csv; এখন যেকোনো চেনা ফরম্যাট, যাতে টেবিলটা একইভাবে
     * জমা পড়ে (capture) আর ফরম্যাটভেদে আলাদা ধরার পথ না লাগে।
     */
    public function wanted(): bool
    {
        return $this->format() !== null;
    }

    /**
     * টেবিলটা জমা নেওয়া — x-ui.table রেন্ডার হওয়ার সময়ে।
     *
     * ── প্রথমটাই, পরেরগুলো নয় ───────────────────────────────────────
     * কিছু পর্দায় একাধিক টেবিল থাকে (উপরে সারাংশ, নিচে বিস্তারিত)।
     * সবগুলো জোড়া দিলে CSV-তে দুই রকম কলামের সারি মিশে যেত, আর সেটা
     * কোনো স্প্রেডশিটে খোলার মতো ফাইল হত না। পর্দার প্রধান তালিকাটাই
     * প্রথমে আঁকা হয়, তাই প্রথমটাই ধরা হয়।
     *
     * @param  list<array{key: string, label: string, render: ?Closure}>  $columns
     * @param  iterable<int, mixed>  $rows
     * @param  Closure(mixed, array): mixed  $cell
     */
    public function capture(array $columns, iterable $rows, Closure $cell): void
    {
        if ($this->takenThisPage || $columns === []) {
            return;
        }

        $this->takenThisPage = true;

        /*
         * ⛔ অ্যাকশনের কলাম ফাইলে নয় — ১৬ নভেম্বর ২০২৬ কাগজের প্রথম ছবিতে ধরা: ঐ কলামে সারির মেনুর সব লেখা ("দেখা প্রিভিউ — পাশে খুলবে
         *   … সম্পাদনা") প্রতিটা সারিতে, CSV আর Excel-এও — অনেকদিন ধরে। ⓘ কলামটা কাজের বোতাম, তথ্য নয়।
         * ⓘ টিক-বাক্সের কলামও (`pick`, [[BulkRun::pickColumn()]]) — বাছাইয়ের ঘর, তথ্য নয়।
         */
        // ⓘ অনুবাদক না থাকলে (খালি ইউনিট পরীক্ষা) কেবল চাবির নামে চেনা — নাহলে `__()` ভেঙে পড়ত
        $words = function_exists('app') && app()->bound('translator');
        $actionLabels = $words ? [(string) __('core.table.action_menu'), (string) __('core.table.actions')] : [];
        $serialLabel = $words ? (string) __('core.table.serial') : null;
        $keep = array_filter($columns, fn (array $column): bool => ! in_array($column['key'], ['actions', 'action', 'do', 'menu', 'pick'], true)
            && ! in_array((string) $column['label'], $actionLabels, true));
        // ⓘ সর্বমোটের সারিও একই ঘরগুলো বাদ দেয় ([[footer()]]) — নাহলে মোট এক ঘর সরে বসত
        $this->droppedAt = array_values(array_diff(array_keys($columns), array_keys($keep)));
        $columns = array_values($keep);

        if ($columns === []) {
            $this->takenThisPage = false;

            return;
        }

        /*
         * ⛔ "ক্রম" কলাম ফাইলে নিজেই গোনা — পর্দার ঘর পাতার ভেতরের ক্রম দেয়, আর ফাইলে প্রতিটা সারিতে "1" আসছিল (একই ছবি)।
         *   ⓘ সব পাতা জোড়া লাগলেও ১, ২, ৩ … — আগের পাতার সারির পরে থেকে।
         */
        $serialAt = null;
        foreach ($columns as $i => $column) {
            if (in_array($column['key'], ['serial', 'sl', '#'], true) || ($serialLabel !== null && (string) $column['label'] === $serialLabel)) {
                $serialAt = $i;
                break;
            }
        }
        $counted = $this->countedBefore + ($this->table !== null ? count(array_filter($this->kinds, fn (string $k): bool => $k === 'row')) : 0);

        $values = [];
        $kinds = [];

        $picked = $this->picked();

        foreach ($rows as $row) {
            // ⭐ বাছা সারি কেবল — তালিকার একসাথে কাজের "ছাপুন · Excel" ([[BulkRun]]); সারিগুলো তালিকার নিজের প্রশ্নেরই, তাই দেয়াল আর চাবি অটুট
            if ($picked !== null && ! in_array(self::rowKey($row), $picked, true)) {
                continue;
            }

            $line = [];

            foreach ($columns as $column) {
                $line[] = $this->text($cell($row, $column));
            }

            $kind = is_array($row) && isset($row['__section']) ? (string) $row['__section'] : 'row';

            if ($serialAt !== null && $kind === 'row') {
                $line[$serialAt] = (string) ++$counted;
            }

            $values[] = $line;
            $kinds[] = $kind;
        }

        if ($rows instanceof LengthAwarePaginator) {
            $this->paged($rows->lastPage(), $rows->getPageName());
            $this->listTotal = $rows->total();
        }

        $columns = array_map(
            fn (array $column): array => ['key' => $column['key'], 'label' => $column['label']],
            $columns,
        );

        /* ⭐ পরের পাতা — একই কলাম হলে আগের সারিগুলোর পিছনে জোড়া */
        if ($this->table !== null) {
            if ($this->table['columns'] === $columns) {
                array_push($this->table['values'], ...$values);
                array_push($this->kinds, ...$kinds);
            }

            return;
        }

        $this->kinds = $kinds;

        $this->table = [
            'columns' => $columns,
            'values' => $values,

            /*
             * মোট কত সারি ছিল — পাতা ভাগ থাকলে।
             *
             * CSV-তে যা বেরোচ্ছে তা এই পাতার সারিগুলো, কারণ paginator
             * নিজের কোয়েরিটা ধরে রাখে না; বাকি পাতাগুলো এখান থেকে আর
             * চাওয়ার উপায় নেই। চুপচাপ কেটে দেওয়া হবে না — টুলবারের
             * লেখাতেই বলা থাকে কতটা বেরোচ্ছে আর মোট কত।
             */
            'total' => $rows instanceof LengthAwarePaginator ? $rows->total() : null, // ⓘ total() কেবল এরই আছে — সরল paginator-এ থাকত না
        ];
    }

    /**
     * ⭐ বাছা সারির id — রপ্তানি চাওয়া হলে আর `picked=1` সহ `ids[]` এলে; নইলে null (সব সারি, আগের মতো)।
     *
     * @return list<int>|null
     */
    public function picked(): ?array
    {
        // ⓘ no HTTP request (a command, a queued export, a unit claim) — nothing was picked, every row goes as before
        if (! app()->bound('request')) {
            return null;
        }

        $request = request();

        if (! $request->boolean('picked') || ! is_array($ids = $request->query('ids'))) {
            return null;
        }

        return array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))));
    }

    /** সারির id — মডেল হলে তার চাবি, অ্যারে বা বস্তু হলে `id` */
    private static function rowKey(mixed $row): ?int
    {
        $key = match (true) {
            $row instanceof Model => $row->getKey(),
            is_array($row) => $row['id'] ?? null,
            is_object($row) => $row->id ?? null,
            default => null,
        };

        return is_numeric($key) ? (int) $key : null;
    }

    /**
     * আগের অনুরোধের টেবিলটা ফেলে দেওয়া।
     *
     * ── কেন এটা দরকার ───────────────────────────────────────────────
     * বাঁধনটা scoped, তাই সাধারণ php-fpm-এ প্রতিটা অনুরোধে নতুন বস্তু
     * আসে। কিন্তু একটাই প্রসেসে যদি পরপর দুইটা অনুরোধ চলে (Octane, বা
     * কোনো স্ক্রিপ্ট) তখন প্রথমটার ধরা টেবিলই রয়ে যেত — আর capture()
     * প্রথমটাকেই আঁকড়ে ধরে বলে দ্বিতীয় পর্দার রপ্তানিতে প্রথম পর্দার
     * সারিগুলো নামত। ধরা পড়েছিল ঠিক এভাবেই: অডিটের রপ্তানিতে
     * সরবরাহকারীর তালিকা।
     *
     * কন্টেইনার কখন বস্তু ফেলে দেয় তার উপর ভরসা না করে, মিডলওয়্যার
     * প্রতিটা অনুরোধের শুরুতে নিজেই পরিষ্কার করে।
     */
    public function reset(): void
    {
        $this->lastPage = 1;
        $this->pageName = 'page';
        $this->takenThisPage = false;
        $this->table = null;
        $this->footer = null;
        $this->cutAt = null;
        $this->numeric = [];
        $this->meta = [];
        $this->kinds = [];
        $this->droppedAt = [];
        $this->countedBefore = 0;
        $this->listTotal = null;
        $this->note = null;

        // অস্বীকারটাও প্রতি অনুরোধে নতুন — নাহলে একটা রপ্তানি-বিহীন
        // পর্দা দেখার পর পরের পর্দার রপ্তানিও নীরবে বন্ধ থাকত
        $this->refused = false;
    }

    /**
     * ধরা টেবিলটা, না ধরলে null।
     *
     * @return array{columns: list<array{key: string, label: string}>, values: list<list<string>>, total: ?int}|null
     */
    public function captured(): ?array
    {
        return $this->table;
    }

    /**
     * সর্বমোটের সারি — ধরা টেবিলের কলামের ক্রমে, প্রথম ঘরে লেবেল।
     *
     * @param  list<mixed>  $values
     */
    public function footer(array $values): void
    {
        // ⓘ বাছা সারির কাগজে গোটা তালিকার সর্বমোট মিথ্যা — তাই নেই
        if ($this->picked() !== null) {
            return;
        }

        foreach ($this->droppedAt as $i) {
            unset($values[$i]);
        }

        $this->footer = array_map(fn ($v) => $this->text($v), array_values($values));
    }

    /**
     * সর্বমোটের সারি, না থাকলে null — রিপোর্টের PDF-এর জন্য ([[ReportExportApiController]], ৪ অক্টোবর ২০২৬)।
     *
     * @return list<string>|null
     */
    public function footerRow(): ?array
    {
        return $this->footer;
    }

    /** পাতা ভাগের খবর — [[ReportExport]] নিজের ফলাফল থেকে এটা দেয়। */
    public function paged(int $lastPage, string $pageName = 'page'): void
    {
        $this->lastPage = max(1, $lastPage);
        $this->pageName = $pageName;
    }

    public function lastPage(): int
    {
        return $this->lastPage;
    }

    public function pageName(): string
    {
        return $this->pageName;
    }

    /**
     * সব পাতা জোড়ার শুরু — প্রথম আঁকার টেবিলটা ফেলে দিয়ে, পাতা ১ থেকে।
     *
     * ⓘ মানুষটা হয়তো তৃতীয় পাতায় ছিলেন; ফাইলটা তবু শুরু থেকে, ক্রমে।
     */
    public function restartFromTheFirstPage(): void
    {
        $this->table = null;
        $this->kinds = [];
        $this->takenThisPage = false;
    }

    /** পরের পাতার আঁকা — এবারও প্রথম টেবিলটাই নেওয়া হবে। */
    public function nextPage(): void
    {
        $this->takenThisPage = false;
    }

    /**
     * CSV ফাইলের বিষয়বস্তু — না ধরলে null।
     */
    public function csv(): ?string
    {
        if ($this->table === null) {
            return null;
        }

        /*
         * শুরুতে BOM।
         *
         * ছাড়া দিলে Excel ফাইলটা ANSI ধরে খোলে আর প্রতিটা বাংলা অক্ষর
         * প্রশ্নবোধক হয়ে যায় — ব্যবহারকারীর কাছে তখন রপ্তানিটা নষ্ট,
         * যদিও ফাইলটা ঠিকই আছে।
         */
        $csv = "\xEF\xBB\xBF";

        $csv .= $this->line(array_column($this->table['columns'], 'label'));

        foreach ($this->table['values'] as $row) {
            $csv .= $this->line($this->plainRow($row));
        }

        if ($this->footer !== null) {
            $csv .= $this->line($this->plainRow($this->footer));
        }
        if (($note = $this->cutNoteRow()) !== null) {
            $csv .= $this->line($note);
        }

        return $csv;
    }

    /**
     * JSON ফাইলের বিষয়বস্তু — না ধরলে null।
     *
     * ── কেন সারিগুলো অবজেক্ট, তালিকা নয় ─────────────────────────────
     * `{"code":"…","name":"…"}` — কলামের চাবি ধরে, যাতে অন্য সিস্টেম
     * কলামের ক্রম নয়, নাম ধরে পড়তে পারে। মান পর্দার মতোই লেখা (CSV/xlsx-এর
     * সাথে এক), কারণ উৎস একটাই ধরা-টেবিল।
     */
    public function json(): ?string
    {
        if ($this->table === null) {
            return null;
        }

        $keys = array_column($this->table['columns'], 'key');

        $rows = array_map(
            fn (array $row): array => array_combine($keys, $row),
            $this->table['values'],
        );

        return json_encode([
            'columns' => $this->table['columns'],
            'rows' => $rows,
            'total' => $this->table['total'] ?? count($rows),
            'grand_total' => $this->footer === null ? null : array_combine($keys, $this->footer),
            'cut_at' => $this->cutAt,
            'note' => $this->cutNoteRow()[0] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /**
     * xlsx ফাইলের বাইট — না ধরলে null। কোনো লাইব্রেরি নয়, ZipArchive।
     *
     * ── কেন হাতে, লাইব্রেরি নয় ──────────────────────────────────────
     * টেবিল-রিপোর্টের xlsx একটা বাঁধা, ছোট আকার: কয়েকটা XML-অংশ zip করা।
     * এর জন্য একটা প্যাকেজ টানলে shared composer.lock বদলাত, আর নিয়মটা
     * হলো কোনো paid/বাড়তি নির্ভরতা নয়। ext-zip আগে থেকেই আছে।
     *
     * ── দুইটা ফাঁদ, দুইটাই বন্ধ ──────────────────────────────────────
     * ঘরের লেখা XML-এ escape না করলে একটা `&`-ওয়ালা নামেই ("R&D") ফাইল
     * খুলবে না। আর CSV-র মতোই সূত্র-ইনজেকশন (`= + - @`) এখানেও আটকাতে হয়,
     * কারণ Excel xlsx-এও ওই ঘরকে সূত্র ধরে চালায়।
     */
    public function xlsx(): ?string
    {
        if ($this->table === null) {
            return null;
        }

        $sheet = $this->sheetXml();

        $path = tempnam(sys_get_temp_dir(), 'abos_xlsx_');

        if ($path === false) {
            return null;
        }

        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);

        foreach ($this->xlsxParts($sheet) as $name => $body) {
            $zip->addFromString($name, $body);
        }

        $zip->close();

        $bytes = file_get_contents($path);
        @unlink($path);

        return $bytes === false ? null : $bytes;
    }

    /**
     * xlsx zip-এর স্থির অংশগুলো + শীট।
     *
     * শীটের নাম স্থির "Report" — রুট থেকে নিলে `: \ / ? * [ ]` বা ৩১-অক্ষরের
     * সীমা ভেঙে ফাইলটা নষ্ট হতে পারত; নামটা ঘরের ডেটা নয়, তাই স্থির রাখাই নিরাপদ।
     *
     * @return array<string, string>
     */
    private function xlsxParts(string $sheet): array
    {
        $ns = 'http://schemas.openxmlformats.org/';

        return [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="'.$ns.'package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="'.$ns.'package/2006/relationships">'
                .'<Relationship Id="rId1" Type="'.$ns.'officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="'.$ns.'spreadsheetml/2006/main" xmlns:r="'.$ns.'officeDocument/2006/relationships">'
                .'<sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="'.$ns.'package/2006/relationships">'
                .'<Relationship Id="rId1" Type="'.$ns.'officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'</Relationships>',
            'xl/worksheets/sheet1.xml' => $sheet,
        ];
    }

    /** শীটের XML — শিরোনামের সারি, তারপর প্রতিটা সারি; সব ঘর inlineStr। */
    private function sheetXml(): string
    {
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

        $rows = $this->xlsxRow(1, array_column($this->table['columns'], 'label'));

        $r = 2;

        foreach ($this->table['values'] as $value) {
            $rows .= $this->xlsxRow($r++, $value, true);
        }

        if ($this->footer !== null) {
            $rows .= $this->xlsxRow($r++, $this->footer, true);
        }
        if (($note = $this->cutNoteRow()) !== null) {
            $rows .= $this->xlsxRow($r, $note);
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="'.$ns.'"><sheetData>'.$rows.'</sheetData></worksheet>';
    }

    /**
     * একটা সারি — প্রতিটা ঘর সূত্র-গার্ড করা, XML-এ escape করা inlineStr।
     *
     * @param  list<string>  $values
     */
    private function xlsxRow(int $r, array $values, bool $body = false): string
    {
        $cells = '';

        foreach (array_values($values) as $i => $value) {
            $ref = $this->columnLetter($i).$r;
            $number = $body ? $this->plain($i, $value) : null;

            // ⓘ সংখ্যার কলামের খালি সংখ্যা — Excel-এর সংখ্যার ঘর, যোগ হয় ([[numeric()]])
            if ($number !== null) {
                $cells .= '<c r="'.$ref.'" t="n"><v>'.$number.'</v></c>';

                continue;
            }

            $text = $this->xmlText($this->formulaGuard($value));
            $cells .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
        }

        return '<row r="'.$r.'">'.$cells.'</row>';
    }

    /**
     * সংখ্যার কলামের ঘর হলে খালি সংখ্যা (কমা ছাড়া), নইলে null — শাখার মাথা বা "(Dr) …"-এর মতো লেখা লেখাই থাকে।
     */
    private function plain(int $index, string $value): ?string
    {
        $key = $this->table['columns'][$index]['key'] ?? null;

        if ($key === null || ! in_array($key, $this->numeric, true)
            || preg_match('/^-?[0-9][0-9,]*(\.[0-9]+)?\z/', $value) !== 1) {
            return null;
        }

        return str_replace(',', '', $value);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function plainRow(array $values): array
    {
        $out = [];

        foreach (array_values($values) as $i => $value) {
            $out[] = $this->plain($i, $value) ?? $value;
        }

        return $out;
    }

    /** 0→A, 25→Z, 26→AA — কলামের অক্ষর, ২৬-ভিত্তিতে। */
    private function columnLetter(int $index): string
    {
        $letter = '';

        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letter = chr(65 + ($n - 1) % 26).$letter;
        }

        return $letter;
    }

    /**
     * XML-এ বসানোর মতো লেখা — অবৈধ নিয়ন্ত্রণ-অক্ষর বাদ, তারপর escape।
     *
     * XML 1.0-তে `\x00`–`\x08` ইত্যাদি অবৈধ (ডাটাবেজের পুরনো সারিতে ঢুকে
     * থাকতে পারে); একটা থাকলেই ফাইল খুলবে না। TAB·LF·CR রাখা হয়। তারপর
     * `& < > " '` escape — নাহলে "R&D" নামেই ফাইল নষ্ট।
     */
    private function xmlText(string $value): string
    {
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value);

        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * ফাইলের নাম — রুট থেকে, তাই প্রতিটা পর্দার নিজের নাম।
     */
    /**
     * কয়টা সারি ফাইলে গেল — খাতার জন্য।
     *
     * দশ সারির একটা ফাইল আর দশ হাজার সারির ফাইল দুইটার মানে সম্পূর্ণ
     * আলাদা, অথচ খাতায় দুইটাই "একটা রপ্তানি"।
     */
    /**
     * ⭐ সারির সীমা — একটা মডিউলের নিয়মে ([[ExportRules]], CRM চতুর্থ ফাঁক ৩০)। সীমা পেরোলে প্রথম $max সারি থাকে,
     * আর সর্বমোটের সারি বাদ (কাটা ফাইলের মোট পুরো তালিকার মোট নয় — ভুল মোটের চেয়ে মোট না থাকা ভালো)।
     *
     * @return bool কাটা হলো কি না
     */
    /**
     * ⭐ এই মানুষ এই পাতা থেকে নামাতে পারেন কি না — সাধারণ চাবি, আর পাতার মডিউলের বাড়তি চাবি থাকলে সেটাও
     * ([[ExportRules]], CRM চতুর্থ ফাঁক ৩০)। বোতাম আর দরজা ([[ExportListing]]) একই প্রশ্ন করে — বোতাম থাকলে ৪০৩ নয়।
     */
    public static function mayExport(?User $user, ?Request $request = null): bool
    {
        if (! ($user?->can('system_admin.list.export') ?? false)) {
            return false;
        }
        $rule = app(ExportRules::class)->for($request ?? request());

        return $rule === null || $user->can($rule['permission']);
    }

    public function capRows(int $max): bool
    {
        if ($this->table === null || count($this->table['values'] ?? []) <= $max) {
            return false;
        }
        $this->table['values'] = array_slice($this->table['values'], 0, $max);
        $this->kinds = array_slice($this->kinds, 0, $max);
        $this->footer = null;
        $this->cutAt = $max;

        return true;
    }

    /**
     * ⭐ সব পাতা টানা যায়নি — ফাইল এখানেই থামল, আর সেটা ফাইলের গায়েই লেখা ([[cutNoteRow()]]; ৩০ ডিসেম্বর ২০২৬)।
     *
     * ⛔ আগে ২০০ পাতার বেশি তালিকা নীরবে কাটা পড়ত: ফাইলে ১০,০০০ সারি, নিচে গোটা তালিকার সর্বমোট — দুইটা মিলত না,
     *   আর কেউ জানত না কেন। ⓘ সর্বমোট তাই বাদ, [[capRows()]]-এর মতোই।
     */
    public function stopShort(): void
    {
        if ($this->table === null) {
            return;
        }

        $this->footer = null;
        $this->cutAt = count($this->table['values']);
    }

    /** কাটা হলে কত সারিতে, নইলে null ([[capRows()]]) */
    /*
     * ── ⭐ টুকরো করে — পেছনে তৈরি ফাইল ([[ExportDesk]], ৩০ ডিসেম্বর ২০২৬) ─────────────────
     * সারিগুলো মেমরিতে জমে না: প্রতিটা পাতার পরে তুলে নেওয়া হয়, আর শেষে একটা একটা করে ফাইলে লেখা হয়।
     */

    /** আগের টুকরোগুলোয় কয়টা সারি গোনা হয়েছে — ক্রমিক সেখান থেকে চলে */
    private int $countedBefore = 0;

    /** তালিকার মোট সারি, শেষ আঁকা পাতা থেকে — পাতাহীন তালিকায় null */
    private ?int $listTotal = null;

    private ?string $note = null;

    public function listTotal(): ?int
    {
        return $this->listTotal;
    }

    /**
     * আগের টুকরো যেখানে থেমেছিল সেখান থেকে।
     *
     * @param  list<array{key: string, label: string}>  $columns
     */
    public function resume(array $columns, int $counted): void
    {
        $this->table = ['columns' => $columns, 'values' => [], 'total' => null];
        $this->kinds = [];
        $this->countedBefore = $counted;
    }

    /** @return list<list<string>> জমা সারিগুলো তুলে নেয়; কলাম আর গোনা থাকে */
    public function drain(): array
    {
        $values = $this->table['values'] ?? [];

        if ($this->table !== null) {
            $this->countedBefore += count(array_filter($this->kinds, fn (string $k): bool => $k === 'row'));
            $this->table['values'] = [];
            $this->kinds = [];
        }

        return $values;
    }

    /** @return array{columns: list<array{key: string, label: string}>, numeric: list<string>, footer: list<string>|null, counted: int} */
    public function frame(): array
    {
        return [
            'columns' => $this->table['columns'] ?? [],
            'numeric' => $this->numeric,
            'footer' => $this->footer,
            'counted' => $this->countedBefore,
        ];
    }

    /**
     * ফাইল লেখা, এক সারি করে — csv আর xlsx, একই ঘর একই পাহারা (সূত্র-গার্ড, সংখ্যা, শেষের সর্বমোট বা কাটার কথা)।
     *
     * @param  array<string, mixed>  $frame  [[frame()]], আর `cut` — কত সারিতে কাটা
     * @param  iterable<list<string>>  $rows
     */
    public function writeFile(string $path, string $format, array $frame, iterable $rows, ?string $note = null): void
    {
        $this->reset();
        $this->table = ['columns' => $frame['columns'], 'values' => [], 'total' => null];
        $this->numeric = $frame['numeric'] ?? [];
        $this->cutAt = $frame['cut'] ?? null;
        $this->footer = $this->cutAt === null ? ($frame['footer'] ?? null) : null;
        $this->note = $note;

        $xlsx = $format === 'xlsx';
        $target = $xlsx ? $path.'.sheet' : $path;
        $handle = fopen($target, 'wb');

        if ($handle === false) {
            throw new \RuntimeException('The export file could not be opened for writing.');
        }

        $r = 1;
        $write = function (array $values, bool $body) use ($handle, $xlsx, &$r): void {
            $text = $xlsx ? $this->xlsxRow($r, $values, $body) : $this->line($body ? $this->plainRow($values) : $values);
            $r++;

            // ⛔ ডিস্ক ভরা থাকলে আধখানা ফাইল "তৈরি" নয়
            if (fwrite($handle, $text) !== strlen($text)) {
                throw new \RuntimeException('The export file could not be written in full.');
            }
        };

        try {
            fwrite($handle, $xlsx ? self::SHEET_OPEN : "\xEF\xBB\xBF");
            $write(array_column($this->table['columns'], 'label'), false);

            foreach ($rows as $row) {
                $write($row, true);
            }
            if ($this->footer !== null) {
                $write($this->footer, true);
            }
            if (($last = $this->cutNoteRow()) !== null) {
                $write($last, false);
            }
            if ($xlsx) {
                fwrite($handle, self::SHEET_CLOSE);
            }
        } finally {
            fclose($handle);
        }

        if (! $xlsx) {
            return;
        }

        $zip = new \ZipArchive;

        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('The Excel file could not be opened for writing.');
        }

        foreach ($this->xlsxParts('') as $name => $body) {
            $body === '' ? $zip->addFile($target, $name) : $zip->addFromString($name, $body);
        }

        $closed = $zip->close();
        @unlink($target);

        if (! $closed) {
            throw new \RuntimeException('The Excel file could not be written in full.');
        }
    }

    private const SHEET_OPEN = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

    private const SHEET_CLOSE = '</sheetData></worksheet>';

    public function cutAt(): ?int
    {
        return $this->cutAt;
    }

    /** ⓘ কাটা ফাইলের শেষ সারির লেখা — প্রথম ঘরে কথাটা, বাকি ঘর খালি; না কাটলে null */
    private function cutNoteRow(): ?array
    {
        if ($this->table !== null && $this->cutAt === null && $this->note !== null) {
            return [$this->note];
        }
        if ($this->cutAt === null || $this->table === null) {
            return null;
        }
        $row = array_fill(0, max(1, count($this->table['columns'])), '');
        $row[0] = function_exists('app') && app()->bound('translator')
            ? (string) __('core.listing.cut_by_rule', ['n' => $this->cutAt])
            : 'core.listing.cut_by_rule:'.$this->cutAt;

        return $row;
    }

    public function rowCount(): int
    {
        return count($this->table['values'] ?? []);
    }

    public function filename(): string
    {
        $route = (string) (request()->route()?->getName() ?? 'list');
        // ⓘ প্রিন্ট ভিউও PDF — ব্রাউজার সেভ করলে নামটা .pdf
        $ext = $this->isPaper() ? 'pdf' : ($this->format() ?? 'csv');

        return 'abos-'.str_replace('.', '-', $route).'-'.now()->format('Y-m-d').'.'.$ext;
    }

    /**
     * একটা সারি — \r\n সহ।
     *
     * @param  list<string>  $values
     */
    private function line(array $values): string
    {
        return implode(',', array_map($this->field(...), $values))."\r\n";
    }

    /**
     * একটা CSV ঘর — সূত্র-গার্ড করা, তারপর দরকারে মুড়ে দেওয়া।
     */
    private function field(string $value): string
    {
        $value = $this->formulaGuard($value);

        if (preg_match('/[",\r\n]/', $value) === 1) {
            return '"'.str_replace('"', '""', $value).'"';
        }

        return $value;
    }

    /**
     * = + - @ দিয়ে শুরু হলে সামনে একটা উদ্ধৃতি — CSV ও xlsx দুইটাতেই।
     *
     * ── কেন ─────────────────────────────────────────────────────────
     * Excel ও LibreOffice ওই চারটা অক্ষরে শুরু হওয়া ঘরকে সূত্র ধরে চালায়
     * (CSV আর xlsx দুইটাতেই)। কেউ গ্রাহকের নামে `=HYPERLINK(...)` বা একটা
     * কমান্ড লিখে রাখলে সেটা আমাদের ফাইল হয়ে অন্য কারো মেশিনে গিয়ে চলত —
     * ডাটাবেজে নিরীহ একটা নাম, স্প্রেডশিটে একটা প্রোগ্রাম।
     *
     * TAB আর CR-ও ধরা হয়, কারণ ওগুলো দিয়ে শুরু করলে কিছু সংস্করণ সামনের
     * অক্ষরটা ফেলে দেয় আর তার পরেরটাই সূত্র হয়ে যায়।
     */
    private function formulaGuard(string $value): string
    {
        /*
         * ⛔ খালি একটা সংখ্যা সূত্র নয় — ঋণাত্মক টাকা ছোঁয়া হয় না (ec, রিপোর্ট লাইন-নিরীক্ষা ⚠️৫, ১৪ অক্টোবর ২০২৬)।
         * ⓘ আগে প্রতিটা "-500.00" হয়ে যেত "'-500.00" — Excel-এ লেখা, যোগ হত না, আর CSV-তে উদ্ধৃতিটা চোখে পড়ত।
         * ⚠️ কেবল ঐচ্ছিক বিয়োগ, অঙ্ক (লাখের কমাসহ), দশমিক আর শেষে ঐচ্ছিক % — "-" এর পরে অন্য যা-কিছু, আর = + @ TAB CR আগের মতোই আটকায়।
         */
        // ⓘ নিয়মটা এখন এক জায়গায় — সব রপ্তানির একই পাহারা ([[SpreadsheetCell]])
        return SpreadsheetCell::text($value);
    }

    /**
     * একটা ঘরের বিষয়বস্তু থেকে পড়ার মতো লেখা।
     *
     * ঘরে View বসতে পারে (ব্যাজ, লিংক), HtmlString বসতে পারে, তারিখ বা
     * সংখ্যাও বসতে পারে। CSV-তে যাবে মানুষ যা পড়ে সেটাই — ব্যাজের
     * ভেতরের শব্দটা, লিংকের লেখাটা।
     */
    private function text(mixed $value): string
    {
        if ($value === null || $value === false) {
            return '';
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i');
        }

        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        if ($value instanceof Renderable) {
            $value = $value->render();
        } elseif ($value instanceof Htmlable) {
            $value = $value->toHtml();
        }

        if (is_array($value)) {
            return '';
        }

        /*
         * ⭐ নম্বরের পাশের পক্ষ ([[x-ui.party-cell]], `data-party-beside`) কেবল পর্দার জন্য — ফাইলে নম্বরের ঘর কেবল নম্বর, যাতে
         * নম্বর ধরে খোঁজা বা মেলানো না ভাঙে (মালিক, ১৯ অক্টোবর ২০২৬: নম্বরের পাশে নাম; রপ্তানির ঘর আগের মতো)।
         */
        $value = (string) preg_replace('/<span\b[^>]*\sdata-party-beside(?=[\s>])[^>]*>.*?<\/span>/su', '', (string) $value);

        $text = html_entity_decode(strip_tags($value), ENT_QUOTES, 'UTF-8');

        /*
         * Blade-এর ইন্ডেন্ট ও লাইন ভাঙা এক ফাঁকায় নামানো।
         *
         * ছাড়া দিলে প্রতিটা ঘরে বিশ-ত্রিশটা স্পেস আর নতুন লাইন যেত,
         * আর স্প্রেডশিটে ঘরগুলো লম্বা হয়ে পড়ার অযোগ্য হত।
         */
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
