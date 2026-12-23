<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⛔ মেনু-যাচাই (CO, ২৪ ডিসেম্বর ২০২৬): নামবদল (443ec61c3, মালিক ২২ ডিসেম্বর — "UBOS Pro") ভাষার ফাইল আর কাগজের পাদটীকা
 *   বদলেছিল, কিন্তু কোডে সরাসরি লেখা কয়েকটা কথায় পুরনো "ABOS" থেকে গিয়েছিল — CRM ইনবক্সের ফেরানোর কথা (তাও ইংরেজিতে),
 *   ডিস্ট্রিবিউটরকে যাওয়া মেইলের বিষয়, WhatsApp টেমপ্লেটের নমুনা, PDF-এর "Creator", পাসকির নাম। এখানে দুই জায়গা পড়া হয়:
 *   ১) দুই ভাষার প্রতিটা কথা; ২) app/-এর PHP-তে উদ্ধৃতির ভিতরের লেখা (মন্তব্য বাদ)।
 * ⓘ যা থাকে, কারণসহ: `X-ABOS-Signature` (প্রোভাইডারের সাথে চুক্তির হেডার), `abos:` কমান্ড, `backup-abos.sh` — সব ছোট হাতের বা
 *   যুক্ত-শব্দ, তাই নিচের খোঁজ ধরে না; কোডের তিনটে প্রযুক্তিগত জায়গা নিচের তালিকায়।
 */
final class TheOldNameIsGoneFromWhatPeopleSeeTest extends TestCase
{
    /** ⓘ "ABOS" আলাদা শব্দ — আগে হাইফেন/অক্ষর/ / থাকলে নয় (X-ABOS-Signature), পরে "-এর" থাকলেও ধরে */
    private const WORD = '/(?<![-\w\/])ABOS(?!\w)/';

    /** ⓘ মানুষ দেখে না, তাই থাকে: ফাইল => কারণ */
    private const TECHNICAL = [
        'app/Core/Services/Backup/PdoDumper.php' => 'ডাম্প ফাইলের প্রথম মন্তব্য-লাইন — SQL-এর ভিতরে, পর্দায় নয়',
        'app/Core/Support/Device.php' => 'পুরনো APK নিজেকে "ABOS" বলে পরিচয় দেয় — চেনার জন্য থাকতেই হবে',
        'app/Core/Services/LoginPlace.php' => 'বাইরের সেবাকে নিজের User-Agent — মানুষ দেখে না',
    ];

    public function test_no_word_in_either_language_still_says_abos(): void
    {
        $files = array_merge(File::allFiles(base_path('lang')), ...array_map(
            fn (string $dir) => File::allFiles($dir), glob(app_path('Modules/*/Resources/lang'), GLOB_ONLYDIR) ?: []));
        $this->assertGreaterThan(100, count($files), 'প্রস্তুতিটাই ভুল — ভাষার ফাইল পাওয়া গেল না।');

        $found = [];
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $words = include $file->getPathname();
            if (! is_array($words)) {
                continue;
            }
            foreach (Arr::dot($words) as $key => $text) {
                if (is_string($text) && preg_match(self::WORD, $text) === 1) {
                    $found[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()).' → '.$key;
                }
            }
        }

        $this->assertSame([], $found, '⛔ ভাষার ফাইলে পুরনো নাম "ABOS" — মালিক ২২ ডিসেম্বর নাম দিয়েছেন UBOS Pro।');
    }

    public function test_no_text_written_in_the_code_still_says_abos(): void
    {
        $found = [];
        foreach (File::allFiles(app_path()) as $file) {
            $path = str_replace('\\', '/', str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()));
            if (! str_ends_with($path, '.php') || str_ends_with($path, '.blade.php') || isset(self::TECHNICAL[$path])) {
                continue;
            }
            foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
                if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)
                    && preg_match(self::WORD, $token[1]) === 1) {
                    $found[] = $path.':'.$token[2].' '.mb_substr($token[1], 0, 80);
                }
            }
        }

        $this->assertSame([], $found, '⛔ কোডে লেখা কথায় পুরনো নাম "ABOS" — মানুষ দেখলে ভাষার ফাইলে নাও, নয়তো UBOS লেখো।');
    }

    public function test_the_papers_and_the_passkey_carry_the_new_name(): void
    {
        foreach (['app/Core/Engines/Print/PrintEngine.php', 'app/Modules/Accounts/Services/ChequePrinter.php'] as $path) {
            $code = (string) file_get_contents(base_path($path));
            $this->assertStringContainsString("SetCreator('UBOS')", $code, '⛔ PDF-এর "Creator"-এ নতুন নাম নেই: '.$path);
        }
        $this->assertStringContainsString("config('app.name', 'UBOS Pro')",
            (string) file_get_contents(app_path('Core/Security/PasskeyService.php')), '⛔ পাসকির নামের শেষ ভরসা পুরনো নাম।');
    }
}
