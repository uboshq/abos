<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use Tests\TestCase;

/**
 * বিল্ড করা CSS কি সোর্সের চেয়ে পুরনো?
 *
 * Tailwind ক্লাসগুলো বিল্ডের সময় সোর্স ফাইল পড়ে তৈরি হয়। নতুন একটা ভিউতে
 * এমন ক্লাস লিখলে যা আগে কোথাও ছিল না, বিল্ড না চালানো পর্যন্ত ওই ক্লাসটা
 * CSS-এ থাকেই না — আর ব্রাউজারে স্ক্রিনটা ভাঙা দেখায়।
 *
 * দুইবার এটা হয়েছে: প্রোফাইলের ছবি ৯৬px-এর বদলে ২৫৬px বসেছিল (size-24
 * ছিল না), আর গ্রাহকের পাতায় শিরোনাম কার্ডের বর্ডারের উপর বসেছিল
 * (px-4 py-3 ছিল না)। দুইবারই কোড ঠিক ছিল, তাই কোড পড়ে ধরা যেত না, আর
 * কোনো assert-ও ভাঙত না — শুধু চোখে দেখলে বোঝা যেত।
 *
 * এই পরীক্ষাটা সেই সময়টুকু বাঁচায়: ভুলের বার্তাই বলে দেয় কী করতে হবে।
 */
class BuiltAssetsAreFreshTest extends TestCase
{
    public function test_the_built_css_is_newer_than_every_view_and_style_source(): void
    {
        $manifest = public_path('build/manifest.json');

        $this->assertFileExists($manifest, 'npm run build চালানো হয়নি।');

        $css = collect(json_decode((string) file_get_contents($manifest), true))
            ->pluck('file')
            ->first(fn (string $file) => str_ends_with($file, '.css'));

        $this->assertNotNull($css, 'manifest-এ কোনো CSS নেই।');

        $builtAt = filemtime(public_path('build/'.$css));

        /*
         * ⭐ নতুন ব্লেড কেবল তখনই "বাসি", যখন তাতে এমন ক্লাস আছে যা বিল্ড করা CSS-এ নেই (২২ ডিসেম্বর ২০২৬)।
         *
         * ── কেন mtime একা আর যথেষ্ট নয় ──────────────────────────────────────
         * ⛔ পুরনো Mac গাছে `git checkout` বদলানো ব্লেডকে নতুন mtime দেয়, অথচ না-বদলানো CSS পুরনো mtime-এই থাকে — তাই নতুন ক্লাস
         *   ছাড়া কেবল ব্লেডের একটা বদলও এখানে লাল হত (mnr1: শেলের চার ব্লেড, CO-র বিল্ড বাইটে বাইটে এক)। নতুন clone-এ সবুজ।
         * ⭐ যে ঝুঁকি এই পাহারা ধরে তা হলো "নতুন ক্লাস, CSS-এ নেই" — সেটাই এখন সরাসরি মাপা হয়: স্থির class="…"-এর প্রতিটা শব্দ, আর
         *   {{ }}, :class, @class-এর উদ্ধৃত অংশের ক্লাস-চেহারার শব্দ ([[AClassTheBundleNeverHeardOfDoesNothingTest]]-এর বান্ডিল-পড়া)।
         * ⓘ CSS সোর্স আর app/View-এর PHP-তে ক্লাস নির্ভরযোগ্যভাবে পড়া যায় না — ওগুলোয় আগের নিয়মই (নতুন হলেই বাসি)।
         */
        $known = $this->bundleClasses();
        $this->assertGreaterThan(900, count($known), 'বান্ডিল থেকে যথেষ্ট ক্লাস পড়া যায়নি — তুলনাটাই ভাঙা।');

        $newer = [];

        foreach ($this->sourceFiles() as $file) {
            if (filemtime($file) <= $builtAt) {
                continue;
            }
            $short = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file);
            if (! str_ends_with($file, '.blade.php')) {
                $newer[] = $short;

                continue;
            }
            $unknown = array_values(array_filter($this->classesIn((string) file_get_contents($file)), fn (string $c): bool => ! isset($known[$c])));
            if ($unknown !== []) {
                $newer[] = $short.' — '.implode(' ', array_slice(array_unique($unknown), 0, 8));
            }
        }

        sort($newer);

        $this->assertSame([], $newer, implode("\n", array_merge(
            ['বিল্ডের পরে এই ফাইলগুলো বদলেছে, আর তাদের ক্লাস CSS-এ নেই:'],
            $newer,
            ['npm run build চালান।'],
        )));
    }

    /**
     * ব্লেডের লেখা ক্লাস — স্থির class="…"-এর সব শব্দ; গতিশীল অংশের (উদ্ধৃতির ভিতরের) কেবল ক্লাস-চেহারার শব্দ (-, : বা [ আছে),
     * কারণ ওখানে 'home'-এর মতো JS-এর লেখাও থাকে।
     *
     * @return list<string>
     */
    private function classesIn(string $source): array
    {
        $out = [];
        $take = function (string $text, bool $shaped) use (&$out): void {
            foreach (preg_split('/\s+/', trim($text)) ?: [] as $c) {
                if ($c === '' || str_contains($c, '$') || str_contains($c, '{') || str_contains($c, '}') || str_contains($c, '@')
                    || str_starts_with($c, 'x-') || str_starts_with($c, 'js-') || str_starts_with($c, 'data-')) {
                    continue;
                }
                if ($shaped && preg_match('/[-:\[]/', $c) !== 1) {
                    continue;
                }
                $out[] = $c;
            }
        };
        $quoted = function (string $expr) use ($take): void {
            preg_match_all("/'([^']*)'/", $expr, $q);
            foreach ($q[1] as $lit) {
                $take($lit, true);
            }
        };

        preg_match_all('/(?<![:\w-])class="([^"]*)"/', $source, $static);
        foreach ($static[1] as $list) {
            preg_match_all('/\{\{(.*?)\}\}/s', $list, $echo);
            foreach ($echo[1] as $expr) {
                $quoted($expr);
            }
            $plain = (string) preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}|@\w+(\([^)]*\))?/s', ' ', $list);
            $take($plain, false);
        }
        preg_match_all('/(?:\s:class|x-bind:class)="([^"]*)"/', $source, $bound);
        foreach ($bound[1] as $expr) {
            $quoted($expr);
        }
        preg_match_all('/@class\((\[.*?\])\)/s', $source, $at);
        foreach ($at[1] as $expr) {
            $quoted($expr);
        }

        return $out;
    }

    /**
     * বিল্ড করা CSS (আর ব্লেডের নিজের <style>) থেকে ক্লাসের নাম — [[AClassTheBundleNeverHeardOfDoesNothingTest::bundleClasses()]]-এর
     * একই পড়া (ওই ফাইল Architecture-এর, তাই এখানে নকল)।
     *
     * @return array<string, true>
     */
    private function bundleClasses(): array
    {
        $out = [];
        $sheets = glob(public_path('build/assets/*.css')) ?: [];
        foreach ([resource_path('views'), app_path('Modules')] as $root) {
            foreach (\Illuminate\Support\Facades\File::allFiles($root) as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php') && str_contains((string) file_get_contents($file->getPathname()), '<style')) {
                    $sheets[] = $file->getPathname();
                }
            }
        }
        foreach ($sheets as $file) {
            preg_match_all('/\.((?:[a-zA-Z0-9_-]|\\\\[0-9a-fA-F]{1,6} ?|\\\\.)+)/', (string) file_get_contents($file), $found);
            foreach ($found[1] as $name) {
                $name = (string) preg_replace_callback('/\\\\([0-9a-fA-F]{1,6}) ?/', fn (array $m) => chr((int) hexdec($m[1])), $name);
                $out[str_replace('\\', '', $name)] = true;
            }
        }

        return $out;
    }

    /**
     * যে ফাইলগুলোতে সত্যিই Tailwind ক্লাস থাকতে পারে।
     *
     * প্রথম চেষ্টায় app/Modules-এর সব .php ধরা হয়েছিল, আর তাতে সার্ভিস,
     * রুট ও ভাষার ফাইল বদলালেও পরীক্ষাটা ভাঙত — অথচ ওগুলোর সাথে CSS-এর
     * কোনো সম্পর্ক নেই। প্রতিটা ব্যাকএন্ড বদলে "npm run build চালান"
     * বলা মানে কিছুদিনের মধ্যেই কেউ আর বার্তাটা পড়বে না।
     *
     * ক্লাস থাকে দুই জায়গায়: Blade টেমপ্লেট, আর যে PHP কম্পোনেন্ট ক্লাস
     * হাতে ক্লাসের তালিকা বানায় (app/View)।
     *
     * @return list<string>
     */
    private function sourceFiles(): array
    {
        $files = [];

        $roots = [
            resource_path('views') => '/\.blade\.php$/',
            resource_path('css') => '/\.css$/',
            app_path('Modules') => '/\.blade\.php$/',
            app_path('View') => '/\.php$/',
        ];

        foreach ($roots as $root => $pattern) {
            if (! is_dir($root)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && preg_match($pattern, $file->getFilename())) {
                    $files[] = $file->getPathname();
                }
            }
        }

        return $files;
    }
}
