<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * পণ্যের লেবেল — নিজের ছাপা।
 *
 * ── কেন নিজের লেবেল লাগে ────────────────────────────────────────────
 * ডিপোর অনেক পণ্যে গায়ে কোনো বারকোড থাকেই না — খোলা চাল, নিজের প্যাক
 * করা মশলা, বা এমন ব্র্যান্ড যারা ছাপায় না। কাউন্টারে ওগুলো প্রতিবার
 * নাম লিখে খুঁজতে হয়, আর নামের বানানে একটু এদিক-ওদিক হলেই ভুল পণ্য
 * বেরোয়। নিজের ছাপা লেবেল ওই খোঁজাটাই তুলে দেয়।
 *
 * ── কোন সংখ্যাটা দাগে বসে ───────────────────────────────────────────
 * পণ্যের নিজের বারকোড থাকলে সেটাই — গায়ে ছাপা নম্বরের সাথে আমাদের
 * ছাপা লেবেল আলাদা হলে দুইটা স্ক্যানে দুই উত্তর আসত। না থাকলে পণ্যের
 * কোড (`PRD-0004`), আর খোঁজার ঘর ওই দুইটাই মেলায়, তাই স্ক্যান করলে
 * পণ্যটা ঠিকই বেরোয়।
 */
class LabelController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly PrintEngine $print,
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
    ) {}

    public static function middleware(): array
    {
        /*
         * পণ্য দেখার চাবিই যথেষ্ট।
         *
         * লেবেলে নতুন কোনো তথ্য নেই — নাম, কোড, আর (চাইলে) দাম, তিনটাই
         * পণ্যের পাতায় দেখা যায়। আলাদা চাবি রাখলে গুদামের যে লোক
         * লেবেল সাঁটেন তিনি ছাপাতে পারতেন না, অথচ ওটাই তাঁর কাজ।
         */
        return [new Middleware('can:inventory.product.view')];
    }

    /**
     * ⛔ পাতা ভাগ নেই, ইচ্ছাকৃত — এটা বাছাই, তালিকা নয়।
     *
     * প্রতিটা সারির পাশে একটা টিক-ঘর, আর নিচে একটাই "ছাপুন"। পাতা ভাগ
     * করলে কেউ প্রথম পাতায় বারোটা পণ্য টিক দিয়ে পরের পাতায় গেলে ওই
     * বারোটা টিক **নীরবে চলে যেত** — পর্দায় কোনো চিহ্ন থাকত না, আর
     * ছাপা বেরোত কম। ঠিক সেই নীরব ক্ষতি, যেটা ঠেকাতে বাকি পর্দাগুলোয়
     * পাতা ভাগ বসানো হয়েছে।
     *
     * ⓘ উপরের গোনাটাও (`chosen + '/' + মোট`) পুরো তালিকার উপর দাঁড়ানো।
     *
     * ক্যাটালগ বড় হলে উত্তরটা পাতা ভাগ নয় — খোঁজা ও ছাঁকনি, যাতে
     * একজন অল্প কয়েকটা পণ্য পর্দায় এনে একবারেই টিক দিয়ে ছাপতে পারেন।
     *
     * কারণটা `EveryListScreenPaginatesTest`-এর ছাড়ের তালিকাতেও আছে।
     */
    /** ⓘ এক ছাপায় সর্বোচ্চ পণ্য আর সর্বোচ্চ লেবেল — একটা রোল বা এক বান্ডিল A4-এর মাপ (মজুদ ছ৫) */
    private const MAX_PRODUCTS = 3000;

    private const MAX_LABELS = 5000;

    public function index(Request $request): View
    {
        /*
         * ⭐ দুই ট্যাব — "স্টকে আছে" (ডিফল্ট) আর "সব পণ্য" (মালিক, ১৮ ডিসেম্বর ২০২৬, MRG): স্টকের ট্যাবে প্রতিটা পণ্যে
         *   যতটা মজুদ ততটা স্টিকার আগে থেকে বসানো, সব টিক দেওয়া; সংখ্যা বাড়ানো-কমানো যায়।
         */
        $tab = in_array($request->query('tab'), ['all', ...self::PIECE_TABS], true) ? PhoneInput::text($request, 'tab') : 'stock';
        $onHand = $this->onHand();
        $products = Product::query()->soldInViewedBranch()->active()->with(['unit', 'brandRow', 'categoryRow'])->orderBy('name_en')->get();
        if ($tab === 'stock') {
            $products = $products->filter(fn (Product $p) => ($onHand[$p->id] ?? 0) > 0)->values();
        }
        // ⭐ IMEI/সিরিয়াল ট্যাব — মজুদের প্রতিটা পিস এক সারি, নিজের নম্বরে (মালিক, MRG, ২০ ডিসেম্বর ২০২৬); চিপ এই পিসগুলোর পণ্য ধরে
        $pieces = in_array($tab, self::PIECE_TABS, true) ? $this->pieces($tab) : collect();
        if (in_array($tab, self::PIECE_TABS, true)) {
            $products = $pieces->pluck('product')->unique('id')->values();
        }

        return view('inventory::label.index', [
            'menu' => $this->menu->forUser($request->user()),
            'products' => $products,
            'pieces' => $pieces,
            'tab' => $tab,
            'onHand' => $onHand,
            'defaultPaper' => $this->defaultPaper(),
            // ⭐ সব স্টিকার মাপ, A4 শীট, তারপর সব রোল — ছোট থেকে বড় (মালিক, ১৩ ডিসেম্বর ২০২৬)
            'papers' => collect([...PaperSize::labelSizes(), PaperSize::A4, ...PaperSize::receiptRolls()])
                ->mapWithKeys(fn (string $p): array => [$p => PaperSize::of($p)->label()])->all(),
            'defaultPrice' => (bool) $this->settings->get('pos.label.price', false),
            // ⭐ বারকোড না QR — ঠিকানার `code` থাকলে সেটা (এই পাতায় বাছা), নইলে কোম্পানির সেটিং (মালিক, ২০ ডিসেম্বর ২০২৬)
            'codeKind' => self::codeKind($request->query('code'), (string) $this->settings->get('pos.label.code', 'barcode')),
            // ⭐ গ্রুপ ধরে বাছা — শ্রেণি আর ব্র্যান্ডের চিপ, এই তালিকার পণ্যগুলোরই (মালিক, MRG, ২০ ডিসেম্বর ২০২৬)
            'categories' => self::groups($products, 'category'),
            // ⓘ নমুনার মাথায় দোকানের নাম — ছাপার কাগজের একই ঘর (কোম্পানির ইংরেজি নাম)
            'shop' => (string) (\App\Models\Company::query()->find(\App\Core\Support\CompanyContext::id())?->name_en ?? ''),
            'brands' => self::groups($products, 'brand'),
        ]);
    }

    /**
     * তালিকার পণ্যগুলোর শ্রেণি বা ব্র্যান্ড — চাবি => [নাম, কয়টা পণ্য]; নাম ধরে সাজানো, যাদের নেই তারা বাদ।
     *
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     * @return array<string, array{name: string, count: int}>
     */
    private static function groups(Collection $products, string $kind): array
    {
        $out = [];
        foreach ($products as $p) {
            [$key, $name] = self::groupOf($p, $kind);
            if ($key === '') {
                continue;
            }
            $out[$key] ??= ['name' => $name, 'count' => 0];
            $out[$key]['count']++;
        }
        uasort($out, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * পণ্যের গ্রুপের চাবি আর নাম — মাস্টারের সারি থাকলে সেটা, নইলে পুরনো লেখা ঘর (brand/category টেক্সট)।
     *
     * @return array{0: string, 1: string}
     */
    public static function groupOf(Product $p, string $kind): array
    {
        $row = $kind === 'brand' ? $p->brandRow : $p->categoryRow;
        if ($row !== null) {
            $name = (string) (app()->getLocale() === 'bn' && filled($row->name_bn) ? $row->name_bn : $row->name_en);

            return ['id:'.$row->id, $name];
        }
        $text = trim((string) ($kind === 'brand' ? $p->brand : $p->category));

        return $text === '' ? ['', ''] : ['t:'.mb_strtolower($text), $text];
    }

    /**
     * ⭐ দোকানের বাছা লেবেলের কাগজ — রিটেইল সেটিং (POS › সেটিং › বারকোড লেবেল; মালিক, ১২ ডিসেম্বর ২০২৬)।
     * ⓘ POS মডিউল বন্ধ বা ঘর না থাকলে আগের মতো A4 — `get()`-এর দ্বিতীয় মানে অচেনা চাবি থামে না।
     */
    /** @return array<int, int> পণ্য → এই শাখার গুদামে হাতে থাকা গোটা পিস */
    private function onHand(): array
    {
        $ids = \App\Modules\Inventory\Models\Warehouse::idsInViewedBranch();

        return \Illuminate\Support\Facades\DB::table('inv_stock_movements')
            ->where('company_id', \App\Core\Support\CompanyContext::id())
            ->when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', $ids))
            ->groupBy('product_id')->selectRaw('product_id, SUM(floor_change) AS q')->pluck('q', 'product_id')
            ->map(fn ($q) => bccomp((string) $q, '0', 4) > 0 ? (int) bcadd((string) $q, '0', 0) : 0)->all(); // ⓘ পুরো টুকরো কয়টা — bcadd শূন্যের দিকে কাটে, ঋণাত্মক হলে ০
    }

    /** ⭐ ডিফল্ট কাগজ 38×25 স্টিকার (মালিক, MRG, ২০ ডিসেম্বর ২০২৬) — কোম্পানির সেটিং থাকলে সেটাই; A4 শীট বাছা যায় */
    /** ⭐ লেবেলের কোড — দাগের বারকোড, বা বর্গ QR (ভেতরে একই নম্বর) */
    public const CODE_KINDS = ['barcode', 'qr'];

    /** চাওয়াটা চেনা হলে সেটা, নইলে কোম্পানির সেটিং, তাও অচেনা হলে বারকোড */
    public static function codeKind(mixed $asked, string $setting): string
    {
        foreach ([$asked, $setting] as $kind) {
            if (is_string($kind) && in_array($kind, self::CODE_KINDS, true)) {
                return $kind;
            }
        }

        return 'barcode';
    }

    /** ⭐ পিস ধরে ছাপার দুই ট্যাব — বারকোডে পিসের IMEI, বা পিসের সিরিয়াল */
    public const PIECE_TABS = ['imei', 'serial'];

    /**
     * এই ট্যাবের নম্বর পিসটার — মূল নম্বর (serial_no) পণ্যের ধরন (serial_kind) মতো; উল্টো ধরনের নম্বর পিসের বাড়তি নম্বরে
     * ([[SerialIdentifier]] — বাক্সের IMEI1 বা SERIAL)। না থাকলে null — পিসটা এই ট্যাবে আসে না।
     * ⓘ ধরন বসানো নেই এমন পুরোনো পণ্যে মূল নম্বর ১৫ অঙ্ক হলে IMEI, নইলে সিরিয়াল।
     */
    public static function numberFor(\App\Modules\Inventory\Models\SerialNumber $piece, string $tab): ?string
    {
        $kind = (string) ($piece->product?->serial_kind ?? '');
        if ($kind === '') {
            $kind = preg_match('/^\d{15}$/', (string) $piece->serial_no) === 1 ? 'imei' : 'serial';
        }
        if ($kind === $tab) {
            $own = trim((string) $piece->serial_no);

            return $own === '' ? null : $own;
        }
        $want = $tab === 'imei' ? \App\Modules\Inventory\Models\SerialIdentifier::IMEI1 : \App\Modules\Inventory\Models\SerialIdentifier::SERIAL;
        // ⛔ প্রতিটা পিসের মূল নম্বরও একটা SERIAL সারি হয়ে বসে ([[SerialNumber::booted()]]) — সেটা বাদ, নইলে ফোনের "সিরিয়াল" স্টিকারে
        //   বাক্সের সিরিয়ালের বদলে আবার IMEI ছাপত (Mac imp2, ২০ ডিসেম্বর ২০২৬)
        $own = \App\Modules\Inventory\Models\SerialIdentifier::normalise((string) $piece->serial_no);
        $other = $piece->identifiers->first(fn ($i): bool => $i->kind === $want
            && \App\Modules\Inventory\Models\SerialIdentifier::normalise((string) $i->value) !== $own)?->value;

        return filled($other) ? trim((string) $other) : null;
    }

    /**
     * মজুদে থাকা পিস — নম্বর রাখা পণ্যের, তাকে আছে (বিক্রি নয়), দেখার শাখার গুদামে, নাগালের দেয়াল মেনে; এই ট্যাবের নম্বর আছে এমনগুলো।
     *
     * @param  list<int>|null  $only  ছাপার সময় — বাছা পিসগুলোই
     * @return Collection<int, array{piece: \App\Modules\Inventory\Models\SerialNumber, product: Product, number: string}>
     */
    private function pieces(string $tab, ?array $only = null): Collection
    {
        $warehouses = \App\Modules\Inventory\Models\Warehouse::idsInViewedBranch();

        return \App\Modules\Inventory\Models\SerialNumber::query()->inReach()->inStock()
            ->when($warehouses !== null, fn ($q) => $q->whereIn('inv_serial_numbers.warehouse_id', $warehouses))
            ->when($only !== null, fn ($q) => $q->whereIn('inv_serial_numbers.id', $only))
            ->whereHas('product', fn ($q) => $q->where('track_serial', true)->where('is_active', true))
            ->with(['product.brandRow', 'product.categoryRow', 'warehouse', 'identifiers'])
            ->get()
            ->map(fn ($piece) => ['piece' => $piece, 'product' => $piece->product, 'number' => self::numberFor($piece, $tab)])
            // ⓘ দাগ কেবল ASCII বয় — বাংলা অঙ্ক বা অন্য হরফের নম্বর ছাপায় থামিয়ে দিত ([[Barcode::symbols()]]), তাই এখানে বাদ
            ->filter(fn (array $row) => $row['number'] !== null && $row['product'] !== null && preg_match('/^[\x20-\x7E]+$/', $row['number']) === 1)
            ->sortBy(fn (array $row) => mb_strtolower($row['product']->name_en.' '.$row['number']))
            ->values();
    }

    public const DEFAULT_PAPER = 'label-38x25';

    private function defaultPaper(): string
    {
        $paper = (string) $this->settings->get('pos.label.paper', self::DEFAULT_PAPER);

        return self::isLabelPaper($paper) ? $paper : self::DEFAULT_PAPER;
    }

    /** ⓘ লেবেলের কাগজ — A4 শীট, যে কোনো রসিদ রোল বা যে কোনো স্টিকার মাপ (১৩ ডিসেম্বর ২০২৬)। */
    /**
     * ⛔ পাতার বাছাই এক ঘরে আসে (`pack` = "id" বা "id:qty", কমা দিয়ে — label-picker.js-এর packRows): সার্ভার এক অনুরোধে
     *   ১,০০০ ঘর নেয় (max_input_vars), প্রতি সারিতে দুই ঘর গেলে ~৫০০ পণ্যের পরের লেবেল চুপচাপ বাদ পড়ত (CO, ২০ ডিসেম্বর ২০২৬)।
     *   ⓘ এখান থেকে আগের মতো `products`/`pieces`/`qty` — সীমা আর নিয়ম নিচের validate-ই দেখে।
     */
    private function unpack(Request $request): void
    {
        $pack = trim(PhoneInput::posted($request, 'pack', ''));
        if ($pack === '') {
            return;
        }
        $ids = [];
        $qty = [];
        foreach (explode(',', $pack) as $part) {
            [$id, $n] = array_pad(explode(':', trim($part), 2), 2, null);
            if ($id === '' || ! ctype_digit($id)) {
                continue;
            }
            $ids[] = (int) $id;
            if ($n !== null && ctype_digit($n)) {
                $qty[(int) $id] = (int) $n;
            }
        }
        $request->merge($request->filled('piece_tab') ? ['pieces' => $ids] : ['products' => $ids] + ($qty === [] ? [] : ['qty' => $qty]));
    }

    private static function isLabelPaper(string $paper): bool
    {
        return in_array($paper, [PaperSize::A4, ...PaperSize::receiptRolls(), ...PaperSize::labelSizes()], true);
    }

    public function print(Request $request): Response
    {
        $this->unpack($request);
        $data = $request->validate([
            /*
             * ⛔ পণ্যের সংখ্যারও সীমা — পুরো-ERP অডিট, মজুদ ছ৫ (মালিকের "সব খোলা ভুল", ১০ অক্টোবর ২০২৬;
             * [[ALabelRunHasALimitTest]])। ⚠️ আগে সীমা কেবল কপিতে: হাজার পণ্য × ২০০ কপি এক অনুরোধে লাখ লেবেলের PDF বানাত,
             * আর সার্ভার মিনিট ধরে আটকে থাকত। ⓘ নিচে মোট লেবেলেরও সীমা ([[self::MAX_LABELS]])।
             */
            'products' => ['required_without:pieces', 'array', 'min:1', 'max:'.self::MAX_PRODUCTS],
            'products.*' => ['integer'],
            // ⭐ পিস ধরে (IMEI/সিরিয়াল ট্যাব) — প্রতি পিসে একটা স্টিকার; নম্বর এখানে আবার খোঁজা হয়, পাতা থেকে আসা লেখা নয়
            'pieces' => ['required_without:products', 'array', 'min:1', 'max:'.self::MAX_LABELS],
            'pieces.*' => ['integer'],
            'piece_tab' => ['required_with:pieces', \Illuminate\Validation\Rule::in(self::PIECE_TABS)],

            /*
             * কপির সংখ্যা — একটা করে নয়।
             *
             * এক পণ্যের ত্রিশ কার্টন এলে ত্রিশটা লেবেল লাগে। সীমাটা
             * ২০০, কারণ তার বেশি চাইলে সেটা প্রায় সবসময় টাইপো, আর
             * একটা ভুল সংখ্যায় গোটা রোল ছাপা হয়ে যেত।
             */
            'copies' => ['nullable', 'integer', 'min:1', 'max:200'],
            // ⓘ পণ্য ধরে কয়টা — স্টকের ট্যাব থেকে ([[index()]])
            'qty' => ['nullable', 'array'],
            // ⓘ সারির সীমা মোটের সমান — ১,২০০ মজুদের পণ্যে ঘরটা অবৈধ হয়ে গোটা ফর্ম আটকাত (মালিক, ২০ ডিসেম্বর ২০২৬); মোটের পাহারা নিচে
            'qty.*' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_LABELS],
            'price' => ['nullable', 'boolean'],
            'paper' => ['nullable', 'string'],
            // ⭐ লেবেলে কী থাকবে — পাতার ঘর থেকে এলে (`fields`), নইলে আগের মতো সব (মালিকের "done" নকশা); দাগ আর নম্বর সবসময়
            'fields' => ['nullable', 'boolean'],
            'show_shop' => ['nullable', 'boolean'],
            'show_name' => ['nullable', 'boolean'],
            'show_colour' => ['nullable', 'boolean'],
            'code' => ['nullable', \Illuminate\Validation\Rule::in(self::CODE_KINDS)],
        ]);

        $copies = (int) ($data['copies'] ?? 1);

        $perProduct = array_map('intval', $data['qty'] ?? []);
        $total = isset($data['pieces']) ? count($data['pieces']) : array_sum(array_map(fn ($id) => $perProduct[$id] ?? $copies, $data['products']));
        if ($total > self::MAX_LABELS) {
            throw ValidationException::withMessages([
                'copies' => __('inventory::validation.too_many_labels', ['max' => self::MAX_LABELS]),
            ]);
        }
        $withPrice = (bool) ($data['price'] ?? false);

        $paper = self::isLabelPaper((string) ($data['paper'] ?? ''))
            ? $data['paper']
            : $this->defaultPaper();

        // ⭐ রং বন্ধ — নামের পিছে জোড়া রং আর আলাদা রঙের লাইন বাদ (মালিক, ২০ ডিসেম্বর ২০২৬); ⓘ নামের নিজের অংশ (যেমন "Y887 Orange") নামই থাকে
        $withColour = ! (bool) ($data['fields'] ?? false) || (bool) ($data['show_colour'] ?? false);

        $labels = isset($data['pieces'])
            ? $this->pieceLabels($this->pieces((string) $data['piece_tab'], array_map('intval', $data['pieces'])), $withPrice)
            : $this->labelsFor($data['products'], $copies, $withPrice, $perProduct);

        if (! $withColour) {
            $labels = $labels->map(fn (array $l): array => [...$l, 'name' => (string) ($l['plain'] ?? $l['name']), 'colour' => ''])->values();
        }

        abort_if($labels->isEmpty(), 404);

        $fields = (bool) ($data['fields'] ?? false);
        $pdf = $this->print->render(
            template: 'print.labels',
            data: ['labels' => $labels, 'code' => self::codeKind($data['code'] ?? null, (string) $this->settings->get('pos.label.code', 'barcode')), 'show' => [
                'shop' => ! $fields || (bool) ($data['show_shop'] ?? false),
                'name' => ! $fields || (bool) ($data['show_name'] ?? false),
            ]],
            paper: $paper,
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="labels.pdf"',
        ]);
    }

    /**
     * প্রতিটা পণ্যের জন্য কয়টা করে ঘর।
     *
     * ── কেন বাংলা নাম দাগে যায় না ───────────────────────────────────
     * Code 128 কেবল ASCII বইতে পারে। নাম পাঠালে বাংলা অক্ষরে সেবা
     * থেমে যেত — আর সেটাই ঠিক, কারণ নীরবে অক্ষর বাদ দিলে স্ক্যান করে
     * অন্য পণ্য বেরোত। দাগে যায় কোড, চোখে পড়ে নাম।
     *
     * @param  list<int>  $ids
     * @return Collection<int, array{name: string, plain?: string, colour?: string, payload: string, price: ?string}>
     */
    /**
     * ⓘ রং যখন নামের শেষেই লেখা ("Awei Y887 Orange") — রঙের আলাদা পণ্য নয়। চেনা রঙের শব্দ (এক বা দুই শব্দ) হলে সেটা।
     */
    private static function trailingColour(string $name): string
    {
        $words = 'black|white|orange|blue|red|green|gr[ae]y|silver|gold(?:en)?|pink|purple|violet|yellow|brown|beige|navy|cyan|teal|titanium|midnight|starlight|graphite|lavender|mint|cream|ivory|khaki|maroon|peach|coral|rose|bronze|copper|champagne|transparent|clear|multicolou?r';
        $mods = 'space|sky|dark|light|deep|sierra|rose|midnight|jet|matte|sage|ocean|forest|sunset|natural|desert|alpine|pacific|royal|baby|hot';

        return preg_match('/(?:^|\s)((?:(?:'.$mods.')\s)?(?:'.$words.'))\s*$/iu', trim($name), $m) === 1 ? $m[1] : '';
    }

    /**
     * ⭐ পিস ধরে — একটা পিস, একটা স্টিকার; দাগে পিসের নম্বর ([[Barcode::pdf()]]: ১৫ অঙ্কের IMEI Code C, অক্ষরের সিরিয়াল Code B),
     * নাম পণ্যের আর পিসের রং; দাম পিসের নিজের (পুরনো যন্ত্র, QC-তে বসানো) থাকলে সেটা, নইলে পণ্যের।
     */
    private function pieceLabels(Collection $pieces, bool $withPrice): Collection
    {
        return $pieces->map(function (array $row) use ($withPrice): array {
            $colour = trim((string) $row['piece']->color);
            $price = (string) ($row['piece']->sale_price ?? '') !== '' && bccomp((string) $row['piece']->sale_price, '0', 4) > 0
                ? (string) $row['piece']->sale_price : (string) ($row['product']->sale_price ?? '0');

            return [
                'name' => $colour !== '' ? $row['product']->name().' '.$colour : $row['product']->name(),
                'plain' => $row['product']->name(),
                'colour' => $colour,
                'payload' => $row['number'],
                'price' => $withPrice && bccomp($price, '0', 4) > 0 ? $price : null,
            ];
        })->values();
    }

    private function labelsFor(array $ids, int $copies, bool $withPrice, array $perProduct = []): Collection
    {
        $products = Product::query()->whereIn('id', $ids)->orderBy('name_en')->get();

        $labels = collect();

        foreach ($products as $product) {
            $payload = trim((string) ($product->barcode ?: $product->code));

            if ($payload === '') {
                continue;
            }

            /*
             * ⭐ সিরিয়াল/IMEI-র পণ্যে রং থাকে **প্রতিটা পিসের গায়ে** (ক্রয়ের সময় লেখা, inv_serial_numbers.color) —
             *   স্টিকার পিস ধরে: মজুদে থাকা পিসগুলোর রং একে একে (মালিক, ১৮ ডিসেম্বর ২০২৬: "Label e color to ase ni")
             */
            $pieceColours = $product->track_serial
                ? \App\Modules\Inventory\Models\SerialNumber::query()->inReach()->inStock()->where('product_id', $product->id)
                    ->orderBy('color')->orderBy('id')->pluck('color')->map(fn ($c) => trim((string) $c))->values()->all()
                : [];
            // ⓘ পণ্যের নিজের রং (ফর্মের "রং" ঘর, বা ভ্যারিয়েন্টের রং), না থাকলে নামের শেষের চেনা রঙের শব্দ
            $ownColour = filled($product->variant_label) ? trim((string) $product->variant_label) : self::trailingColour($product->name());

            for ($copy = 0, $n = $perProduct[$product->id] ?? $copies; $copy < $n; $copy++) {
                $piece = $ownColour === '' ? ($pieceColours[$copy] ?? '') : '';
                $labels->push([
                    'name' => $piece !== '' ? $product->name().' '.$piece : $product->name(),
                    'plain' => $product->name(),
                    // ⓘ রঙের পণ্য — নাম ছাঁটা পড়লেও রংটা স্টিকারে থাকে (মালিক, ১৮ ডিসেম্বর ২০২৬)
                    'colour' => $piece !== '' ? $piece : $ownColour,
                    'payload' => $payload,
                    // ⓘ দাম বসানো না থাকলে "0.00" ছাপা হয় না
                    'price' => $withPrice && bccomp((string) ($product->sale_price ?? '0'), '0', 4) > 0 ? (string) $product->sale_price : null,
                ]);
            }
        }

        return $labels;
    }
}
