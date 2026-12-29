<?php

declare(strict_types=1);

/*
 * ফর্মের ভুলের বার্তা — বাংলায়।
 *
 * ── কেন এই ফাইলটা লাগল ───────────────────────────────────────────────
 * ৩ সেপ্টেম্বর ২০২৬ পর্যন্ত `lang/bn/validation.php` **ছিলই না**। তাই
 * Laravel তার নিজের ইংরেজি বার্তা দেখাত, আর ঘরের নামের জায়গায় বসাত
 * **ডাটাবেসের কলামের নাম**:
 *
 *     পর্দা পুরো বাংলা · লেবেল লেখা "নাম (ইংরেজি)"
 *     ঘর খালি রেখে সেভ  →  "The name en field is required."
 *
 * লাইভে মেপে দেখা গেছে **আটটা মাস্টার-ডাটা ফর্মেই এক অবস্থা** — একক,
 * ব্র্যান্ড, শ্রেণি, কর, খরচের কেন্দ্র, বিভাগ, কারণ, পরিশোধের ধরন।
 * `reason-codes` বলত *"The context field is required"*, `payment-methods`
 * বলত *"The account id field is required"*।
 *
 * ⚠️ **আর এটা আটটা ফর্মের সমস্যা নয়, অ্যাপের প্রতিটা ফর্মের** — ফাইলটা
 * না থাকায় কোনো ফর্মই বাংলা বার্তা পেত না।
 *
 * ── কেন এটা তুচ্ছ নয় ─────────────────────────────────────────────────
 * নতুন ব্যবসার **প্রথম কাজই** মাস্টার ডাটা বসানো, আর সবাই একবার না একবার
 * ঘর খালি রেখে সেভ চাপেন। **ক্রেতা প্রথম দিনেই বাংলা ব্যবস্থায় ইংরেজি
 * ধমক পেতেন**, আর "name en" পড়ে বুঝতেই পারতেন না কোন ঘরটা।
 *
 * আর CLAUDE.md-এর নিয়ম: **ব্যাকএন্ডের বাংলা 4xx বার্তা সরাসরি ফোনের
 * পর্দায় দেখা যায় — ওগুলো লগ নয়, UI।**
 *
 * ── এখানে কোন নিয়মগুলো আছে, আর কেন ঠিক এগুলোই ─────────────────────
 * পুরো Laravel-এ ১৩০টার বেশি নিয়ম, কিন্তু এই রিপো ব্যবহার করে ২২টা —
 * গুনে দেখা: nullable ৪৩৬ · required ৩৯০ · max ৩০০ · string ২৯৩ …
 * বাকিগুলোর জন্য Laravel নিজের ইংরেজিতে ফিরে যাবে, আর সেটাই ঠিক:
 * **যে নিয়ম কেউ ব্যবহার করে না, তার অনুবাদ রাখা মানে ভুল অনুবাদ
 * জমিয়ে রাখা।**
 */
return [

    // ⓘ বাকি নিয়মগুলো — আগে এদের বার্তা বাংলা পর্দায় ইংরেজিতে আসত (নিরীক্ষা ১৮ অক্টোবর, অংশ ৭; ২৯ ডিসেম্বর ২০২৬)
    'field_in_row' => ':name (সারি :row)',
    'accepted_if' => ':other :value হলে :attribute মেনে নিতে হবে।',
    'active_url' => ':attribute একটা চালু ঠিকানা নয়।',
    'alpha' => ':attribute-এ কেবল অক্ষর চলবে।',
    'alpha_num' => ':attribute-এ কেবল অক্ষর আর সংখ্যা চলবে।',
    'any_of' => ':attribute-এর মানটা চলবে না।',
    'ascii' => ':attribute-এ কেবল ইংরেজি অক্ষর, সংখ্যা আর চিহ্ন চলবে।',
    'base64' => ':attribute-এর ফাইলটা ঠিকভাবে আসেনি।',
    'can' => ':attribute-এ এই মান দেওয়ার অনুমতি আপনার নেই।',
    'contains' => ':attribute-এ দরকারি একটা মান নেই।',
    'current_password' => 'পাসওয়ার্ডটা মেলেনি।',
    'date_equals' => ':attribute :date হতে হবে।',
    'declined' => ':attribute না হতে হবে।',
    'declined_if' => ':other :value হলে :attribute না হতে হবে।',
    'digits_between' => ':attribute :min থেকে :max অঙ্কের হতে হবে।',
    'dimensions' => ':attribute-এর ছবির মাপ ঠিক নয়।',
    'doesnt_contain' => ':attribute-এ এগুলো থাকতে পারবে না: :values।',
    'doesnt_end_with' => ':attribute-এর শেষে এগুলো চলবে না: :values।',
    'doesnt_start_with' => ':attribute-এর শুরুতে এগুলো চলবে না: :values।',
    'encoding' => ':attribute :encoding ছাঁদে লেখা হতে হবে।',
    'ends_with' => ':attribute-এর শেষে এর একটা থাকতে হবে: :values।',
    'enum' => 'বাছাই করা :attribute-টি এই তালিকায় নেই।',
    'extensions' => ':attribute এই ধরনের ফাইল হতে হবে: :values।',
    'filled' => ':attribute ফাঁকা রাখা যাবে না।',
    'hex_color' => ':attribute একটা সঠিক রং নয়।',
    'in_array' => ':attribute :other-এর মধ্যে থাকতে হবে।',
    'in_array_keys' => ':attribute-এ এর অন্তত একটা থাকতে হবে: :values।',
    'ip' => ':attribute একটা সঠিক IP ঠিকানা নয়।',
    'ipv4' => ':attribute একটা সঠিক IPv4 ঠিকানা নয়।',
    'ipv6' => ':attribute একটা সঠিক IPv6 ঠিকানা নয়।',
    'json' => ':attribute-এর গড়নটা ঠিক নয় (JSON)।',
    'list' => ':attribute একটা তালিকা হতে হবে।',
    'lowercase' => ':attribute ছোট হাতের অক্ষরে লিখতে হবে।',
    'mac_address' => ':attribute একটা সঠিক MAC ঠিকানা নয়।',
    'max_digits' => ':attribute :max অঙ্কের বেশি হতে পারবে না।',
    'mimetypes' => ':attribute এই ধরনের ফাইল হতে হবে: :values।',
    'min_digits' => ':attribute অন্তত :min অঙ্কের হতে হবে।',
    'missing' => ':attribute দেওয়া যাবে না।',
    'missing_if' => ':other :value হলে :attribute দেওয়া যাবে না।',
    'missing_unless' => ':other :value না হলে :attribute দেওয়া যাবে না।',
    'missing_with' => ':values দিলে :attribute দেওয়া যাবে না।',
    'missing_with_all' => ':values দিলে :attribute দেওয়া যাবে না।',
    'multiple_of' => ':attribute :value-এর গুণিতক হতে হবে।',
    'not_regex' => ':attribute-এর গড়নটা ঠিক নয়।',
    'present' => ':attribute পাঠাতেই হবে।',
    'present_if' => ':other :value হলে :attribute পাঠাতে হবে।',
    'present_unless' => ':other :value না হলে :attribute পাঠাতে হবে।',
    'present_with' => ':values দিলে :attribute-ও পাঠাতে হবে।',
    'present_with_all' => ':values দিলে :attribute-ও পাঠাতে হবে।',
    'prohibited' => ':attribute এখানে দেওয়া যাবে না।',
    'prohibited_if' => ':other :value হলে :attribute দেওয়া যাবে না।',
    'prohibited_if_accepted' => ':other চালু থাকলে :attribute দেওয়া যাবে না।',
    'prohibited_if_declined' => ':other বন্ধ থাকলে :attribute দেওয়া যাবে না।',
    'prohibited_unless' => ':other এর একটা না হলে :attribute দেওয়া যাবে না: :values।',
    'prohibits' => ':attribute দিলে :other দেওয়া যাবে না।',
    'required_array_keys' => ':attribute-এ এগুলো থাকতে হবে: :values।',
    'required_if_accepted' => ':other চালু থাকলে :attribute দিতে হবে।',
    'required_if_declined' => ':other বন্ধ থাকলে :attribute দিতে হবে।',
    'required_unless' => ':other এর একটা না হলে :attribute দিতে হবে: :values।',
    'required_with_all' => ':values দিলে :attribute-ও দিতে হবে।',
    'required_without_all' => ':values কোনোটাই না দিলে :attribute দিতে হবে।',
    'starts_with' => ':attribute-এর শুরুতে এর একটা থাকতে হবে: :values।',
    'timezone' => ':attribute একটা সঠিক সময়-অঞ্চল নয়।',
    'uploaded' => ':attribute আপলোড হয়নি — ফাইলটা বড় হতে পারে, আবার চেষ্টা করুন।',
    'uppercase' => ':attribute বড় হাতের অক্ষরে লিখতে হবে।',
    'ulid' => ':attribute-এর নম্বরটা ঠিক নয়।',
    'uuid' => ':attribute-এর নম্বরটা ঠিক নয়।',

    'required' => ':attribute দিতেই হবে।',
    'required_if' => ':other :value হলে :attribute দিতে হবে।',
    'required_with' => ':values দিলে :attribute-ও দিতে হবে।',
    'required_without' => ':values না দিলে :attribute দিতে হবে।',

    'string' => ':attribute একটা লেখা হতে হবে।',
    'integer' => ':attribute একটা পূর্ণ সংখ্যা হতে হবে।',
    'numeric' => ':attribute একটা সংখ্যা হতে হবে।',
    'boolean' => ':attribute হ্যাঁ বা না হতে হবে।',
    'array' => ':attribute একটা তালিকা হতে হবে।',
    'date' => ':attribute একটা সঠিক তারিখ নয়।',
    // ⓘ ছিল না, তাই ফোনের রিপোর্টে ভুল তারিখের বার্তা ইংরেজিতে আসত (পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬)
    'date_format' => ':attribute ঘরের তারিখটা ঠিক নেই — বছর-মাস-দিন (:format) ছাঁদে লিখুন।',
    'email' => ':attribute একটা সঠিক ইমেইল ঠিকানা নয়।',
    'url' => ':attribute একটা সঠিক ঠিকানা নয়।',
    'alpha_dash' => ':attribute-এ কেবল ইংরেজি অক্ষর, সংখ্যা, ড্যাশ ও আন্ডারস্কোর চলবে।',
    'regex' => ':attribute-এর গড়নটা ঠিক নয়।',
    'accepted' => ':attribute মেনে নিতে হবে।',
    'confirmed' => ':attribute দুইবার এক হয়নি।',

    /*
     * `decimal` — টাকার ঘরে দশমিকের ঘর ক'টা।
     *
     * ⚠️ বার্তাটা সংখ্যাটা **বলে দেয়**, কারণ "দশমিক ঠিক নয়" পড়ে কেউ
     * বুঝতেন না কয় ঘর লাগবে, আর অনুমান করে করে চেষ্টা করতেন।
     */
    'decimal' => ':attribute-এ দশমিকের পরে :decimal ঘর হতে হবে।',

    'in' => 'বাছাই করা :attribute-টি এই তালিকায় নেই।',
    'not_in' => 'বাছাই করা :attribute-টি চলবে না।',
    'exists' => 'বাছাই করা :attribute খুঁজে পাওয়া যায়নি।',
    'unique' => 'এই :attribute আগে থেকেই আছে।',
    'distinct' => ':attribute-টি দুইবার দেওয়া হয়েছে।',

    'array_keys' => ':attribute-এ কেবল এই ঘরগুলো থাকতে পারে: :values।',
    'gt' => [
        'numeric' => ':attribute :value-এর বেশি হতে হবে।',
        'string' => ':attribute :value অক্ষরের বেশি হতে হবে।',
        'array' => ':attribute-এ :value টির বেশি থাকতে হবে।',
    ],

    'gte' => [
        'numeric' => ':attribute :value বা তার বেশি হতে হবে।',
        'string' => ':attribute :value অক্ষর বা তার বেশি হতে হবে।',
        'array' => ':attribute-এ :value টি বা তার বেশি থাকতে হবে।',
    ],

    'lt' => [
        'numeric' => ':attribute :value-এর কম হতে হবে।',
        'string' => ':attribute :value অক্ষরের কম হতে হবে।',
        'array' => ':attribute-এ :value টির কম থাকতে হবে।',
    ],

    'lte' => [
        'numeric' => ':attribute :value বা তার কম হতে হবে।',
        'string' => ':attribute :value অক্ষর বা তার কম হতে হবে।',
        'array' => ':attribute-এ :value টি বা তার কম থাকতে হবে।',
    ],

    'max' => [
        'numeric' => ':attribute :max-এর বেশি হতে পারবে না।',
        'file' => ':attribute :max কিলোবাইটের বেশি হতে পারবে না।',
        'string' => ':attribute :max অক্ষরের বেশি হতে পারবে না।',
        'array' => ':attribute-এ :max টির বেশি থাকতে পারবে না।',
    ],

    'min' => [
        'numeric' => ':attribute :min-এর কম হতে পারবে না।',
        'file' => ':attribute :min কিলোবাইটের কম হতে পারবে না।',
        'string' => ':attribute :min অক্ষরের কম হতে পারবে না।',
        'array' => ':attribute-এ অন্তত :min টি থাকতে হবে।',
    ],

    'between' => [
        'numeric' => ':attribute :min থেকে :max-এর মধ্যে হতে হবে।',
        'file' => ':attribute :min থেকে :max কিলোবাইটের মধ্যে হতে হবে।',
        'string' => ':attribute :min থেকে :max অক্ষরের মধ্যে হতে হবে।',
        'array' => ':attribute-এ :min থেকে :max টি থাকতে হবে।',
    ],

    'size' => [
        'numeric' => ':attribute :size হতে হবে।',
        'file' => ':attribute :size কিলোবাইট হতে হবে।',
        'string' => ':attribute :size অক্ষরের হতে হবে।',
        'array' => ':attribute-এ :size টি থাকতে হবে।',
    ],

    'file' => ':attribute একটা ফাইল হতে হবে।',
    'image' => ':attribute একটা ছবি হতে হবে।',
    'mimes' => ':attribute এই ধরনের ফাইল হতে হবে: :values।',
    'digits' => ':attribute :digits অঙ্কের হতে হবে।',

    'after' => ':attribute :date-এর পরের তারিখ হতে হবে।',
    'after_or_equal' => ':attribute :date বা তার পরের তারিখ হতে হবে।',
    'before' => ':attribute :date-এর আগের তারিখ হতে হবে।',
    'before_or_equal' => ':attribute :date বা তার আগের তারিখ হতে হবে।',

    'same' => ':attribute ও :other এক হতে হবে।',
    'different' => ':attribute ও :other আলাদা হতে হবে।',

    /*
     * ⛔ পাসওয়ার্ডের গড়ন — ১২ সেপ্টেম্বর ২০২৬।
     *
     * ── কী ভাঙা ছিল ─────────────────────────────────────────────────
     * এই সারিগুলো **কোনো ভাষাতেই ছিল না**। ⓘ `Password::min(8)
     * ->letters()->numbers()` নিয়মটা বার্তা খোঁজে `validation.password.*`
     * চাবিতে, আর না পেয়ে ফ্রেমওয়ার্কের নিজের ইংরেজিতে নেমে যেত।
     *
     * ⚠️ কিন্তু `attributes.password` অনুবাদটা সে **পেত** — তাই বাক্যটা
     * আধা-বাংলা আধা-ইংরেজি হয়ে বেরোত। মেপে দেখা:
     *
     *     bn →  "The পাসওয়ার্ড field must contain at least one letter."
     *
     * ⭐ আর এটা কেবল গ্রাহকের পোর্টালের কথা নয় — `UserController` ও
     * `SetupController` দুইটাই ঐ একই নিয়ম চায়, অর্থাৎ **কর্মীরাও**
     * এতদিন ঐ ভাঙা বাক্যটাই দেখতেন। একটা জায়গায় সারালে তিনটা দরজাই
     * সারে, আর সেজন্যই সারাইটা কন্ট্রোলারে নয়, এখানে।
     *
     * ── কেন পাঁচটাই, যদিও আজ দুইটা ব্যবহার হয় ───────────────────────
     * ⓘ আজ কেবল `letters` আর `numbers` চাওয়া হয়। ⚠️ কিন্তু `->mixed()`
     * বা `->symbols()` যোগ করতে একটা শব্দ লাগে, আর সেদিন যিনি সেটা
     * লিখবেন তিনি এই ফাইলটার কথা ভাববেন না — বাক্যটা আবার আধা-ইংরেজি
     * হয়ে যেত, আর কেউ টের পেত না। পাঁচটা আগেই বসিয়ে রাখলে সেই দিনটা
     * নীরব থাকে না।
     */
    'password' => [
        'letters' => ':attribute-এ অন্তত একটা অক্ষর রাখতে হবে।',
        'mixed' => ':attribute-এ অন্তত একটা বড় হরফ আর একটা ছোট হরফ রাখতে হবে।',
        'numbers' => ':attribute-এ অন্তত একটা সংখ্যা রাখতে হবে।',
        'symbols' => ':attribute-এ অন্তত একটা চিহ্ন রাখতে হবে।',
        'uncompromised' => 'এই :attribute একটা ফাঁস হওয়া তালিকায় পাওয়া গেছে — অন্য একটা বেছে নিন।',
    ],

    'branch_out_of_reach' => 'এই শাখাটা আপনার দেখার শাখাগুলোর বাইরে।',
    'branch_all_needs_reach' => 'সব শাখায় রাখতে পুরো কোম্পানির নাগাল লাগে — একটা শাখা বাছুন।',
    'report_bad_date' => 'তারিখটা ঠিক নেই। দিন-মাস-বছর ঠিক করে আবার দিন।',
    'report_bad_range' => 'শুরুর তারিখটা শেষের তারিখের পরে। শুরুর তারিখ আগে দিন।',
    'login_mobile_format' => 'মোবাইল নম্বরে কেবল অঙ্ক দিন, 10 থেকে 15টা (সামনে চাইলে +), যেমন 01711000000 — লগইনে ঠিক এভাবেই লিখবেন।',
    'login_mobile_taken_by' => 'এই মোবাইল নম্বর এখন :name-এর চালু অ্যাকাউন্টে আছে। একটা নম্বর একজনেরই — আগে ওখান থেকে সরান।',
    'login_mobile_taken' => 'এই মোবাইল নম্বর আরেকজনের লগইনে আছে। একটা নম্বর একজনেরই হতে পারে।',

    'custom' => [],

    /*
     * ঘরের নাম — ⭐ এই অংশটাই আসল সারাই।
     *
     * ── কেন ─────────────────────────────────────────────────────────
     * উপরের বার্তাগুলো বাংলা হলেও `:attribute`-এর জায়গায় Laravel বসাত
     * **কলামের নাম** (`name_en` → "name en")। ব্যবহারকারী পর্দায় দেখেন
     * "নাম (ইংরেজি)", আর বার্তায় পড়েন "name en" — **দুইটা মিলিয়ে
     * নেওয়ার কোনো উপায় তাঁর নেই।**
     *
     * ── এখানে যা আছে ────────────────────────────────────────────────
     * পুরো রিপোর প্রতিটা ঘর নয়, বরং **যেগুলো বহু ফর্মে ঘুরেফিরে আসে**।
     * মডিউলের নিজস্ব ঘরের নাম মডিউলের `field.php`-তেই থাকে; এটা কেবল
     * সাধারণগুলোর জন্য।
     *
     * ⚠️ নতুন ঘর যোগ করলে এখানেও একটা সারি — নাহলে বার্তায় আবার
     * কলামের নাম ফিরে আসবে, আর কেউ টের পাবে না যতক্ষণ না কেউ ঘরটা
     * খালি রেখে সেভ চাপেন।
     */
    /*
     * ── ⚠️ এখানে নাম না থাকলে বার্তাটা অর্ধেক ইংরেজি হয়ে যায় ──────────
     * `:attribute` না পেলে Laravel ঘরের **কাঁচা নামটাই** বসায়, আর
     * বাক্যটা দাঁড়ায়:
     *
     *     ⛔ "lines দিতেই হবে।"
     *     ⛔ "received into account id দিতেই হবে।"
     *
     * ⓘ দুইটাই লাইভে পাওয়া গেছে ৭ সেপ্টেম্বর ২০২৬-এ, হাতে চালাতে গিয়ে।
     *
     * ⚠️ CLAUDE.md-তে নিয়মটা নাম ধরে লেখা: **ব্যাকএন্ডের বাংলা 4xx বার্তা
     * সরাসরি ফোনের পর্দায় দেখা যায়** — মোবাইল অ্যাপ ইংরেজি
     * framework-noise গিলে ফেলে আর বাংলা বার্তাগুলো দেখায়। ⓘ অর্থাৎ
     * এগুলো লগ নয়, **UI**।
     *
     * ⭐ নতুন কোনো ঘর বাধ্যতামূলক করলে তার নামটা এখানে যোগ করতে হয়।
     */
    'attributes' => [
        'name' => 'নাম',
        'name_bn' => 'নাম (বাংলা)',
        'name_en' => 'নাম (ইংরেজি)',
        'code' => 'কোড',
        'email' => 'ইমেইল',
        'password' => 'পাসওয়ার্ড',
        'identifier' => 'পরিচয়',
        'phone' => 'মোবাইল নম্বর',
        'address' => 'ঠিকানা',
        'context' => 'কোন কাজে',
        'account_id' => 'হিসাবের খাত',
        'company_id' => 'কোম্পানি',
        'branch_id' => 'শাখা',
        'customer_id' => 'গ্রাহক',
        'supplier_id' => 'সরবরাহকারী',
        'product_id' => 'পণ্য',
        'warehouse_id' => 'গুদাম',
        'unit_id' => 'একক',
        'brand_id' => 'ব্র্যান্ড',
        'category_id' => 'শ্রেণি',
        'tax_id' => 'কর',
        'user_id' => 'ব্যবহারকারী',
        'role' => 'ভূমিকা',
        'qty' => 'পরিমাণ',
        'quantity' => 'পরিমাণ',
        'rate' => 'দর',
        'price' => 'দাম',
        'amount' => 'টাকার অঙ্ক',
        'total' => 'মোট',
        'discount' => 'ছাড়',
        'trx_date' => 'লেনদেনের তারিখ',
        'date' => 'তারিখ',
        'from_date' => 'শুরুর তারিখ',
        'to_date' => 'শেষ তারিখ',
        'due_on' => 'পরিশোধের তারিখ',
        'narration' => 'বিবরণ',
        'note' => 'মন্তব্য',
        'reason' => 'কারণ',
        'status' => 'অবস্থা',
        'type' => 'ধরন',
        'file' => 'ফাইল',
        'sort' => 'ক্রম',
        'is_active' => 'সচল',

        /* ── লাইভে হাতে চালিয়ে পাওয়া, ৭ সেপ্টেম্বর ২০২৬ ───────────── */
        'lines' => 'পণ্যের সারি',
        'lines.*.product_id' => 'পণ্য',
        'lines.*.qty' => 'পরিমাণ',
        'lines.*.rate' => 'দর',
        'received_into_account_id' => 'কোন খাতে এল',
        /*
         * ⓘ `contributor_name` ঘরটা আর নেই — ১৩ সেপ্টেম্বর ২০২৬-এ
         * অর্থের পাঁচটা পর্দায় নামের মুক্ত-লেখা ঘর সরিয়ে ব্যক্তির তালিকা
         * বসানো হয়েছে। সারিটা তবু রাখা হলো: পুরনো কোনো পথ ওই নামে ভুল
         * ফেরালে ব্যবহারকারী যেন কাঁচা ইংরেজি না দেখেন।
         */
        'contributor_name' => 'যিনি দিচ্ছেন',

        // নতুন তিনটা ঘর — নাম না দিলে ব্যবহারকারী "person id" দেখতেন
        'person_id' => 'কে',
        'person_new' => 'নতুন নাম',
        'person_mobile' => 'মোবাইল',
        'contributor_type' => 'কী হিসেবে',
        'entry_type' => 'ধরন',
        'counterparty' => 'যাঁর সাথে চুক্তি',
        'deposit_amount' => 'জামানত',
        'monthly_rent' => 'মাসিক ভাড়া',
        'term_months' => 'মেয়াদ (মাস)',
        'money_account_id' => 'টাকার খাত',
        'branch_code' => 'শাখার কোড',
        'branch_name_en' => 'শাখার নাম (ইংরেজি)',
        'branch_name_bn' => 'শাখার নাম (বাংলা)',
        'year_name' => 'অর্থবছরের নাম',
        'year_starts_on' => 'অর্থবছর শুরু',
        'year_ends_on' => 'অর্থবছর শেষ',
        'recipients' => 'প্রাপক',
        'recipients.*' => 'প্রাপক',
        'holder_id' => 'দায়িত্বে যিনি',
        'credit_limit' => 'ধারের সীমা',
        'credit_days' => 'ধারের দিন',
        'opening_balance' => 'খোলার জের',
        'sales_price' => 'বিক্রয়দর',
        'purchase_price' => 'ক্রয়দর',
        'supplier_bill_no' => 'তাদের চালান নম্বর',
        'invoice_no' => 'বিলের নম্বর',
        'bill_no' => 'বিলের নম্বর',
        'deposit' => 'জমা',
        'payment_term' => 'পরিশোধের শর্ত',
        'expense_amount' => 'খরচ',
        'discount_amount' => 'ছাড়',
    ] + (require __DIR__.'/fields.php'),
];
