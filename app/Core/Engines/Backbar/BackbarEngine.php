<?php

declare(strict_types=1);

namespace App\Core\Engines\Backbar;

use App\Core\Engines\Backbar\Contracts\BackbarStore;

/**
 * ⭐ ব্যাকবারের মাল খরচ — সেবায় যে মাল লাগে তা মজুদ থেকে বেরোয় (বিউটি, abos-64; মালিকের নিয়ম: কাজ Core ইঞ্জিনে)।
 *
 * ⓘ সেবা শেষ হলে ([[\App\Core\Engines\Booking\Contracts\ServiceDone]]) প্রতিটা লাইনের রেসিপি; কাটে Inventory-র আসল পথে
 *   (স্টক-বাহির + খরচের খাতে ভাউচার), শাখার গুদাম থেকে — প্রতি লাইন-মালে একবারই।
 * ⓘ রঙের ফর্মুলায় আসল গ্রাম লেখা থাকলে রেসিপির রং/ডেভেলপার সারি সেই গ্রাম নেয় (রেসিপির অনুপাতে ভাগ) — প্রথম যে লাইনে
 *   রং/ডেভেলপার সারি আছে, সেটাতেই (একটা ফর্মুলা = একবারের রং)।
 * ⓘ মজুদ কম = সতর্কতা ("short" সারি), কাউন্টার থামে না; বিল ফেরত হলে উল্টো সারি।
 */
final class BackbarEngine
{
    private const SCALE = 4;

    public function __construct(private readonly BackbarStore $store) {}

    /** @return array{used: int, short: int} */
    public function consume(int $bookingId): array
    {
        $formula = $this->store->formulaGrams($bookingId);
        $out = ['used' => 0, 'short' => 0];
        foreach ($this->store->lines($bookingId) as $line) {
            $recipe = $this->store->recipe($line['service_id']);
            $hasRoles = array_filter($recipe, fn (array $r): bool => in_array($r['role'], ['colour', 'developer'], true)) !== [];
            $useFormula = $formula !== null && $hasRoles;
            foreach (self::quantities($recipe, $useFormula ? $formula : null) as [$productId, $qty, $source]) {
                $result = $this->store->take($line, $productId, $qty, $source);
                if (isset($out[$result])) {
                    $out[$result]++;
                }
            }
            if ($useFormula) {
                $formula = null;
            }
        }

        return $out;
    }

    /** ⭐ ওয়াক-ইন টোকেন — একই রেসিপির পথ, ফর্মুলা ছাড়া (ফর্মুলা বুকিংয়ে লেখা হয়) @return array{used: int, short: int} */
    public function consumeTicket(int $ticketId): array
    {
        $out = ['used' => 0, 'short' => 0];
        foreach ($this->store->ticketLines($ticketId) as $line) {
            foreach (self::quantities($this->store->recipe($line['service_id']), null) as [$productId, $qty, $source]) {
                $result = $this->store->take($line, $productId, $qty, $source);
                if (isset($out[$result])) {
                    $out[$result]++;
                }
            }
        }

        return $out;
    }

    /** বিল ফেরত — ফেরা লাইনের মাল মজুদে @return int কয়টা সারি */
    public function salesReturn(int $salesReturnId): int
    {
        $n = 0;
        foreach ($this->store->returnedLines($salesReturnId) as $key) {
            $n += $this->store->giveBack($key);
        }

        return $n;
    }

    /**
     * রেসিপি → [মাল, পরিমাণ, উৎস]; ফর্মুলা থাকলে রং/ডেভেলপার সারি আসল গ্রামে (রেসিপির অনুপাতে ভাগ)।
     *
     * @param  list<array{product_id: int, qty: string, role: ?string}>  $recipe
     * @param  array{colour: ?string, developer: ?string}|null  $formula
     * @return list<array{0: int, 1: string, 2: string}>
     */
    public static function quantities(array $recipe, ?array $formula): array
    {
        $sums = ['colour' => '0', 'developer' => '0'];
        foreach ($recipe as $r) {
            if (isset($sums[$r['role'] ?? ''])) {
                $sums[$r['role']] = bcadd($sums[$r['role']], (string) $r['qty'], self::SCALE);
            }
        }
        $out = [];
        foreach ($recipe as $r) {
            $role = $r['role'] ?? null;
            $grams = $formula[$role] ?? null;
            if ($formula !== null && $role !== null && $grams !== null && bccomp($sums[$role] ?? '0', '0', self::SCALE) > 0) {
                $qty = bcdiv(bcmul($grams, (string) $r['qty'], self::SCALE), $sums[$role], self::SCALE);
                $source = 'formula';
            } else {
                $qty = bcadd((string) $r['qty'], '0', self::SCALE);
                $source = 'recipe';
            }
            if (bccomp($qty, '0', self::SCALE) > 0) {
                // ⓘ একই মাল রেসিপির দুই সারিতে — এক কাটায় যোগফল (আলাদা দুই কাটা হলে দ্বিতীয়টা "একবারই" দেয়ালে আটকে কম কাটত)
                $pid = (int) $r['product_id'];
                $out[$pid] = isset($out[$pid])
                    ? [$pid, bcadd($out[$pid][1], $qty, self::SCALE), $out[$pid][2] === 'formula' ? 'formula' : $source]
                    : [$pid, $qty, $source];
            }
        }

        return array_values($out);
    }
}
