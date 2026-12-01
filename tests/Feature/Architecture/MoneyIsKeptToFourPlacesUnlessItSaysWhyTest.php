<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * টাকার ঘর চার দশমিকে — কম হলে কারণ লেখা থাকতে হবে (পুরো ERP অডিট স-১; মালিক "ok doro", ২ ডিসেম্বর ২০২৬)।
 *
 * ── কী দেখা হল ──────────────────────────────────────────────────────
 * অডিটে চারটা টাকার ঘর পাওয়া গেল দুই দশমিকে (বাকি সব `decimal(18,4)`, Money::SCALE)। ভয়টা ছিল: চার দশমিকের হিসাব
 * এখানে এলে ডাটাবেস নীরবে গোল করে, আর খাতার সাথে এক পয়সার গরমিল হয় — বীমায় ঠিক এটাই হয়েছিল (২৬ নভেম্বর)।
 *
 * ── কী পাওয়া গেল ────────────────────────────────────────────────────
 * চারটার প্রতিটায় কোড নিজেই **ইচ্ছা করে** দুই দশমিকে লেখে — টাকাটা পয়সায় দেওয়া-নেওয়া হয়, তাই গোল করাটাই নিয়ম:
 *   - কোষাগারে কর জমার দায় — `Money::round($amount, 2)` ([[ComplianceObligations::raise()]]); জমা হয় পয়সায়।
 *   - কর্মীর খরচের দাবি আর অগ্রিম থেকে কাটা — `bcadd(…, '0', 2)` ([[ExpenseClaimService]]); দেওয়া হয় পয়সায়।
 *   - মাতৃত্বের বেতন-সমন্বয় — `Money::round($total, 2)` ([[MaternityDeliveryService]]); বেতন পয়সায়।
 * ⓘ ঘর আর কোড একই মাপে — ডাটাবেস কিছু গোল করে না, তাই গরমিল হয় না। ঘর চওড়া করলে কোনো অঙ্ক বদলাত না, কেবল লেখার রূপ।
 * ⓘ `parties.credit_limit` — পুরনো টেবিল, কোনো কোড আর পড়ে না লেখে না (গ্রাহক/সরবরাহকারীর নিজের সীমা `(18,4)`)।
 *
 * ⛔ তাই পাহারা: নতুন কোনো টাকার ঘর চার দশমিকের কমে এলে লাল — যতক্ষণ না নিচের তালিকায় কারণসহ লেখা হয়।
 *    তালিকার কোনো সারি বাসি হলে (ঘর চওড়া হয়ে গেছে বা মুছে গেছে) তাও লাল — তালিকা কেবল সত্যি কথা বলে।
 */
final class MoneyIsKeptToFourPlacesUnlessItSaysWhyTest extends TestCase
{
    use RefreshDatabase;

    /** টাকার নাম — শেষে এই শব্দ থাকলে ঘরটা টাকা ধরা হয় (হার, শতাংশ, পরিমাণ বাদ) */
    private const MONEY = '/(amount|price|total|balance|due|paid|advance|adjustment|premium|insured|limit|cost|charge|fee|salary|wage|net|gross|discount|outstanding|value)$/';

    private const NOT_MONEY = '/(percent|rate|qty|quantity|days|_mm|offset_[xy]|confidence|factor)/';

    /** @var array<string, string> ঘর → কেন দুই দশমিক ঠিক */
    private const TWO_PLACES_BY_DESIGN = [
        'compliance_obligations.amount' => 'কোষাগারে জমার দায় — পয়সায় জমা হয়; কোড Money::round(…, 2) করে লেখে (ComplianceObligations::raise)',
        'hr_expense_claims.amount' => 'খরচের দাবি — পয়সায় দেওয়া; কোড bcadd(…, 2) করে লেখে (ExpenseClaimService)',
        'hr_expense_claims.from_advance' => 'অগ্রিম থেকে কাটা — দাবির একই মাপ (ExpenseClaimService)',
        'hr_maternity_deliveries.adjustment' => 'মাতৃত্বের বেতন-সমন্বয় — বেতন পয়সায়; কোড Money::round(…, 2) করে লেখে (MaternityDeliveryService)',
        'parties.credit_limit' => 'পুরনো টেবিল — কোনো কোড পড়ে না লেখে না; গ্রাহক/সরবরাহকারীর সীমা নিজের (18,4) ঘরে',
    ];

    public function test_a_money_column_under_four_places_says_why(): void
    {
        $rows = DB::select(
            "SELECT table_name, column_name, numeric_scale
               FROM information_schema.columns
              WHERE table_schema = DATABASE() AND data_type = 'decimal'
              ORDER BY table_name, column_name"
        );

        $this->assertGreaterThan(50, count($rows), 'দশমিকের ঘরই পড়া হয়নি — পরীক্ষাটা তখন কিছুই দেখছে না।');

        $coarse = [];
        foreach ($rows as $row) {
            $v = array_change_key_case((array) $row);
            $name = (string) $v['column_name'];

            if ((int) $v['numeric_scale'] < 4 && preg_match(self::MONEY, $name) === 1 && preg_match(self::NOT_MONEY, $name) !== 1) {
                $coarse[] = $v['table_name'].'.'.$name;
            }
        }

        $unexplained = array_values(array_diff($coarse, array_keys(self::TWO_PLACES_BY_DESIGN)));
        $stale = array_values(array_diff(array_keys(self::TWO_PLACES_BY_DESIGN), $coarse));

        $this->assertSame([], $unexplained, implode("\n", [
            '⛔ এই টাকার ঘর চার দশমিকের কমে — ডাটাবেস নীরবে গোল করবে, খাতার সাথে পয়সার গরমিল হবে।',
            'decimal(18, 4) করুন; আর সত্যিই পয়সায় গোল করা নিয়ম হলে কারণসহ TWO_PLACES_BY_DESIGN-এ লিখুন:',
            ...$unexplained,
        ]));
        $this->assertSame([], $stale, implode("\n", ['তালিকার এই সারিগুলো আর সত্যি নয় (ঘর চওড়া হয়েছে বা নেই) — মুছে দিন:', ...$stale]));
    }
}
