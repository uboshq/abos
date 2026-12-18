<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Alpine-এর হ্যান্ডলার কেবল x-data-র ভেতরেই চলে।
 *
 * ── যে ভুলটা এই পাহারা ধরে ───────────────────────────────────────────
 * ফেরতের দুইটা পর্দায় ইনভয়েস/বিলের ড্রপডাউনে `@change` লেখা ছিল, আর
 * তার কাজ ছিল ওই কাগজের লাইনগুলো নিয়ে পাতাটা আবার খোলা। কিন্তু Alpine
 * কোনো অ্যাট্রিবিউট পড়ে না যতক্ষণ না তার উপরে কোথাও `x-data` থাকে —
 * আর ওই দুইটা ফর্মে সেটা ছিল না।
 *
 * ফল: বাছাই করলে কিচ্ছু হত না। কনসোলে এরর নেই, পর্দা দেখতে নিখুঁত,
 * শুধু দর হাতে টাইপ করতে হত — অথচ পর্দার নিজের লেখা বলত "দর বিলের দর
 * থেকেই আসে"। পরীক্ষক দুইবার এটা ধরেছেন, দুইবারই "অটো-ফিল হয় না" বলে।
 *
 * ── কেন এটা টেস্টে ধরা কঠিন ──────────────────────────────────────────
 * সার্ভার ঠিকই কাজ করে: ঠিকানায় `?sales_invoice_id=` দিলে লাইনগুলো
 * ভরে আসে। ভাঙাটা কেবল ব্রাউজারে, আর কেবল ওই একটা ক্লিকে। তাই
 * সোর্স থেকেই ধরতে হয়।
 */
class AlpineHandlersHaveAScopeTest extends TestCase
{
    /**
     * Alpine যেসব উপসর্গ চেনে — সবগুলোরই x-data লাগে।
     *
     * @var list<string>
     */
    private const ALPINE_MARKERS = [
        'x-on:', 'x-model', 'x-show', 'x-text', 'x-html', 'x-if', 'x-for',
        'x-bind:', 'x-transition', 'x-ref', 'x-init', 'x-cloak', 'x-effect',
    ];

    public function test_no_blade_file_uses_an_alpine_handler_without_x_data(): void
    {
        $offenders = [];

        foreach ($this->bladeFiles() as $file) {
            $source = file_get_contents($file);

            if ($source === false || $this->hasScope($source)) {
                continue;
            }

            /*
             * `@click` জাতীয় সংক্ষিপ্ত রূপ আর `x-` উপসর্গ — দুইটাই।
             *
             * `@change`-এর মতো লেখা Blade-এর নির্দেশ নয় বলে হুবহু
             * HTML-এ চলে যায়, আর Alpine ছাড়া কেউ ওটা পড়ে না।
             */
            $found = [];

            if (preg_match('/\s@(click|change|input|submit|keydown|keyup|blur|focus)[.=]/', $source, $m)) {
                $found[] = '@'.$m[1];
            }

            foreach (self::ALPINE_MARKERS as $marker) {
                if (str_contains($source, ' '.$marker)) {
                    $found[] = $marker;
                }
            }

            if ($found === []) {
                continue;
            }

            /*
             * পার্শিয়ালের `x-data` তাকে যে ডাকে তার কাছে থাকতে পারে।
             *
             * ---- কেন এই ছাড়টা লাগল, ৩০ আগস্ট ২০২৬ ----
             * পরীক্ষাটা এক ফাইল ধরে ধরে পড়ে, কিন্তু Blade-এর
             * `@include` রানটাইমে ফাইলটাকে ডাকার জায়গার **ভেতরে**
             * বসিয়ে দেয়। তাই একটা পার্শিয়ালে `x-model` থাকলেও তার
             * নিজের `x-data` লাগে না -- যে ফর্মটা তাকে ডাকে তার
             * থাকলেই যথেষ্ট, আর ব্রাউজারে সেটা কাজও করে।
             *
             * ছাড়টা না দিলে পরীক্ষাটা মিথ্যা অভিযোগ করত, আর মিথ্যা
             * অভিযোগ করা পাহারা কিছুদিনের মধ্যে বন্ধই করে দেওয়া হয় --
             * তারপর সে আর আসল ভুলটাও ধরে না।
             *
             * ---- আর ছাড়টা যেন ফাঁক না হয় ----
             * **সব** ডাকার জায়গায় `x-data` থাকতে হবে। একটাতেও না
             * থাকলে ওই পথে গিয়ে জিনিসটা নীরবে মরত, আর সেটাই মূল
             * ভুলটা। ডাকার জায়গা একটাও না থাকলেও অভিযোগ -- তখন
             * পার্শিয়ালটা কেউ ব্যবহারই করে না।
             */
            if ($this->everyIncluderHasScope($file)) {
                continue;
            }

            if ($this->nobodyAsksForItsAlpine($file)) {
                continue;
            }

            $offenders[] = $this->relative($file).' → '.implode(', ', array_unique($found));
        }

        $this->assertSame([], $offenders, implode("\n", [
            'এই ফাইলগুলোয় Alpine-এর হ্যান্ডলার আছে কিন্তু x-data নেই।',
            'Alpine ওগুলো পড়বেই না — কোনো এরর ছাড়াই কিছুই ঘটবে না।',
            'হয় একটা x-data মোড়ক দিন, নয় সাধারণ onclick/onchange লিখুন।',
        ]));
    }

    /**
     * `$el` দিয়ে অন্য ঘর খোঁজা — তিনবার একই ভুল।
     *
     * ── কেন এটা প্রতিবারই নীরবে মারে ────────────────────────────────
     * Alpine-এ `$el` মানে **যে এলিমেন্ট থেকে অভিব্যক্তিটা চলছে**। একটা
     * `@input="recount()"` হ্যান্ডলারের ভেতরে সেটা ওই input, আর
     * `@click`-এর ভেতরে ওই বোতাম। কেউই নিজের ভেতরে অন্য ঘর রাখে না,
     * তাই querySelectorAll সবসময় খালি ফেরে — যোগফল ০ থাকে, বোতাম
     * নিষ্ক্রিয় থাকে, আর কনসোলে একটা অক্ষরও ওঠে না।
     *
     * এভাবেই তিনটা জায়গা মরেছিল: নগদ গণনা (সেভই হত না), জাবেদা
     * ভাউচার (সেভই হত না), আর সরাসরি বিক্রয়ের focusField। কম্পোনেন্টের
     * গোড়া চাইলে `$root`।
     */
    public function test_no_component_hunts_for_other_fields_through_el(): void
    {
        $offenders = [];

        foreach ($this->bladeFiles() as $file) {
            $source = file_get_contents($file);

            if ($source === false) {
                continue;
            }

            // মন্তব্যে লেখা থাকতে পারে (ঠিক কী ভুল হয়েছিল তার ব্যাখ্যায়),
            // তাই কেবল সত্যিকারের ডাকগুলোই দেখা হয়: this.$el.querySelector
            if (preg_match('/(?<![\w.])this->\$el|this\.\$el\.querySelector/', $source)) {
                foreach (explode("\n", $source) as $no => $line) {
                    if (str_contains($line, 'this.$el.querySelector')
                        && ! str_starts_with(ltrim($line), '*')
                        && ! str_contains($line, '//')) {
                        $offenders[] = $this->relative($file).':'.($no + 1);
                    }
                }
            }
        }

        $this->assertSame([], $offenders, implode("\n", [
            'এখানে this.$el দিয়ে অন্য ঘর খোঁজা হচ্ছে।',
            'হ্যান্ডলারের ভেতরে $el হলো যে ঘরে ঘটনাটা ঘটেছে সেটাই —',
            'তার ভেতরে অন্য ঘর থাকে না, তাই তালিকা সবসময় খালি আসবে।',
            'কম্পোনেন্টের গোড়া চাইলে $root ব্যবহার করুন।',
        ]));
    }

    /**
     * `$refs.x` ডাকা হচ্ছে অথচ `x-ref="x"` কোথাও নেই।
     *
     * ── যে ভুলটা এই পাহারা ধরে ──────────────────────────────────────
     * সরাসরি ক্রয়ের পর্দায় পণ্য যোগ করার পর কার্সরটা সার্চ ঘরে ফেরত
     * যাওয়ার কথা ছিল: `this.$refs.search.focus()`। কিন্তু ঘরটা ছিল
     * `<template x-if>`-এর ভেতরে, আর Alpine ক্লোন করা টেমপ্লেটের
     * `x-ref` বাইরের কম্পোনেন্টে তোলে না। তাই `$refs.search` ছিল
     * `undefined`।
     *
     * ── কেন এটা শুধু কার্সর হারানোর চেয়ে অনেক বেশি ──────────────────
     * `undefined.focus()` একটা TypeError ছোড়ে, আর ওটা পড়ে ঠিক মাঝখানে
     * — লাইনটা কার্টে বসার পর, কিন্তু ফর্মের লুকানো ঘরগুলো তৈরি হওয়ার
     * আগে। পর্দায় লাইনটা দেখা যেত, যোগফলও ঠিক আসত, অথচ "Confirm"
     * চাপলে সার্ভার বলত "The lines field is required" আর পুরো কার্ট
     * উধাও হয়ে যেত। পরীক্ষক লিখেছেন: "এই সম্পূর্ণ নতুন ফিচারটা এই
     * মুহূর্তে ব্যবহারযোগ্য না।"
     *
     * অর্থাৎ একটা কসমেটিক লাইন পুরো পর্দাটা অকেজো করে দিয়েছিল, আর
     * সার্ভারের কোনো টেস্ট সেটা ধরতে পারত না — ভাঙাটা ব্রাউজারে।
     */
    public function test_every_ref_a_component_uses_actually_exists(): void
    {
        $offenders = [];

        foreach ($this->bladeFiles() as $file) {
            $raw = file_get_contents($file);

            if ($raw === false) {
                continue;
            }

            /*
             * ⚠️ মন্তব্য বাদ — নাহলে পাহারাটা **ব্যাখ্যাকে** কোড ভাবে।
             *
             * ── যেভাবে ধরা পড়ল, ৪ সেপ্টেম্বর ২০২৬ ──────────────────
             * সরাসরি বিক্রির পর্দায় দুইটা অভিযোগ আসছিল:
             * `$refs.dueDate` আর `$refs.depositDate`। দুইটাই ছিল JS
             * ব্লক-মন্তব্যের ভিতরে; কোডে ওই নামে কিছু চলেই না।
             *
             * ⛔ আর মন্তব্যটার **বিষয়বস্তুই** ছিল "`$refs` এখানে কাজ
             * করে না, আর কেন" — `x-ref` `x-ui.date` কম্পোনেন্টের নিজের
             * স্কোপে নিবন্ধিত হয়, তাই ফর্মের স্কোপ থেকে সবসময়
             * `undefined`। কোডটা সেজন্যই `Alpine.$data()` ব্যবহার করে।
             * অর্থাৎ পাহারাটা ঠিক সেই লেখাটাকে অপরাধ ধরছিল যেটা
             * বলছে **কেন নিয়মটা ওখানে খাটে না**।
             *
             * ⓘ এই ফাইলটা এই শিক্ষাটা আগেই একবার পেয়েছে —
             * [[hasScope]] ৩০ আগস্ট থেকে ব্লেড-মন্তব্য ছেঁটে নেয়।
             * তখন কেবল `{{-- --}}` ছাঁটা হয়েছিল, কিন্তু Alpine-এর
             * ব্যাখ্যাগুলো থাকে `<script>`-এর ভিতরে, JS-এর ব্লক
             * মন্তব্যে — যেটা তখন ছাঁটা হত না।
             */
            $source = $this->withoutProse($raw);

            preg_match_all('/\$refs\.([A-Za-z_][\w]*)/', $source, $uses);

            if ($uses[1] === []) {
                continue;
            }

            /*
             * ⓘ `x-ref` ডাকা পার্শিয়ালেও থাকতে পারে — ১২ অক্টোবর ২০২৬।
             * সরাসরি বিক্রয়ের পর্দা ভেঙে পার্শিয়াল হলো, আর "নিশ্চিত" বোতামের `x-ref="confirm"` গেল
             * `direct/partials/totals`-এ; `$refs.confirm` রইল `direct/index`-এ। ব্রাউজারে `@include` দুইটাকে এক
             * স্কোপে বসায়, তাই ঠিকই চলে — পাহারাটা কেবল এক ফাইল পড়ত বলে মিথ্যা অভিযোগ করছিল।
             * ⚠️ কেবল `@include` — একটা `<x-…>` কম্পোনেন্টের `x-ref` তার নিজের স্কোপেও থাকতে পারে ([[withoutProse]]-এর নোট)।
             */
            $source .= $this->includedSources($source);

            preg_match_all('/x-ref="([^"]+)"/', $source, $declared);

            foreach (array_unique($uses[1]) as $ref) {
                if (! in_array($ref, $declared[1], true)) {
                    $offenders[] = $this->relative($file).' → $refs.'.$ref;

                    continue;
                }

                /*
                 * ঘোষিত, কিন্তু টেমপ্লেটের ভেতরে — যা ঘোষিত না থাকারই সমান।
                 *
                 * `<template x-if>` বা `x-for` যা ক্লোন করে, তার `x-ref`
                 * বাইরের কম্পোনেন্ট থেকে দেখা যায় না। খুঁজে পাওয়া কঠিন,
                 * কারণ সোর্সে লেখাটা ঠিকই আছে।
                 */
                if (preg_match(
                    '/<template[^>]*\bx-(if|for)\b[^>]*>(?:(?!<\/template>).)*x-ref="'.preg_quote($ref, '/').'"/s',
                    $source,
                )) {
                    $offenders[] = $this->relative($file).' → $refs.'.$ref.' (x-ref sits inside a <template>)';
                }
            }
        }

        $this->assertSame([], $offenders, implode("\n", [
            'এই $refs-গুলো কোনো x-ref-এর সাথে মেলে না, তাই undefined আসবে।',
            'তার উপর .focus() বা .value ডাকলে TypeError পড়ে, আর Alpine ওই',
            'হ্যান্ডলারের বাকি কাজটুকু আর করে না — অর্ধেক হয়ে থেমে থাকে।',
            'x-ref যোগ করুন, আর টেমপ্লেটের ভেতরে হলে x-show দিয়ে বাইরে আনুন।',
        ]));
    }

    /** @return list<string> */
    /**
     * সত্যিকারের `x-data` অ্যাট্রিবিউট আছে কি না — মন্তব্যে লেখা নাম নয়।
     *
     * ---- কেন এই পার্থক্যটা লাগল, ৩০ আগস্ট ২০২৬ ----
     * প্রথমে কেবল `str_contains($source, 'x-data')` দেখা হত। কিন্তু
     * এই রেপোর ব্লেড ফাইলগুলোয় মন্তব্যে প্রায়ই `x-data`-র কথা লেখা
     * থাকে ("একটা x-data মোড়ক দিন")।
     *
     * ফল: ছাড়টা ফাঁক হয়ে গিয়েছিল। ডাকার জায়গা থেকে আসল
     * অ্যাট্রিবিউটটা সরিয়ে দিয়ে পরীক্ষা চালালাম -- **সবুজই থাকল**,
     * কারণ মন্তব্যের শব্দটা তখনো ওখানে। ইচ্ছা করে ভেঙে দেখতে গিয়েই
     * ধরা পড়ল।
     *
     * ---- কেন `=` খোঁজা চলে না ----
     * প্রথমে `x-data=` খোঁজা হয়েছিল। কিন্তু Alpine-এ `x-data` একা
     * লিখলেও চলে (`<div x-data>` মানে খালি স্কোপ), আর এই রেপোতেই
     * অনেক ফাইল ওভাবে লেখা -- একষট্টিটা ফাইল হঠাৎ অভিযুক্ত হয়ে গেল।
     *
     * আসল পার্থক্যটা `=` নয়, **জায়গা**: বাক্যগুলো ব্লেড-মন্তব্যের
     * ভেতরে থাকে, অ্যাট্রিবিউট থাকে বাইরে। তাই মন্তব্য ছেঁটে নিয়ে
     * তারপর খোঁজা হয় -- ওটাই সত্যিকারের নিয়ম, আর ওটাই কড়া দিকেও
     * ভুল করে না।
     */
    private function hasScope(string $source): bool
    {
        return str_contains($this->withoutProse($source), 'x-data');
    }

    /**
     * কোডটুকু — মানুষের লেখা ব্যাখ্যা বাদ দিয়ে।
     *
     * ── কেন এটা একটাই জায়গায় ───────────────────────────────────────
     * এই ফাইলের দুইটা পাহারাই সোর্সে শব্দ খোঁজে, আর দুইটাই একই ফাঁদে
     * পড়েছে — [[hasScope]] ৩০ আগস্ট ২০২৬-এ, `$refs`-এরটা ৪ সেপ্টেম্বর।
     * আলাদা রাখলে তৃতীয় পাহারাটা আবার একই ভুল করত।
     *
     * ── ⚠️ `//` কেন শুধু পুরো লাইনের ক্ষেত্রে ────────────────────────
     * `//` যেকোনো জায়গা থেকে কাটলে একটা **স্ট্রিংয়ের ভিতরের** `//`-ও
     * ধরা পড়ত — যেমন `'https://…'` — আর তখন ওই লাইনের বাকি আসল
     * কোডটুকু মুছে যেত। ফল হত একটা **ভুয়া সবুজ**: সত্যিকারের
     * `$refs.x` লুকিয়ে যেত, আর পাহারাটা চুপ করে থাকত।
     *
     * ভুয়া লালের চেয়ে ভুয়া সবুজ অনেক খারাপ, তাই এখানে কেবল সেই
     * লাইনগুলো ছাঁটা হয় যেগুলো **পুরোটাই** মন্তব্য — ওখানে লুকানোর
     * মতো কোনো কোড থাকতেই পারে না।
     */
    private function withoutProse(string $source): string
    {
        $prose = [
            '/\{\{--.*?--\}\}/s',   // ব্লেড মন্তব্য
            '/<!--.*?-->/s',        // HTML মন্তব্য
            '/\/\*.*?\*\//s',       // JS ও CSS ব্লক মন্তব্য
            '/^[ \t]*\/\/.*$/m',    // পুরো লাইন জুড়ে লেখা // মন্তব্য
        ];

        foreach ($prose as $pattern) {
            $source = preg_replace($pattern, '', $source) ?? $source;
        }

        return $source;
    }

    /**
     * এই পার্শিয়ালটাকে যারা ডাকে, তাদের সবার কি `x-data` আছে?
     *
     * নামটা ফাইলের পথ থেকেই বানানো হয় -- `.../views/a/b.blade.php`
     * হয় `a.b`, আর মডিউলের হলে `code::a.b`। দুইটা রূপই খোঁজা হয়,
     * কারণ মডিউলের ভেতর থেকে ছোট নামেও ডাকা যায়।
     *
     * ── ⓘ ডাকার জায়গাটা নিজেও পার্শিয়াল হতে পারে — ১২ অক্টোবর ২০২৬ ──
     * সরাসরি বিক্রয়ের পর্দা ভেঙে পার্শিয়াল হলো: `index` (x-data আছে) ডাকে `work-panels`, আর সে ডাকে `panels` ও
     * `counter.deposit-fields`। মাঝের ফাইলে নিজের `x-data` নেই, তবু ব্রাউজারে সবাই `index`-এর স্কোপেই বসে।
     * ⛔ পাহারাটা এক ধাপ দেখত বলে চারটা মিথ্যা অভিযোগ দিচ্ছিল। ⭐ নিয়ম একই — **প্রতিটা** পথের মাথায় `x-data` থাকতে
     * হবে; কেবল পথটা এখন শেষ পর্যন্ত হাঁটা হয় (চক্র আর অতি-গভীরতা আটকে)।
     *
     * @param  array<string, true>  $seen
     */
    private function everyIncluderHasScope(string $file, array $seen = []): bool
    {
        /*
         * ⓘ একই ফাইলের উত্তর একই গভীরতায় একবারই হিসাব হয় (fc21, ১৮ ডিসেম্বর ২০২৬): অনেকে-ডাকা পার্শিয়ালের পথ প্রতিটা
         *   শাখায় আবার হাঁটা হত — ছয় ধাপে গুণফল, রান ১০ মিনিটেও শেষ হয়নি। ⚠️ নিয়ম একই; চক্রে পড়া পথ আগের মতোই "না"।
         */
        static $memo = [];
        $key = $file.'|'.count($seen);

        if (isset($memo[$key])) {
            return $memo[$key];
        }

        $name = $this->viewName($file);

        if ($name === null || count($seen) > 6) {
            return $memo[$key] = false;
        }

        $seen[$file] = true;
        $includers = [];

        foreach ($this->bladeFiles() as $other) {
            if ($other === $file) {
                continue;
            }

            $source = $this->sourceOf($other);

            if ($source === false) {
                continue;
            }

            if ($this->callsIt($source, $name, $this->componentTags($file))) {
                $includers[$other] = $this->hasScope($source)
                    || (! isset($seen[$other]) && $this->everyIncluderHasScope($other, $seen));
            }
        }

        return $memo[$key] = $includers !== [] && ! in_array(false, $includers, true);
    }

    /** ফাইলের লেখা, একবারই পড়া — পথ হাঁটায় একই ফাইল বারবার আসে। */
    private function sourceOf(string $file): string|false
    {
        static $read = [];

        return $read[$file] ??= file_get_contents($file);
    }

    /**
     * কম্পোনেন্টের Alpine কেবল ডাকার জায়গা চাইলে আঁকা হয় — আর কেউ চায় না।
     *
     * ⓘ `x-ui.select`-এর তারা, `required` আর ফাঁকা সারির Alpine অংশ কেবল `required-when` দিলে আসে (`@if`-এর ভেতরে),
     * আর শর্তটা ডাকার জায়গার নিজের Alpine অভিব্যক্তি। ⓘ ৬ অক্টোবর ২০২৬ থেকে (`3f5c360d`, গ্রাহকের ফর্ম) কেউ ওটা দেয় না, তাই
     * কোনো পাতায় ওই অংশ আঁকাই হয় না, আর x-data-হীন সত্তরটা ফর্মে select বসানো নিরাপদ।
     * ⚠️ কেউ আবার `required-when` দিলে ছাড়টা নিজে থেকেই উঠে যায় আর পুরো নিয়ম ফেরে।
     */
    private function nobodyAsksForItsAlpine(string $file): bool
    {
        $askedBy = ['ui.select' => 'required-when'];

        foreach ($this->componentTags($file) as $tag) {
            if (! isset($askedBy[$tag])) {
                continue;
            }

            $call = '/<x-'.preg_quote($tag, '/').'(?![\w.\-])(?:(?!<x-|\/>).)*?\b'.preg_quote($askedBy[$tag], '/').'=/s';

            foreach ($this->bladeFiles() as $other) {
                if ($other !== $file && preg_match($call, (string) file_get_contents($other)) === 1) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * এই সোর্স `@include` দিয়ে যে পার্শিয়ালগুলো ডাকে, তাদের কোড (মন্তব্য ছাড়া), ভেতরের ধাপসহ।
     *
     * @param  array<string, true>  $seen
     */
    private function includedSources(string $source, array $seen = []): string
    {
        static $byName = null;

        if ($byName === null) {
            $byName = [];

            foreach ($this->bladeFiles() as $one) {
                foreach (array_filter($this->viewName($one) ?? []) as $name) {
                    // ⚠️ দুই মডিউলে একই ছোট নাম (`direct.partials.totals`) — কোনটা তা জানা নেই, তাই কোনোটাই নয়: ভুল ফাইল পড়লে ভুয়া সবুজ
                    $byName[$name] = isset($byName[$name]) && $byName[$name] !== $one ? false : $one;
                }
            }
        }

        preg_match_all('/@include(?:If)?\(\s*[\'"]([^\'"]+)[\'"]/', $source, $m);
        $out = '';

        foreach (array_unique($m[1]) as $name) {
            $file = $byName[$name] ?? false;

            if ($file === false || isset($seen[$file]) || count($seen) > 6) {
                continue;
            }

            $seen[$file] = true;
            $inner = $this->withoutProse((string) file_get_contents($file));
            $out .= "\n".$inner.$this->includedSources($inner, $seen);
        }

        return $out;
    }

    /**
     * এই ফাইলটা কি ওই সোর্সের ভিতর থেকে ডাকা হয়?
     *
     * ── ⛔ কেন ছাড়টা অর্ধেক ছিল, ১৫ সেপ্টেম্বর ২০২৬ ───────────
     * ছাড়টা লেখা হয়েছিল `@include('নাম')`-এর কথা ভেবে, তাই সে
     * **উদ্ধৃতির ভিতরে** ভিউয়ের নাম খুঁজত। কিন্তু এই রেপোর বেনামী
     * কম্পোনেন্টগুলো ওভাবে ডাকা হয় না — ডাকা হয় ট্যাগ হিসেবে:
     *
     *     <x-ui.charge-bearer :direction="$direction" />
     *
     * ⓘ ওখানে নামটা কোথাও উদ্ধৃত নয়, তাই খোঁজাটা কিছুই পেত না, আর
     * `$includers` খালি থেকে যেত — যার মানে দাঁড়াত "একে কেউ ব্যবহারই
     * করে না", অর্থাৎ অভিযোগ।
     *
     * ⚠️ ফল একটা **মিথ্যা অভিযোগ**: `charge-bearer` দিব্যি কাজ করে,
     * কারণ তাকে যে `money-movement` ডাকে তার নিজের `x-data` আছে, আর
     * ব্রাউজারে কম্পোনেন্টটা ঠিক ওই স্কোপের ভিতরেই বসে।
     *
     * ⭐ আর মিথ্যা অভিযোগ এই ফাইলের সবচেয়ে বড় ঝুঁকি — উপরে
     * [[everyIncluderHasScope]]-এর নোটেই লেখা আছে, ওরকম পাহারা
     * কিছুদিনের মধ্যে বন্ধ করে দেওয়া হয়, তারপর সে আসল ভুলটাও ধরে না।
     *
     * ⓘ নিয়মটা বদলায়নি, কেবল **ডাকার দ্বিতীয় ব্যাকরণটা** শেখানো
     * হলো: সব ডাকার জায়গায় `x-data` থাকতেই হবে, আর ডাকার জায়গা
     * একটাও না থাকলে এখনো অভিযোগ।
     *
     * @param  array{full: ?string, short: string}|null  $name
     * @param  list<string>  $tags
     */
    private function callsIt(string $source, ?array $name, array $tags): bool
    {
        foreach ($name === null ? [] : [$name['full'], $name['short']] as $candidate) {
            if ($candidate !== null && str_contains($source, "'".$candidate."'")) {
                return true;
            }
        }

        foreach ($tags as $tag) {
            /*
             * ⚠️ শেষের পাহারাটা (`(?![\w.\-])`) ছাড়া `<x-ui.date`
             * খুঁজতে গিয়ে `<x-ui.date-range` মিলে যেত, আর তখন একটা
             * ভুল ফাইলের স্কোপ দেখে ছাড় দেওয়া হত — **ভুয়া সবুজ**।
             */
            if (preg_match('/<x-'.preg_quote($tag, '/').'(?![\w.\-])/', $source) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * বেনামী কম্পোনেন্টের ফাইলপথ থেকে তার ট্যাগের নাম।
     *
     * `resources/views/components/ui/charge-bearer.blade.php` হয়
     * `ui.charge-bearer`, আর মডিউলের ভিতরের হলে `code::ui.charge-bearer`।
     *
     * ⓘ `.../foo/index.blade.php` দুই নামেই ডাকা যায় — `foo.index`
     * আর শুধু `foo` — তাই দুইটাই ফেরত যায়। একটাও বাদ পড়লে সেটা আবার
     * সেই মিথ্যা অভিযোগ।
     *
     * @return list<string>
     */
    private function componentTags(string $file): array
    {
        $path = str_replace(DIRECTORY_SEPARATOR, '/', $file);

        if (preg_match('#/app/Modules/([^/]+)/Resources/views/components/(.+)\.blade\.php$#', $path, $m)) {
            $prefix = Str::snake($m[1]).'::';
            $rest = $m[2];
        } elseif (preg_match('#/resources/views/components/(.+)\.blade\.php$#', $path, $m)) {
            $prefix = '';
            $rest = $m[1];
        } else {
            return [];
        }

        $dotted = str_replace('/', '.', $rest);
        $tags = [$prefix.$dotted];

        if (str_ends_with($dotted, '.index')) {
            $tags[] = $prefix.substr($dotted, 0, -6);
        }

        return $tags;
    }

    /**
     * ফাইলের পথ থেকে ভিউয়ের নাম।
     *
     * @return array{full: ?string, short: string}|null
     */
    private function viewName(string $file): ?array
    {
        $path = str_replace(DIRECTORY_SEPARATOR, '/', $file);

        if (preg_match('#/app/Modules/([^/]+)/Resources/views/(.+)\.blade\.php$#', $path, $m)) {
            $code = Str::snake($m[1]);
            $short = str_replace('/', '.', $m[2]);

            return ['full' => $code.'::'.$short, 'short' => $short];
        }

        if (preg_match('#/resources/views/(.+)\.blade\.php$#', $path, $m)) {
            return ['full' => null, 'short' => str_replace('/', '.', $m[1])];
        }

        return null;
    }

    private function bladeFiles(): array
    {
        $files = [];

        foreach ([resource_path('views'), app_path('Modules')] as $root) {
            if (! is_dir($root)) {
                continue;
            }

            $walker = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($walker as $entry) {
                if ($entry->isFile() && str_ends_with($entry->getFilename(), '.blade.php')) {
                    $files[] = $entry->getPathname();
                }
            }
        }

        $this->assertNotEmpty($files, 'No Blade files were checked — the walk is wrong.');

        return $files;
    }

    private function relative(string $path): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
    }
}
