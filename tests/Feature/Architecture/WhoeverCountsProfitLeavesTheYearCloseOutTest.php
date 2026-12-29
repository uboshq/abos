<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * ⛔ খাতা থেকে আয়, খরচ বা লাভ যে-ই গোনে, বছর বন্ধের দাখিলা বাদ দেয় — `YearEndService::closingSources()` বা `Account::activityBetween()`।
 *
 * ⓘ বন্ধের দাখিলা প্রতিটা আয়-খরচের খাত শূন্য করে; সেটা গুনলে শেষ মাসের আয়, খরচ আর লাভ শূন্য বা উল্টো দেখায়। ভুলটা এগারো জায়গায়
 * আলাদা করে ধরা পড়েছিল ([[ClosingTheYearEmptiedSixScreensTest]]), তাই পাহারা (অডিট ২৭ সেপ্টেম্বর ক §৩; ৩০ ডিসেম্বর ২০২৬)।
 * ⚠️ এটা লেখা পড়ে, অঙ্ক মাপে না — অঙ্কের দাবি ওই টেস্টেই; এখানে কেবল নতুন ফাইল যেন প্রশ্নটা এড়িয়ে না যায়।
 */
final class WhoeverCountsProfitLeavesTheYearCloseOutTest extends TestCase
{
    /**
     * আয়-খরচের নাম আছে, কিন্তু অঙ্ক গোনা নয় — লেখা থেকে আগে তুলে নেওয়া হয়, যাতে ফাইল ধরে ছাড় দিতে না হয় (৩০ ডিসেম্বর ২০২৬)।
     * ⓘ ফাইল-ছাড় ওই ফাইলের ভবিষ্যতের ভুলও ঢাকত; এখানে কেবল ঠিক এই চেহারাগুলো বাদ।
     *
     * @var list<string>
     */
    private const NAMES_NOT_FIGURES = [
        '/ofType\(\[[^\]]*\]\)->orderBy\(\'code\'\)->get\(\)/', // বাছার খাতের তালিকা
        '/->accounts\(\[[^\]]*\]\)/',                          // বাছার খাতের তালিকা (AccountCatalog)
        '/accountOr\(\'\d+\', Account::\w+\)/',                // একটা খাত খোঁজা, কোড ধরে
        '/=> \'(?:income|expense)\'/',                       // ধরনের নাম, মান হিসেবে
        '/MAX\(CASE WHEN oa\.type = \? THEN 1 ELSE 0 END\) as \w+\', \[Account::\w+\]/', // হ্যাঁ/না দাগ, অঙ্ক নয়
    ];

    /** ⓘ শুরু থেকে একদিন পর্যন্ত মোট (স্থিতি) বন্ধের দাখিলাসহই ঠিক; কেবল দুই দিনের মাঝের হিসাবে ওটা বাদ যেতে হয় */
    private const COUNTS_A_PERIOD = "/whereBetween\(|'>=?'|trx_date\s*>|BETWEEN|balanceOn\(|->balance\(/";

    public function test_every_file_that_reads_income_or_expense_from_the_books_answers_for_the_year_close(): void
    {
        $silent = [];
        $asked = 0;

        foreach (Finder::create()->files()->in(app_path('Modules'))->name('*.php')->exclude(['Database', 'Resources']) as $file) {
            $code = (string) preg_replace(self::NAMES_NOT_FIGURES, '', $this->withoutComments($file->getContents()));

            if (preg_match('/ledger_entries|LedgerEntry|LedgerBalances|balanceOn\(|->balance\(/', $code) !== 1
                || preg_match("/(?:Account::|self::)(?:INCOME|EXPENSE)\b|'(?:income|expense)'/", $code) !== 1
                || preg_match(self::COUNTS_A_PERIOD, $code) !== 1) {
                continue;
            }

            $asked++;
            $path = str_replace('\\', '/', $file->getRelativePathname());

            if (preg_match('/closingSources\(\)|activityBetween\(/', $code) !== 1) {
                $silent[] = $path;
            }
        }

        // ⓘ আগে ২০: তখন কেবল নামের জন্য ধরা পড়া ছয়টা ফাইলও গোনায় ছিল (ছাড়ের তালিকায়); এখন ওরা আসেই না
        $this->assertGreaterThan(15, $asked, 'মাত্র '.$asked.'টা ফাইল চোখে পড়ল — খোঁজাটা ভেঙেছে কি না দেখুন।');
        $this->assertSame([], $silent, "⛔ এগুলো খাতা থেকে আয়-খরচ পড়ে, কিন্তু বছর বন্ধের দাখিলা বাদ দেয় না:\n  ".implode("\n  ", $silent));
    }

    /** ⛔ ভুলটার নিজের চেহারা ধরা পড়ে, আর তুলে নেওয়া চেহারাগুলো তার পাশে থাকলেও ঢাকে না */
    public function test_a_real_count_is_never_taken_for_a_name(): void
    {
        $count = "->whereIn('accounts.type', [Account::INCOME, Account::EXPENSE])->whereBetween('trx_date', [\$from, \$to])->sum('debit')";
        $names = "\$x = ['expense_voucher' => 'expense']; \$y = \$this->accountOr('5299', Account::EXPENSE);";

        $this->assertStringContainsString('Account::EXPENSE', (string) preg_replace(self::NAMES_NOT_FIGURES, '', $names.$count));
        $this->assertStringNotContainsString('EXPENSE', (string) preg_replace(self::NAMES_NOT_FIGURES, '', $names));
        $this->assertMatchesRegularExpression(self::COUNTS_A_PERIOD, $count);
    }

    private function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            $code .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token;
        }

        return $code;
    }
}
