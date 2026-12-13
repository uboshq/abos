<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Services;

use App\Core\Engines\Coding\CodeSuggester;
use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Accounts\Models\Account;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * খাত তৈরি, সম্পাদনা ও নিষ্ক্রিয় করা।
 *
 * নিয়মগুলো এখানে, কন্ট্রোলারে নয় (সেকশন ১৯.৬) — কারণ খাত তৈরি হবে
 * স্ক্রিন থেকে, প্রমিত ছক বসানোর সময়, আর পরে ইমপোর্ট থেকেও। তিন জায়গায়
 * তিনবার নিয়ম লিখলে একদিন একটায় ফাঁক থাকত, আর ফাঁকটা দিয়ে ঢোকা একটা
 * ভুল খাত পুরো ব্যালেন্স শিট নষ্ট করত।
 */
final class AccountService
{
    /*
     * ── কেন সেবাটা এখানে ইনজেক্ট করা হয় না, লেজি করে নেওয়া হয় ─────
     * `OpeningBalanceService` `PostingEngine` চায়, আর সেটা টানলে
     * প্রমিত ছক বসানোর সময় একটা চক্র হত: ছক বসাতে `AccountService`
     * লাগে, আর পোস্টিং ইঞ্জিন বুট হতে ছকের খাত খোঁজে।
     *
     * জেরটা কেবল তখনই লাগে যখন সংখ্যাটা শূন্যের বেশি — অর্থাৎ প্রায়
     * কখনোই নয়। তাই দরকারের মুহূর্তে কনটেইনার থেকে নেওয়াই সস্তা ও
     * নিরাপদ।
     */
    private function openings(): OpeningBalanceService
    {
        return app(OpeningBalanceService::class);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    /**
     * @param  array<string, mixed>  $data
     * @param  bool  $withAKeeper  ⛔ কেবল [[CashTillService]] এটা `true` পাঠায়।
     *
     * ⓘ পতাকাটা "নিয়মটা এড়িয়ে যাও" বলে না — বলে **"নিয়ন্ত্রক ইতিমধ্যে
     * বসানো হচ্ছে"**। টিল নিজেই তার খাতটা বানায়, আর টিলের সারিতে
     * `holder_id` থাকে; অর্থাৎ শর্তটা মিটে গেছে, এড়ানো হয়নি।
     *
     * ⚠️ নামটা `$skipGuard` নয় ইচ্ছাকৃতভাবে: একটা পতাকা যার নাম বলে
     * "পাহারা বন্ধ করো", সেটা একদিন এমন জায়গায় বসে যেখানে পাহারাটা
     * সত্যিই দরকার ছিল।
     */
    /**
     * এই ব্যাংকের ওভারড্রাফটের খাত — না থাকলে তৈরি, ব্যাংক ওভারড্রাফটের দলের নিচে ([[StandardChart::BANK_OVERDRAFT]])।
     *
     * ⓘ কোড `2105-<ব্যাংকের id>` — নির্দিষ্ট, তাই একই ব্যাংকের দ্বিতীয়বারও একই খাত; নাম ব্যাংকের নামে, যাতে স্থিতিপত্রে কোন ব্যাংকের ঋণ
     * তা পড়া যায় (মালিক, ১৩ অক্টোবর ২০২৬; [[AnOpeningBalanceSitsOnTheSideChosenTest]])। ⓘ দলটা না থাকলে (পুরনো কোম্পানি) ছক আগে বসে।
     */
    public function overdraftFor(Account $bank): Account
    {
        $code = StandardChart::BANK_OVERDRAFT.'-'.$bank->id;

        $existing = Account::query()->where('code', $code)->first();

        if ($existing !== null) {
            return $existing;
        }

        $group = StandardChart::find(StandardChart::BANK_OVERDRAFT);

        if ($group === null) {
            app(StandardChart::class)->install();
            $group = StandardChart::find(StandardChart::BANK_OVERDRAFT);
        }

        return $this->create([
            'code' => $code,
            'name_en' => 'Overdraft — '.($bank->name_en ?: $bank->code),
            'name_bn' => 'ওভারড্রাফট — '.($bank->name_bn ?: $bank->name_en ?: $bank->code),
            'parent_id' => $group?->id,
        ]);
    }

    /**
     * এই টাকা নেওয়ার পদ্ধতির clearing খাত — না থাকলে তৈরি, কার্ড ও MFS ক্লিয়ারিং দলের নিচে ([[StandardChart::CARD_MFS_CLEARING]])।
     *
     * ⓘ [[overdraftFor()]]-এর একই ধাঁচ: কোড `1106-<পদ্ধতির id>` — নির্দিষ্ট, তাই একই পদ্ধতির দ্বিতীয়বারও একই খাত; নাম পদ্ধতির নামে,
     *   যাতে রেওয়ামিলে কোন মেশিন বা MFS-এর টাকা পথে আছে তা পড়া যায়। ⓘ দলটা না থাকলে (পুরনো কোম্পানি) ছক আগে বসে।
     */
    public function clearingFor(int $methodId, string $nameEn, ?string $nameBn = null): Account
    {
        $code = StandardChart::CARD_MFS_CLEARING.'-'.$methodId;

        $existing = Account::query()->where('code', $code)->first();

        if ($existing !== null) {
            return $existing;
        }

        $group = StandardChart::find(StandardChart::CARD_MFS_CLEARING);

        if ($group === null) {
            app(StandardChart::class)->install();
            $group = StandardChart::find(StandardChart::CARD_MFS_CLEARING);
        }

        return $this->create([
            'code' => $code,
            'name_en' => 'Clearing — '.$nameEn,
            'name_bn' => 'ক্লিয়ারিং — '.($nameBn ?: $nameEn),
            'parent_id' => $group?->id,
        ]);
    }

    /**
     * @param  bool  $chartRow  কেবল [[StandardChart::install()]] — মান ছকের কোড কেবল ছকের নিজের সারি পায়
     */
    public function create(array $data, bool $withAKeeper = false, bool $chartRow = false): Account
    {
        return DB::transaction(function () use ($data, $withAKeeper, $chartRow) {
            $parent = $this->resolveParent($data['parent_id'] ?? null);

            $type = $this->resolveType($data, $parent);

            $code = trim((string) ($data['code'] ?? ''));

            /*
             * কোড না লিখলে নিজে থেকে বসে — মালিকের নিয়ম, ২ সেপ্টেম্বর ২০২৬।
             *
             * ── কেন সিরিজ নয়, কেন `ACC-0001` নয় ────────────────────
             * হিসাবের কোড একটা সংখ্যা নয়, **একটা ঠিকানা**: প্রথম অঙ্ক
             * বলে সম্পদ না দায় না আয় না ব্যয়, পরেরগুলো বলে কোন শাখায়।
             * অভিজ্ঞ হিসাবরক্ষক ওই কাঠামো ধরেই খাতা পড়েন — `1000`
             * সম্পদ, `1100` চলতি সম্পদ, `1101` হাতে নগদ।
             *
             * `ACC-0007` দিলে কোডটা আর কিছুই বলে না, শুধু গোনে; আর
             * প্রতিবেদনগুলো কোড ধরে সাজে বলে খাতাটা এলোমেলো দেখাত।
             *
             * তাই [[CodeSuggester::underParent()]] — অভিভাবকের নিচে
             * ভাইদের ধাপ মেপে পরের খালি নম্বর।
             */
            if ($code === '') {
                $code = app(CodeSuggester::class)->underParent(
                    Account::class,
                    $parent,
                    (bool) ($data['is_group'] ?? false),
                );
            }

            $this->assertCodeIsFree($code);
            if (! $chartRow) {
                $this->assertCodeNotKeptForTheChart($code);
            }
            if (! $withAKeeper) {
                $this->assertCashHasAKeeper($data, $code, $parent, (bool) ($data['is_group'] ?? false));
            }

            /*
             * ⭐ খোলা জেরের দিক — বাছা দিক খাতের স্বাভাবিক দিকের উল্টো হলে অঙ্কটা ঋণাত্মক হয়ে আজকের পথেই যায়
             * ([[OpeningBalanceService::forAccount()]] → ইঞ্জিন উল্টো পাশে ধনাত্মক বসায়)। ⓘ খাতা বসানোর নিয়ম অক্ষত; বদল কেবল কে কী বোঝাল।
             * ([[AnOpeningBalanceSitsOnTheSideChosenTest]]; সমন্বয়ক, ১৩ অক্টোবর ২০২৬)
             */
            $nature = $data['nature'] ?? Account::defaultNatureFor($type);
            $side = $data['opening_side'] ?? null;
            unset($data['opening_side']);

            if (in_array($side, [Account::DEBIT, Account::CREDIT], true) && $side !== $nature && isset($data['opening_balance'])) {
                $data['opening_balance'] = bcmul(ltrim((string) $data['opening_balance'], '-') ?: '0', '-1', 4);
            }

            $account = Account::create([
                ...$data,
                /*
                 * ⭐ পক্ষ রাখে কি না — মায়ের থেকে (হিসাব ⚠️১২; [[Account::holdsParty()]])। ⓘ পাওনার নিচে "ঢাকার ডিলার" খুললে সেটাও
                 * গ্রাহক রাখে; নইলে প্রথম বিলেই ইঞ্জিন আটকাত। বদলানো যায় কেবল মালিকের হাতে ([[update()]])।
                 */
                'party_types' => $parent?->party_types ?: null,
                'code' => $code,
                'type' => $type,
                // ⛔ ইনপুট যা-ই পাঠাক, ধরনটা গাছ থেকেই আসে
                'money_kind' => $this->moneyKindFor($code, $parent),
                'nature' => $nature,
                'is_group' => (bool) ($data['is_group'] ?? false),
                'is_active' => $data['is_active'] ?? true,
                // সিস্টেমের খাত স্ক্রিন থেকে তৈরি হয় না — শুধু প্রমিত ছক
                // বসানোর সময়, আর সেটা markAsSystem() দিয়ে।
                'is_system' => false,
                'status' => DocumentStatus::CONFIRMED,
                // branch_id এখানে ছিল, অথচ accounts টেবিলে ওই কলামই নেই —
                // হিসাবের ছক কোম্পানি-ব্যাপী, শাখাভিত্তিক নয়। সাধারণ
                // অবস্থায় mass assignment ওটা ফেলে দিত বলে কিছু হত না,
                // কিন্তু সিডারে গার্ড বন্ধ থাকে, আর তখন ইনসার্টটাই ভাঙত।
                'created_by' => auth()->id(),
            ]);

            /*
             * ঘোষিত জেরটা এখানেই খাতায় বসে।
             *
             * ── কেন তৈরির সাথেই, পরে নয় ─────────────────────────────
             * আগে সংখ্যাটা কেবল কলামে বসত, আর [[Account::balanceOn()]]
             * সেটা কোডে যোগ করত। রিপোর্টগুলো খতিয়ান পড়ে, তাই খাতের
             * পাতা ৮০,০০০ দেখাত আর ট্রায়াল ব্যালেন্স ৩০,০০০ — এক
             * সংখ্যার দুই উৎস, দুই উত্তর। ২৯ আগস্ট ২০২৬-এ HP ধরেছে।
             */
            $this->openings()->forAccount($account);

            return $account;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Account $account, array $data): Account
    {
        return DB::transaction(function () use ($account, $data) {
            // ফাঁকা মানে "বদলাবেন না" — ঘরটা আর `required` নয়, তাই
            // ফাঁকা কোড এখন সত্যিই আসতে পারে
            if (trim((string) ($data['code'] ?? '')) !== ''
                && trim((string) $data['code']) !== $account->code) {
                $this->assertNotSystem($account, 'code');
                $this->assertCodeIsFree(trim((string) $data['code']), $account->id);
            }

            $parent = $this->resolveParent($data['parent_id'] ?? $account->parent_id, $account);

            if (array_key_exists('type', $data) && $data['type'] !== $account->type) {
                $this->assertNotSystem($account, 'type');
                $this->assertTypeCanChange($account);
            }

            $type = $this->resolveType($data + ['type' => $account->type], $parent);

            /*
             * ⛔ প্রকৃতি (Dr/Cr) বদলায় না সিস্টেমের খাতে, বা যে খাতে (বা নিচে) লেনদেন আছে — Accounts লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬
             * ([[AnAccountsNatureStaysOnceItHasEntriesTest]])। ⓘ জের প্রকৃতি ধরে চিহ্ন পায় ([[Account::balanceOn()]]): ব্যাংকের খাত Cr করে দিলে
             * তার জের ঋণাত্মক দেখাত, আর ব্যাংক-মিলকরণের "আমাদের খাতা" উল্টো চিহ্নে আর কখনো মিলত না।
             */
            if (array_key_exists('nature', $data) && filled($data['nature']) && $data['nature'] !== $account->nature) {
                $this->assertNotSystem($account, 'nature');

                if (\App\Models\LedgerEntry::query()->whereIn('account_id', $account->selfAndDescendants()->pluck('id'))->exists()) {
                    throw ValidationException::withMessages([
                        'nature' => __('accounts::validation.has_entries_cannot_renature'),
                    ]);
                }
            }

            /*
             * ⛔ বাবা বদলে ধরন বদলালেও একই নিষেধ — অডিট ম২০, ১০ অক্টোবর ২০২৬ ([[AnInactiveAccountTakesNoNewMoneyTest]])। ⓘ উপরের পাহারা
             * কেবল সরাসরি পাঠানো `type` দেখত, অথচ ধরন আসে বাবার থেকে ([[resolveType()]]): লেনদেনসহ খরচের খাত সম্পদের নিচে সরালে
             * সে চুপচাপ সম্পদ হয়ে যেত, আর আগের সব খরচ লাভ-ক্ষতি থেকে স্থিতিপত্রে সরে যেত।
             */
            if ($type !== $account->type) {
                $this->assertNotSystem($account, 'parent_id');
                $this->assertTypeCanChange($account);
            }

            /*
             * ⛔ টাকার খাত টাকা-নয় হয় না, টাকা-নয় খাত টাকার হয় না — লেনদেন থাকলে (Accounts লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬;
             * [[AMoneyAccountStaysMoneyOnceItHasEntriesTest]])। ⓘ টাকার ধরন আসে বাবা থেকে: নগদের খাত সাধারণ সম্পদের নিচে সরালে "হাতের
             * নগদ শূন্যের নিচে নয়" আর "টাকার খাতে পক্ষ নয়" পাহারা চুপচাপ উঠে যেত; উল্টোটায় পক্ষসহ পুরনো সারির খাত রক্ষকহীন নগদ
             * হত। ব্যাংক ↔ মোবাইল-ব্যাংকিং আগের মতোই চলে ([[cascadeMoneyKind()]])।
             */
            $code = trim((string) ($data['code'] ?? '')) !== '' ? trim((string) $data['code']) : $account->code;
            $newKind = $this->moneyKindFor($code, $parent);

            // ⛔ অন্য খাত মান ছকের কোডে সরে আসে না; ছকের কোডের খাত তার ধরন বা টাকার ধরন হারায় না ([[assertCodeNotKeptForTheChart()]])
            if ($code !== $account->code) {
                $this->assertCodeNotKeptForTheChart($code);
            } elseif (StandardChart::isStandardCode($code)
                && ($type !== $account->type || ($newKind === null) !== ($account->money_kind === null))
                && ! StandardChart::meaningFits($code, $type, $newKind !== null)) {
                throw ValidationException::withMessages([
                    'parent_id' => __('accounts::validation.code_kept_for_chart', ['code' => $code]),
                ]);
            }

            if (($account->money_kind === null) !== ($newKind === null)
                && \App\Models\LedgerEntry::query()->whereIn('account_id', $account->selfAndDescendants()->pluck('id'))->exists()) {
                throw ValidationException::withMessages([
                    'parent_id' => __('accounts::validation.money_kind_cannot_flip'),
                ]);
            }

            /*
             * গ্রুপ ↔ সাধারণ বদলানোর দুইটা নিষেধ।
             *
             * এন্ট্রি আছে এমন খাত গ্রুপ বানানো যায় না: গ্রুপে সরাসরি এন্ট্রি
             * থাকতে পারে না, আর আগের এন্ট্রিগুলো তখন কোথাও গোনা হত না —
             * ট্রায়াল ব্যালেন্স নীরবে কম দেখাত।
             *
             * সন্তান আছে এমন গ্রুপ সাধারণ বানানো যায় না: তখন সন্তানরা
             * এমন এক বাবার নিচে থাকত যাতে নিজেরও টাকা বসে, আর মাথার
             * যোগফল আর সন্তানদের যোগফল আলাদা হত।
             */
            $wantsGroup = (bool) ($data['is_group'] ?? $account->is_group);

            if ($wantsGroup && ! $account->is_group && $account->hasEntries()) {
                throw ValidationException::withMessages([
                    'is_group' => __('accounts::validation.has_entries_cannot_group'),
                ]);
            }

            if (! $wantsGroup && $account->is_group && $account->children()->exists()) {
                throw ValidationException::withMessages([
                    'is_group' => __('accounts::validation.has_children_must_stay_group'),
                ]);
            }

            // খোলা ব্যালেন্স সম্পাদনায় বদলায় না — গ্রাহকের ক্ষেত্রেও একই
            // নিয়ম, একই কারণে: লেজার আর এই সংখ্যা দুই রকম বললে কোনটা
            // সত্যি তা বলার উপায় থাকে না। বদলাতে জাবেদা ভাউচার।
            unset($data['opening_balance'], $data['opening_date'], $data['is_system']);

            /*
             * ⛔ পক্ষ রাখে কি না — কেবল মালিক বদলান (অডিট হিসাব ⚠️১২; সমন্বয়কের সিদ্ধান্ত, ৭ অক্টোবর ২০২৬)। ⓘ ধর্মটা ঠিক করে কোন
             * খাতে পক্ষের নাম বসতে পারে, আর বকেয়া কোথায় জমে; ভুল টিকে পাওনার খাত পক্ষ হারালে প্রথম বিলই আটকাত। কেবল নতুন
             * সারিতে খাটে — পুরনো সারি অক্ষত।
             */
            if (array_key_exists('party_types', $data)) {
                $wanted = array_values(array_unique(array_map('strval', (array) ($data['party_types'] ?? []))));
                sort($wanted);

                // ⛔ টাকার খাত কোনো পক্ষ রাখে না — লাইভের রাতের যাচাই, ১৩ অক্টোবর ২০২৬ ([[NoPartySitsOnAMoneyAccountTest]])
                if ($wanted !== [] && $account->money_kind !== null) {
                    throw ValidationException::withMessages([
                        'party_types' => __('accounts::validation.money_holds_no_party'),
                    ]);
                }

                if ($wanted !== ($account->party_types ?? [])
                    && ! (bool) auth()->user()?->roles->contains('name', PermissionSyncer::SUPER_ADMIN_ROLE)) {
                    throw ValidationException::withMessages([
                        'party_types' => __('accounts::validation.party_types_owner_only'),
                    ]);
                }

                $data['party_types'] = $wanted === [] ? null : $wanted;
            }

            $code = trim((string) ($data['code'] ?? '')) !== ''
                ? trim((string) $data['code'])
                : $account->code;

            $account->update([
                ...$data,
                'code' => $code,
                'type' => $type,
                'nature' => $data['nature'] ?? $account->nature,
                'is_group' => $wantsGroup,
                /*
                 * ⚠️ `$parent`, `$account->parent` নয়।
                 *
                 * সম্পর্কটা **পুরনো** বাবাকে ধরে রাখে — `parent_id` এই
                 * একই `update()`-এ বদলাচ্ছে, আর Eloquent সম্পর্কটা আগেই
                 * লোড করে রেখেছে। প্রথমে ওটাই লিখেছিলাম, আর ফল: "Bank"
                 * থেকে "MFS"-এ সরানো শাখা `bank` লেখা নিয়েই বসে থাকত।
                 * ⓘ পরীক্ষাটা ধরেছে, পড়া ধরেনি।
                 */
                'money_kind' => $this->moneyKindFor($code, $parent),
            ]);

            // ধরন বদলালে নিচের সবারও বদলায় — সন্তান বাবার চেয়ে অন্য ধরনের
            // হতে পারে না, নাহলে একটা সম্পদের নিচে একটা খরচ ঝুলত।
            if ($account->wasChanged('type')) {
                $this->cascadeType($account);
            }

            /*
             * খাতটা সরালে নিচের সবার টাকার ধরনও সরে।
             *
             * ⚠️ এটা না থাকলে "Bank" মাথার নিচ থেকে একটা শাখা "MFS"-এ
             * সরালে শাখাটা `bank` লেখা নিয়েই বসে থাকত — আর তারপর
             * বিকাশের টাকা ব্যাংক বইয়ে দেখাত, ব্যাংক মিলকরণে একটা
             * চিরস্থায়ী অমিল হয়ে।
             */
            if ($account->wasChanged('money_kind')) {
                $this->cascadeMoneyKind($account);
            }

            return $account->fresh();
        });
    }

    /**
     * নিষ্ক্রিয় করা — মোছা নয় (নিয়ম ৫)।
     *
     * এন্ট্রি থাকা খাত মুছলে ওই এন্ট্রিগুলো কোন খাতের তা বলার উপায় থাকত না,
     * আর ট্রায়াল ব্যালেন্সে "অজানা খাত" নামের একটা সারি জন্মাত।
     */
    public function deactivate(Account $account): Account
    {
        $this->assertNotSystem($account, 'is_active');

        return DB::transaction(function () use ($account) {
            // নিচের সবগুলোও — একটা সক্রিয় সন্তান নিষ্ক্রিয় বাবার নিচে
            // ঝুললে ড্রপডাউনে সেটা দেখা যেত কিন্তু গাছে খুঁজে পাওয়া যেত না।
            $this->setActive($account->selfAndDescendants(), false);

            return $account->fresh();
        });
    }

    public function activate(Account $account): Account
    {
        return DB::transaction(function () use ($account) {
            // উপরের দিকে — নিষ্ক্রিয় বাবার নিচে সক্রিয় সন্তান রাখা যায় না
            $this->setActive($account->ancestors()->push($account), true);

            return $account->fresh();
        });
    }

    /**
     * সক্রিয়/নিষ্ক্রিয় লেখা — প্রতিটা সারিতে সত্যিই।
     *
     * refresh() দরকার, কারণ save() শুধু বদলানো ঘরগুলো লেখে। ডাকার
     * জায়গায় ধরে রাখা পুরনো একটা ইনস্ট্যান্সে is_active ইতিমধ্যেই কাঙ্ক্ষিত
     * মান হলে Eloquent কোনো UPDATE পাঠাত না, অথচ ডাটাবেজে উল্টোটা থাকত।
     *
     * ঠিক এটাই ঘটেছিল: বাবাকে নিষ্ক্রিয় করার পর সন্তানকে সক্রিয় করতে গেলে
     * সন্তানের মেমোরির কপিতে is_active এখনো true, তাই কিছুই লেখা হত না
     * আর সন্তানটা নিষ্ক্রিয়ই থেকে যেত — নীরবে।
     *
     * একটা whereIn আপডেটে সমস্যাটা মিটত, কিন্তু তখন মডেল ইভেন্ট চলত না,
     * আর অডিট (নিয়ম ২) ওই ইভেন্টের উপরেই দাঁড়াবে।
     *
     * @param  Collection<int, Account>|\Illuminate\Database\Eloquent\Collection<int, Account>  $nodes
     */
    private function setActive(iterable $nodes, bool $active): void
    {
        foreach ($nodes as $node) {
            $node->refresh()->forceFill(['is_active' => $active])->save();
        }
    }

    /**
     * প্রমিত ছক বসানোর সময় খাতটাকে সিস্টেমের বলে চিহ্নিত করা।
     *
     * আলাদা পদ্ধতি, create()-এর প্যারামিটার নয়: স্ক্রিন বা ইমপোর্ট থেকে
     * কেউ যেন নিজের খাতকে সিস্টেমের বলে দাবি করতে না পারে।
     */
    public function markAsSystem(Account $account): Account
    {
        $account->forceFill(['is_system' => true])->save();

        return $account;
    }

    private function resolveParent(mixed $parentId, ?Account $moving = null): ?Account
    {
        if (blank($parentId)) {
            return null;
        }

        $parent = Account::query()->find($parentId);

        if ($parent === null) {
            throw ValidationException::withMessages([
                'parent_id' => __('accounts::validation.parent_not_found'),
            ]);
        }

        if (! $parent->is_group) {
            throw ValidationException::withMessages([
                'parent_id' => __('accounts::validation.parent_must_be_group'),
            ]);
        }

        if ($moving !== null) {
            // নিজের নিচে নিজেকে বসানো — গাছটা চক্র হয়ে যেত, আর তখন
            // ব্যালেন্স গুনতে গিয়ে অসীম লুপ।
            $descendantIds = $moving->selfAndDescendants()->pluck('id')->all();

            if (in_array($parent->id, $descendantIds, true)) {
                throw ValidationException::withMessages([
                    'parent_id' => __('accounts::validation.parent_cannot_be_own_descendant'),
                ]);
            }
        }

        return $parent;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveType(array $data, ?Account $parent): string
    {
        // বাবা থাকলে বাবার ধরনই চলে — একটা সম্পদের নিচে খরচ থাকতে পারে না
        if ($parent !== null) {
            return $parent->type;
        }

        $type = $data['type'] ?? null;

        if (! in_array($type, Account::TYPES, true)) {
            throw ValidationException::withMessages([
                'type' => __('accounts::validation.unknown_type'),
            ]);
        }

        return $type;
    }

    /**
     * এই খাতটা কোন ধরনের টাকা ধরে — নগদ, ব্যাংক, MFS, নাকি টাকাই নয়।
     *
     * ── কেন প্রশ্নটা কাউকে জিজ্ঞেস করা হয় না ──────────────────────────
     * আগে ফর্মে দুইটা টিক ছিল, "নগদ খাত" আর "ব্যাংক বা MFS খাত"। ⛔ তার
     * তিনটা ফল হয়েছিল:
     *
     *   ১. প্রমিত ছকের একটা সারিও টিক দুইটা পাঠাত না, তাই নতুন
     *      কোম্পানিতে প্রতিটা খাত "টাকার খাত নয়" হয়ে বসত — অথচ ছকে
     *      ১১০১, ১১০২, ১১০৫ তিনটা মা পরিষ্কার আলাদা ছিল।
     *   ২. ফলে Finance-এর পর্দাগুলো পতাকা ছেড়ে গাছ ধরতে শুরু করে
     *      ([[StandardChart::MONEY_PARENTS]]), আর Accounts-এর পাহারা
     *      পতাকাই ধরে থাকে — **এক প্রশ্নের দুইটা উত্তর**।
     *   ৩. ব্যাংক আর MFS একই টিকে বসত, তাই "ব্যাংকে কত আছে" সংখ্যাটায়
     *      বিকাশের টাকা মিশে থাকত।
     *
     * ⭐ কাঠামোটা আগে থেকেই সঠিক উত্তরটা জানত। তাই প্রশ্নটা তুলে দেওয়া
     * হলো, আর উত্তরটা যেখানে ছিল সেখান থেকেই নেওয়া হয়: বাবার খাত।
     *
     * ⓘ তিনটা মা নিজেরা কোড দিয়ে চেনা হয়, কারণ তাদের বাবা (১১০০ চলতি
     * সম্পদ) টাকার খাত নয় — শিকড়টা কোথাও না কোথাও নাম ধরে বসাতেই হয়।
     * ওগুলো [[StandardChart::SYSTEM_CODES]]-এ, তাই কোড বদলানো যায় না।
     */
    private function moneyKindFor(string $code, ?Account $parent): ?string
    {
        return match ($code) {
            StandardChart::CASH_IN_HAND => Account::CASH,
            StandardChart::BANK => Account::BANK,
            StandardChart::MOBILE_MONEY => Account::MFS,
            default => $parent?->money_kind,
        };
    }

    /**
     * ⛔ নগদ খাতে কে ধরবেন, সেটা লেখা থাকতেই হবে।
     *
     * ── মালিকের প্রশ্ন ও সংশোধন, ১৩ সেপ্টেম্বর ২০২৬ ───────────────────
     * প্রথম প্রশ্ন: *"এই অ্যাকাউন্টে নিয়ন্ত্রক কে? সেটাই নাই।"*
     *
     * ⛔ প্রথম সারাইটা ভুল ছিল: ছক থেকে নগদ খাত বানানোই বন্ধ করা
     * হয়েছিল, আর সবাইকে টিলের পর্দায় পাঠানো হচ্ছিল। মালিক সাথে সাথে
     * ধরিয়ে দিলেন:
     *
     *     "টিল তো POS-এর জন্য। অফিসে অ্যাকাউন্টসের ক্যাশ কীভাবে হবে?
     *      কাউন্টার আর ক্যাশ অ্যাকাউন্ট এক না — যদিও দুইটাই ক্যাশের
     *      নিচে।"
     *
     * ⭐ কথাটা ঠিক। একটা কাউন্টার (টিল) আর অফিসের সিন্দুক দুইটা আলাদা
     * জিনিস, আর দ্বিতীয়টাকে কাউন্টার বানাতে বাধ্য করা মানে ব্যবসার
     * গড়নটাই বদলে দেওয়া।
     *
     * ⭐ তাই নিয়মটা **"টিল হতে হবে"** নয়, নিয়মটা **"কার হাতে সেটা
     * লেখা থাকতে হবে"**। টিল একটা উত্তর, অফিসের সিন্দুক আরেকটা — আর
     * দুইটাই এখন একই প্রশ্নের উত্তর দেয়।
     *
     * ⓘ দল ছাড় পায়: একটা দল কেবল শিরোনাম, সেখানে টাকা বসে না।
     *
     * @param  array<string, mixed>  $data
     */
    private function assertCashHasAKeeper(array $data, string $code, ?Account $parent, bool $isGroup): void
    {
        if ($isGroup || $this->moneyKindFor($code, $parent) !== Account::CASH) {
            return;
        }

        if ((int) ($data['held_by'] ?? 0) > 0) {
            return;
        }

        throw ValidationException::withMessages([
            'held_by' => __('accounts::validation.cash_needs_a_keeper'),
        ]);
    }

    private function cascadeMoneyKind(Account $account): void
    {
        foreach ($account->children as $child) {
            // forceFill — কোডে বসা ধরন, তাই fillable-এর ছাঁকনি এখানে
            // অর্থহীন; আর মায়ের কোডে বসা সন্তান নিজের কোডই রাখে
            $child->forceFill([
                'money_kind' => $this->moneyKindFor($child->code, $account),
            ])->save();

            $this->cascadeMoneyKind($child);
        }
    }

    private function cascadeType(Account $account): void
    {
        foreach ($account->children as $child) {
            $child->forceFill([
                'type' => $account->type,
                'nature' => Account::defaultNatureFor($account->type),
            ])->save();

            $this->cascadeType($child);
        }
    }

    private function assertTypeCanChange(Account $account): void
    {
        /*
         * ⛔ নিজে আর নিচের সব — Accounts লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬ ([[MovingAGroupDoesNotRetypeItsEntriesTest]])। ⓘ দলের নিজের
         * কোনো সারি থাকে না, তাই আগে "লেনদেন নেই" বলে পার হত; তারপর [[cascadeType()]] নিচের লেনদেনসহ খাতগুলোর ধরন বদলাত —
         * "অফিস খরচ" দল চলতি সম্পদের নিচে সরালে গোটা বছরের ভাড়া লাভ-ক্ষতি ছেড়ে স্থিতিপত্রে উঠত।
         */
        $hasEntries = \App\Models\LedgerEntry::query()
            ->whereIn('account_id', $account->selfAndDescendants()->pluck('id'))
            ->exists();

        if ($hasEntries) {
            throw ValidationException::withMessages([
                'type' => __('accounts::validation.has_entries_cannot_retype'),
            ]);
        }
    }

    private function assertNotSystem(Account $account, string $field): void
    {
        if ($account->is_system) {
            throw ValidationException::withMessages([
                $field => __('accounts::validation.system_account_locked', ['name' => $account->name()]),
            ]);
        }
    }

    private function assertCodeIsFree(string $code, ?int $exceptId = null): void
    {
        $taken = Account::query()
            ->where('code', $code)
            ->when($exceptId, fn ($q, $id) => $q->whereKeyNot($id))
            // মুছে ফেলা খাতের কোডও ধরা হয়: soft delete মানে সারিটা আছে,
            // আর unique ইনডেক্সও সেটা দেখে — না দেখলে সেভ করার সময়
            // ডাটাবেজ ব্যতিক্রম দিত, ব্যবহারকারী বুঝত না কী হয়েছে।
            ->withTrashed()
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'code' => __('accounts::validation.code_taken', ['code' => $code]),
            ]);
        }
    }

    /**
     * ইমপোর্টে বসানোর আগে যাচাই — কিছু সেভ না করে।
     *
     * "check()-এ সবুজ, import()-এ ব্যর্থ" ফাঁদ এড়াতে create()-এর
     * পূর্বশর্তগুলোই এখানে চালানো হয় — অভিভাবক, ধরন, কোডের অনন্যতা —
     * সেভ ছাড়া। নিয়মটা এক জায়গায় থাকে, তাই ইমপোর্ট আর হাতে-বসানো খাত
     * কোনোদিন আলাদা নিয়মে চলে না (CustomerService::assertImportable-এর মতো)।
     *
     * @param  array<string, mixed>  $data
     */
    public function assertImportable(array $data): void
    {
        $parent = $this->resolveParent($data['parent_id'] ?? null);

        $this->resolveType($data, $parent);

        $code = trim((string) ($data['code'] ?? ''));

        if ($code !== '') {
            $this->assertCodeIsFree($code);
            $this->assertCodeNotKeptForTheChart($code);
        }
    }

    /**
     * ⛔ মান ছকের কোড কেবল ছকের নিজের খাতের — পর্দা, ইমপোর্ট বা কোড বদলে অন্য কোনো খাত সেটা নেয় না (fe-র P2, ২৩ অক্টোবর ২০২৬)।
     *
     * ⓘ লাইভে UB-তে ১১৩৫ আর ১১৫১ ছক আসার আগে খালি ছিল, তাই নতুন ব্যাংক সেখানে বসেছিল ("Depot Bank A/C", "Star Line Accounts");
     * পরে [[StandardChart::install()]] থাকা কোড এড়িয়ে গেল, আর কোড ধরে খোঁজা প্রতিটা পথ ব্যাংকটাই পেত। ⛔ ধরন মিললেও নয়:
     * ১১৩৫-এ "অফিসের জামানত" নামে সম্পদও অগ্রিম আয়কর নয়। কোড না লিখলে [[CodeSuggester]] নিজেই এড়ায়।
     */
    private function assertCodeNotKeptForTheChart(string $code): void
    {
        if (! StandardChart::isStandardCode($code)) {
            return;
        }

        throw ValidationException::withMessages([
            'code' => __('accounts::validation.code_kept_for_chart', ['code' => $code]),
        ]);
    }

    /** কোম্পানির প্রসঙ্গ আছে কি না — ছক বসানোর আগে দেখা হয়। */
    public function assertCompanyContext(): void
    {
        if (CompanyContext::id() === null) {
            throw new \RuntimeException('No company in context. Chart of accounts is per company.');
        }
    }
}
