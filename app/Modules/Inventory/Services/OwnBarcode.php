<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Services\SettingsService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * ⭐ দোকানের নিজের EAN-13 — যে পণ্যের গায়ে কারখানার বারকোড নেই (খোলা চাল, নিজের প্যাকেট, দর্জির কাজ),
 * তাকে কোম্পানির ভেতরের একটা নম্বর দেওয়া। 12 Dec 2026, রিটেইল পরিকল্পনা অংশ ৬ (কোঅর্ডিনেটর, বিকল্প ক)।
 *
 * ── গড়ন ───────────────────────────────────────────────────────────────
 *
 *     04 0000000017 3
 *     │  │          └ যাচাই অঙ্ক — GS1 General Specifications §7.9.1 (standard check digit calculation, mod-10)
 *     │  └ ক্রমিক — কোম্পানিতে পরপর, ১২ − শুরুর অঙ্কের দৈর্ঘ্য অঙ্ক
 *     └ শুরু — GS1 General Specifications §1.4.4 (GS1 Prefix, Figure 1.4.4-1): 040–049 =
 *       "restricted circulation number within a company" — কেবল এই কোম্পানির ভেতরে চলে, বাইরে কারো সাথে মেলে না
 *
 * ── ⛔ কেন 20–29 নয় ──────────────────────────────────────────────────────
 * ওজনের মেশিনের লেবেল ([[ScaleBarcode]]) ডিফল্টে "2" দিয়ে শুরু — পুরো 2x ঘর। কাউন্টার আগে পণ্যের নিজের
 * বারকোড খোঁজে, তারপর ওজন — তাই একটা ওজনের লেবেলের ১৩ অঙ্ক কোনো নিজের বারকোডের সাথে মিলে গেলে ওজনের
 * পণ্যের বদলে অন্য পণ্য বসত, নীরবে। ⛔ তাই নিজের শুরু আর ওজনের শুরুর একটা অন্যটার আগা হলে নম্বর দেওয়া থামে।
 *
 * ── ⛔ যা কখনো হয় না ──────────────────────────────────────────────────────
 * - যে পণ্যের বারকোড আছে (কারখানার বা আগে দেওয়া), তার বারকোড বদলায় না — কেবল খালিটায় বসে।
 * - একই নম্বর দুই পণ্যে বা কোনো প্যাকের (কার্টনের) বারকোডে বসে না — নেওয়া থাকলে পরেরটা।
 * - অন্য কোম্পানির খাতা ছোঁয়া হয় না — গোনার সারি কোম্পানি ধরে, পণ্য কোম্পানির স্কোপে।
 */
final class OwnBarcode
{
    public const PREFIX = 'inventory.own_ean.prefix';

    /** ওজনের মেশিনের সংকেত — Pos মডিউলের সেটিং (চাবিটা লেখা, ক্লাস নয়, যাতে Inventory Sales-এর উপর না দাঁড়ায়) */
    public const SCALE_PREFIX = 'pos.scale.prefix';

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * পণ্যের বারকোড খালি হলে একটা নিজের নম্বর বসানো। আগে থেকে থাকলে সেটাই ফেরত — ⛔ বদলায় না।
     */
    public function assign(Product $product): string
    {
        return DB::transaction(function () use ($product): string {
            /** @var Product $locked */
            $locked = Product::query()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();

            if (! blank($locked->barcode)) {
                $product->setAttribute('barcode', $locked->barcode);

                return (string) $locked->barcode;
            }

            $code = $this->next((int) $locked->company_id);
            $locked->forceFill(['barcode' => $code])->save();
            $product->setAttribute('barcode', $code);

            return $code;
        });
    }

    /**
     * এই কোম্পানির যত পণ্যের বারকোড খালি, সবাইকে — কোডের ক্রমে, যাতে নম্বরগুলো পণ্যের তালিকার ক্রমেই বসে।
     *
     * @return int কতগুলোতে বসল
     */
    public function assignMissing(): int
    {
        $count = 0;

        // ⚠️ আগে id-র তালিকা, তারপর একটা একটা — পাতা ধরে (each/chunk) চললে বারকোড বসা সারি ছাঁকনি থেকে সরে যেত আর পরের পাতা কিছু সারি টপকে যেত
        $ids = Product::query()
            ->where(fn ($q) => $q->whereNull('barcode')->orWhere('barcode', ''))
            ->orderBy('code')->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            $product = Product::query()->find($id);

            if ($product !== null && blank($product->barcode)) {
                $this->assign($product);
                $count++;
            }
        }

        return $count;
    }

    /**
     * পরের খালি নম্বর — গোনার সারি lockForUpdate-এ ধরে। ⚠️ ডাকতে হবে একটা ট্রানজেকশনের ভেতরে
     * ([[assign()]] নিজেই খোলে), নইলে লকটা সাথে সাথে ছেড়ে যায়।
     */
    public function next(int $companyId): string
    {
        $prefix = $this->prefix();
        $digits = 12 - strlen($prefix);
        $max = (int) str_repeat('9', $digits);

        DB::table('inv_own_barcode_counters')->insertOrIgnore([
            'public_id' => (string) Str::uuid7(), 'company_id' => $companyId, 'prefix' => $prefix, 'last_seq' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = DB::table('inv_own_barcode_counters')
            ->where('company_id', $companyId)->where('prefix', $prefix)
            ->lockForUpdate()->first();

        if ($row === null) {
            throw new RuntimeException('The own-barcode counter row could not be read.');
        }

        $seq = (int) $row->last_seq;

        do {
            $seq++;

            if ($seq > $max) {
                throw ValidationException::withMessages([
                    'barcode' => __('inventory::validation.own_ean_full', ['prefix' => $prefix]),
                ]);
            }

            $twelve = $prefix.str_pad((string) $seq, $digits, '0', STR_PAD_LEFT);
            $code = $twelve.self::checkDigit($twelve);
        } while ($this->taken($code));

        DB::table('inv_own_barcode_counters')
            ->where('company_id', $companyId)->where('prefix', $prefix)
            ->update(['last_seq' => $seq, 'updated_at' => now()]);

        return $code;
    }

    /**
     * কোম্পানির সেটিং থেকে শুরুর অঙ্ক — যাচাই করে: "04" বা "040"–"049", আর ওজনের সংকেতের সাথে না মেলা।
     */
    public function prefix(): string
    {
        $prefix = trim((string) $this->settings->get(self::PREFIX, '04'));

        if (preg_match('/^04\d?$/', $prefix) !== 1) {
            throw ValidationException::withMessages([
                'barcode' => __('inventory::validation.own_ean_prefix_bad', ['prefix' => $prefix]),
            ]);
        }

        $scale = trim((string) $this->settings->get(self::SCALE_PREFIX, ''));

        if (self::overlaps($prefix, $scale)) {
            throw ValidationException::withMessages([
                'barcode' => __('inventory::validation.own_ean_prefix_clashes_scale', ['prefix' => $prefix, 'scale' => $scale]),
            ]);
        }

        return $prefix;
    }

    /** দুই শুরুর একটা অন্যটার আগা হলে একই ঘরে পড়ে (খালি ওজনের সংকেত = ওজন পড়া বন্ধ, তাই মেলে না) */
    public static function overlaps(string $own, string $scale): bool
    {
        return $own !== '' && $scale !== '' && (str_starts_with($own, $scale) || str_starts_with($scale, $own));
    }

    /**
     * EAN-13 যাচাই অঙ্ক — GS1 General Specifications §7.9.1: ডান থেকে গুনে বিজোড় ঘর ×3, জোড় ঘর ×1,
     * যোগফলকে পরের দশের গুণিতক থেকে বিয়োগ।
     */
    public static function checkDigit(string $twelve): int
    {
        if (preg_match('/^\d{12}$/', $twelve) !== 1) {
            throw new \InvalidArgumentException('A check digit is computed from exactly 12 digits.');
        }

        $sum = 0;

        for ($i = 0; $i < 12; $i++) {
            $sum += (ord($twelve[$i]) - 48) * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10;
    }

    /** ১৩ অঙ্ক আর শেষ অঙ্কটা ঠিক — বাকি কিছু নয় (শুরু যাচাই নয়: কারখানার বারকোডও এতে পাস করে) */
    public static function isValid(string $ean13): bool
    {
        return preg_match('/^\d{13}$/', $ean13) === 1 && self::checkDigit(substr($ean13, 0, 12)) === (int) $ean13[12];
    }

    /** নম্বরটা কি কোনো পণ্যের (মোছা হলেও) বা কোনো প্যাকের বারকোড — [[ProductService::assertBarcodeIsFree()]]-এর একই প্রশ্ন */
    private function taken(string $code): bool
    {
        return Product::query()->withTrashed()->where('barcode', $code)->exists()
            || ProductUnit::query()->where('barcode', $code)->exists();
    }
}
