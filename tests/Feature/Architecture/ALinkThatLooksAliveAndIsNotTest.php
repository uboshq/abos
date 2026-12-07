<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use Tests\TestCase;

/**
 * যে লিংক দেখতে জীবন্ত, অথচ চাপলে ৪০৪।
 *
 * ── কী ভাঙা ছিল ─────────────────────────────────────────────────────
 * রিপোর্টের ঠিকানাগুলো `route('accounts.report.show', ['slug' => 'x'])`
 * আকারে লেখা হয়। রুটের নামটা আসল, তাই `route()` দিব্যি একটা ঠিকানা
 * বানিয়ে দেয় — **কিন্তু `slug`-টা ভুল হলে কন্ট্রোলার `abort(404)` করে**।
 *
 * ৪ সেপ্টেম্বর ২০২৬-এ ঠিক এটাই দুইবার ঘটেছে:
 *   • ড্যাশবোর্ডের বকেয়ার তালিকা `'receivable'`-এ পাঠাত — ওই নামে
 *     কোনো রিপোর্টই নেই (দশটার একটাও নয়)
 *   • সরবরাহকারীর দিকেও একই ভুল হচ্ছিল
 *
 * **দুইবার মানে ধরন, দুর্ঘটনা নয়** — তাই পাহারাটা।
 *
 * ── ⚠️ কেন `Route::has()` দিয়ে এটা ধরা যায় না ────────────────────────
 * `Route::has('accounts.report.show')` বলে **নামটা আছে কি না** — সে
 * `slug` দেখেই না। তাই ভুল slug-এ:
 *
 *     লিংকটা তৈরি হয় ✅ · পর্দায় দেখা যায় ✅ · চাপলে ৪০৪ ❌
 *     আর **কোনো টেস্ট লাল হয় না**
 *
 * এটাই সবচেয়ে নীরব ধরনের ভাঙা দরজা: কোড ঠিক দেখায়, পাহারা সবুজ থাকে,
 * আর ভুলটা জানা যায় কেবল যেদিন কেউ সারিটায় ক্লিক করেন।
 *
 * ── কেন তালিকাটা এখানে হাতে লেখা হয় না ───────────────────────────────
 * ⚠️ বৈধ slug-গুলো কন্ট্রোলারের নিজের `SLUGS` ধ্রুবক থেকে **reflection
 * দিয়ে পড়া হয়**। এখানে নকল একটা তালিকা রাখলে ছয় মাস পরে দুইটা আলাদা
 * হয়ে যেত, আর **গার্ডটা নিজেই মিথ্যা বলত** — নতুন রিপোর্ট যোগ করলে
 * লাল হত, আর মুছে ফেলা রিপোর্টে সবুজ।
 *
 * কোন রুট কোন কন্ট্রোলারের, সেটাও অনুমান নয় — **রুটের নিবন্ধন থেকেই**
 * নেওয়া।
 */
final class ALinkThatLooksAliveAndIsNotTest extends TestCase
{
    public function test_every_report_link_names_a_slug_that_exists(): void
    {
        $valid = $this->slugsByRouteName();

        $this->assertNotSame([], $valid, 'একটাও report.show রুট পাওয়া গেল না — পাহারাটা কি অন্ধ?');

        $dead = [];
        $looked = 0;

        foreach ($this->sourceFiles() as $file => $source) {
            foreach ($this->linksIn($source) as [$routeName, $slug]) {
                $looked++;
                if (! isset($valid[$routeName])) {
                    $dead[] = "{$file} — '{$routeName}' নামে কোনো রুট নেই";

                    continue;
                }

                if (! in_array($slug, $valid[$routeName], true)) {
                    $dead[] = "{$file} — {$routeName} '{$slug}' চেনে না "
                        .'(চেনে: '.implode(', ', $valid[$routeName]).')';
                }
            }
        }

        /*
         * ⛔ এই গোনাটা না থাকায় পাহারার **শনাক্তকারী দিকটা** অন্ধ
         * ছিল — ২২ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ রুটের দিকটা উপরের `assertNotSame` দিয়ে রক্ষিত ছিল।
         * ⚠️ কিন্তু [[linksIn()]]-এর দুইটা প্যাটার্নই মেরে দিলেও
         * `$dead` খালি থাকত, আর দাবিটা পাস করত — মেপে দেখা।
         *
         * ⭐ এটা কাল্পনিক বিপদ নয়: প্যাটার্ন দুইটার একটা এই
         * সেপ্টেম্বরেই যোগ করা হয়েছে, কারণ লিখার দ্বিতীয় রূপটা
         * কোনোদিন দেখা হত না। ⓘ তৃতীয় একটা রূপ এলে এই গোনাটাই
         * বলবে যে সংখ্যাটা মেলেনি।
         *
         * ⓘ মেঝে ১৫, আজকের সংখ্যা ২৫ — একটা-দুইটা লিংক সরলে
         * ভাঙবে না, কিন্তু শনাক্তকারী মরলে ধরা পড়বে।
         */
        $this->assertGreaterThan(15, $looked, implode("\n", [
            '⛔ পাহারাটা মাত্র '.$looked.'টা report.show লিংক পেয়েছে।',
            '',
            'ⓘ লিংক লেখার কোনো নতুন রূপ এলে [[linksIn()]]-এ প্যাটার্ন',
            '   যোগ করতে হবে — নাহলে নতুন লিংকগুলো দেখাই হবে না।',
            '',
            '⚠️ এটা না ধরলে নিচের দাবিটা একটাও লিংক না দেখেই সবুজ থাকত।',
        ]));

        $this->assertSame([], $dead, implode("\n", array_merge(
            ['এই লিংকগুলো দেখতে জীবন্ত, চাপলে ৪০৪:', ''],
            $dead,
            ['', 'কন্ট্রোলারের SLUGS-এ নেই এমন slug লিখলে route() তবু ঠিকানা বানায়।'],
        )));
    }

    /**
     * প্রতিটা `*.report.show` রুটের বৈধ slug-গুলো — কন্ট্রোলার থেকেই।
     *
     * @return array<string, list<string>>
     */
    private function slugsByRouteName(): array
    {
        $out = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if ($name === null || ! str_ends_with($name, '.report.show')) {
                continue;
            }

            $action = $route->getAction('controller');

            if (! is_string($action) || ! str_contains($action, '@')) {
                continue;
            }

            [$class] = explode('@', $action);

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if (! $reflection->hasConstant('SLUGS')) {
                continue;
            }

            /*
             * ধ্রুবকটা `private`, তাই reflection দিয়ে পড়া।
             *
             * ⓘ PHP ৮.১ থেকে `getValue()` নিজেই দৃশ্যমানতা উপেক্ষা করে,
             * আর `setAccessible()` ৮.৫-এ **উঠেই গেছে** — ওটা ডাকলে
             * পরীক্ষাটা ত্রুটিতে ভেঙে পড়ে (মেপে দেখা)।
             *
             * ⓘ private রাখাটা ঠিক:
             * বাইরের কেউ ওটা পড়ে সিদ্ধান্ত নিলে দ্বিতীয় একটা সত্য
             * তৈরি হত। পরীক্ষাটা ব্যতিক্রম, কারণ সে সত্যটা **যাচাই**
             * করে, ব্যবহার করে না।
             */
            $constant = $reflection->getReflectionConstant('SLUGS');

            $out[$name] = array_map('strval', array_keys((array) $constant->getValue()));
        }

        return $out;
    }

    /**
     * এক ফাইলে যত রিপোর্ট-লিংক।
     *
     * ⓘ কেবল **হাতে লেখা** slug দেখা হয়। `['slug' => $row->slug]`
     * ধরনের চলক এখানে যাচাই করা যায় না — কী মান আসবে তা চলার সময়
     * ঠিক হয়। ওগুলো ইচ্ছাকৃতভাবে বাদ, কারণ **অর্ধেক যাচাই করে
     * "সব ঠিক" বলার চেয়ে না বলা ভালো**।
     *
     * @return list<array{0: string, 1: string}>
     */
    private function linksIn(string $source): array
    {
        /*
         * ⭐ লিংক লেখার **দুইটা** চেহারাই দেখা হয় — ২১ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ আগে কেবল অ্যারের রূপটা চেনা হত (`['slug' => 'hold']`), আর
         * সরাসরি রূপটা (`route('x.report.show', 'hold')`) কোনোদিন দেখা
         * হয়নি। ⚠️ ফাঁকটা তাত্ত্বিক ছিল না: মজুদের পাতায়
         * `route('inventory.report.show', 'inventory.hold')` লেখা ছিল —
         * ওটা রিপোর্টের **চাবি**, স্লাগ নয় — আর লিংকটা ৪০৪ দিত।
         *
         * ⓘ চলক এখনো বাদ (`['slug' => $row->slug]`): কী মান আসবে তা
         * চলার সময় ঠিক হয়, আর অর্ধেক যাচাই করে "সব ঠিক" বলার চেয়ে না
         * বলা ভালো।
         */
        $patterns = [
            "/route\(\s*'([a-z_]+\.report\.show)'\s*,\s*\[\s*'slug'\s*=>\s*'([^']+)'/",
            "/route\(\s*'([a-z_]+\.report\.show)'\s*,\s*'([^']+)'/",
        ];

        $out = [];

        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $source, $matches, PREG_SET_ORDER);

            foreach ($matches as $m) {
                $out[] = [$m[1], $m[2]];
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    private function sourceFiles(): array
    {
        $out = [];

        foreach ([app_path(), resource_path('views')] as $root) {
            foreach (File::allFiles($root) as $file) {
                if (! in_array($file->getExtension(), ['php'], true)) {
                    continue;
                }

                $out[str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname())]
                    = (string) file_get_contents($file->getPathname());
            }
        }

        return $out;
    }
}
