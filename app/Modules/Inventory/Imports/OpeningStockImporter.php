<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Imports;

use App\Core\Contracts\Importer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\BatchService;
use App\Modules\Inventory\Services\OpeningPieces;
use App\Modules\Inventory\Services\OpeningStockService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * শুরুর দিনের মজুদ — ফাইল ধরে।
 *
 * ── কেন পর্দাটা যথেষ্ট নয় ───────────────────────────────────────────
 * খোলা মজুদের পর্দা একবারে একটা সারি নেয়, আর সেটাই ঠিক যখন গুদামে
 * দাঁড়িয়ে গোনা হচ্ছে। কিন্তু পুরনো ব্যবস্থা থেকে আসা ডিপোর চারশো
 * পণ্যের তালিকা ওভাবে বসানো মানে চারশোবার ফর্ম ভরা — বাস্তবে সেটা কেউ
 * করেন না, আর তখন ABOS চালু হয় অর্ধেক মজুদ নিয়ে।
 *
 * `ProductImporter`-এর মাথায় লেখা আছে মজুদ ওখানে নেই, ইচ্ছাকৃতভাবে:
 * *"পণ্যের তালিকা অফিসে বসে তৈরি হয়, আর গণনাটা গুদামে দাঁড়িয়ে"*। কথাটা
 * এখনো সত্যি — তাই এটা **আলাদা** একটা ইমপোর্ট, একই ফাইলের বাড়তি কলাম
 * নয়। পণ্য আগে বসে, তারপর গোনা মজুদ।
 *
 * ── কেন দর বাধ্যতামূলক ──────────────────────────────────────────────
 * শুরুর দিনের মালের আগে কোনো চালান নেই, তাই দরটা কোথাও থেকে বের করে
 * নেওয়ার উপায় নেই — মানুষকেই বলতে হয়। দর ছাড়া মজুদ বসালে মজুদের
 * মূল্য শূন্য হত, আর প্রথম বিক্রিতেই মুনাফা পুরো বিক্রয়মূল্যের সমান
 * দেখাত।
 */
final class OpeningStockImporter implements \App\Core\Contracts\GathersItsRows, \App\Core\Contracts\ImportNeedsKeys, \App\Core\Contracts\RefusesAPartialImport, Importer
{
    /** ⭐ খোলা মজুদ দলিল — সব সারি ঠিক না হলে একটাও বসে না (MRG, ২১ ডিসেম্বর ২০২৬; [[RefusesAPartialImport]]) */
    public function refusalNotice(): string
    {
        return (string) __('inventory::import_file.refused_opening');
    }

    /**
     * ⓘ এই ফাইলে আগে দেখা পণ্য-গুদাম আর পিসের নম্বর — এক পিস এক সারি চলে, কিন্তু নম্বর দুবার নয়, আর নম্বর-ছাড়া পণ্য দুবার নয়।
     *
     * @var array<string, true>
     */
    private array $seenOpenings = [];

    /** @var array<string, true> */
    private array $seenNumbers = [];

    /**
     * ⓘ নম্বর-ধরা পণ্যের প্রথম সারির তারিখ আর লট, পণ্য-গুদাম ধরে — পরের সারিতে আলাদা হলে থামা (এক দাখিলায় এক তারিখ, এক লট)।
     *
     * @var array<string, string>
     */
    private array $firstOf = [];

    /**
     * ⭐ নম্বর-ধরা পণ্যের সারি, পণ্য-গুদাম ধরে জমা — [[finish()]] একবারে বসায় (এক ফোন এক সারি, MRG ২১ ডিসেম্বর ২০২৬)।
     *
     * @var array<string, array{product: Product, warehouse: Warehouse, row: array<string, string>, qty: string, value: string, pieces: list<array<string, string>>}>
     */
    private array $gathered = [];

    /** ⛔ এই ইমপোর্টের চাবি — পর্দার একই কাজের (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, SystemAdmin ⛔৫; [[ImportNeedsKeys]]) */
    public static function requiredPermissions(): array
    {
        return ['inventory.stock.opening'];
    }

    public function __construct(private readonly OpeningStockService $opening) {}

    public static function label(): string
    {
        return 'inventory::menu.opening';
    }

    /**
     * @return array<string, array{label: string, required: bool}>
     */
    public static function columns(): array
    {
        return [
            /*
             * পণ্য চেনা যায় কোড বা বারকোড ধরে — নাম ধরে নয়।
             *
             * নামে বানানভেদ থাকে ("সয়াবিন তেল ৫ লিটার" বনাম "সয়াবিন
             * তেল ৫ লি."), আর ভুল পণ্যে মজুদ বসানো মানে দুইটা সংখ্যাই
             * ভুল — একটায় বেশি, একটায় কম।
             */
            'product_code' => ['label' => 'inventory::field.code', 'required' => true],
            'warehouse' => ['label' => 'inventory::field.warehouse', 'required' => false],
            'qty' => ['label' => 'inventory::field.quantity', 'required' => true],
            'unit_cost' => ['label' => 'inventory::field.purchase_price', 'required' => true],
            'trx_date' => ['label' => 'core.table.date', 'required' => false],

            /*
             * লট — কলামে ঐচ্ছিক, সারিতে নয়।
             *
             * ⓘ একটা ফাইলে লট-ধরা আর লট-না-ধরা দুই রকম পণ্যই থাকে —
             * চালের সারিতে ঘরটা খালিই থাকবে। ⚠️ কলামটাই বাধ্যতামূলক
             * করলে যাঁদের কোনো পণ্যে লট নেই তাঁদের ফাইলও ফিরে যেত।
             *
             * ⛔ যে পণ্যে লট ধরা হয় তার সারিতে খালি থাকলে সেটা সারির
             * নিজের ত্রুটি হয়ে দেখা দেয় — ফাইলটা বসার আগেই।
             */
            'batch_no' => ['label' => 'inventory::field.batch_no', 'required' => false],
            'expiry_date' => ['label' => 'inventory::field.expiry_date', 'required' => false],
            /*
             * ⭐ প্রতি পিসের নম্বর একই ফাইলে (MRG, ২১ ডিসেম্বর ২০২৬) — কয়েকটা পিস কমা দিয়ে, দুই IMEI-র ফোন "IMEI1/IMEI2";
             *   বা প্রতি সারিতে একটা পিস। সিরিয়াল-ধরনের পণ্যে `serial`; IMEI ফোনে `serial` দিলে প্রতিটা পিসের বাড়তি সিরিয়াল।
             *   ⛔ পিসের সংখ্যা = পরিমাণ; নিয়ম আর খাতা কার্টেরই ([[OpeningPieces]])।
             */
            'imei' => ['label' => 'inventory::import_file.imei', 'required' => false],
            'serial' => ['label' => 'inventory::field.serial_no', 'required' => false],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];

        $product = $this->product($row['product_code']);

        if ($product === null) {
            $errors[] = __('core.import.unknown_value', [
                'column' => 'product_code', 'value' => $row['product_code'],
            ]);
        }

        $warehouse = $this->warehouse($row['warehouse']);

        if ($warehouse === null) {
            $errors[] = __('core.import.unknown_value', [
                'column' => 'warehouse', 'value' => $row['warehouse'] ?: '—',
            ]);
        }

        foreach (['qty', 'unit_cost'] as $numeric) {
            if (! is_numeric($row[$numeric])) {
                $errors[] = __('core.import.not_a_number', ['column' => $numeric]);

                continue;
            }

            if (bccomp((string) $row[$numeric], '0', 4) <= 0) {
                $errors[] = __('inventory::validation.opening_must_be_positive', ['column' => $numeric]);
            }
        }

        if (filled($row['trx_date']) && ! strtotime($row['trx_date'])) {
            $errors[] = __('core.import.not_a_date', ['column' => 'trx_date']);
        }

        /*
         * একই পণ্য-গুদামে দুইবার খোলা মজুদ নয়।
         *
         * ── কেন এটা এখানে আটকাতেই হবে ───────────────────────────────
         * ফাইলে একই পণ্য দুইবার থাকা খুব সাধারণ — পুরনো ব্যবস্থায় দুই
         * লটে ছিল, রপ্তানিতে দুই সারি হয়ে এসেছে। দুইটাই বসে গেলে
         * মজুদ দ্বিগুণ, আর কেউ ধরতে পারত না কারণ দুইটা সারিই দেখতে
         * ঠিক।
         *
         * পর্দাটাও একই নিয়ম মানে (`openProducts()` বসানো জোড়া বাদ
         * দেয়), তাই ফাইল আর পর্দা এক কথা বলে।
         */
        /*
         * ⛔ লট ধরা পণ্যে লট নম্বর ছাড়া সারি নয় — মালিকের নিয়ম।
         *
         * ⚠️ দেয়ালটা [[OpeningStockService]]-এও আছে, আর সেটাই আসল
         * দেয়াল। ⓘ এখানকারটা তার বদলে নয়, তার **আগে** — না হলে
         * পাঁচশো সারির ফাইল মাঝপথে একটা ব্যতিক্রমে থামত, আর
         * কোন সারিতে থেমেছে তা বলার উপায় থাকত না।
         */
        if ($product !== null && $product->track_batch && blank($row['batch_no'] ?? null)) {
            $errors[] = __('inventory::validation.batch_no_required', ['product' => $product->name()]);
        }

        // ⭐ পিসের নম্বর — কার্টের একই নিয়ম ([[OpeningPieces::problem()]])
        $pieces = [];
        $piecesError = $this->piecesOf($row, $product, $pieces);
        if ($piecesError !== null) {
            $errors[] = $piecesError;
        } elseif ($product !== null) {
            if ($product->track_serial && $pieces === []) {
                $errors[] = __('inventory::import_file.pieces_needed', ['product' => $product->name()]);
            } elseif ($pieces !== []) {
                $problem = app(OpeningPieces::class)->problem($product, $pieces, is_numeric($row['qty']) ? (string) $row['qty'] : '0');
                if ($problem !== null) {
                    $errors[] = $problem;
                }
            }
        }

        if ($pieces !== [] && $errors === []) {
            foreach ($pieces as $p) {
                foreach (array_filter([$p['imei1'], $p['imei2'], $p['serial']]) as $n) {
                    if (isset($this->seenNumbers[$n])) {
                        $errors[] = __('inventory::message.opening_scan_twice', ['no' => $n]);
                    }
                }
            }
            foreach (app(OpeningPieces::class)->twice([0 => $pieces]) as $message) {
                $errors[] = $message;
            }
        }

        // ⓘ একই পণ্য-গুদাম ফাইলে আবার — কেবল নম্বর-ধরা পণ্যে চলে (এক পিস এক সারি); নইলে মজুদ দ্বিগুণ
        $key = $product !== null && $warehouse !== null ? $product->id.'|'.$warehouse->id : null;
        $same = implode('|', [trim((string) ($row['trx_date'] ?? '')), trim((string) ($row['batch_no'] ?? '')), trim((string) ($row['expiry_date'] ?? ''))]);
        if ($key !== null && isset($this->seenOpenings[$key])) {
            if (! $product->track_serial) {
                $errors[] = __('inventory::import_file.twice_in_file', ['product' => $product->name(), 'warehouse' => $warehouse->name()]);
            } elseif (($this->firstOf[$key] ?? $same) !== $same) {
                // ⓘ সারিগুলো এক দাখিলায় বসে — তারিখ আর লট এক না হলে কোনটা নেওয়া হবে বলা যায় না
                $errors[] = __('inventory::import_file.rows_differ', ['product' => $product->name(), 'warehouse' => $warehouse->name()]);
            }
        } elseif ($product !== null && $warehouse !== null && $this->alreadyOpened($product, $warehouse)) {
            $errors[] = __('inventory::validation.opening_already_set', [
                'product' => $product->name(),
                'warehouse' => $warehouse->name(),
            ]);
        }

        if ($errors === []) {
            if ($key !== null) {
                $this->seenOpenings[$key] = true;
                $this->firstOf[$key] ??= $same;
            }
            foreach ($pieces as $p) {
                foreach (array_filter([$p['imei1'], $p['imei2'], $p['serial']]) as $n) {
                    $this->seenNumbers[$n] = true;
                }
            }
        }

        return array_values(array_unique($errors));
    }

    /**
     * সারির পিস — `imei` (কমা/সেমিকোলন/নতুন লাইনে ভাগ, "IMEI1/IMEI2") আর `serial`। ভুল হলে কারণ, নইলে null।
     *
     * @param  array<string, string>  $row
     * @param  list<array{imei1: string, imei2: string, serial: string, color: string}>  $pieces
     */
    private function piecesOf(array $row, ?Product $product, array &$pieces): ?string
    {
        $imeiText = trim((string) ($row['imei'] ?? ''));
        $serialText = trim((string) ($row['serial'] ?? ''));
        $pieces = [];

        if ($imeiText === '' && $serialText === '') {
            return null;
        }

        $split = fn (string $text): array => array_values(array_filter(array_map('trim', preg_split('/[,;\n|]+/u', $text) ?: []), fn ($v) => $v !== ''));
        $imeis = $split($imeiText);
        $serials = $split($serialText);

        // ⛔ Excel লম্বা নম্বরকে সংখ্যা বানালে "3.57E+14" — শেষের অঙ্কগুলো হারিয়ে গেছে, তাই আন্দাজ নয়, থামা
        foreach ([...$imeis, ...$serials] as $item) {
            foreach (explode('/', $item) as $one) {
                if (preg_match('/^\d+(?:[.,]\d+)?E\+\d+$/i', trim($one)) === 1) {
                    return (string) __('inventory::import_file.imei_as_number');
                }
            }
        }

        $raw = [];
        if ($imeis === [] || ($product !== null && $product->serial_kind === 'serial')) {
            if ($imeis !== []) {
                return (string) __('inventory::import_file.serial_product_no_imei', ['product' => $product?->name() ?? '']);
            }
            foreach ($serials as $s) {
                $raw[] = ['serial' => $s];
            }
        } else {
            if ($serials !== [] && count($serials) !== count($imeis)) {
                return (string) __('inventory::import_file.serial_count', ['imei' => count($imeis), 'serial' => count($serials)]);
            }
            foreach ($imeis as $i => $item) {
                $two = array_values(array_filter(array_map('trim', explode('/', $item)), fn ($v) => $v !== ''));
                $raw[] = ['imei1' => $two[0] ?? '', 'imei2' => $two[1] ?? '', 'serial' => $serials[$i] ?? ''];
            }
        }

        $pieces = app(OpeningPieces::class)->clean($raw);

        return null;
    }

    /**
     * @param  array<string, string>  $row
     */
    public function import(array $row): void
    {
        $product = $this->product($row['product_code']);
        $warehouse = $this->warehouse($row['warehouse']);

        if ($product === null || $warehouse === null) {
            return;
        }

        $pieces = [];
        $this->piecesOf($row, $product, $pieces);

        /*
         * ⭐ নম্বর-ধরা পণ্য: এক ফোন এক সারি চলে, তাই একই পণ্য-গুদামের সারিগুলো জমিয়ে [[finish()]]-এ একবারে — খোলা মজুদ
         *   পণ্য-গুদামে একবারই বসে ([[OpeningStockService::bringIn()]]), আলাদা বসাতে গেলে দ্বিতীয় সারি "আগেই বসানো" বলে থামত
         *   (Mac রান imp1, ২১ ডিসেম্বর ২০২৬)। দর = সারিগুলোর মোট মূল্য ÷ মোট পরিমাণ।
         */
        if ($product->track_serial) {
            $key = $product->id.'|'.$warehouse->id;
            $this->gathered[$key] ??= ['product' => $product, 'warehouse' => $warehouse, 'row' => $row, 'qty' => '0', 'value' => '0', 'pieces' => []];
            $this->gathered[$key]['qty'] = bcadd($this->gathered[$key]['qty'], (string) $row['qty'], 4);
            $this->gathered[$key]['value'] = bcadd($this->gathered[$key]['value'], bcmul((string) $row['qty'], (string) $row['unit_cost'], 4), 4);
            $this->gathered[$key]['pieces'] = [...$this->gathered[$key]['pieces'], ...$pieces];

            return;
        }

        $this->place($product, $warehouse, $row, (string) $row['qty'], (string) $row['unit_cost'], $pieces);
    }

    public function finish(): void
    {
        $gathered = $this->gathered;
        $this->gathered = [];

        foreach ($gathered as $g) {
            $qty = rtrim(rtrim($g['qty'], '0'), '.');
            $this->place($g['product'], $g['warehouse'], $g['row'], $qty, bcdiv($g['value'], $g['qty'], 4), $g['pieces']);
        }
    }

    /**
     * @param  array<string, string>  $row  তারিখ আর লটের ঘর এখান থেকে
     * @param  list<array<string, string>>  $pieces
     */
    private function place(Product $product, Warehouse $warehouse, array $row, string $qty, string $unitCost, array $pieces): void
    {
        $date = filled($row['trx_date']) ? Carbon::parse($row['trx_date'])->toDateString() : null;

        $movement = $this->opening->bringIn(
            product: $product,
            warehouse: $warehouse,
            qty: $qty,
            unitCost: $unitCost,
            date: filled($row['trx_date']) ? Carbon::parse($row['trx_date'])->toDateString() : null,
            narration: __('inventory::message.opening_from_file'),
            batch: $product->track_batch
                ? app(BatchService::class)->receive(
                    product: $product,
                    batchNo: (string) ($row['batch_no'] ?? ''),
                    expiry: filled($row['expiry_date'] ?? null)
                        ? Carbon::parse($row['expiry_date'])->toDateString()
                        : null,
                )
                : null,
        );

        // ⭐ পিসগুলো খাতায় — কার্টের একই পথ, এই চলাচলের লট আর উৎসে ([[OpeningPieces::receive()]])
        if ($pieces !== []) {
            app(OpeningPieces::class)->receive($product, $pieces, $warehouse, $date ?? now()->toDateString(), $movement);
        }
    }

    /** কোড, নাহলে বারকোড — দুইটাই কাগজে ছাপা থাকে। */
    private function product(string $key): ?Product
    {
        $key = trim($key);

        if ($key === '') {
            return null;
        }

        $byCode = Product::query()->where('code', $key)->first();

        if ($byCode !== null) {
            return $byCode;
        }

        /*
         * ⛔ একাধিক পণ্যে একই বারকোড থাকলে থেমে যাওয়া হয় — ২১ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ আগে সে চুপচাপ প্রথমটা (ছোট আইডি) বেছে নিত, আর শুরুর
         * মজুদ **ভুল পণ্যে** বসত — কেউ কোনোদিন টের পেত না, কারণ
         * দুইটা পণ্যেরই নাম কাছাকাছি। ⓘ ডাটাবেসে unique বসলেও পুরনো
         * ডেটায় নকল থাকতে পারে, তাই পাহারাটা এখানেও।
         */
        $byBarcode = Product::query()->where('barcode', $key)->take(2)->get();

        if ($byBarcode->count() > 1) {
            throw ValidationException::withMessages([
                'product' => __('inventory::validation.barcode_is_not_alone', ['barcode' => $key]),
            ]);
        }

        return $byBarcode->first();
    }

    /**
     * গুদাম — খালি রাখলে প্রধানটাই।
     *
     * এক গুদামের ডিপোতে কলামটা ভরতে বলা মানে চারশো সারিতে চারশোবার
     * একই লেখা, আর একটাতে টাইপো হলে ওই মালটা অন্য কোথাও বসত।
     */
    private function warehouse(string $name): ?Warehouse
    {
        $name = trim($name);

        if ($name === '') {
            return Warehouse::query()->where('is_default', true)->first();
        }

        return Warehouse::query()->where('code', $name)->first()
            ?? Warehouse::query()->where('name_en', $name)->first()
            ?? Warehouse::query()->where('name_bn', $name)->first();
    }

    private function alreadyOpened(Product $product, Warehouse $warehouse): bool
    {
        return StockMovement::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('source_type', OpeningStockService::SOURCE_TYPE)
            ->exists();
    }
}
