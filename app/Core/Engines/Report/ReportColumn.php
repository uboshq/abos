<?php

declare(strict_types=1);

namespace App\Core\Engines\Report;

use App\Core\Support\Money;
use InvalidArgumentException;

/**
 * একটা রিপোর্টের একটা কলাম।
 *
 * টেবিল কম্পোনেন্টের মতোই লেবেল বাধ্যতামূলক — মোবাইলে হেডার লুকিয়ে যায়,
 * আর লেবেলটাই একমাত্র জিনিস যা বলে মানটা কীসের।
 */
final class ReportColumn
{
    public const TEXT = 'text';

    public const MONEY = 'money';

    public const QUANTITY = 'quantity';

    public const DATE = 'date';

    public const DOCUMENT = 'document';

    /** খাতার জের, চিহ্ন ছাড়া — "(Dr) 250.79" / "(Cr) 22,958.21" ([[\App\Core\Support\Money::drCr()]]; মালিক, ৩ অক্টোবর ২০২৬) */
    public const DR_CR = 'dr_cr';

    /*
     * শতাংশ — অবদান ও পরিবর্তন।
     *
     * টাকা নয় বলে আলাদা: শতাংশের যোগফল হয় না (তিনটা সারির ৪০% + ৩০%
     * + ৩০% = ১০০%, আর সেটা "মোট" সারিতে বসালে অর্থহীন), আর খালি মান
     * মানে শূন্য নয় — মানে "আগের সময়ে জিনিসটাই ছিল না"।
     */
    public const PERCENT = 'percent';

    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type,
        public readonly bool $total,
        public readonly ?string $width,
        /** ড্রিল-ডাউনের জন্য: কোন কলামে source_type ও source_id আছে */
        public readonly ?string $sourceTypeKey,
        public readonly ?string $sourceIdKey,

        /**
         * এই কলামটা দেখতে যে অনুমতি লাগে — null মানে সবার জন্য।
         *
         * ── কেন কলামে, রিপোর্টে নয় ──────────────────────────────────
         * "ক্রেতা ধরে বিক্রয়" রিপোর্টটা বিক্রয়কর্মীর দরকার — কে কত
         * কিনছে সেটা তাঁর রোজকার কাজ। কিন্তু ওই একই রিপোর্টে মুনাফার
         * কলামটা তাঁর দেখার কথা নয়। পুরো রিপোর্ট আটকালে হয় তাঁর কাজ
         * বন্ধ, নয় মুনাফা ফাঁস — দুইটার কোনোটাই চলে না।
         *
         * তাই আড়ালটা কলাম ধরে: সারিগুলো তিনি দেখেন, ওই একটা ঘর নয়।
         */
        public readonly ?string $permission = null,

        /*
         * ⭐ জেরের কথা — চিহ্নের বদলে দুইটা শব্দ (প্রিন্সিপালের কমিশন, মালিক, ৫ অক্টোবর ২০২৬)।
         * ⓘ কেবল [[self::DR_CR]]-এ: `[ধনাত্মক হলে, ঋণাত্মক হলে]` — দুইটা অনুবাদের চাবি, প্রতিটায় `:amount`, যেমন
         * "দিতে হবে ৳:amount" / "কোম্পানির কাছে পাব ৳:amount"। না দিলে আগের মতো "(Dr) 250.79" / "(Cr) 22,958.21"।
         *
         * @var array{0: string, 1: string}|null
         */
        public readonly ?array $words = null,

        /*
         * ⭐ অনুপাতের ঘর — `[লব, হর]` দুই ঘরের চাবি (মালিক, ১৪ অক্টোবর ২০২৬: লক্ষ্য বনাম আদায়ের "মোট % = আদায়/লক্ষ্য, গড় নয়")।
         * ⓘ মোট আর উপ-মোটে ঘরটা যোগ হয় না: দুই ঘরের নিজের মোট থেকে আবার গোনা হয় — লব × ১০০ ÷ হর; হর শূন্য হলে খালি।
         * ⭐ তৃতীয় ঘরে `'change'` লিখলে বাড়া-কমার হার: (লব − হর) × ১০০ ÷ হর — "গত মাসের চেয়ে কত %" (মালিকের অনুমোদিত নমুনা,
         *   ২৩ নভেম্বর ২০২৬); মোটের সারিতেও দুই ঘরের মোট থেকে, সারির % যোগ করে নয়।
         *
         * @var array{0: string, 1: string, 2?: string}|null
         */
        public readonly ?array $ratio = null,

        /*
         * ⭐ পক্ষের ঘর — নম্বরের পাশে "নাম · পয়েন্ট" (মালিক, ১৯ অক্টোবর ২০২৬: *"নম্বরের পাশে গ্রাহকের নাম আর পয়েন্টের নাম দিলে
         * সহজে বোঝা যায়"*)। ⓘ লেখার ([[self::TEXT]]) কলাম, তবে মানটা SQL থেকে নয়: সারির এই চাবির ঘরে থাকে "ধরন:id"
         * (যেমন `customer:12`), আর ইঞ্জিন পাতা তোলার পরে গোটা পাতার নাম একবারে বসায় ([[ReportEngine::withParties()]],
         * [[PartyRegistry::labelsOf()]])। ⛔ রিপোর্ট নিজে গ্রাহক/সরবরাহকারীর টেবিলে জোড় লাগায় না — হিসাব মডিউল কারও উপর
         * দাঁড়ায় না। ⚠️ খোঁজার কলাম নয় — SQL-এ এই নামের কোনো ঘর নেই ([[ReportDefinition::searchableColumns()]])।
         */
        public readonly ?string $partyKey = null,

        /*
         * ⭐ নামের পাশে জায়গা — "নাম · পয়েন্ট · শাখা" (মালিক, ১৯ অক্টোবর ২০২৬, স্থায়ী নিয়ম: *"গ্রাহকের নামের পাশে পয়েন্ট দিতে
         * হবে অবশ্যই, সব জায়গায়, আর শাখার নামও দিতে হবে"*)। ⓘ `[ধরন, id-র ঘর]` বা `[ধরন, id-র ঘর, 'branch']` — নামটা SQL
         * থেকেই আসে (খোঁজা, সাজানো আগের মতো চলে), আর ইঞ্জিন পাতা তোলার পরে গোটা পাতার জায়গা একবারে তার পাশে জোড়ে
         * ([[ReportEngine::withParties()]], [[PartyRegistry::pointAndBranchOf()]])। `'branch'` — যে রিপোর্টের নিজের পয়েন্টের
         * কলাম আছে, সেই কলামে কেবল শাখা জোড়ে ("পয়েন্ট · শাখা")। ⛔ রিপোর্ট শাখার টেবিলে জোড় লাগায় না — GROUP BY অক্ষত।
         *
         * @var array{0: string, 1: string, 2: bool}|null  [ধরন, id-র ঘর, কেবল শাখা]
         */
        public readonly ?array $place = null,

        /*
         * ⭐ অঙ্কে চাপলে তার উৎস — drill-down (মালিক, ২৪ অক্টোবর ২০২৬: *"লিংক থাকার কথা, যাতে হিসাব কোথা থেকে এল বোঝা যায়"*)।
         * ⓘ `['route' => দরজার নাম, 'params' => [ঠিকানার নাম => মান], 'total' => [...], 'label' => অনুবাদের চাবি]` — মান:
         *   'চাবি'   সারির সেই ঘর;   '@চাবি'  রিপোর্টের ছাঁকনির সেই মান;   '=লেখা'  ঠিক এই লেখা।
         * `total` থাকলে মোটের সারির অঙ্কও খোলে (সারি নেই, তাই কেবল '@' আর '=')। `label` — পর্দা-পাঠকের কথা, `:amount` দিয়ে
         * ("আদায়ের বিবরণ খুলুন — ৳:amount")। ⛔ দেখার নিয়ম দরজাতেই — লিংক কেবল ঠিকানা, কিছু খোলে না যা দরজা খুলত না।
         * @var array{route: string, params: array<string, string>, total?: array<string, string>, label?: string}|null
         */
        public readonly ?array $drill = null,

        /* ⭐ টাকার ঘরে ৳ — এক রিপোর্টের সব টাকার কলাম এক ধাঁচে (প্রিন্সিপালের কমিশন: কথার জেরে ৳ ছিল, খালি অঙ্কে নয়; মালিক, ২৪ অক্টোবর ২০২৬) */
        public readonly bool $currency = false,

        /* ⭐ শাখার কলাম কেবল "সব শাখা" দেখলে — একটা শাখা বাছা থাকলে তার নাম উপরেই লেখা (মালিক, ২৫ নভেম্বর ২০২৬) */
        public readonly bool $allBranchesOnly = false,
    ) {}

    /** অঙ্কে চাপলে উৎস খোলে কি ([[self::$drill]]) */
    public function hasDrill(): bool
    {
        return $this->drill !== null;
    }

    /**
     * এই সারির অঙ্কের ঠিকানা — ঘোষণা না থাকলে, বা দরকারি ঘর খালি হলে null।
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $filters
     */
    public function drillHref(array $row, array $filters): ?string
    {
        if ($this->drill === null) {
            return null;
        }

        // ⓘ সারির নিজের কাগজ — `['source' => ['type' => ঘর, 'id' => ঘর]]` (খাতা-সারির তালিকা: অঙ্কে চাপলে যে কাগজের টাকা, সেটা)
        if (isset($this->drill['source'])) {
            $type = $row[$this->drill['source']['type']] ?? null;
            $id = $row[$this->drill['source']['id']] ?? null;

            if ($type === null || $id === null) {
                return null;
            }

            /*
             * ⛔ ঠিকানাটা `[রুটের নাম, প্যারামিটার]` জোড়া ([[Drillable::drillRoute()]]), লিংক নয় — আগে সেটাই
             * সরাসরি ফেরত যেত, আর কাগজটা সত্যি থাকলে পাতা 500 দিত (লাইভ, ১৭ নভেম্বর ২০২৬, প্রিন্সিপালের আদায়;
             * [[APrincipalsFiguresOpenWhereTheyCameFromTest]])।
             */
            $route = app(\App\Core\Engines\Drill\DrillResolver::class)->describe((string) $type, (int) $id)['route'] ?? null;

            return is_array($route) && is_string($route[0] ?? null) ? route($route[0], $route[1] ?? []) : null;
        }

        return self::href($this->drill['route'], $this->drill['params'], $row, $filters);
    }

    /**
     * মোটের সারির অঙ্কের ঠিকানা — `total` ঘোষিত না থাকলে null।
     *
     * @param  array<string, mixed>  $filters
     */
    public function drillTotalHref(array $filters): ?string
    {
        // ⓘ মোটের দরজা আলাদা হতে পারে (`total_route`) — যেমন সারির জের এক পক্ষের খাতা খোলে, মোটের জের সবার সূত্রের পাতা
        return isset($this->drill['total'])
            ? self::href($this->drill['total_route'] ?? $this->drill['route'], $this->drill['total'], [], $filters)
            : null;
    }

    /** পর্দা-পাঠকের কথা — ঘোষিত চাবি, নইলে সাধারণ "বিবরণ খুলুন — :amount" */
    public function drillLabel(string $shown): string
    {
        return (string) __($this->drill['label'] ?? 'core.report.drill_open', ['amount' => $shown]);
    }

    /**
     * @param  array<string, string>  $params
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $filters
     */
    private static function href(string $route, array $params, array $row, array $filters): ?string
    {
        $out = [];

        foreach ($params as $name => $from) {
            $value = match (true) {
                str_starts_with($from, '=') => substr($from, 1),
                str_starts_with($from, '@') => $filters[substr($from, 1)] ?? null,
                default => $row[$from] ?? null,
            };

            // ⓘ সারির ঘর খালি হলে লিংক নয় — অর্ধেক ঠিকানা ভুল তালিকা খুলত; ছাঁকনির খালি মান কেবল বাদ পড়ে
            if ($value === null || $value === '') {
                if (! str_starts_with($from, '@')) {
                    return null;
                }

                continue;
            }

            $out[$name] = is_bool($value) ? (int) $value : $value;
        }

        return route($route, $out);
    }

    /** এই কলামের পাশে ইঞ্জিন জায়গা জোড়ে ([[self::$place]]) */
    public function hasPlace(): bool
    {
        return $this->place !== null;
    }

    /** এই কলামের মান ইঞ্জিন পাতা তোলার পরে বসায় — পক্ষের নাম ([[self::$partyKey]]) */
    public function isParty(): bool
    {
        return $this->partyKey !== null;
    }

    /** @param array<string, mixed> $definition */
    public static function fromArray(array $definition, int $index): self
    {
        if (! isset($definition['key'])) {
            throw new InvalidArgumentException("Report column {$index} has no 'key'.");
        }

        if (! isset($definition['label'])) {
            throw new InvalidArgumentException(
                "Report column {$index} ('{$definition['key']}') has no label. On a phone the header is "
                .'hidden, so the label is the only thing telling the reader what a value is.'
            );
        }

        $type = $definition['type'] ?? self::TEXT;

        if (! in_array($type, [self::TEXT, self::MONEY, self::QUANTITY, self::DATE, self::DOCUMENT, self::PERCENT, self::DR_CR], true)) {
            throw new InvalidArgumentException("Report column '{$definition['key']}' has unknown type '{$type}'.");
        }

        return new self(
            key: $definition['key'],
            label: $definition['label'],
            type: $type,
            // টাকা ও পরিমাণ ডিফল্টে যোগ হয়; তারিখ বা লেখা নয়। একটা রিপোর্টে
            // "মোট" সারিতে তারিখের যোগফল দেখানোর কোনো মানে হয় না।
            // ⛔ হার, দাম, দিন আর স্তরও নয় — [[self::isNotASum()]]
            total: isset($definition['ratio']) || ($definition['total'] ?? (in_array($type, [self::MONEY, self::QUANTITY], true) && ! self::isNotASum((string) $definition['key']))),
            width: $definition['width'] ?? null,
            sourceTypeKey: $definition['source_type'] ?? null,
            sourceIdKey: $definition['source_id'] ?? null,
            permission: $definition['permission'] ?? null,
            words: isset($definition['words']) ? [(string) $definition['words'][0], (string) $definition['words'][1]] : null,
            ratio: isset($definition['ratio'])
                ? [(string) $definition['ratio'][0], (string) $definition['ratio'][1], ...(($definition['ratio'][2] ?? null) === 'change' ? ['change'] : [])]
                : null,
            partyKey: self::partyKeyOf($definition, $type),
            place: self::placeOf($definition, $type),
            drill: self::drillOf($definition),
            currency: (bool) ($definition['currency'] ?? false),
            allBranchesOnly: (bool) ($definition['all_branches_only'] ?? false),
        );
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{route: string, params: array<string, string>, total?: array<string, string>, label?: string}|null
     */
    private static function drillOf(array $definition): ?array
    {
        if (! isset($definition['drill'])) {
            return null;
        }

        $drill = $definition['drill'];

        $bySource = is_array($drill) && is_string($drill['source']['type'] ?? null) && is_string($drill['source']['id'] ?? null);

        if (! is_array($drill) || (! $bySource && (! is_string($drill['route'] ?? null) || ! is_array($drill['params'] ?? null)))) {
            throw new InvalidArgumentException("Report column '{$definition['key']}' has a drill without a route and params, or a source.");
        }

        return $drill;
    }

    /**
     * ⛔ জায়গা কেবল লেখার বা কাগজের (ড্রিল) কলামে, পক্ষের ঘরে নয় (সেটা নিজেই "নাম · পয়েন্ট · শাখা")।
     *
     * @param  array<string, mixed>  $definition
     * @return array{0: string, 1: string, 2: bool}|null
     */
    private static function placeOf(array $definition, string $type): ?array
    {
        if (! isset($definition['place'])) {
            return null;
        }

        $place = array_values((array) $definition['place']);
        $partyType = (string) ($place[0] ?? '');
        $idKey = (string) ($place[1] ?? '');
        $branchOnly = ($place[2] ?? null) === 'branch';

        if (! in_array($type, [self::TEXT, self::DOCUMENT], true) || isset($definition['party']) || $partyType === '' || $idKey === ''
            || (isset($place[2]) && ! $branchOnly)) {
            throw new InvalidArgumentException(
                "Report column '{$definition['key']}' has a bad 'place': it must be [party type, id field] or [party type, id field, 'branch'] on a text or document column without 'party'."
            );
        }

        return [$partyType, $idKey, $branchOnly];
    }

    /**
     * ⛔ পক্ষের ঘর কেবল লেখার কলামে, আর নিজের চাবি থেকে আলাদা ঘরে — নাহলে নাম বসাতে গিয়ে "ধরন:id"-টাই মুছে যেত।
     *
     * @param  array<string, mixed>  $definition
     */
    private static function partyKeyOf(array $definition, string $type): ?string
    {
        if (! isset($definition['party'])) {
            return null;
        }

        $from = (string) $definition['party'];

        if ($type !== self::TEXT || $from === '' || $from === $definition['key']) {
            throw new InvalidArgumentException(
                "Report column '{$definition['key']}' names its party from '{$from}': a party column must be text and read another field."
            );
        }

        return $from;
    }

    /**
     * ⛔ টাকা বা পরিমাণের ঘর, অথচ যোগ করলে অর্থহীন — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
     *
     * ⚠️ "মোট" সারি এতদিন প্রতিটা টাকা/পরিমাণের ঘর যোগ করত: দশটা পণ্যের **একক দাম**
     * (`rate`, `mrp`, `sale_price`), দশটা অনুমোদনের **গড় দিন** (`avg_days`), পুনঃঅর্ডারের
     * **স্তর** (`reorder_level`) — সবই যোগ হয়ে একটা বিশ্বাসযোগ্য দেখতে, কিন্তু মিথ্যা সংখ্যা।
     * ⭐ এখন ঘোষণায় `total` না থাকলে এই নামগুলো খালি থাকে; গড় দরকার হলে রিপোর্টের
     * নিজের সারাংশ (`summary`) মোট থেকে সেটা আবার গোনে, যেমন মূলধনের আয়ের হার।
     *
     * ⓘ নাম ধরে, কারণ এগুলো ১৫টা মডিউলের ঘোষণায় ছড়ানো; ঘোষণায় `'total' => true`
     * লিখলে নিয়মটা ভাঙা যায় — জেনেবুঝে।
     */
    public static function isNotASum(string $key): bool
    {
        return preg_match('/(^|_)(rate|price|mrp|avg|days|level)(_|$)/', $key) === 1;
    }

    /**
     * জেরের লেখা, খালি বিয়োগ ছাড়া — পর্দা, মোট, ছাপা, PDF আর ফাইল সবাই এটাই ডাকে ([[self::DR_CR]])।
     *
     * ⓘ শব্দ ঘোষণা থাকলে "দিতে হবে ৳১২,৩৪৫.০০", না থাকলে [[Money::drCr()]]-এর "(Dr) 250.79"; শূন্যে কেবল অঙ্ক।
     */
    public function signed(mixed $value): string
    {
        if ($this->words === null) {
            return Money::drCr($value, $this->decimals());
        }

        $rounded = Money::round($value, $this->decimals());
        $amount = Money::format(ltrim($rounded, '-'), $this->decimals());

        return match (bccomp($rounded, '0', $this->decimals())) {
            1 => (string) __($this->words[0], ['amount' => $amount]),
            -1 => (string) __($this->words[1], ['amount' => $amount]),
            default => $amount,
        };
    }

    /**
     * এই ব্যবহারকারী কলামটা দেখতে পাবেন কি না।
     *
     * লগইন ছাড়া কেউ রিপোর্ট দেখে না, কিন্তু null এলে **আড়াল করাই**
     * নিরাপদ দিক: অনুমতি যাচাই করার মতো কেউ না থাকলে সংখ্যাটা
     * দেখানোর কোনো কারণ নেই।
     */
    public function visibleTo(mixed $user): bool
    {
        // ⭐ এক কোম্পানি + এক শাখা — "শাখা" কলাম নেই ([[\App\Core\Support\Tenancy]])
        if (\App\Core\Support\Tenancy::dropsColumn($this->key)) {
            return false;
        }

        if ($this->permission === null) {
            return true;
        }

        return $user !== null && $user->can($this->permission);
    }

    public function isNumeric(): bool
    {
        return in_array($this->type, [self::MONEY, self::QUANTITY, self::PERCENT], true);
    }

    /** এই কলামের মান ক্লিক করলে উৎস ডকুমেন্টে যাবে — নিয়ম ১। */
    public function isDrillable(): bool
    {
        return $this->sourceTypeKey !== null && $this->sourceIdKey !== null;
    }

    public function decimals(): int
    {
        return match ($this->type) {
            self::MONEY, self::DR_CR => 2,
            self::QUANTITY => 3,

            // শতাংশে দুই ঘরই যথেষ্ট — ৪০.১২% আর ৪০.১২৩৪% একই সিদ্ধান্তে
            // নিয়ে যায়, আর দ্বিতীয়টা সারিটাকে চওড়া করে
            self::PERCENT => 2,

            default => 0,
        };
    }
}
