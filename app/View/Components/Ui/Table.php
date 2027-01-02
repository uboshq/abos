<?php

declare(strict_types=1);

namespace App\View\Components\Ui;

use App\Core\Services\ListExport;
use App\Core\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\View\Component;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * তালিকা দেখানোর একমাত্র কম্পোনেন্ট — সেকশন ১৫.২৪ ও ২০.৩।
 *
 * কলামগুলো PHP-তে সংজ্ঞায়িত, Blade-এ <td> হাতে লেখা নয়। কারণ মোবাইলে
 * প্রতিটা সারি card হয়ে যায়, আর তখন প্রতিটা ঘরে data-label না থাকলে
 * ব্যবহারকারী শুধু কতগুলো সংখ্যা দেখে — কোনটা কী বোঝার উপায় থাকে না।
 *
 * হাতে লিখলে সেটা ভোলা সবচেয়ে সহজ, আর ডেস্কটপে টেস্ট করলে কখনো ধরা পড়ে
 * না। এখানে label ছাড়া কলাম তৈরিই করা যায় না — ভোলার সুযোগ নেই।
 */
class Table extends Component
{
    /** @var list<array{key: string, label: string, numeric: bool, width: ?string, render: ?\Closure}> */
    public array $normalised = [];

    /**
     * @param  iterable<int, mixed>  $rows
     * @param  list<array<string, mixed>|string>  $columns
     */
    public function __construct(
        public iterable $rows = [],
        array $columns = [],
        public ?string $empty = null,
        public bool $compact = false,
        /*
         * কার্ড রূপ বড় পর্দাতেও।
         *
         * ছোট পর্দায় এটা এমনিতেই হয় (CSS), তাই এই সুইচটা শুধু বড় পর্দার
         * জন্য — ব্যবহারকারী টুলবারের View টগল থেকে বেছে নেন। কিছু
         * তালিকা কার্ড হিসেবেই বেশি পড়ার মতো, বিশেষ করে যেখানে সারি কম
         * আর প্রতিটা সারিতে অনেক তথ্য।
         */
        public bool $grid = false,

        /*
         * পাতার যোগফলের সারি — কলামের চাবি => যা লেখা হবে।
         *
         * ── কেন "এই পাতায়", "মোট" নয় ────────────────────────────────
         * তালিকা পাতায় ভাগ হয়। এখানে যা যোগ করা হয় তা **চোখের সামনের
         * সারিগুলোরই** যোগ, গোটা তালিকার নয়। "মোট" লিখলে কেউ ওটাকে
         * বকেয়ার মোট ভেবে নিতেন, আর তিন নম্বর পাতায় গিয়ে অন্য সংখ্যা
         * দেখে বিভ্রান্ত হতেন।
         *
         * যোগফলটা যে দিচ্ছে সে-ই লেখাটাও দেয়, তাই কম্পোনেন্ট কোনো
         * অঙ্ক নিজে করে না — ভুল যোগফল দেখানোর চেয়ে না দেখানো ভালো।
         *
         * @var array<string, string>
         */
        public array $totals = [],

        /*
         * যোগফলের সারিটা আসলে কী বলছে।
         *
         * ── কেন লেখাটা বাছাই করা যায় ─────────────────────────────────
         * ডিফল্টে "এই পাতার যোগফল", আর বেশিরভাগ তালিকায় সেটাই সত্যি।
         * কিন্তু সব শেষ সারি যোগফল নয়: টাকা ও হেফাজতের পর্দায় শেষ
         * সারিটা বলে **"এই টাকা এই মুহূর্তে কারও হেফাজতে নেই"** — ওটা
         * যোগ নয়, একটা আলাদা অবস্থা।
         *
         * লেখাটা স্থির রাখলে ওই পর্দাটা হয় মিথ্যা বলত, নয় কম্পোনেন্টের
         * বাইরে হাতে লেখা টেবিল হয়ে থাকত — আর হাতে লেখা টেবিল থিম
         * মানে না।
         */
        public ?string $totalsLabel = null,

        /*
         * ⭐ সর্বমোট — গোটা ছাঁকা তালিকার, সব পাতার (মালিক, ১ অক্টোবর ২০২৬: *"kono list er niche grand total nai keno"*)।
         *
         * কলামের চাবি => কাঁচা সংখ্যা। ⓘ কন্ট্রোলার দেয় ([[GrandTotals]]) — একই ছাঁকা কোয়েরি থেকে একটা যোগের প্রশ্ন,
         * তাই সংখ্যাটা ছাঁকনি আর শাখার দেয়াল মানে, আর পর্দার সারির যোগের সাথে মেলে। ⛔ কম্পোনেন্ট নিজে গোটা
         * তালিকা গোনে না — সে কেবল এই পাতা দেখে। কোন কলাম যোগ হবে তা কলাম নিজে বলে (`'total' => 'money'|'quantity'`)।
         *
         * @var array<string, string|int|float|null>
         */
        public array $grand = [],

        /*
         * ⭐ সর্বমোটের সারির লেবেল — না দিলে "সর্বমোট"। ⓘ রিপোর্ট নিজের মোট নিজে গোনে আর নিজের নামে ডাকে
         *   ("মোট (১২ চালান)" — ডেলিভারি ও ক্রয়ের খরচের রিপোর্ট, নমুনা v6; ২১ নভেম্বর ২০২৬)।
         */
        public ?string $grandLabel = null,

        /*
         * ⭐ "দেখুন" — প্রতিটা সারিতে চোখের বোতাম, কাগজটা খোলে (মালিক, ১ অক্টোবর ২০২৬: *"view botam ba icon dite dawni keno"*)।
         *
         * সারি => ঠিকানা। ⓘ এটা একটা সাধারণ লিংক, তাই মালিকের নিয়মে তালিকার উপর পপআপে খোলে ([[peek]]); Ctrl-ক্লিকে নতুন
         * ট্যাব। ⓘ একবার এখানে — বিশটা তালিকায় হাতে লেখা নয়; রপ্তানিতে যায় না (ওটা বোতাম, তথ্য নয়)।
         */
        public ?\Closure $viewUrl = null,

        /*
         * ⭐ "অ্যাকশন ▾" — প্রতিটা কাগজের সারির শেষে একটা বোতাম, ভেতরে মেনু (মালিক, ৮ নভেম্বর ২০২৬: "প্রতিটি লিস্টে
         * শেষের দিকে একটা অ্যাকশন বাটন থাকবে … ড্রপ ডাউন"; নমুনা "লিস্টের অ্যাকশন বোতাম")।
         *
         * সারি => মেনু (সাধারণত একটা partial, ভেতরে [[x-ui.row-actions]])। ⓘ দিলে চোখের কলামটা আর আঁকা হয় না —
         * "দেখুন" আর "প্রিভিউ" মেনুর ভেতরেই। কলামটা ডানে আটকে থাকে, পাশে স্ক্রল করলেও (`[data-row-menu]`, app.css)।
         */
        public ?\Closure $rowMenu = null,

        /*
         * সারির নিজের শ্রেণি আর data-ঘর — সারি => ['class' => …, 'data-…' => …] (ব্যর্থ রাতের লাল সারি; ২৪ নভেম্বর ২০২৬)।
         * ⓘ না দিলে সারি হুবহু আগের মতো আঁকা হয়।
         */
        public ?\Closure $rowAttributes = null,
    ) {
        foreach ($columns as $index => $column) {
            if (is_string($column)) {
                throw new InvalidArgumentException(
                    "Column {$index} is just a string. Every column needs a label, because on a phone the "
                    .'table header is hidden and the label is the only thing telling the reader what a '
                    .'value is.'
                );
            }

            if (! isset($column['key'], $column['label'])) {
                throw new InvalidArgumentException(
                    "Column {$index} needs both 'key' and 'label'."
                );
            }

            // ⭐ এক কোম্পানি + এক শাখা — "শাখা" কলাম নেই, প্রতিটা সারিতে একই নাম বলার কিছু নেই ([[\App\Core\Support\Tenancy]])
            if (\App\Core\Support\Tenancy::dropsColumn((string) $column['key'])) {
                continue;
            }

            $this->normalised[] = [
                'key' => $column['key'],
                'label' => $column['label'],
                // ⓘ মাথায় চাপ দিলে কোন কলামে সাজে ([[HeaderSort::link()]]) — না দিলে কলামের নিজের চাবি
                'sort' => $column['sort'] ?? $column['key'],
                'numeric' => (bool) ($column['numeric'] ?? false),
                'width' => $column['width'] ?? null,
                // ঘরের ভেতরে লিংক বা ব্যাজ বসানোর একমাত্র পথ।
                //
                // এটা ছাড়া প্রতিটা তালিকা-স্ক্রিনে HtmlString হাতে বানিয়ে
                // কম্পোনেন্ট নিজে রেন্ডার করতে হত — Customer মডিউল লিখতে
                // গিয়ে ঠিক সেটাই ঘটেছিল, আর সেটাই ছিল ভিত্তির ফাঁকের চিহ্ন।
                'render' => $column['render'] ?? null,

                // ⭐ সর্বমোটের ধরন — 'money' বা 'quantity'; না দিলে যোগ নয়
                // ⓘ 'shown' — রিপোর্টের নিজের সাজানো সর্বমোট (যেমন মোট থেকে খরচ %, সীমার চিহ্নসহ), যেমন দেওয়া তেমনই বসে;
                //   "এই পাতা"-র যোগে নেই — % বা হারের পাতা-যোগ অর্থহীন (২১ নভেম্বর ২০২৬)
                'total' => in_array($column['total'] ?? null, ['money', 'quantity', 'shown'], true) ? $column['total'] : null,

                // ⓘ "এই পাতা"-র যোগের জন্য সারির কাঁচা সংখ্যা; না দিলে সারির একই নামের ঘর
                'raw' => $column['raw'] ?? null,

                // ⭐ ঘরটা বাক্য ধরে — `data-wrap` বসে, ভাঙা না-ভাঙা রূপের CSS ঠিক করে (app.css)। ⛔ আগে এই চাবি এখানে
                //   ছিল না, তাই ঘরে চিহ্নটা কখনো বসত না (২১ নভেম্বর ২০২৬)
                'wrap' => (bool) ($column['wrap'] ?? false),
            ];
        }

        /*
         * টুলবারের Columns মেনুতে যেগুলোর টিক তোলা, সেগুলো এখানে বাদ।
         *
         * ── কেন এই জোড়াটা না থাকলে বোতামটা মৃত ──────────────────────────
         * টুলবারে Columns মেনু আগেই লেখা ছিল, আর সে টিক তোলা কলামগুলো
         * ঠিকানায় `?hide=code,branch` হিসেবে বসাত। কিন্তু টেবিল ওই
         * প্যারামিটারটা পড়তই না — অর্থাৎ মেনুতে টিক তুললে ঠিকানা বদলাত,
         * পাতা নতুন করে খুলত, আর কলামটা যেমন ছিল তেমনই থাকত।
         *
         * এটাই এই টুলবারের নিজের মন্তব্যে সতর্ক করা সেই ভুল: "কাজটা আছে
         * বলে দেখায়"। ছয়টা মৃত বোতাম সরানো হয়েছিল ঠিক এই কারণেই, আর
         * সপ্তমটা নীরবে থেকে গিয়েছিল।
         *
         * ঠিকানায় রাখার কারণ টুলবারে লেখা: লিংকটা পাঠালে সহকর্মী ঠিক
         * যা দেখছেন তা-ই দেখেন।
         *
         * সব কলাম লুকানো গেলে টেবিলটা শূন্য হয়ে যেত — তখন লুকানোটাই
         * উপেক্ষা করা হয়, কারণ কলামহীন টেবিলের চেয়ে সব কলাম ভালো।
         */
        // ⭐ ঠিকানার `hide`, নইলে কোম্পানির রাখা পছন্দ, নইলে ব্যবসার ধরনের শুরুর নিয়ম ([[ListColumns]], ২০ ডিসেম্বর ২০২৬)
        $hidden = \App\Core\Support\ListColumns::hidden();

        if ($hidden !== []) {
            $kept = array_values(array_filter(
                $this->normalised,
                fn (array $column) => ! in_array($column['key'], $hidden, true),
            ));

            if ($kept !== []) {
                $this->normalised = $kept;
            }
        }

        $this->normalised = self::phoneRoles($this->normalised, $columns);
    }

    /** Body cells a phone card shows before the "more" toggle (head, pick and skip cells not counted). */
    public const PHONE_SHOWN = 4;

    private const PHONE_PICK = ['pick', 'check', 'select'];

    private const PHONE_SKIP = ['sl', 'serial', 'sl_no', 'row_no'];

    private const PHONE_IDENT = ['document_no', 'code', 'no', 'number', 'invoice_no', 'voucher_no', 'ref'];

    private const PHONE_NAME = ['name', 'customer', 'customer_name', 'party', 'party_name', 'title', 'product', 'product_name', 'supplier', 'supplier_name', 'item', 'employee'];

    /**
     * Phone card role per column: 'pick' (bulk checkbox, top-left), 'skip' (row position, not shown on a card),
     * 'head' (the card title: one id column and one name column), 'show' (never folded) or null (a label: value line).
     * A column may name its own role with 'phone' => ...; otherwise it is read from the key.
     *
     * @param  list<array<string, mixed>>  $normalised
     * @param  array<int|string, mixed>  $given
     * @return list<array<string, mixed>>
     */
    private static function phoneRoles(array $normalised, array $given): array
    {
        $own = [];

        foreach ($given as $column) {
            if (is_array($column) && isset($column['key'], $column['phone'])
                && in_array($column['phone'], ['pick', 'skip', 'head', 'show'], true)) {
                $own[(string) $column['key']] = $column['phone'];
            }
        }

        $ident = false;
        $name = false;

        foreach ($normalised as $i => $column) {
            $key = (string) $column['key'];
            $role = $own[$key] ?? null;

            if ($role === null) {
                if (in_array($key, self::PHONE_PICK, true)) {
                    $role = 'pick';
                } elseif (in_array($key, self::PHONE_SKIP, true)) {
                    $role = 'skip';
                } elseif (! $ident && in_array($key, self::PHONE_IDENT, true)) {
                    $role = 'head';
                    $ident = true;
                } elseif (! $name && in_array($key, self::PHONE_NAME, true)) {
                    $role = 'head';
                    $name = true;
                }
            }

            $normalised[$i]['phone'] = $role;
        }

        // No id or name column: the first shown column titles the card.
        if (! in_array('head', array_column($normalised, 'phone'), true)) {
            foreach ($normalised as $i => $column) {
                if ($column['phone'] === null && ! $column['numeric']) {
                    $normalised[$i]['phone'] = 'head';

                    break;
                }
            }
        }

        return $normalised;
    }

    public function render(): View
    {
        /*
         * জেনারেটর হলে একবারেই তালিকা বানিয়ে নেওয়া।
         *
         * রপ্তানি আর পর্দা দুইজনেই সারিগুলো ঘুরে দেখে, আর জেনারেটর
         * দ্বিতীয়বার ঘোরানো যায় না — তখন CSV-তে সব সারি থাকত আর
         * পর্দাটা খালি আসত (বা উল্টোটা)। Collection ও paginator
         * Countable, তাই তাদের এই খরচটা লাগে না।
         */
        if (! is_array($this->rows) && ! $this->rows instanceof \Countable) {
            $this->rows = iterator_to_array($this->rows);
        }

        /*
         * টুলবারের "Export CSV" এখান থেকেই তার ডেটা পায়।
         *
         * কলাম দুই জায়গায় লেখা হয় না বলেই এখানে — যা পর্দায় আঁকা হচ্ছে
         * হুবহু সেটাই ফাইলে যায়।
         */
        $export = app(ListExport::class);

        if ($export->wanted()) {
            $export->capture($this->normalised, $this->rows, $this->cell(...));

            // ⭐ সর্বমোট ফাইলের শেষেও — পর্দায় যা, ফাইলেও তাই
            if ($this->hasGrand()) {
                $export->footer($this->grandLine());
            }
        }

        return view('components.ui.table');
    }

    /** কোনো কলাম যোগ চায়, আর কন্ট্রোলার সর্বমোট দিয়েছে */
    public function hasGrand(): bool
    {
        return $this->grand !== [] && collect($this->normalised)->contains(fn ($c) => $c['total'] !== null);
    }

    /**
     * "এই পাতা"-র সারি দরকার কি না — তালিকা কয়েক পাতায় ভাগ হলে তবেই; এক পাতায় সর্বমোটই এই পাতা।
     */
    public function showsPageTotal(): bool
    {
        return $this->hasGrand()
            && collect($this->normalised)->contains(fn ($c) => in_array($c['total'], ['money', 'quantity'], true))
            && $this->rows instanceof LengthAwarePaginator
            && $this->rows->lastPage() > 1;
    }

    /**
     * সর্বমোটের সারি, কলামের ক্রমে — প্রথম ঘরে লেবেল (প্রথম কলামটা নিজে যোগের হলে লেবেল ঐ সারির শুরুতে আলাদা নয়)।
     *
     * @return list<string>
     */
    public function grandLine(): array
    {
        return $this->line(fn (array $c) => $this->grand[$c['key']] ?? null, $this->grandLabel ?? __('core.table.grand_total'));
    }

    /** @return list<string> */
    public function pageLine(): array
    {
        return $this->line(function (array $c) {
            if ($c['total'] === 'shown') {
                return null;
            }

            $sum = '0';

            foreach ($this->rows as $row) {
                $value = $c['raw'] instanceof \Closure ? ($c['raw'])($row) : \App\Core\Support\RowField::get($row, $c['key']);
                $sum = bcadd($sum, is_numeric($value) ? (string) $value : '0', 4);
            }

            return $sum;
        }, __('core.table.page_total'));
    }

    /**
     * @param  \Closure(array): mixed  $value
     * @return list<string>
     */
    private function line(\Closure $value, string $label): array
    {
        $out = [];

        foreach ($this->normalised as $i => $column) {
            if ($column['total'] === null) {
                $out[] = $i === 0 ? $label : '';

                continue;
            }

            $amount = $value($column);

            if ($column['total'] === 'shown') {
                // ⓘ সাজানো লেখা (HtmlString হলে চিহ্নসহ) — আবার সাজানো নয়
                $out[] = $amount ?? '';

                continue;
            }

            $out[] = $amount === null ? '' : self::format((string) $amount, $column['total']);
        }

        return $out;
    }

    /** টাকা টাকার মতো, পরিমাণ পরিমাণের মতো — সারির ঘরের একই চেহারা */
    public static function format(string $amount, string $kind): string
    {
        return $kind === 'money'
            ? Money::format($amount)
            : Money::quantity($amount);
    }

    /** সংখ্যাটা ঋণাত্মক কি না — লাল রঙের জন্য */
    public static function negative(string $formatted): bool
    {
        return str_starts_with(trim($formatted), '-') || str_starts_with(trim($formatted), '(');
    }

    /**
     * একটা ঘরের বিষয়বস্তু।
     *
     * কলামের নিজের render থাকলে সেটাই চলে, আর তার ফেরত দেওয়া HtmlString
     * অক্ষত থাকে (লিংক, ব্যাজ)। না থাকলে সাধারণ মান, যা Blade নিজেই
     * escape করে — অর্থাৎ HTML বেরোনোর একমাত্র দরজা এই render, যেটা
     * ডেভেলপার সচেতনভাবে লেখে।
     *
     * ── render দ্বিতীয় একটা সংখ্যাও পায়: এই পাতায় সারিটা কত নম্বর ──
     * ক্রম নম্বরের কলামের জন্য (SL#), যেটা কোনো ঘরে জমা থাকে না — ওটা
     * সারির অবস্থান, তথ্য নয়। যে কলামগুলোর দরকার নেই তারা কেবল প্রথম
     * প্যারামিটারটা নেয়, আর PHP বাড়তিটা চুপচাপ ফেলে দেয়।
     *
     * পাতার নম্বর এখানে যোগ করা হয় না — সেটা তালিকার নিজের কাজ
     * (paginator->firstItem()), কারণ টেবিল জানে না সে কোন পাতায় আছে।
     *
     * @param  array{key: string, render: ?\Closure}  $column
     */
    /**
     * ঘরের লেখা — একবার আঁকা, তারপর দুই জায়গায় সেই লেখাটাই (২৪ নভেম্বর ২০২৬)।
     *
     * ⛔ আগে ব্লেড ঘরটা দুবার ছুঁত: "খালি কি না" (`(string)`) আর ছাপা (`{{ }}`) — ঘরটা একটা ভিউ হলে দুবারই আঁকা হত (পণ্যের ৫০ সারিতে
     * ১০০টা মেনু)। ⓘ লেখা হুবহু `{{ $value }}`-এরই ([[e()]]); খালির মাপও আগেরটাই।
     */
    public function cellHtml(mixed $row, array $column, int $index = 0): CellHtml
    {
        $value = $this->cell($row, $column, $index);

        if ($value instanceof \Illuminate\Contracts\Support\Htmlable) {
            $html = (string) $value->toHtml();

            return new CellHtml($html, trim($html) === '');
        }

        return new CellHtml(e($value), trim((string) $value) === '');
    }

    public function cell(mixed $row, array $column, int $index = 0): mixed
    {
        if ($column['render'] instanceof \Closure) {
            return ($column['render'])($row, $index);
        }

        return \App\Core\Support\RowField::get($row, $column['key']);
    }
}
