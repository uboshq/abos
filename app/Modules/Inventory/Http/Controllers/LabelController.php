<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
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
    private const MAX_PRODUCTS = 500;

    private const MAX_LABELS = 2000;

    public function index(Request $request): View
    {
        return view('inventory::label.index', [
            'menu' => $this->menu->forUser($request->user()),
            'products' => Product::query()->soldInViewedBranch()->active()->with('unit')->orderBy('name_en')->get(),
            'defaultPaper' => $this->defaultPaper(),
            // ⭐ সব স্টিকার মাপ, A4 শীট, তারপর সব রোল — ছোট থেকে বড় (মালিক, ১৩ ডিসেম্বর ২০২৬)
            'papers' => collect([...PaperSize::labelSizes(), PaperSize::A4, ...PaperSize::receiptRolls()])
                ->mapWithKeys(fn (string $p): array => [$p => PaperSize::of($p)->label()])->all(),
            'defaultPrice' => (bool) $this->settings->get('pos.label.price', false),
        ]);
    }

    /**
     * ⭐ দোকানের বাছা লেবেলের কাগজ — রিটেইল সেটিং (POS › সেটিং › বারকোড লেবেল; মালিক, ১২ ডিসেম্বর ২০২৬)।
     * ⓘ POS মডিউল বন্ধ বা ঘর না থাকলে আগের মতো A4 — `get()`-এর দ্বিতীয় মানে অচেনা চাবি থামে না।
     */
    private function defaultPaper(): string
    {
        $paper = (string) $this->settings->get('pos.label.paper', PaperSize::A4);

        return self::isLabelPaper($paper) ? $paper : PaperSize::A4;
    }

    /** ⓘ লেবেলের কাগজ — A4 শীট, যে কোনো রসিদ রোল বা যে কোনো স্টিকার মাপ (১৩ ডিসেম্বর ২০২৬)। */
    private static function isLabelPaper(string $paper): bool
    {
        return in_array($paper, [PaperSize::A4, ...PaperSize::receiptRolls(), ...PaperSize::labelSizes()], true);
    }

    public function print(Request $request): Response
    {
        $data = $request->validate([
            /*
             * ⛔ পণ্যের সংখ্যারও সীমা — পুরো-ERP অডিট, মজুদ ছ৫ (মালিকের "সব খোলা ভুল", ১০ অক্টোবর ২০২৬;
             * [[ALabelRunHasALimitTest]])। ⚠️ আগে সীমা কেবল কপিতে: হাজার পণ্য × ২০০ কপি এক অনুরোধে লাখ লেবেলের PDF বানাত,
             * আর সার্ভার মিনিট ধরে আটকে থাকত। ⓘ নিচে মোট লেবেলেরও সীমা ([[self::MAX_LABELS]])।
             */
            'products' => ['required', 'array', 'min:1', 'max:'.self::MAX_PRODUCTS],
            'products.*' => ['integer'],

            /*
             * কপির সংখ্যা — একটা করে নয়।
             *
             * এক পণ্যের ত্রিশ কার্টন এলে ত্রিশটা লেবেল লাগে। সীমাটা
             * ২০০, কারণ তার বেশি চাইলে সেটা প্রায় সবসময় টাইপো, আর
             * একটা ভুল সংখ্যায় গোটা রোল ছাপা হয়ে যেত।
             */
            'copies' => ['nullable', 'integer', 'min:1', 'max:200'],
            'price' => ['nullable', 'boolean'],
            'paper' => ['nullable', 'string'],
        ]);

        $copies = (int) ($data['copies'] ?? 1);

        if (count($data['products']) * $copies > self::MAX_LABELS) {
            throw ValidationException::withMessages([
                'copies' => __('inventory::validation.too_many_labels', ['max' => self::MAX_LABELS]),
            ]);
        }
        $withPrice = (bool) ($data['price'] ?? false);

        $paper = self::isLabelPaper((string) ($data['paper'] ?? ''))
            ? $data['paper']
            : $this->defaultPaper();

        $labels = $this->labelsFor($data['products'], $copies, $withPrice);

        abort_if($labels->isEmpty(), 404);

        $pdf = $this->print->render(
            template: 'print.labels',
            data: ['labels' => $labels],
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
     * @return Collection<int, array{name: string, payload: string, price: ?string}>
     */
    private function labelsFor(array $ids, int $copies, bool $withPrice): Collection
    {
        $products = Product::query()->whereIn('id', $ids)->orderBy('name_en')->get();

        $labels = collect();

        foreach ($products as $product) {
            $payload = trim((string) ($product->barcode ?: $product->code));

            if ($payload === '') {
                continue;
            }

            for ($copy = 0; $copy < $copies; $copy++) {
                $labels->push([
                    'name' => $product->name(),
                    'payload' => $payload,
                    'price' => $withPrice ? (string) $product->sale_price : null,
                ]);
            }
        }

        return $labels;
    }
}
