<?php

declare(strict_types=1);

namespace App\Core\Engines\Print;

use App\Core\Support\Money;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * কাগজের মাপ — সেকশন ২ ও প্ল্যানের প্রিন্টিং প্রয়োজনীয়তা।
 *
 * সাধারণ কাগজ ([[all()]]): A4, A5, ৮০mm ও ৫৮mm থার্মাল। ⭐ রিটেইলের রসিদ আর বারকোড লেবেলের জন্য আলাদা
 * দুই তালিকা — সব রোল ৩৮–১১২mm ([[receiptRolls()]]) আর সব স্টিকার ১৫×১০–১০০×১৫০mm ([[labelSizes()]]),
 * মালিক ১৩ ডিসেম্বর ২০২৬। ⓘ বাকি কাগজের মেনু আগের চারটাই দেখায়।
 *
 * থার্মালে প্রস্থ স্থির কিন্তু উচ্চতা নয় — রোল কাগজ যত লাগে তত কাটে।
 * mPDF-কে একটা উচ্চতা দিতেই হয়, তাই যথেষ্ট বড় একটা দিয়ে শেষে ছেঁটে
 * নেওয়া হয়; নাহলে দুই লাইনের রসিদও পুরো পাতা কাগজ খেয়ে ফেলত।
 */
final class PaperSize
{
    public const A4 = 'a4';

    // ⓘ আধা পাতা — গেট পাসের জন্য (মালিক, ২৮ সেপ্টেম্বর ২০২৬)
    public const A5 = 'a5';

    // ⓘ A4 আড়াআড়ি — প্রতিদিনের সারাংশ (মালিক, ৭ নভেম্বর ২০২৬: "lagle landscpe e dite paro")
    public const A4_LANDSCAPE = 'a4-l';

    public const THERMAL_80 = '80mm';

    public const THERMAL_58 = '58mm';

    /**
     * ⭐ রসিদ প্রিন্টারের সব রোল — ছোট থেকে বড় (মালিক, ১৩ ডিসেম্বর ২০২৬: "৪০ mm হয়, ৩৮ mm হয়, যত ছোটো হয় যত বড় হয়
     * সর্বোচ্চ সবগুলা সাইজেই রাখতে হবে")। বাজারে চলা থার্মাল রোলের প্রস্থ, মিমিতে।
     */
    public const RECEIPT_WIDTHS = [38, 40, 44, 48, 50, 54, 57, 58, 60, 76, 80, 104, 110, 112];

    /**
     * ⭐ বারকোড লেবেল প্রিন্টারের সব স্টিকার — প্রস্থ × উচ্চতা মিমিতে, সবচেয়ে ছোট থেকে সবচেয়ে বড় (মালিক, ১৩ ডিসেম্বর ২০২৬)।
     * ⓘ প্রতিটা মাপে এক পাতা = এক স্টিকার: লেবেল প্রিন্টার এক স্টিকার শেষ হলে ফাঁক দেখে পরেরটায় যায়।
     */
    public const LABEL_SIZES = [
        [15, 10], [20, 10], [25, 15], [30, 15], [30, 20], [32, 19], [35, 25], [38, 25],
        [40, 20], [40, 25], [40, 30], [40, 40], [50, 20], [50, 25], [50, 30], [50, 40],
        [50, 50], [57, 32], [58, 40], [60, 30], [60, 40], [60, 60], [70, 40], [70, 50],
        [75, 50], [80, 50], [80, 60], [100, 50], [100, 70], [100, 100], [100, 150],
    ];

    private function __construct(
        public readonly string $name,
        /** @var string|array{0: float, 1: float} */
        public readonly string|array $format,
        public readonly float $margin,
        public readonly float $fontSize,
        public readonly bool $isThermal,
        // ⓘ এক পাতা = এক স্টিকার (`label-40x30`) — উচ্চতা ছাঁটা হয় না, পাতাটাই স্টিকারের মাপ
        public readonly bool $isLabel = false,
    ) {}

    /** রসিদ রোলের নাম — "38mm" … "112mm"। @return list<string> */
    public static function receiptRolls(): array
    {
        return array_map(fn (int $mm): string => $mm.'mm', self::RECEIPT_WIDTHS);
    }

    /** লেবেল স্টিকারের নাম — "label-15x10" … "label-100x150"। @return list<string> */
    public static function labelSizes(): array
    {
        return array_map(fn (array $s): string => 'label-'.$s[0].'x'.$s[1], self::LABEL_SIZES);
    }

    public static function of(string $name): self
    {
        if (in_array($name, self::receiptRolls(), true) && $name !== self::THERMAL_80 && $name !== self::THERMAL_58) {
            $mm = (int) $name;

            /*
             * সরু রোলে মার্জিন ও লেখা ছোট — ৩৮mm-এ ৩mm মার্জিন দিলে লেখার জন্য থাকে ৩২mm। ⓘ ৮০mm-এর বেশি
             * চওড়া রোলে (১০৪–১১২) লেখা একটু বড়, কারণ ওখানে জায়গা আছে।
             */
            return new self($name, [$mm, 3000],
                match (true) {
                    $mm <= 50 => 1.5, $mm <= 60 => 2, default => 3
                },
                match (true) {
                    $mm <= 44 => 6.5, $mm <= 60 => 7.5, $mm <= 80 => 8.5, default => 9.5
                },
                true);
        }

        if (in_array($name, self::labelSizes(), true)) {
            [$w, $h] = array_map('intval', explode('x', substr($name, 6)));

            // ⓘ লেখা স্টিকারের ছোট দিক ধরে — ১০mm উঁচু স্টিকারে ৮pt নাম ধরে না
            return new self($name, [$w, $h], $h <= 15 ? 0.5 : 1,
                match (true) {
                    min($w, $h) <= 15 => 5, min($w, $h) <= 25 => 6, min($w, $h) <= 40 => 7.5, default => 9
                },
                false, true);
        }

        return match ($name) {
            self::A4 => new self(self::A4, 'A4', 12, 10, false),
            self::A5 => new self(self::A5, 'A5', 9, 9, false),
            self::A4_LANDSCAPE => new self(self::A4_LANDSCAPE, 'A4-L', 8, 9, false),

            // থার্মাল প্রিন্টারে ছাপার প্রস্থ কাগজের চেয়ে কম — ৮০mm রোলে
            // ৭২mm, ৫৮mm রোলে ৪৮mm। পুরো প্রস্থ ধরে নিলে ডান দিকের লেখা
            // কেটে যায়, আর সেটা টাকার অঙ্কে ঘটলে রসিদটাই অকেজো।
            self::THERMAL_80 => new self(self::THERMAL_80, [80, 3000], 3, 8.5, true),
            self::THERMAL_58 => new self(self::THERMAL_58, [58, 3000], 2, 7.5, true),

            default => throw new InvalidArgumentException(
                "Unknown paper size '{$name}'. Use a4, a5, 80mm or 58mm."
            ),
        };
    }

    /**
     * এই কাগজে টাকাটা যেভাবে ছাপা হবে।
     *
     * ── ⭐ থার্মালে পয়সা নেই — মালিক, ২২ সেপ্টেম্বর ২০২৬ ───
     * *"ok bad daw rounding kore nilei holo"*।
     *
     * ⓘ কারণটা জায়গার: ৫৪smm কাগজে দুই পাশে ২mm মার্জিন বাদ
     * দিলে থাকে ৫৪mm। ⛔ কলামগুলো নিত ৬ + ১৩ + ১৭ + ২১ = **৫৭mm**
     * — অর্থাৎ পণ্যের নামের জন্য কিছুই থাকত না।
     *
     * ⚠️ `.00` বাদ দিলে প্রতিটা টাকার ঘর প্রায় ৫৮০mm কম লাগে,
     * আর সেই জায়গাটাই নামে যায়।
     *
     * ── ⛔ যা হারায়, আর সেটা জেনেই বসানো ──────────────────
     * রাউন্ড করা সারিগুলো যোগ করলে রাউন্ড করা মোটের সাথে এক-দুই
     * টাকার ফারাক হতে পারে। ⓘ খাতায় অংকটা পয়সাসহ অক্ষত থাকে —
     * এটা কেবল **ছাপার** রূপ, হিসাবের নয়।
     *
     * ⚠️ A4-তে কিছুই বদলায় না — ওখানে জায়গার সমস্যা নেই।
     */
    public function decimals(): int
    {
        return $this->isThermal ? 0 : 2;
    }

    /**
     * আগেই সাজানো একটা অংককে এই কাগজের রূপ দেওয়া।
     *
     * ⓘ কন্ট্রোলারগুলো টাকা সাজিয়েই পাঠায়, আর কাগজটা ঠিক হয়
     * তার পরে। ⭐ তাই বদলটা এখানেই — চারটা কন্ট্রোলারে নয়।
     *
     * ⚠️ সংখ্যা না হলে (যেমন "—") যেমন আছে তেমনই ফেরত যায়।
     */
    public function money(?string $formatted): string
    {
        $formatted = (string) $formatted;

        if (! $this->isThermal || $formatted === '') {
            return $formatted;
        }

        /* দলের কমা তুলে নিলে পড়ার মতো সংখ্যা থাকে */
        $bare = str_replace(',', '', $formatted);

        if (! is_numeric($bare)) {
            return $formatted;
        }

        return Money::format($bare, 0);
    }

    /** @return list<string> */
    public static function all(): array
    {
        return [self::A4, self::A5, self::THERMAL_80, self::THERMAL_58];
    }

    /**
     * কোন কাগজে ছাপা হবে — মালিকের বসানো মাপ, যন্ত্রের আন্দাজ নয়।
     *
     * ── ⛔ আগে যা হত, আর কেন সেটা ভুল ───────────────────────────────
     * সাতটা প্রিন্ট কন্ট্রোলারের প্রতিটায় এক লাইন লেখা ছিল:
     * `$request->query('paper', PaperSize::A4)`। ⓘ অর্থাৎ ঠিকানায় মাপ না
     * থাকলে **সিস্টেম নিজেই A4 ধরে নিত**, আর কেউ কোথাও সেটা বদলাতে
     * পারত না। ⚠️ মালিকের কথা, ২০ সেপ্টেম্বর ২০২৬: *"কি কাগজে প্রিন্ট
     * করবো এটা নিজে নির্ধারণ করে দিব, একটা অটো-নির্ধারিত হচ্ছে —
     * এটা যাতে না হয়"*।
     *
     * ⭐ এখন ক্রমটা: ঠিকানায় যা চাওয়া হয়েছে → না থাকলে মালিকের বসানো
     * মাপ (প্রতিটা কাগজের নিজের সেটিং) → তাও না থাকলে A4।
     *
     * ⓘ ঠিকানার মাপটা আগে, কারণ ছাপার মেনুতে তিনটা মাপই দেখা যায় —
     * কেউ একবার অন্য মেশিনে পাঠাতে চাইলে সেটিং বদলাতে হবে না।
     * ⚠️ অচেনা মাপ এলে ৪০৪ নয়: পুরনো বুকমার্ক বা হাতে বদলানো ঠিকানার
     * জন্য কাগজটা না ছাপার কোনো কারণ নেই — বসানো মাপেই ছাপে।
     */
    /**
     * ঠিকানায় চাওয়া মাপ — লেখা হলে সেটা, না থাকলে `null`; ⛔ তালিকা বা অন্য কিছু এলে ৪২২ (১১ অক্টোবর ২০২৬, PR #17 রিভিউ ⚠️১৩)।
     *
     * ⓘ `?paper[]=a4` এলে মানটা তালিকা, আর [[chosen()]] লেখা ছাড়া কিছু নেয় না — পাতা ভেঙে ৫০০। PR #17 কেবল বিক্রয়ের ছাপায়
     * সারিয়েছিল ([[SalesPrintController::askedPaper()]]); ভাউচার, নোট, টাকা হস্তান্তর, মজুদ, ক্রয়, পেস্লিপ, কোটেশন, বছর-শেষ আর
     * হ্যান্ড লোনের দরজায় একই ফাঁক ছিল — এখন সবাই এই এক জায়গা ডাকে।
     */
    public static function fromQuery(Request $request): ?string
    {
        $asked = $request->query('paper');

        if ($asked !== null && ! is_string($asked)) {
            abort(422, __('core.print.paper_not_a_size'));
        }

        return $asked;
    }

    public static function chosen(?string $requested, ?string $configured): string
    {
        foreach ([$requested, $configured] as $candidate) {
            // ⓘ রসিদ রোলও চেনা (৩৮–১১২mm) — রিটেইলের রসিদ `?paper=40mm` নিয়ে বিক্রয়ের ছাপায় আসে
            if (is_string($candidate) && (in_array($candidate, self::all(), true) || in_array($candidate, self::receiptRolls(), true))) {
                return $candidate;
            }
        }

        return self::A4;
    }

    /** থার্মালে কলাম কম — ৫৮mm-এ পাঁচটা কলাম ধরে না, আর ধরালে পড়া যায় না। */
    public function maxColumns(): int
    {
        if ($this->isThermal && is_array($this->format)) {
            $mm = $this->format[0];

            return match (true) {
                $mm <= 50 => 2, $mm <= 60 => 3, $mm <= 80 => 4, default => 5
            };
        }

        return 8;
    }

    public function label(): string
    {
        if ($this->isLabel && is_array($this->format)) {
            return __('core.print.paper.label_size', ['w' => $this->format[0], 'h' => $this->format[1]]);
        }

        if ($this->name !== self::THERMAL_80 && $this->name !== self::THERMAL_58 && $this->isThermal && is_array($this->format)) {
            return __('core.print.paper.roll', ['mm' => $this->format[0]]);
        }

        return __('core.print.paper.'.str_replace('mm', '_mm', $this->name));
    }
}
