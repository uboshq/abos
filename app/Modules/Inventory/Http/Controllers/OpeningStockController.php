<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\BatchService;
use App\Modules\Inventory\Services\OpeningStockService;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Inventory\Support\Imei;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * খোলা মজুদের পর্দা — পুরনো হিসাব থেকে আসার দিনের একবারের কাজ।
 *
 * ── কেন এটার নিজের পর্দা, গণনা ও সমন্বয় নয় ─────────────────────────
 * দুইটা দেখতে এক, কিন্তু হিসাবের দিক থেকে সম্পূর্ণ আলাদা:
 *
 *   গণনা ও সমন্বয় — এই বছরের ঘটনা। তাকে যা নেই তা ঘাটতি, আর ঘাটতি
 *                     এই বছরের **ক্ষতি** (৫১৬০ খাতে)।
 *   খোলা মজুদ     — আগের ব্যবসার ফল, নতুন খাতায় তোলা। কোনো ক্ষতি বা
 *                     আয় নয়, সরাসরি **অবশিষ্ট মুনাফা**।
 *
 * একই পর্দায় দুইটা করলে একদিন কেউ শুরুর দিনের আট লাখ টাকার মালকে
 * "উদ্বৃত্ত" লিখে ফেলত, আর প্রথম মাসেই আট লাখ টাকার ভুল মুনাফা দেখাত —
 * যার উপর কর বসত।
 */
class OpeningStockController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly OpeningStockService $opening,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:inventory.stock.opening')];
    }

    public function index(Request $request): View
    {
        return view('inventory::stock.opening', [
            'menu' => $this->menu->forUser($request->user()),
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(),
            // ⭐ স্ক্যানের ঘরের মডেল — কেবল নম্বর-ধরা পণ্য
            'serialProducts' => Product::query()->soldInViewedBranch()->where('track_serial', true)->where('is_active', true)->orderBy('code')->get(),

            /*
             * ⓘ বাছার ঘরের পণ্যগুলো — পাতা ভাগ হয় না, আর হওয়ার কথাও নয়।
             * এটা একটা `<select>`-এর বিকল্প তালিকা, পর্দার তালিকা নয়;
             * ড্রপডাউনের অর্ধেক পণ্য লুকিয়ে দিলে বাকিগুলো বসানোই যেত না।
             */
            'products' => $this->openProducts(),

            // ⭐ মালটা কার — সরবরাহকারী/প্রিন্সিপাল, ঐচ্ছিক (৬ অক্টোবর ২০২৬)
            'suppliers' => self::suppliers(),

            'entered' => $this->entered($request),

            /*
             * মোট মূল্য নিজের কোয়েরিতে, তালিকা থেকে নয়।
             *
             * আগে এটা `$entered->reduce(...)` ছিল — তালিকাটা পুরোটা আসত
             * বলে যোগফলও পুরোটার হত। পাতা ভাগ বসার পর ওই লেখাটা চুপচাপ
             * **এই পাতার** যোগফল হয়ে যেত, অথচ শিরোনামে লেখা থাকত "মোট
             * খোলা মজুদের মূল্য"। আর এই সংখ্যাটা শুরুর দিনের অবশিষ্ট
             * মুনাফায় বসে — ভুল হলে সেটা খাতার ভুল, পর্দার নয়।
             */
            'total' => $this->enteredTotal(),

            // ⭐ ছাঁকা সারির মোট — নিচের পট্টিতে; উপরের মোট সবটার, আগের মতো
            'shownTotal' => $this->enteredTotal($request),
        ]);
    }

    /**
     * এই কোম্পানির সরবরাহকারী — নাম, সংক্ষিপ্ত নাম আগে।
     *
     * ⓘ সরাসরি টেবিল থেকে, মডেল ছাড়া: মজুদ মডিউল সরবরাহকারী মডিউলের উপর নির্ভর করে না, তাই তার ক্লাস ডাকে না।
     *
     * @return array<int, string>
     */
    public static function suppliers(): array
    {
        $bn = app()->getLocale() === 'bn';

        /*
         * ⭐ কেবল এই শাখার প্রিন্সিপাল — মালিক, ৭ অক্টোবর ২০২৬ (ছবি: লায়নের সারিতে "Star Line (Super)" আর
         * পরিবহনের "Hirra Miya"): *"প্রিন্সিপাল এক ব্রাঞ্চের টা অন্য ব্রাঞ্চে দেখায়, ট্রান্সপোর্টার প্রিন্সিপালে দেখায়"*।
         * ⓘ খোলা মজুদের প্রিন্সিপাল মানে মালের কারখানা — তাই সেবাদাতা (পরিবহন, হাম্মালি…) নয়: ধরন VENDOR, বা
         * ধরন বসানো নেই ([[Supplier::scopeOnlySuppliers()]]-এর একই নিয়ম; মজুদ সরবরাহকারী মডিউলের ক্লাস ডাকে না, তাই এখানে
         * কাঁচা)। ⛔ চালু কেবল; আর হেডারে বাছা শাখার, নয়তো শাখাহীন ([[ViewedBranch::narrow()]]); "সব শাখা"-য় নাগালের সব।
         */
        $query = DB::table('suppliers')
            ->leftJoin('mdm_party_types as pt', 'pt.id', '=', 'suppliers.party_type_id')
            ->where('suppliers.company_id', CompanyContext::id())
            ->whereNull('suppliers.deleted_at')
            ->where('suppliers.is_active', true)
            ->where(fn ($q) => $q->whereNull('suppliers.party_type_id')->orWhere('pt.code', 'VENDOR'));

        return ViewedBranch::narrow($query, 'suppliers.branch_id')
            ->orderBy('suppliers.name_en')
            ->get(['suppliers.id', 'suppliers.short_name', 'suppliers.name_en', 'suppliers.name_bn'])
            ->mapWithKeys(fn ($s) => [(int) $s->id => filled($s->short_name) ? (string) $s->short_name
                : ($bn && filled($s->name_bn) ? (string) $s->name_bn : (string) $s->name_en)])
            ->all();
    }

    /**
     * ⭐ খোলা মজুদের কার্ট — এক চাপে অনেক সারি (মালিক, ৬ অক্টোবর ২০২৬: *"পাশাপাশি করে দিলে হতো না"*)।
     *
     * ⓘ উপরে একবার গুদাম, তারিখ, বিবরণ; নিচে প্রতি সারি এক পণ্য। পণ্যের ঘরে লেখা থাকে "কোড — নাম" (ব্রাউজারের তালিকা
     * থেকে বাছা), সার্ভার কোড ধরে চেনে। খালি সারি বাদ। ⛔ সব সারি এক লেনদেনে ([[OpeningStockService::bringInMany()]]) —
     * একটা ভুল হলে কিছুই বসে না, আর ভুলটা তার সারির নামে ফেরে।
     */
    public function storeMany(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();

        $head = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'trx_date' => ['nullable', 'date', 'before_or_equal:today'],
            'narration' => ['nullable', 'string', 'max:500'],
            'rows' => ['required', 'array', 'max:500'],
        ]);

        $rows = [];
        $unknown = [];
        $pieces = [];

        foreach ((array) $request->input('rows', []) as $i => $row) {
            $typed = trim((string) ($row['product'] ?? ''));
            $qty = trim((string) ($row['qty'] ?? ''));

            // ⓘ পুরো খালি সারি — বাদ
            if ($typed === '' && $qty === '') {
                continue;
            }

            // ⭐ সার্চ বাক্স থেকে বাছা হলে id আসে; হাতে লেখা হলে কোড বা বারকোড ধরে চেনা
            $product = filled($row['product_id'] ?? null) && ctype_digit((string) $row['product_id'])
                ? Product::query()->soldInViewedBranch()->whereKey((int) $row['product_id'])->first()
                : $this->productFromTyped($typed);

            if ($product === null) {
                $unknown["rows.{$i}.product"] = [__('inventory::message.opening_unknown_product')];

                continue;
            }

            $rows[(int) $i] = [
                'product_id' => $product->id,
                'qty' => $qty === '' ? '0' : $qty,
                'unit_cost' => trim((string) ($row['unit_cost'] ?? '')) ?: '0',
                'batch_no' => $row['batch_no'] ?? null,
                'expiry_date' => $row['expiry_date'] ?? null,
                'supplier_id' => $row['supplier_id'] ?? null,
                // ⭐ ফ্রি আর দাম — মালিক, ৬ অক্টোবর ২০২৬ ("Quantity * Free", "Rate, Markup, Margin, Sales price")
                'free_qty' => $row['free_qty'] ?? null,
                'sales_price' => $row['sales_price'] ?? null,
                // ⭐ the wholesale price (owner, 20 Dec 2026) - blank leaves the product's own
                'wholesale_price' => $row['wholesale_price'] ?? null,
                'pricing_anchor' => $row['pricing_anchor'] ?? null,
                'pricing_pct' => $row['pricing_pct'] ?? null,
            ];

            // ⭐ সারির স্ক্যান করা পিস — IMEI-১, IMEI-২, সিরিয়াল, রং (মালিক, ১৬ ডিসেম্বর ২০২৬)
            $scanned = $this->cartPieces((array) ($row['pieces'] ?? []));

            if ($scanned !== []) {
                $error = $this->piecesProblem($product, $scanned, $rows[(int) $i]);

                if ($error !== null) {
                    $unknown["rows.{$i}.pieces"] = [$error];
                } else {
                    $pieces[(int) $i] = $scanned;
                }
            }
        }

        $unknown += $this->piecesTwice($pieces);

        if ($unknown !== []) {
            throw ValidationException::withMessages($unknown);
        }

        $warehouse = Warehouse::query()->findOrFail($head['warehouse_id']);
        $date = $head['trx_date'] ?? now()->toDateString();

        try {
            // ⛔ মজুদ আর পিসের নম্বর এক লেনদেনে — একটা নম্বর ভুল হলে কোনো সারিই বসে না
            $movements = DB::transaction(function () use ($warehouse, $rows, $head, $pieces, $date) {
                $made = $this->opening->bringInMany($warehouse, array_values($rows), $head['trx_date'] ?? null, $head['narration'] ?? null);
                $at = array_flip(array_keys($rows));

                foreach ($pieces as $i => $list) {
                    $movement = $made[$at[$i]] ?? null;

                    try {
                        $this->receiveCartPieces(Product::query()->findOrFail($rows[$i]['product_id']), $list, $warehouse, $date, $movement);
                    } catch (ValidationException $e) {
                        throw ValidationException::withMessages(["rows.{$at[$i]}.pieces" => collect($e->errors())->flatten()->all()]);
                    }
                }

                return $made;
            });
        } catch (ValidationException $e) {
            // ⓘ সেবা সারি গোনে ০ থেকে, খালি সারি বাদ দিয়ে — পর্দার সারির নম্বরে ফেরানো, যাতে ঠিক সেই সারিটা লাল হয়
            $keys = array_keys($rows);
            $mapped = [];

            foreach ($e->errors() as $field => $messages) {
                $mapped[preg_replace_callback('/^rows\.(\d+)\./', fn ($m) => 'rows.'.($keys[(int) $m[1]] ?? $m[1]).'.', $field)] = $messages;
            }

            throw ValidationException::withMessages($mapped);
        }

        $value = collect($rows)->reduce(fn (string $sum, array $r) => bcadd($sum, bcmul((string) $r['qty'], (string) $r['unit_cost'], 4), 4), '0');

        return redirect()->route('inventory.stock.opening')->with('saved', __('inventory::message.opening_cart_saved', [
            'count' => count($movements),
            'value' => Money::format($value),
        ]));
    }

    /**
     * কার্টের এক সারির পিস — খালি লাইন বাদ, বড় হাতের অক্ষরে।
     *
     * @return list<array{imei1: string, imei2: string, serial: string, color: string}>
     */
    private function cartPieces(array $raw): array
    {
        $out = [];

        foreach (array_slice($raw, 0, 2000) as $p) {
            $p = (array) $p;
            $piece = [
                'imei1' => SerialIdentifier::normalise((string) ($p['imei1'] ?? '')),
                'imei2' => SerialIdentifier::normalise((string) ($p['imei2'] ?? '')),
                'serial' => SerialIdentifier::normalise((string) ($p['serial'] ?? '')),
                'color' => mb_substr(trim((string) ($p['color'] ?? '')), 0, 40),
            ];

            if ($piece['imei1'] !== '' || $piece['imei2'] !== '' || $piece['serial'] !== '') {
                $out[] = $piece;
            }
        }

        return $out;
    }

    /** ⛔ পিসের সংখ্যা = পরিমাণ + ফ্রি, পণ্যে নম্বর-ধরা চালু, প্রতিটা পিসে IMEI-১ বা সিরিয়াল, IMEI ঠিক */
    private function piecesProblem(Product $product, array $pieces, array $row): ?string
    {
        if (! $product->track_serial) {
            return __('inventory::validation.serial_not_tracked', ['product' => $product->name()]);
        }

        $want = bcadd((string) (is_numeric($row['qty']) ? $row['qty'] : '0'), (string) (is_numeric($row['free_qty'] ?? null) ? $row['free_qty'] : '0'), 4);

        if (bccomp($want, (string) count($pieces), 4) !== 0) {
            return __('inventory::message.opening_pieces_count', ['n' => count($pieces), 'qty' => rtrim(rtrim($want, '0'), '.')]);
        }

        foreach ($pieces as $p) {
            if ($p['imei1'] === '' && $p['serial'] === '') {
                return __('inventory::message.opening_pieces_needs_number');
            }

            foreach (array_filter([$p['imei1'], $p['imei2']]) as $n) {
                if (! Imei::valid($n)) {
                    return __('inventory::validation.imei_invalid', ['no' => $n]);
                }
            }
        }

        return null;
    }

    /**
     * ⛔ একই নম্বর কার্টে দুইবার, বা আগেই খাতায় — সারি ধরে লাল।
     *
     * @param  array<int, list<array<string, string>>>  $pieces
     * @return array<string, list<string>>
     */
    private function piecesTwice(array $pieces): array
    {
        $seen = [];
        $errors = [];

        foreach ($pieces as $i => $list) {
            foreach ($list as $p) {
                foreach (array_filter([$p['imei1'], $p['imei2'], $p['serial']]) as $n) {
                    if (isset($seen[$n])) {
                        $errors["rows.{$i}.pieces"] = [__('inventory::message.opening_scan_twice', ['no' => $n])];
                    }
                    $seen[$n] = $i;
                }
            }
        }

        $taken = $seen === [] ? [] : SerialIdentifier::query()->whereIn('value', array_keys($seen))->pluck('value')->all();

        foreach ($taken as $n) {
            $i = $seen[SerialIdentifier::normalise((string) $n)] ?? null;

            if ($i !== null) {
                $errors["rows.{$i}.pieces"] = [__('inventory::validation.serial_twice', ['no' => $n])];
            }
        }

        return $errors;
    }

    /** পিসগুলো খাতায় — IMEI-ওয়ালা আর কেবল-সিরিয়াল আলাদা দলে; তারপর রং আর বাড়তি সিরিয়াল */
    private function receiveCartPieces(Product $product, array $pieces, Warehouse $warehouse, string $date, ?StockMovement $movement): void
    {
        $byImei = array_values(array_filter($pieces, fn ($p) => $p['imei1'] !== ''));
        $bySerial = array_values(array_filter($pieces, fn ($p) => $p['imei1'] === ''));
        $base = [
            'warehouse_id' => $warehouse->id,
            'received_on' => $date,
            'batch_id' => $movement?->batch_id,
            'source_type' => OpeningStockService::SOURCE_TYPE,
            'source_id' => $movement?->id,
        ];
        $service = app(SerialNumberService::class);
        $made = [];

        if ($byImei !== []) {
            $made = array_merge($made, $service->receive($product, array_map(fn ($p) => ['no' => $p['imei1'], 'no2' => $p['imei2']], $byImei), $base + ['kind' => 'imei']));
        }

        if ($bySerial !== []) {
            $made = array_merge($made, $service->receive($product, array_map(fn ($p) => ['no' => $p['serial']], $bySerial), $base + ['kind' => 'serial']));
        }

        $info = collect($pieces)->keyBy(fn ($p) => $p['imei1'] !== '' ? $p['imei1'] : $p['serial']);

        foreach ($made as $piece) {
            $p = $info[SerialIdentifier::normalise((string) $piece->serial_no)] ?? null;

            if ($p === null) {
                continue;
            }

            if ($p['color'] !== '') {
                $piece->forceFill(['color' => $p['color']])->save();
            }

            if ($p['imei1'] !== '' && $p['serial'] !== '') {
                $piece->identifiers()->create(['company_id' => $piece->company_id, 'kind' => SerialIdentifier::SERIAL, 'value' => $p['serial']]);
            }
        }
    }

    /** "কোড — নাম — বারকোড" বা কেবল কোড/বারকোড — এই কোম্পানির, এই শাখায় বিক্রি হওয়া পণ্য */
    private function productFromTyped(string $typed): ?Product
    {
        if ($typed === '') {
            return null;
        }

        $code = trim(explode(' — ', $typed)[0]);

        return Product::query()->soldInViewedBranch()
            ->where(fn ($q) => $q->where('code', $code)->orWhere('barcode', $code))
            ->first();
    }

    /**
     * ⭐ স্ক্যান করে খোলা মজুদ (মালিক, ১৪ ডিসেম্বর ২০২৬: "সফটওয়্যার ডিরেক্ট স্ক্যান করে করে ঢোকাবো")।
     *
     * ⓘ একটা মডেল, একটা দর; নিচের ঘরে প্রতি লাইনে একটা পিস — স্ক্যানার নিজেই Enter চাপে। এক লাইনে দুইটা নম্বর (ফাঁকা বা
     *   কমা দিয়ে) = IMEI-১ আর IMEI-২; "প্রতি ফোনে দুই IMEI" চালু থাকলে পরপর দুই লাইন এক ফোন।
     * ⛔ মজুদ আর নম্বর এক লেনদেনে — একটা নম্বর দুইবার বা ভুল হলে কিছুই বসে না, আর কোন নম্বরটা সেটা বাংলায় ফেরে।
     */
    public function storeScanned(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();

        $v = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'trx_date' => ['nullable', 'date', 'before_or_equal:today'],
            'product' => ['required', 'string', 'max:300'],
            'unit_cost' => ['required', 'numeric', 'gt:0'],
            'pieces' => ['required', 'string', 'max:60000'],
            'two_imei' => ['nullable', 'boolean'],
        ]);

        $product = $this->productFromTyped(trim((string) $v['product']));

        if ($product === null) {
            throw ValidationException::withMessages(['product' => __('inventory::message.opening_unknown_product')]);
        }

        if (! $product->track_serial) {
            throw ValidationException::withMessages(['product' => __('inventory::validation.serial_not_tracked', ['product' => $product->name()])]);
        }

        // ⭐ নম্বরের ধরন পণ্যের নিজের (মালিক ১৭ ডিসেম্বর ২০২৬) — আগে সব নম্বর Luhn মিললে IMEI ধরা হত, নইলে সিরিয়াল
        $imei = ! $product->usesSerialOnly();
        $pieces = $this->scannedPieces((string) $v['pieces'], $imei && (bool) ($v['two_imei'] ?? false));
        $numbers = array_merge(...array_map(fn (array $p) => array_values(array_filter([$p['no'], $p['no2'] ?? null])), $pieces));
        $twice = array_keys(array_filter(array_count_values($numbers), fn (int $n) => $n > 1));

        if ($twice !== []) {
            throw ValidationException::withMessages(['pieces' => __('inventory::message.opening_scan_twice', ['no' => implode(', ', $twice)])]);
        }

        if ($imei) {
            // ⛔ IMEI-পণ্যে প্রতিটা নম্বর ১৫ অঙ্ক আর শেষ অঙ্ক মেলে — একটাও না মিললে কিছুই বসে না
            $bad = array_values(array_filter($numbers, fn (string $n) => preg_match('/^\d{15}$/', $n) !== 1 || ! Imei::valid($n)));
            if ($bad !== []) {
                throw ValidationException::withMessages(['pieces' => __('inventory::validation.imei_invalid', ['no' => $bad[0]])]);
            }
        } else {
            // ⓘ সিরিয়াল-পণ্যে এক লাইনের দ্বিতীয় নম্বর নেওয়া হয় না
            foreach ($pieces as $k => $p) {
                $pieces[$k] = ['no' => $p['no']];
            }
        }
        $warehouse = Warehouse::query()->findOrFail((int) $v['warehouse_id']);
        $date = $v['trx_date'] ?? now()->toDateString();

        DB::transaction(function () use ($product, $warehouse, $v, $date, $pieces, $imei) {
            $movement = $this->opening->bringIn(
                product: $product,
                warehouse: $warehouse,
                qty: (string) count($pieces),
                unitCost: (string) $v['unit_cost'],
                date: $date,
                narration: __('inventory::message.opening_scan_narration'),
                batch: $this->lotFor($product, []),
            );

            app(SerialNumberService::class)->receive($product, $pieces, [
                'kind' => $imei ? 'imei' : 'serial',
                'warehouse_id' => $warehouse->id,
                'received_on' => $date,
                'source_type' => OpeningStockService::SOURCE_TYPE,
                'source_id' => $movement->id,
            ]);
        });

        return back()->withInput($request->only('warehouse_id', 'trx_date'))->with('saved', __('inventory::message.opening_scan_saved', [
            'product' => $product->name(),
            'n' => count($pieces),
        ]));
    }

    /**
     * স্ক্যানের লেখা → পিসের তালিকা। খালি লাইন বাদ; এক লাইনে দুই নম্বর = এক ফোনের দুই IMEI।
     *
     * @return list<array{no: string, no2?: string}>
     */
    private function scannedPieces(string $text, bool $twoPerPhone): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $tokens = preg_split('/[\s,;]+/u', trim($line), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($tokens !== []) {
                $lines[] = $tokens;
            }
        }

        $pieces = [];
        $waiting = null;
        foreach ($lines as $tokens) {
            if (count($tokens) > 2) {
                throw ValidationException::withMessages(['pieces' => __('inventory::message.opening_scan_too_many', ['line' => implode(' ', $tokens)])]);
            }
            if (count($tokens) === 2) {
                $pieces[] = ['no' => $tokens[0], 'no2' => $tokens[1]];

                continue;
            }
            if (! $twoPerPhone) {
                $pieces[] = ['no' => $tokens[0]];

                continue;
            }
            if ($waiting === null) {
                $waiting = $tokens[0];
            } else {
                $pieces[] = ['no' => $waiting, 'no2' => $tokens[0]];
                $waiting = null;
            }
        }

        if ($waiting !== null) {
            throw ValidationException::withMessages(['pieces' => __('inventory::message.opening_scan_odd', ['no' => $waiting])]);
        }

        if ($pieces === []) {
            throw ValidationException::withMessages(['pieces' => __('inventory::validation.serial_needs_numbers')]);
        }

        return $pieces;
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();

        $validated = $request->validate([
            'product_id' => ['required', 'integer',
                Rule::exists('inv_products', 'id')->where('company_id', $companyId)],
            'warehouse_id' => ['required', 'integer',
                Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'qty' => ['required', 'numeric', 'gt:0'],

            /*
             * দর এখানে required — সমন্বয়ের পর্দায় যেটা ঐচ্ছিক।
             *
             * ওখানে ঐচ্ছিক, কারণ ঘাটতির দাম মালের নিজের চালান থেকে আসে।
             * এখানে চালান বলে কিছু নেই — শুরুর দিনের মালের আগে কোনো
             * কাগজ নেই, তাই দরটা মানুষকেই বলতে হয়।
             */
            'unit_cost' => ['required', 'numeric', 'gt:0'],
            'trx_date' => ['nullable', 'date', 'before_or_equal:today'],
            'narration' => ['nullable', 'string', 'max:500'],

            /*
             * ⓘ লট — ঐচ্ছিক এখানে, বাধ্যতামূলক সেবায়।
             *
             * ⚠️ পর্দায় `required` বসালে নিয়মটা **পর্দার** হয়ে যেত, আর
             * শুরুর মজুদ আসে দুই পথে: এই ফর্ম আর এক্সেল আমদানি
             * ([[OpeningStockImporter]])। ⛔ দেয়াল পর্দায় থাকলে দ্বিতীয়
             * পথটা একটা ফাঁক — আর ঠিক ঐ পথেই হাজার সারি একসাথে ঢোকে।
             */
            'batch_no' => ['nullable', 'string', 'max:60'],
            'expiry_date' => ['nullable', 'date'],

            // ⭐ মালটা কার — ঐচ্ছিক; এই কোম্পানির সরবরাহকারী ([[OpeningPrincipalController]]-এ পরেও বসানো যায়)
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
        ]);

        /*
         * ⛔ এই শাখায় বিক্রি হয় এমন পণ্যই — কার্টের সেই একই প্রশ্ন (পুরো-ERP অডিট, ৯ অক্টোবর ২০২৬, মজুদ ⓘ;
         * [[OpeningStockFollowsTheWholeCompanyTest]])। ⚠️ আগে সোজা `findOrFail` — অন্য শাখার পণ্যের নম্বর পাঠালেই এই শাখার
         * গুদামে তার খোলা মজুদ বসত, যদিও তালিকায় পণ্যটা দেখাই যায় না।
         */
        $product = Product::query()->soldInViewedBranch()->whereKey((int) $validated['product_id'])->first();

        if ($product === null) {
            throw ValidationException::withMessages(['product_id' => __('inventory::message.opening_unknown_product')]);
        }

        $warehouse = Warehouse::query()->findOrFail($validated['warehouse_id']);

        $this->opening->bringIn(
            product: $product,
            warehouse: $warehouse,
            qty: (string) $validated['qty'],
            unitCost: (string) $validated['unit_cost'],
            date: $validated['trx_date'] ?? null,
            narration: $validated['narration'] ?? null,
            batch: $this->lotFor($product, $validated),
            supplierId: isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
        );

        return back()->with('saved', __('inventory::message.opening_saved', [
            'product' => $product->name(),
            // ⛔ পরিমাণ, টাকা নয় — দুই ঘরে গোল হত (পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬, মজুদ ⓘ১৪); মূল্যটা টাকা, তাই format-ই
            'qty' => Money::quantity($validated['qty']),
            'value' => Money::format(bcmul((string) $validated['qty'], (string) $validated['unit_cost'], 4)),
        ]));
    }

    /**
     * এই লাইনের লট — লট ধরা পণ্য না হলে কিছুই না।
     *
     * ── ⚠️ কেন লট ধরা না হলে নম্বরটা ফেলে দেওয়া হয় ──────────────────
     * ⓘ চাল-ডাল-সাবানে লট নেই। ⛔ কেউ ভুল করে ঘরটা ভরে ফেললে ওখানে
     * একটা লট জন্মাত যার কোনো অর্থ নেই, আর রিকলের খাতায় একটা মিথ্যা
     * সারি বসত। ⚠️ পণ্যটা কী বলছে সেটাই শেষ কথা, ঘরটা কী পেয়েছে তা নয়।
     *
     * @param  array<string, mixed>  $validated
     */
    private function lotFor(Product $product, array $validated): ?Batch
    {
        if (! $product->track_batch) {
            return null;
        }

        return app(BatchService::class)->receive(
            product: $product,
            batchNo: (string) ($validated['batch_no'] ?? ''),
            expiry: $validated['expiry_date'] ?? null,
        );
    }

    /**
     * যেসব পণ্য-গুদাম জোড়ায় খোলা মজুদ এখনো বসানো যায়।
     *
     * তালিকাটা সার্ভার থেকেই আসে, ব্রাউজারে ছাঁকা হয় না — নইলে যে জোড়া
     * বসানো যায় না সেটাও পছন্দ করা যেত, আর ভুলটা ধরা পড়ত সেভ করার পর।
     *
     * @return Collection<int, Product>
     */
    private function openProducts()
    {
        return Product::query()->soldInViewedBranch()->active()->orderBy('name_en')->get();
    }

    /**
     * যা ইতিমধ্যে বসানো হয়েছে — পণ্য, গুদাম, পরিমাণ ও মূল্য।
     *
     * মূল্যটা স্তর থেকে গোনা হয়, আলাদা করে কোথাও জমা রাখা নয় — দুই
     * জায়গায় একই সংখ্যা রাখলে একদিন আলাদা হবেই।
     *
     * ── কেন পাতা ভাগ ────────────────────────────────────────────────
     * "একবারের কাজ" বলে সারির সংখ্যা ছোট মনে হয়, কিন্তু সারি বসে
     * **পণ্য × গুদাম** ধরে। পাঁচ হাজার পণ্যের একটা দোকান তিনটা গুদামে
     * খোলা মজুদ তুললে এই তালিকাটাই পনেরো হাজার সারি — আর তখন ঠিক
     * সেদিনই পর্দাটা মরত, যেদিন ব্যবহারকারী সিস্টেমটা প্রথম চালু করছেন।
     */
    private function entered(Request $request)
    {
        $query = $this->narrowed($request)
            ->select([
                'inv_stock_movements.id',
                'inv_stock_movements.trx_date',
                'inv_products.name_en',
                'inv_products.name_bn',
                'inv_products.code as product_code',
                'inv_warehouses.name_en as warehouse_en',
                'inv_warehouses.name_bn as warehouse_bn',
                'inv_stock_movements.floor_change as qty',
                DB::raw('COALESCE(inv_cost_layers.qty_in * inv_cost_layers.unit_cost, 0) as value'),
                'inv_cost_layers.unit_cost',
            ])
            ->when($request->query('sort') === 'oldest', fn ($q) => $q->orderBy('inv_stock_movements.id'))
            ->when($request->query('sort') === 'name', fn ($q) => $q->orderBy('inv_products.name_en'))
            ->orderByDesc('inv_stock_movements.id');

        return $query->paginate(PerPage::of())
            ->withQueryString();
    }

    /**
     * বসানো সবটার মোট মূল্য — সারি না এনে, ডাটাবেজেই যোগ করা।
     *
     * ⚠️ যোগটা SQL-এ, PHP-তে নয়, আর সেটা ইচ্ছাকৃত: PHP-তে করতে হলে
     * পনেরো হাজার সারি মেমরিতে তুলতে হত — ঠিক যেটা এড়াতে পাতা ভাগ
     * বসানো হয়েছে। মোট দেখানোর জন্য পুরো তালিকা তোলা মানে পাতা ভাগটা
     * কেবল চোখের, মেশিনের নয়।
     *
     * ⓘ ঘরগুলো DECIMAL, তাই SUM নির্ভুল — float-এর গোলমাল ঢোকে না,
     * আর `bcadd`-এর সাথে ফলটা চার দশমিকেই মেলে।
     */
    private function enteredTotal(?Request $request = null): string
    {
        $sum = ($request === null ? $this->enteredQuery() : $this->narrowed($request))
            ->selectRaw('COALESCE(SUM(COALESCE(inv_cost_layers.qty_in * inv_cost_layers.unit_cost, 0)), 0) as total')
            ->value('total');

        return bcadd((string) ($sum ?? '0'), '0', 4);
    }

    /** তালিকার ছাঁকনি — খোঁজা (পণ্যের কোড/নাম), গুদাম, তারিখ; তালিকা আর তার যোগফল দুজনেই এটাই */
    private function narrowed(Request $request): Builder
    {
        $term = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $like = '%'.addcslashes($term, '%_\\').'%';
        $warehouse = $request->query('warehouse');
        $day = fn (string $key): ?string => is_string($request->query($key)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query($key)) === 1 ? $request->query($key) : null;

        return $this->enteredQuery()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('inv_products.code', 'like', $like)
                ->orWhere('inv_products.name_en', 'like', $like)->orWhere('inv_products.name_bn', 'like', $like)))
            ->when(is_string($warehouse) && ctype_digit($warehouse), fn ($q) => $q->where('inv_stock_movements.warehouse_id', (int) $warehouse))
            ->when($day('from'), fn ($q, $d) => $q->where('inv_stock_movements.trx_date', '>=', $d))
            ->when($day('to'), fn ($q, $d) => $q->where('inv_stock_movements.trx_date', '<=', $d));
    }

    /**
     * তালিকা আর যোগফলের সাধারণ ভিত্তি — একই join, একই ছাঁকনি।
     *
     * দুই জায়গায় আলাদা করে লিখলে একদিন একটায় শর্ত যোগ হত অন্যটায় নয়,
     * আর তখন উপরের "মোট" নিচের সারিগুলোর সাথে মিলত না — যে অমিলটা
     * ধরার একমাত্র উপায় হত হাতে যোগ করা।
     *
     * ⚠️ কলামের তালিকাটা এখানে **নেই**, ইচ্ছাকৃতভাবে। ডাকা দুই পক্ষ
     * দুই রকম কলাম চায় — একজন সারি, অন্যজন একটা যোগফল — আর এখানে
     * `select()` বসালে যোগফলের কোয়েরিতে ওই কলামগুলোও থেকে যেত: GROUP BY
     * ছাড়া সংগ্রহের পাশে সাধারণ কলাম, যেটা কড়া MySQL সোজা খারিজ করে।
     */
    private function enteredQuery()
    {
        return StockMovement::query()
            ->join('inv_products', 'inv_products.id', '=', 'inv_stock_movements.product_id')
            ->join('inv_warehouses', 'inv_warehouses.id', '=', 'inv_stock_movements.warehouse_id')
            ->leftJoin('inv_cost_layers', function ($join) {
                $join->on('inv_cost_layers.source_id', '=', 'inv_stock_movements.id')
                    ->where('inv_cost_layers.source_type', '=', OpeningStockService::SOURCE_TYPE);
            })
            ->where('inv_stock_movements.source_type', OpeningStockService::SOURCE_TYPE)
            // ⭐ সংশোধিত বা মুছে ফেলা সারি তালিকায় নয় — তার জায়গায় নতুন সারি (৬ অক্টোবর ২০২৬)
            ->whereNotExists(fn ($q) => OpeningStockService::correctionOf($q, 'inv_stock_movements.id'));
    }
}
