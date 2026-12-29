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
    /** ফাইল → কেন বাদ দেওয়ার কিছু নেই */
    private const COUNTS_NO_PROFIT = [
        'Accounts/Reports/MonthlyCashReport.php' => 'নগদের সারি গোনে; বন্ধের দাখিলায় নগদ নেই — আয়/খরচ কেবল বিপরীত খাতের নাম',
        'Accounts/Reports/PartyLedgerReports.php' => '"expense" এখানে ভাউচারের ধরনের নাম',
        'Accounts/Services/CashCountService.php' => 'কম-বেশির খাত খোঁজে; জেরটা ক্যাশ বাক্সের',
        'Accounts/Services/NetWorthStatement.php' => 'আজ পর্যন্ত বন্ধ-না-হওয়া লাভ; বন্ধ বছরের লাভ সঞ্চিত মুনাফায় গোনা, তাই দাখিলাটা লাগবেই',
        'Accounts/Services/NoteAccounts.php' => 'বাছার খাতের তালিকা',
        'Accounts/Services/TradeVoucherService.php' => 'বাছার খাতের তালিকা',
    ];

    public function test_every_file_that_reads_income_or_expense_from_the_books_answers_for_the_year_close(): void
    {
        $silent = [];
        $asked = 0;

        foreach (Finder::create()->files()->in(app_path('Modules'))->name('*.php')->exclude(['Database', 'Resources']) as $file) {
            $code = $this->withoutComments($file->getContents());

            if (preg_match('/ledger_entries|LedgerEntry|LedgerBalances|balanceOn\(|->balance\(/', $code) !== 1
                || preg_match("/(?:Account::|self::)(?:INCOME|EXPENSE)\b|'(?:income|expense)'/", $code) !== 1) {
                continue;
            }

            $asked++;
            $path = str_replace('\\', '/', $file->getRelativePathname());

            if (preg_match('/closingSources\(\)|activityBetween\(/', $code) !== 1 && ! isset(self::COUNTS_NO_PROFIT[$path])) {
                $silent[] = $path;
            }
        }

        $this->assertGreaterThan(20, $asked, 'মাত্র '.$asked.'টা ফাইল চোখে পড়ল — খোঁজাটা ভেঙেছে কি না দেখুন।');
        $this->assertSame([], $silent, "⛔ এগুলো খাতা থেকে আয়-খরচ পড়ে, কিন্তু বছর বন্ধের দাখিলা বাদ দেয় না:\n  ".implode("\n  ", $silent));
    }

    public function test_the_excused_files_still_exist(): void
    {
        foreach (array_keys(self::COUNTS_NO_PROFIT) as $path) {
            $this->assertFileExists(app_path('Modules/'.$path));
        }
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
