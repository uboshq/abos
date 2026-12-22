<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Tests\TestCase;

/**
 * ⭐ `/build/assets/…` এক বছর ব্রাউজারে (কাউন্টার গতি, ২২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ এই ফাইলগুলোর নামে বিষয়বস্তুর hash — কোড বদলালে নাম বদলায়, তাই পুরনো নামে কখনো নতুন বিষয় আসে না। লাইভে এরা পেত
 * Cloudflare-এর ৪ ঘণ্টা, ফলে প্রতিদিন সকালে কাউন্টারের প্রথম খোলায় app.js আর CSS আবার নামত। ⛔ নিয়মটা কেউ মুছলে কোনো
 * পাতা ভাঙে না — শুধু চুপচাপ ধীর হয়; তাই পাহারা। ⚠️ নিয়ম কেবল `/build/assets/`-এ: নাম-না-বদলানো ফাইলে (লোগো, ফন্ট,
 * pwa লিপি) এক বছর বসলে নতুন সংস্করণ ফোনে আটকে থাকত।
 */
final class HashedBuildFilesStayInTheBrowserTest extends TestCase
{
    public function test_apache_keeps_only_the_hashed_build_files_for_a_year(): void
    {
        $htaccess = (string) file_get_contents(public_path('.htaccess'));

        $this->assertMatchesRegularExpression('#SetEnvIf Request_URI "\^/build/assets/" (\w+)#', $htaccess, '⛔ .htaccess-এ /build/assets/-এর চিহ্ন নেই।');
        preg_match('#SetEnvIf Request_URI "\^/build/assets/" (\w+)#', $htaccess, $m);
        $this->assertStringContainsString('Header set Cache-Control "public, max-age=31536000, immutable" env='.$m[1], $htaccess,
            '⛔ hash-নামের ফাইল এক বছর ব্রাউজারে থাকে না — কাউন্টার প্রতিদিন app.js আবার নামাবে।');
        $this->assertSame(1, substr_count($htaccess, 'max-age=31536000'), '⛔ এক বছরের ক্যাশ শুধু /build/assets/-এর জন্য।');
        $this->assertStringNotContainsString('<If ', $htaccess, '⛔ `<If>` LiteSpeed-এ না-ও চলতে পারে — SetEnvIf + env= ব্যবহার করুন।');
    }

    public function test_iis_does_the_same_for_the_build_folder_only(): void
    {
        $config = (string) file_get_contents(public_path('web.config'));

        $this->assertMatchesRegularExpression('#<location path="build/assets">\s*<system.webServer>\s*<staticContent>\s*<clientCache cacheControlMode="UseMaxAge" cacheControlMaxAge="365\.00:00:00"#', $config,
            '⛔ web.config-এ build/assets-এর এক বছরের ক্যাশ নেই (.htaccess-এর সঙ্গে মিল নেই)।');
    }
}
