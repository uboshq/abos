<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Http\Requests;

use App\Core\Contracts\KnowsWhereAPersonsMoneyBelongs;
use App\Core\Contracts\TurnsATypedNameIntoAParty;
use App\Core\Services\DataScope;
use App\Core\Services\PartyRegistry;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PhoneInput;
use App\Core\Support\Settlement;
use App\Models\UserDataScope;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\MoneyCategory;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\AccountsFacts;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherAllocations;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * ভাউচারের ইনপুট যাচাই — অলঙ্ঘনীয় শর্ত ৪।
 *
 * দুই আকারের ফর্ম এক ক্লাসে: সহজ ফর্মে (আদায়, পরিশোধ, খরচ, কন্ট্রা)
 * দুইটা খাত ও একটা অঙ্ক; জাবেদায় যত খুশি সারি। আলাদা দুইটা ক্লাস করলে
 * তারিখ, বিবরণ ও চেকের নিয়মগুলো দুইবার লিখতে হত।
 */
class VoucherRequest extends FormRequest
{
    /*
     * ⭐ পরিশোধে "মোট টাকা" — নকশার ঘর (চুক্তি: পরিশোধে-মোট-টাকা-চুক্তি-২৫-অক্টোবর.md; fe-র সিদ্ধান্ত ক, ২৫ অক্টোবর ২০২৬)।
     * `gross_amount` এলে সেটাই পক্ষের খাতা যতটা কমে; নিট = মোট − AIT − VDS সার্ভার গোনে আর `amount`-এ বসায়, তাই খাতার পথ
     * ([[WithheldTax::onPayment()]], চার্জ মোটের বাইরে — ২৮ সেপ্টেম্বরের সিদ্ধান্ত) একটুও বদলায় না। ⓘ `gross_amount` না এলে
     * পুরনো নিয়ম: `amount` = নিট (পুরনো ফোন, ভাঙে না)।
     */
    private bool $grossPath = false;

    private bool $netAlsoSent = false;

    public function authorize(): bool
    {
        return true;
    }

    public function isJournal(): bool
    {
        return $this->input('type') === Voucher::JOURNAL;
    }

    /**
     * পর্দার একটামাত্র "পক্ষ" ঘরটাকে ধরন ও নামে ভাগ করা।
     *
     * ── কেন পর্দায় একটা ঘর, অথচ খতিয়ানে দুইটা কলাম ────────────────
     * দুইটা আলাদা ঘর দিলে একটা ভরে অন্যটা খালি রাখা যেত, আর খতিয়ানে
     * একটা আধা-পক্ষ বসত — যাকে বকেয়ার রিপোর্ট কোনোদিন খুঁজে পেত না।
     * একটা তালিকা থেকে বাছলে ওই ভুলটা করাই যায় না।
     *
     * ── কেন এখানে, কন্ট্রোলারে নয় ──────────────────────────────────
     * কন্ট্রোলার জাবেদার সারিগুলো কাঁচা ইনপুট থেকে নেয়। এখানে ভাগ
     * করলে যাচাই ও সংরক্ষণ **দুইটাই** একই ভাগ করা মান দেখে, তাই
     * মাঝখানে ফাঁক থাকে না।
     */
    protected function prepareForValidation(): void
    {
        // ⭐ টাকার ঘর লাখ-কমায় ("45,000.00", নকশার মতো; fe, ২৩ অক্টোবর ২০২৬) — কমা ছেঁটে পড়া, টাকা দেওয়ার পর্দার একই নিয়মে ([[PaymentRequest]])
        foreach (['amount', 'charge_amount', 'gross_amount', 'ait_amount', 'vds_amount'] as $field) {
            $value = $this->input($field);

            if (is_string($value) && str_contains($value, ',')) {
                $this->merge([$field => str_replace(',', '', trim($value))]);
            }
        }

        /*
         * ⭐ সারির অঙ্কেও কমা — জাবেদার নতুন পর্দা ঘর ছাড়লে কমা বসায় (মালিক "ok", ২ ডিসেম্বর ২০২৬)। পর্দা পাঠানোর আগে কমা তোলে,
         * ⛔ তবু কমাসহ পৌঁছালে খাতার গোনা (bcmath) ভেঙে ৫০০ দিত — demo-তে ধরা; তাই এখানেও ছাঁটা।
         */
        $lines = $this->input('lines');

        if (is_array($lines)) {
            foreach ($lines as $at => $line) {
                foreach (['debit', 'credit'] as $side) {
                    if (is_array($line) && is_string($line[$side] ?? null) && str_contains($line[$side], ',')) {
                        $lines[$at][$side] = str_replace(',', '', trim($line[$side]));
                    }
                }
            }
            $this->merge(['lines' => $lines]);
        }

        /*
         * ⭐ কম-বেশি — `difference[kind]` (discount|rounding) আর `difference[amount]` (দফা ৪; cb-ma-5; আদায়ের একই আকার)। ⓘ মাথার দুই ঘরে
         * নামানো, লাখ-কমা ছেঁটে; ঋণাত্মক লিখলে আকারটাই ধরা (ফোনের আদায়ের একই নিয়ম — চিহ্ন দিক বোঝায় না, ধরন বোঝায়)।
         */
        $difference = $this->input('difference');
        if (is_array($difference)) {
            $amount = str_replace([',', '-'], '', trim((string) ($difference['amount'] ?? '')));
            $this->merge([
                'difference_kind' => ($difference['kind'] ?? '') === '' ? null : $difference['kind'],
                'difference_amount' => $amount === '' ? null : $amount,
            ]);
        }

        if ($this->input('type') === Voucher::PAYMENT && $this->exists('gross_amount')) {
            $this->grossPath = true;
            $this->netAlsoSent = filled($this->input('amount'));

            if (! $this->netAlsoSent) {
                $net = $this->netOfGross();

                if ($net !== null && bccomp($net, '0', 4) > 0) {
                    $this->merge(['amount' => $net]);
                }
            }
        }

        /*
         * ⛔ নগদ জমার স্লিপই ব্যাংকের রেফারেন্স — cb, ২৩ অক্টোবর ২০২৬ (চূড়ান্ত ছবি নিতে গিয়ে ধরা)। ⓘ পদ্ধতির বাক্সে নগদ জমা কেবল
         * স্লিপ নম্বর চায়, অথচ ব্যাংকের খাতে পোস্ট লেনদেন নম্বর (`instrument_no`) চায় ([[VoucherService::bankReferenceAccount()]]) —
         * তাই নগদ জমার রসিদ কখনো পোস্টই হত না। ⭐ নম্বর না থাকলে স্লিপটাই নম্বর: একই খাতে একই স্লিপ দুইবার ওঠে না (ইনডেক্স আর
         * চলতি উত্তর দুটোই), আর স্লিপের নিজের কলামেও থাকে।
         */
        if ($this->input('instrument') === 'deposit' && trim(PhoneInput::posted($this, 'instrument_no', '')) === '' && filled($this->input('deposit_slip_no'))) {
            $this->merge(['instrument_no' => trim(PhoneInput::posted($this, 'deposit_slip_no'))]);
        }

        /*
         * হেডারের পক্ষ — সহজ ফর্মের `party` ঘরটা।
         *
         * ⓘ সারির পক্ষ নিচে ভাঙা হয়, একই `type:id` নিয়মে। হেডারেরটা
         * এখানে, কারণ সহজ ফর্ম সারি পাঠায় না — সে দুইটা খাত ও একটা
         * অঙ্ক পাঠায়, আর সারি দুইটা [[VoucherService::twoLineEntry]]
         * বানিয়ে দেয়।
         *
         * ⭐ হেডারে বসালেই যথেষ্ট: [[VoucherService]] সারিতে পক্ষ না
         * পেলে **হেডার থেকে নেয়** — তাই খতিয়ানের দুইটা সারিতেই
         * পক্ষটা পৌঁছায়, আর পক্ষের খতিয়ান ভরে ওঠে।
         */
        /*
         * ⭐ নোটের হিসাব — খালি ঘরগুলো ছেঁটে ফেলা, ১৮ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ পর্দায় দশটা ঘর (১০০০ … ১), আর মানুষ সাধারণত দুই-তিনটা ভরেন।
         * ⛔ না ছাঁটলে বাকি সাতটা `''` হয়ে JSON-এ বসত, আর খতিয়ানে
         * `{"1000":null,"500":null,…}` জমত — *"নোট গোনা হয়নি"* আর
         * *"নোট গুনে শূন্য পাওয়া গেছে"* তখন আর আলাদা করা যেত না।
         *
         * ⚠️ একটাও না ভরলে ঘরটা `null` থাকে, খালি অ্যারে `[]` নয়:
         * খালি অ্যারেও একটা JSON, আর ওটা *"গোনা হয়েছে"* বলে দাবি করত।
         */
        $counts = $this->input('note_counts');

        if (is_array($counts)) {
            $counts = array_filter(
                $counts,
                static fn ($v) => $v !== null && $v !== '' && (int) $v > 0,
            );

            $this->merge(['note_counts' => $counts === [] ? null : $counts]);
        }

        $picked = trim(PhoneInput::posted($this, 'party', ''));

        if ($picked !== '' && str_contains($picked, ':')) {
            [$partyType, $partyId] = explode(':', $picked, 2);

            $this->merge([
                'party_type' => trim($partyType),
                'party_id' => (int) $partyId,
            ]);
        }

        /*
         * ⭐ তালিকায় না থাকা পক্ষ — হাতে লেখা নাম, ১৮ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ মালিকের নির্দেশ ───────────────────────────────────────
         * *"ডিপোজিটরের নাম / প্রাপকের নাম হাতে লিখতে পারতে হবে।"*
         * ⚠️ এতদিন ঘরটা কেবল ড্রপডাউন ছিল, তাই কাউন্টারে একজন অচেনা
         * লোক টাকা দিয়ে গেলে রসিদই কাটা যেত না।
         *
         * ── ⭐ কেন এখানে, যাচাইয়ের আগে ──────────────────────────────
         * সারিটা এখানেই বসে যায়, তাই নিচের নিয়মগুলোর কাছে `party_id`
         * একটা **আসল আইডি** হয়ে পৌঁছায়। ⛔ তাই ভ্যালিডেশন শিথিল
         * করতে হয়নি — হাতে লেখা নাম আর কড়া নিয়ম দুইটাই একসাথে।
         *
         * ⓘ নামটা বসে `mdm_people`-এ, অর্থাৎ **পরের বার তালিকাতেই**
         * পাওয়া যাবে ([[PersonResolver]])। ⚠️ পঞ্চম একটা "অন্যান্য"
         * ধরন বানালে নামটা কোথাও থাকত না, আর একই মানুষ তিন বানানে
         * তিনজন হয়ে যেতেন।
         */
        $typed = trim(PhoneInput::posted($this, 'party_new', ''));

        /*
         * ⛔ প্রিভিউতে নাম থেকে মানুষ বানানো নয় — "খাতায় যা যাবে" কিছুই লেখে না ([[VoucherController::simulate()]]); নাহলে নাম
         * টাইপ করার সময় প্রতিটা থামায় একজন করে নতুন মানুষ বসত। ⓘ তখন পক্ষ ফাঁকা থাকে, যাচাই আটকায়, আর প্রিভিউ চুপ।
         */
        if ($typed !== '' && (int) $this->input('party_id', 0) <= 0 && ! $this->routeIs('accounts.voucher.simulate', 'api.accounts.voucher.preview')) {
            /*
             * ⭐ চুক্তিটা জিজ্ঞেস করা হয়, মডিউলটা নয় — ২১ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ আগে সরাসরি `MasterData\Services\PersonResolver` ডাকা হত।
             * ⛔ কিন্তু MasterData নিজেই accounts-এর উপর দাঁড়িয়ে, তাই
             * নির্ভরতাটা ঘোষণা করলে চক্র হত আর রেজিস্ট্রি বুট-টাইমেই
             * থামাত ([[TurnsATypedNameIntoAParty]])।
             *
             * ⓘ কেউ চুক্তিটা না মেটালে উত্তর `null` — হাতে লেখা নামটা
             * সারি হয় না, কিন্তু যাচাই ভাঙে না।
             */
            $parties = app(TurnsATypedNameIntoAParty::class);

            $personId = $parties->fromTypedName($typed, PhoneInput::posted($this, 'party_mobile', ''));

            if ($personId !== null) {
                $this->merge([
                    'party_type' => $parties->partyType(),
                    'party_id' => $personId,
                ]);
            }
        }

        /*
         * ⛔ শ্রেণি আগে, পক্ষ পরে — ১৯ সেপ্টেম্বর ২০২৬, মালিকের ২৫ লাখ থেকে।
         *
         * ── কী ঘটেছিল ───────────────────────────────────────────────────
         * মালিক ব্যাংকে ২৫,০০,০০০ মূলধন ঢোকালেন। ব্যাংক ঠিকই ডেবিট হলো,
         * কিন্তু ক্রেডিট গেল **১১১০ Accounts Receivable**-এ — মূলধনে নয়।
         * ⓘ খাতার মোট সম্পদ দাঁড়াল ৪,৬৪৭ টাকা, অথচ ব্যাংকে ২৫ লাখ।
         *
         * ── ⛔ কেন ─────────────────────────────────────────────────────
         * এখানে আগে লেখা ছিল *"পক্ষ আগে, শ্রেণি পরে… রসিদে পক্ষটাই বেশি
         * নির্দিষ্ট"*। ⚠️ মূলধনের বেলায় ঠিক উল্টো: **কে** দিলেন (মালিক)
         * খাত বলে না — **কী** টাকা (মূলধন) বলে। আর পক্ষ আগে বসায় শ্রেণিটা
         * — ব্যবহারকারীর **স্পষ্ট বাছাই** — `from_account` ভরা দেখে নীরবে
         * ফিরে যেত। মালিক "মূলধন" বেছে থাকলেও সেটা মুছে যেত, কোনো বার্তা
         * ছাড়া।
         *
         * ⭐ এখন স্পষ্ট বাছাই আগে জেতে, পক্ষ কেবল তখনই ভরে যখন আর কিছু
         * বলা নেই — আর তাও কেবল যেখানে পক্ষের ধরন খাতটাকে সত্যিই বলে দেয়
         * ([[fillAccountFromParty()]])।
         */
        $this->fillAccountFromCategory();
        $this->fillAccountFromParty();
        $this->fillFromExpenseLines();

        $lines = (array) $this->input('lines', []);

        if ($lines === []) {
            return;
        }

        foreach ($lines as $index => $line) {
            if (! is_array($line) || ! array_key_exists('party', $line)) {
                continue;
            }

            $picked = trim((string) $line['party']);
            unset($lines[$index]['party']);

            if ($picked === '' || ! str_contains($picked, ':')) {
                continue;
            }

            [$type, $id] = explode(':', $picked, 2);

            $lines[$index]['party_type'] = trim($type);
            $lines[$index]['party_id'] = (int) $id;
        }

        $this->merge(['lines' => $lines]);
    }

    /**
     * শ্রেণি বাছা হয়েছে অথচ খাত খালি — খাতটা শ্রেণি থেকেই বসিয়ে দাও।
     *
     * ── ⭐ কেন এটা সার্ভারে, শুধু ব্রাউজারে নয় ──────────────────────
     * ফর্মে Alpine শ্রেণি বাছলেই খাতের ড্রপডাউনটা ভরে দেয়, তাই
     * স্বাভাবিক পথে এই মেথডের কিছু করার থাকে না।
     *
     * ⛔ কিন্তু ব্রাউজারের ভরাট একটা **সুবিধা**, পাহারা নয়। JS বন্ধ
     * থাকলে, পুরনো ফোনে, বা API থেকে সরাসরি পাঠালে খাতটা খালি আসত আর
     * ব্যবহারকারী দেখতেন *"খাত বাছুন"* — অথচ তিনি শ্রেণি বেছেই দিয়েছেন
     * আর সেটাই খাতের উত্তর। দুই জায়গায় একই নিয়ম নয়; নিয়মটা এখানে,
     * আর ব্রাউজার কেবল আগেভাগে দেখিয়ে দেয়।
     *
     * ⓘ ব্যবহারকারী নিজে খাত বাছলে সেটাই থাকে — শ্রেণি তার উপর দিয়ে
     * যায় না। শ্রেণি **ফাঁকা ঘর ভরে**, বাছাই মোছে না।
     */
    /**
     * ⭐ রসিদ ও পরিশোধে অন্য পাশটা পক্ষ থেকেই আসে — ১৬ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ কেন এটা লাগল ─────────────────────────────────────────────
     * নমুনার রসিদ পর্দায় "কার কাছ থেকে" নামে কোনো ঘর **নেই** — উপরে
     * ডিপোজিটর বাছা হয়েই যায়, আর সেটাই বলে দেয় টাকা কার কাছ থেকে।
     * ⚠️ দুইটা ঘর রাখলে একজন গ্রাহক বাছতেন আর খাত বাছতেন অন্য কারও,
     * আর তখন খতিয়ানে কোনটা বসত তা বলা যেত না।
     *
     * ⛔ কিন্তু খাতার দুই পাশ লাগেই — `from_account_id` ছাড়া দাখিলা
     * অসম্পূর্ণ, আর যাচাই সেটা `required` ধরে। ⓘ তাই ঘরটা পর্দা থেকে
     * সরানোর সাথে সাথেই এই পূরণটা বসাতে হয়েছে, নাহলে **প্রতিটা রসিদ
     * জমা দিতে গিয়ে আটকাত**।
     *
     * ── ⓘ কোন খাত ─────────────────────────────────────────────────
     * গ্রাহক টাকা দিলে তাঁর দেনা কমে, তাই ক্রেডিট যায় **প্রাপ্য
     * হিসাবে** (১১১০)। সরবরাহকারীকে টাকা দিলে আমাদের দেনা কমে, তাই
     * ডেবিট যায় **প্রদেয় হিসাবে** (২১১০)।
     *
     * ⚠️ পক্ষ না বাছলে কিছুই করা হয় না — তখন পুরনো নিয়মেই শ্রেণি
     * থেকে ভরে, আর সেটাও না পেলে যাচাই সৎভাবে আটকায়।
     */
    private function fillAccountFromParty(): void
    {
        $type = PhoneInput::posted($this, 'party_type', '');
        $partyId = (int) $this->input('party_id', 0);

        if ($type === '' || $partyId <= 0) {
            return;
        }

        /*
         * ⭐ পরিশোধে পক্ষের খাত **ডেবিটে** — ২৭ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ আগে নিচের নিয়ম পরিশোধেও `from_account_id`-এ বসাত, আর সেটা ছিল
         * ২১১০ — একটা **গ্রুপ** খাত, উল্টো দিকে। ফল: সরবরাহকারীকে টাকা দিলে
         * দেনা বাড়ার দিকে লেখা হত, আর গ্রুপে দাখিলা বসে না বলে পোস্টই আটকাত।
         * ⓘ পরিশোধে টাকা যায় টাকার খাত থেকে (`from`, পর্দায় বাছা), আর দেনা
         * কমে সরবরাহকারীর পোস্টযোগ্য খাতে (২১১১, `to`)।
         */
        if (PhoneInput::posted($this, 'type') === Voucher::PAYMENT) {
            /*
             * ⭐ গ্রাহককে দেওয়া টাকা (অগ্রিম বা বেশি দেওয়া টাকা ফেরত) তাঁর প্রাপ্যে (১১১০) ডেবিট — আদায়ের উল্টো পথ
             * (মালিক, ২ ডিসেম্বর ২০২৬: *"কাস্টমারকে পেমেন্ট দিতে চাইলে হচ্ছে না"*)। ⛔ আগে কেবল সরবরাহকারীর খাত বসত; পর্দায় পক্ষ
             * উপরে বলে খাতের সারি লুকানো, তাই গ্রাহকের পরিশোধ খালি খাতে এসে ফিরত ([[APaymentToACustomerFindsItsAccountTest]])।
             */
            $code = match ($type) {
                'supplier' => StandardChart::PAYABLE,
                'customer' => StandardChart::RECEIVABLE,
                default => null,
            };

            if ($code !== null && trim(PhoneInput::posted($this, 'to_account_id', '')) === '') {
                $account = Account::query()
                    ->where('company_id', CompanyContext::id())
                    ->where('code', $code)
                    ->value('id');

                if ($account !== null) {
                    $this->merge(['to_account_id' => $account]);
                }
            }

            return;
        }

        if (trim(PhoneInput::posted($this, 'from_account_id', '')) !== '') {
            return;
        }

        /*
         * ⛔ পক্ষের **ধরন** মিললে তবেই — ১৯ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ আগে এখানে কেবল ভাউচারের ধরন দেখা হত: রসিদ মানেই প্রাপ্য,
         * পরিশোধ মানেই প্রদেয় — **পক্ষ যে-ই হোক**। ⛔ ফলে মালিক (`person`)
         * মূলধন দিলেও সেটা গ্রাহকের বাকি আদায় হয়ে ১১১০-এ বসত, আর খাতায়
         * ২৫ লাখের মূলধন "−২৫ লাখ প্রাপ্য" হয়ে দেখা দিল।
         *
         * ⭐ প্রাপ্য কেবল গ্রাহকের — তিনি আমাদের কাছে টাকা ধারেন। প্রদেয়
         * কেবল সরবরাহকারীর — আমরা তাঁর কাছে ধারি। ⓘ বাকি সব জোড়া
         * (মালিক, ঋণদাতা, বাড়িওয়ালা, কর্মী, বা উল্টো দিকে ফেরত) **এক খাত
         * দিয়ে বলা যায় না**: মালিকের টাকা মূলধন, ঋণদাতার টাকা দায়,
         * কর্মীর ফেরত অগ্রিম। ⚠️ তাই ওখানে আন্দাজ নয় — ঘরটা ফাঁকা থাকে,
         * আর যাচাই সৎভাবে বলে "খাতটা বাছুন"। একটা থামা ভুল খাতে চুপচাপ
         * বসার চেয়ে ভালো: প্রথমটা ব্যবহারকারী দেখেন, দ্বিতীয়টা মাস শেষে
         * হিসাবরক্ষক খোঁজেন।
         *
         * ⓘ কাউন্টারের সাধারণ আদায় (গ্রাহক, শ্রেণি ছাড়া) আগের মতোই
         * প্রাপ্য পায় — ঐ পথটা একটুও বদলায়নি।
         */
        $code = match ([PhoneInput::posted($this, 'type'), $type]) {
            [Voucher::RECEIPT, 'customer'] => StandardChart::RECEIVABLE,
            default => null,
        };

        /*
         * ⭐ যিনি আগে মূলধন দিয়েছেন, তাঁর রসিদ মূলধনে — ১৯ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ মালিক: *"capital theke asle eta auto boslei to valo hoy"*। পর্দা
         * নিজেই ঘরটায় 3100 বসায় ([[party-fields]]); এটা তার সার্ভারের জোড়া,
         * যাতে ঘর খালি এলেও (JS বন্ধ, মোবাইল) টাকা AR-এ বা কোথাও না হারায়।
         * ⚠️ কেবল তাঁদের জন্য যাঁদের মূলধনের রেকর্ড আছে — একজন অচেনা ব্যক্তির
         * টাকা আন্দাজে মূলধন বানালে ঠিক সেই ভুলটাই ফিরত যেটা 5e7d508c সারাল।
         */
        if ($code === null && PhoneInput::posted($this, 'type') === Voucher::RECEIPT && $type === 'person') {
            /*
             * ⭐ চুক্তিটা জিজ্ঞেস করা হয়, মডিউলটা নয় — ২১ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ আগে এখানে সরাসরি `Finance\Models\CapitalEntry` ডাকা হত,
             * আর তাতে তীরটা উল্টো ছিল ([[KnowsWhereAPersonsMoneyBelongs]])।
             * ⓘ কেউ চুক্তিটা না মেটালে কোরের "জানি না" বাঁধনটা চলে, আর
             * উত্তর `null` — তখন নিচের সাধারণ নিয়মই খাটে।
             */
            $code = app(KnowsWhereAPersonsMoneyBelongs::class)->accountCodeFor((int) $partyId);
        }

        if ($code === null) {
            return;
        }

        $account = Account::query()
            ->where('company_id', CompanyContext::id())
            ->where('code', $code)
            ->value('id');

        if ($account !== null) {
            $this->merge(['from_account_id' => $account]);
        }
    }

    /**
     * ⭐ খরচের লাইন থাকলে মাথার দুই ঘর লাইন থেকে (খরচের ভাউচার ১০০%, ভাগ C; fe অনুমোদিত §১/§২, ২৪ অক্টোবর ২০২৬)।
     *
     * ⓘ জাবেদা লাইন থেকে বানানো হয় ([[ExpenseLedger]]); তবু মাথার `to_account_id`/`expense_account_id` প্রথম লাইনের খাতে বসে —
     * পুরনো তালিকা, রিপোর্ট আর সাদৃশ্যের পাহারা এক সংস্করণ এখান থেকেই পড়ে (§১)। ⓘ "কর্মী দিলেন" হলে টাকা বেরোয় না: অন্য পাশ
     * 1131 কর্মীর অগ্রিম, পক্ষ কর্মী (fe-র সিদ্ধান্ত ৩); বাকিতে কর্মীর বেলায়ও একই খাত (পক্ষের খাত — 1131 কর্মী নেয়)।
     * ⓘ `amount` = হাতে/খাতে যা যাবে = লাইনের মোট − AIT − VDS — [[WithheldTax]]-এর একই অর্থ ("হাতে দেওয়া")।
     */
    private function fillFromExpenseLines(): void
    {
        $lines = $this->input('expense_lines');
        $type = $this->route('voucher')?->type ?? $this->input('type');

        if ($type !== Voucher::EXPENSE || ! is_array($lines) || $lines === []) {
            return;
        }

        $clean = static fn (mixed $v): string => preg_match('/^\d+(\.\d+)?$/', $s = str_replace(',', '', trim((string) $v))) === 1 ? $s : '0';
        $first = collect($lines)->first(fn ($l) => is_array($l) && filled($l['expense_account_id'] ?? null));
        // ⛔ `filter('is_array')` নয় — কালেকশন মান আর চাবি দুটোই দেয়, আর PHP-র নিজের is_array() দুই মানে ArgumentCountError ছোঁড়ে;
        //   main-এর PHP-তে খরচের simulate আর জমা দুটোই ৫০০ হত (fe, ৩১ অক্টোবর ২০২৬, Mac-এ ধরা)
        $gross = collect($lines)->filter(fn (mixed $l): bool => is_array($l))->reduce(
            fn (string $sum, array $l) => bcadd($sum, bcadd($clean($l['amount'] ?? 0), $clean($l['vat_amount'] ?? 0), 4), 4), '0');
        $net = bcsub(bcsub($gross, $clean($this->input('ait_amount')), 4), $clean($this->input('vds_amount')), 4);

        $merge = ['amount' => $net, 'gross_amount' => $gross];
        if ($first !== null) {
            $merge['to_account_id'] = (int) $first['expense_account_id'];
            $merge['expense_account_id'] = (int) $first['expense_account_id'];
        }

        $employeeSide = $this->input('instrument') === Voucher::BY_EMPLOYEE
            || ($this->input('instrument') === Voucher::ON_CREDIT && $this->input('party_type') === 'employee');
        if ($employeeSide && ($advance = StandardChart::find(StandardChart::EMPLOYEE_ADVANCE)) !== null) {
            $merge['from_account_id'] = (int) $advance->id;
        }

        $this->merge($merge);
    }

    private function fillAccountFromCategory(): void
    {
        if (trim(PhoneInput::posted($this, 'from_account_id', '')) !== '') {
            return;
        }

        /*
         * উপ-শ্রেণি আগে — নির্দিষ্টটাই জেতে।
         *
         * ⓘ [[MoneyCategory::resolvedAccountId()]] নিজেই মায়ের খাতে
         * ফিরে যায়, তাই এখানে দুইটা ধাপ লাগে না — কেবল কোন সারি ধরে
         * জিজ্ঞেস করব সেটা ঠিক করি।
         */
        $id = (int) ($this->input('money_subcategory_id') ?: $this->input('money_category_id'));

        if ($id <= 0) {
            return;
        }

        $account = MoneyCategory::query()->with('parent')->find($id)?->resolvedAccountId();

        if ($account !== null) {
            $this->merge(['from_account_id' => $account]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'type' => ['required', Rule::in(Voucher::TYPES)],
            /*
             * ⭐ এক টাকা, বহু বিল — `bills[i][id]` বিলের public_id, `bills[i][amount]` এই কাগজে কত (cb-ma-4; পরিশোধে-মোট-টাকা-চুক্তি §৩)।
             * ⓘ বিলটা পক্ষের নিজের খোলা বিল কি না, বাকির বেশি কি না আর যোগফল মোটের বেশি কি না — [[after()]]-এ, সেবার একই হিসাবে।
             */
            'bills' => ['nullable', 'array', 'max:200'],
            'bills.*.id' => ['required', 'string', 'max:64'],
            'bills.*.amount' => ['required', 'numeric', 'gt:0'],
            'trx_date' => ['required', 'date', 'before_or_equal:today'],
            /*
             * ⭐ বিবরণ বাধ্যতামূলক, সব ধরনে — কেন টাকা নড়ল, কাগজেই লেখা (ভাউচারের পরিকল্পনা, অংশ ৩খ, ৭ অক্টোবর ২০২৬)।
             * ⓘ সেটিং পর্দার `accounts.require_narration` মেনে (চালু = বাধ্যতামূলক, বন্ধ = ঐচ্ছিক) — পর্দা যা বলে কাজেও তাই
             * (fe, মালিক, ৭ অক্টোবর)। ⚠️ আগে সুইচটা কেউ পড়ত না।
             */
            'narration' => [
                (bool) app(SettingsService::class)->get('accounts.require_narration', true) ? 'required' : 'nullable',
                'string', 'max:500',
            ],

            /*
             * ⛔ শাখাটা এই কোম্পানিরই — ৭ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ আগে `['nullable','integer']` ছিল, অর্থাৎ **যেকোনো
             * সংখ্যা**। ⓘ `BelongsToCompany` কেবল `company_id` বসায়,
             * `branch_id` নয় — তাই পাঠানো মানটা হুবহু বসে যেত।
             *
             * ⛔ ভাউচার মানে **টাকা**। অন্য কোম্পানির শাখার আইডি বসালে
             * সারিটা নিজের কোম্পানিতেই থাকত (পড়া ছাঁকা), কিন্তু ওই
             * শাখার হিসাবে কোনোদিন আসত না — আর শাখার মিলটা প্রতি মাসে
             * ঠিক ওই অঙ্কটা কম দেখাত, কারণ ছাড়াই।
             */
            'branch_id' => ['nullable', 'integer',
                Rule::exists('branches', 'id')->where('company_id', CompanyContext::id()),
                /*
                 * ⛔ আর নিজের নাগালের শাখা — Accounts লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬ ([[AVoucherStaysInTheBranchesYouReachTest]])।
                 * ⓘ শাখা-সীমিত মানুষ অন্য শাখার নামে খরচ বসাতে পারতেন: টাকা ঐ শাখার খাতায়, অথচ তিনি নিজে আর দেখতে পেতেন না।
                 * স্থায়ী সম্পদের পর্দার একই পাহারা ([[FixedAssetController]])।
                 */
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (filled($value) && ! app(DataScope::class)->allows($this->user(), UserDataScope::BRANCH, (int) $value)) {
                        $fail(__('accounts::asset.branch_out_of_reach'));
                    }
                }],

            /*
             * ⓘ ঘর দুইটা নিয়মে আছে যাতে ভুল হলে বার্তা দেখানো যায়।
             * ⛔ নিয়মে না থাকলে `validated()` ওদের ফেলে দিত, আর
             * `@error('party_new')` কোনোদিন কিছু দেখাত না।
             */
            'party_new' => ['nullable', 'string', 'max:120'],
            'party_mobile' => ['nullable', 'string', 'max:32'],

            'party_type' => ['nullable', 'string', 'max:32'],
            'party_id' => ['nullable', 'integer'],

            // ⓘ খরচের নিজের দুই মান (বাকিতে, কর্মী দিলেন) কেবল খরচে — [[after()]]-এ (fe-র সিদ্ধান্ত ১)
            'instrument' => ['nullable', Rule::in([...Voucher::INSTRUMENTS, ...Voucher::EXPENSE_ONLY_INSTRUMENTS])],
            'instrument_no' => ['nullable', 'string', 'max:64'],
            'instrument_date' => ['nullable', 'date'],

            /*
             * ── টাকা চলাচলের ব্লকের ঘরগুলো, ১৫ সেপ্টেম্বর ২০২৬ ─────────
             *
             * ⛔ ঘরগুলো ১৪ তারিখে পর্দায় বসেছিল, কলামও হয়েছিল — কিন্তু
             * **এখানে নিয়ম না থাকায়** সেগুলো `validated()`-এ আসতই না।
             * ⚠️ তাই কন্ট্রোলার ওগুলো কোনোদিন দেখেনি, আর সেভও হয়নি।
             * দুই দিক থেকেই বন্ধ দরজা।
             */
            'carried_by' => ['nullable', 'integer',
                Rule::exists('company_user', 'user_id')->where('company_id', CompanyContext::id())],
            'moved_at' => ['nullable', 'date_format:H:i'],

            /*
             * নোটের গণনা — কোন নোট কয়টা।
             *
             * ⓘ চাবিগুলো [[CashCount::DENOMINATIONS]]-এর ভিতরেই থাকতে
             * হবে: বাইরের চাবি এলে যোগফল আর নোটের হিসাব মিলত না, আর
             * গরমিলটা ধরা পড়ত কেবল ক্যাশ মেলানোর দিন।
             */
            'note_counts' => ['nullable', 'array'],
            'note_counts.*' => ['nullable', 'integer', 'min:0', 'max:100000'],

            'wallet' => ['nullable', 'string', 'max:32'],
            'wallet_medium' => ['nullable', 'string', 'max:32'],
            'counterparty_phone' => ['nullable', 'string', 'max:20'],

            /*
             * ⭐ চার্জটা কে দিয়েছে — মালিকের নির্দেশ, ১৪ সেপ্টেম্বর।
             *
             * ⓘ দুইটাই বৈধ উত্তর, আর দুইটায় খতিয়ান আলাদা হয়: আমরা
             * দিলে চার্জ আমাদের খরচ, প্রেরক দিলে তাঁর খতিয়ানে পুরো মোট।
             */
            'charge_borne_by' => ['nullable', Rule::in(['us', 'them'])],
            'transfer_mode_id' => ['nullable', 'integer',
                Rule::exists('mdm_transfer_modes', 'id')->where('company_id', CompanyContext::id())],

            'from_branch' => ['nullable', 'string', 'max:120'],
            'from_account_name' => ['nullable', 'string', 'max:120'],
            'deposit_slip_no' => ['nullable', 'string', 'max:64'],
            'lands_on' => ['nullable', 'date'],
            // ⭐ মূল্য-তারিখ — নতুন টাকার বাক্স ([[x-money.method]]) এটাই পাঠায়, lands_on-এর জায়গায় (মালিকের ২১ অক্টোবরের রায়, fe; কলাম 2027_03_05)
            'value_date' => ['nullable', 'date'],

            /*
             * ⭐ উল্টো দাখিলার তারিখ — সাময়িক জাবেদা নিজেকে যেদিন উল্টাবে।
             *
             * ⛔ ভাউচারের তারিখের পরে হতেই হবে: আগের তারিখে উল্টালে
             * এন্ট্রিটা বসার আগেই মুছে যেত, আর খাতায় কেবল উল্টোটাই
             * থাকত — অর্থাৎ হিসাবটা উল্টো দিকে ভুল হত।
             */
            'reverse_on' => ['nullable', 'date', 'after:trx_date'],
            // ⭐ মাসশেষের সমন্বয়ের দাগ (৩ঘ) — জাবেদার পর্দার টিক; অন্য ধরনে সেবা দাগ বসায় না
            'is_adjusting' => ['sometimes', 'boolean'],

            /*
             * ── খরচ ভাউচারের নিজের ঘর, ১৫ সেপ্টেম্বর ২০২৬ ─────────────
             * নমুনার চৌদ্দটা ঘরের যেগুলো ভাউচারের সারিতে বসে।
             */
            'cost_centre_id' => ['nullable', 'integer',
                Rule::exists('acc_cost_centers', 'id')->where('company_id', CompanyContext::id())],

            /*
             * ⛔ খাতটা এই কোম্পানির, আর **খরচের** খাত।
             *
             * ⚠️ কেবল `exists` দিলে যে কেউ ব্যাংকের আইডি পাঠিয়ে খরচটা
             * সম্পদের খাতে বসিয়ে দিতে পারত, আর মুনাফা মিথ্যা বেশি
             * দেখাত — কোনো ভুল বার্তা ছাড়াই।
             */
            'expense_account_id' => ['nullable', 'integer',
                Rule::exists('accounts', 'id')
                    ->where('company_id', CompanyContext::id())
                    ->where('type', Account::EXPENSE)
                    ->where('is_group', false)],

            'bill_no' => ['nullable', 'string', 'max:60'],

            /*
             * ⭐ কাকে দেওয়া হলো — ধরন তালিকা থেকে, নাম লেখা।
             *
             * ⛔ ধরনটা **এই কোম্পানির** হতে হবে, আর সরবরাহকারীর
             * দিকের হতে হবে — কেবল `exists` দিলে অন্য কোম্পানির বা
             * গ্রাহকের ধরন পাঠানো যেত, আর খরচটা ভুল দলে গুনা হত।
             */
            'payee_type_id' => ['nullable', 'integer',
                Rule::exists('mdm_party_types', 'id')
                    ->where('company_id', CompanyContext::id())
                    ->whereIn('applies_to', ['supplier', 'both'])
                    ->whereNull('deleted_at')],

            'payee_name' => ['nullable', 'string', 'max:120'],
            'gross_amount' => ['nullable', 'numeric', 'min:0'],
            'ait_amount' => ['nullable', 'numeric', 'min:0'],
            'vds_amount' => ['nullable', 'numeric', 'min:0'],
            // ⭐ কম-বেশি — কেবল রসিদ আর পরিশোধে (দফা ৪; cb-ma-5)
            'difference_kind' => ['nullable', Rule::in(['discount', 'rounding'])],
            'difference_amount' => ['nullable', 'numeric', 'min:0'],

            /*
             * ⭐ কোন চালানের জন্য — এক খরচ, একাধিক চালান।
             *
             * ⓘ মালিকের কথা: *"এক ট্রাকে একাধিক চালান এলে সবগুলোই
             * বাছুন"*। খালি থাকা বৈধ, আর তার মানে **পরোক্ষ খরচ**।
             */
            'bill_shares' => ['nullable', 'array'],
            'bill_shares.*.purchase_bill_id' => ['required_with:bill_shares', 'integer',
                Rule::exists('pur_bills', 'id')->where('company_id', CompanyContext::id())],
            'bill_shares.*.share_amount' => ['required_with:bill_shares', 'numeric', 'min:0'],
            'alloc_basis' => ['nullable', Rule::in(['qty', 'value', 'weight'])],

            /*
             * ⭐ খরচের ব্যবসার লাইন আর মাথার নতুন ঘর (খরচের ভাউচার ১০০%, ভাগ C; fe অনুমোদিত §১, ২৪ অক্টোবর ২০২৬)।
             * ⓘ সব খাত, কেন্দ্র, শাখা আর কর এই কোম্পানির; করের সারি ভ্যাটের হতে হবে। কেবল-সফটওয়্যারের খাত পোস্টের পাহারায় থামে
             * ([[VoucherService::assertLinesArePostable()]]) — দুই জায়গায় একই তালিকা নয়।
             */
            'bill_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'employee_id' => ['nullable', 'integer', Rule::exists('hr_employees', 'id')->where('company_id', CompanyContext::id())],
            'expense_lines' => ['nullable', 'array'],
            'expense_lines.*.expense_account_id' => ['required_with:expense_lines', 'integer',
                Rule::exists('accounts', 'id')->where('company_id', CompanyContext::id())->where('type', Account::EXPENSE)->where('is_group', false)],
            'expense_lines.*.cost_center_id' => ['nullable', 'integer', Rule::exists('acc_cost_centers', 'id')->where('company_id', CompanyContext::id())],
            'expense_lines.*.branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', CompanyContext::id())],
            'expense_lines.*.description' => ['nullable', 'string', 'max:255'],
            'expense_lines.*.amount' => ['required_with:expense_lines', 'numeric', 'gt:0'],
            'expense_lines.*.vat_tax_id' => ['nullable', 'integer',
                Rule::exists('mdm_taxes', 'id')->where('company_id', CompanyContext::id())->where('kind', 'vat')],
            'expense_lines.*.vat_amount' => ['nullable', 'numeric', 'min:0'],
            'expense_lines.*.vat_recoverable' => ['nullable', 'boolean'],
            'expense_lines.*.is_prepaid' => ['nullable', 'boolean'],
        ];

        if ($this->isJournal()) {
            return $rules + [
                // ⛔ কাগজের তারিখ জাবেদার ফর্মে আছে (আন্তর্জাতিক নকশা, ২ ডিসেম্বর ২০২৬), কিন্তু নিয়ম কেবল অন্য ভাউচারের শাখায় ছিল —
                //    validated()-এ না থাকায় নীরবে হারাত (AJournalCouldNotTakeASixthLineTest, রিলিজ 1.4.0-এর Mac রান)
                'ref_date' => ['nullable', 'date'],
                'lines' => ['required', 'array', 'min:2'],
                /*
                 * ⛔ কোম্পানি যাচাই — ২১ সেপ্টেম্বর ২০২৬ (অডিট ঙ২)।
                 *
                 * ⚠️ আগে কেবল `integer` ছিল। ⓘ পোস্টিং ইঞ্জিন শেষমেশ
                 * ধরত, কিন্তু ততক্ষণে **খসড়াটা সেভ হয়ে গেছে** — অন্য
                 * কোম্পানির একটা খাত নিয়ে বসে আছে, আর ব্যবহারকারী
                 * পোস্ট করার দিন একটা অনুবাদহীন ৫০০ পান।
                 *
                 * ⭐ ছাঁচটা এই ফাইলেই আছে — `expense_account_id`।
                 */
                'lines.*.account_id' => ['nullable', 'integer',
                    Rule::exists('accounts', 'id')
                        ->where('company_id', CompanyContext::id())],
                'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
                'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
                'lines.*.narration' => ['nullable', 'string', 'max:500'],

                /*
                 * সারি ধরে পক্ষ — এক ভাউচারে দুই পক্ষ বসানোর জন্য।
                 *
                 * ── কেন লাগে ─────────────────────────────────────────
                 * পরিবেশকের রোজকার ঘটনা: ডিলার টাকাটা কোম্পানিকে
                 * সরাসরি দিলেন। তখন এক এন্ট্রিতে **ডেবিট সরবরাহকারী,
                 * ক্রেডিট ডিলার** — দুইটা আলাদা পক্ষ, একই ভাউচারে।
                 * মাথার একটামাত্র পক্ষ দিয়ে ওটা লেখাই যেত না।
                 *
                 * ── কেন যাচাইটা এখানে ─────────────────────────────────
                 * `VoucherService` ও `VoucherLine` লাইনের পক্ষ আগে
                 * থেকেই বোঝে, আর কন্ট্রোলার জাবেদার সারিগুলো **কাঁচা
                 * ইনপুট** থেকে নেয় (`$request->input('lines')`)। অর্থাৎ
                 * ঘরটা পর্দায় না থাকলেও যে কেউ অনুরোধে
                 * `lines[0][party_type]=whatever` পাঠিয়ে খতিয়ানে এমন
                 * একটা পক্ষ বসিয়ে দিতে পারত যা কোনো রিপোর্ট চেনে না —
                 * আর বকেয়াটা তখন কোথাও দেখা যেত না। নিয়ম ৪: প্রতিটা
                 * ইনপুটে ভ্যালিডেশন।
                 */
                'lines.*.party_type' => ['nullable', 'string', 'max:32',
                    Rule::in(app(PartyRegistry::class)->types())],
                'lines.*.party_id' => ['nullable', 'integer'],
            ];
        }

        return $rules + [
            /* ⛔ কোম্পানি যাচাই — একই কারণ, একই দিন (অডিট ঙ২) */
            'from_account_id' => ['required', 'integer', 'different:to_account_id',
                Rule::exists('accounts', 'id')
                    ->where('company_id', CompanyContext::id())],
            'to_account_id' => ['required', 'integer',
                Rule::exists('accounts', 'id')
                    ->where('company_id', CompanyContext::id())],
            // ⓘ মোট এলে নিট সার্ভারের — ভুলের কথা `gross_amount`-এর ঘরে ([[after()]]), "amount" দরকারি বলে নয়
            'amount' => $this->grossPath ? ['nullable', 'numeric'] : ['required', 'numeric', 'gt:0'],

            /*
             * পক্ষ — ঐচ্ছিক, `type:id` আকারে।
             *
             * ⓘ বাধ্যতামূলক হওয়ার নিয়মটা এখানে নয়, `after()`-এ: সেটা
             * নির্ভর করে **কোন খাত বাছা হয়েছে** তার উপর, আর সেটা
             * একটা সাধারণ নিয়মে বলা যায় না।
             */
            'party' => ['nullable', 'string', 'max:64'],

            // ⓘ `prepareForValidation()` এগুলো বসায়; নিয়মে না থাকলে
            // `validated()` ওগুলো ফেলে দিত আর সেবায় পৌঁছাত না
            'party_type' => ['nullable', 'string', 'max:32',
                Rule::in(app(PartyRegistry::class)->types())],
            'party_id' => ['nullable', 'integer'],

            /*
             * মালিকের চাওয়া বাকি ঘরগুলো (১৪ সেপ্টেম্বর ২০২৬)।
             *
             * ⓘ "Collectable" এখানে নেই, আর থাকার কথাও নয় — ওটা
             * ব্যবহারকারী পাঠান না, পর্দা খতিয়ান থেকে দেখায়
             * ([[AccountsFacts::dueFrom()]])। নিয়মে রাখলে বোঝা যেত
             * সংখ্যাটা বাইরে থেকে আসে, আর একদিন কেউ সেটা পাঠাত।
             */
            'ref_date' => ['nullable', 'date'],

            /*
             * ⚠️ `exists` **দরকার**, কারণ ঘরটা একটা ড্রপডাউন হলেও
             * অনুরোধটা যেকোনো সংখ্যা বহন করতে পারে। না দিলে অন্য
             * কোম্পানির শ্রেণির আইডি পাঠিয়ে সেই খাতে টাকা বসানো যেত।
             *
             * ⓘ কোম্পানির ছাঁকনি আলাদা করে লেখা নেই — [[MoneyCategory]]
             * -এ [[BelongsToCompany]] গ্লোবাল স্কোপ আছে, কিন্তু
             * `Rule::exists` কাঁচা কোয়েরি বিল্ডারে চলে যেখানে স্কোপ
             * খাটে না। তাই শর্তটা হাতে বসানো।
             */
            'money_category_id' => ['nullable', 'integer',
                Rule::exists('acc_money_categories', 'id')
                    ->where('company_id', CompanyContext::id())
                    ->whereNull('deleted_at')],
            'money_subcategory_id' => ['nullable', 'integer',
                Rule::exists('acc_money_categories', 'id')
                    ->where('company_id', CompanyContext::id())
                    ->whereNull('deleted_at')],

            /*
             * যিনি দিলেন তাঁর ব্যাংক ও হিসাব নম্বর — মুক্ত লেখা, মালিকের
             * নিজের সিদ্ধান্ত। চেকে যা ছাপা আছে হুবহু তাই।
             *
             * ⚠️ আমাদের ব্যাংক নয় (`money_account_id`) — চেক ফেরত এলে
             * এই দুইটাই খোঁজার একমাত্র সূত্র।
             */
            'from_bank' => ['nullable', 'string', 'max:120'],
            'from_account_no' => ['nullable', 'string', 'max:64'],

            /*
             * ব্যাংক বা MFS যা কেটে রেখেছে।
             *
             * ⓘ `lt:amount` এখানে **নেই** ইচ্ছাকৃতভাবে — শর্তটা
             * [[VoucherService::withCharge()]]-এ, কারণ ওখানেই চার্জের
             * খাত বাছা হয় আর ওখানেই জানা যায় খাতটা ব্যাংক না MFS না
             * নগদ। দুই জায়গায় আধা-আধা নিয়ম রাখলে একদিন একটা বদলাত আর
             * অন্যটা থেকে যেত।
             */
            'charge_amount' => ['nullable', 'numeric', 'min:0'],

            /*
             * কোন নথির বিপরীতে — অর্থ মডিউল থেকে আসা রসিদের জন্য।
             *
             * ⚠️ ঘর দুইটা **একসাথে** আসতে হবে; একটা ছাড়া অন্যটা মানে
             * একটা আইডি যার কোনো ধরন নেই, বা একটা ধরন যার কোনো সারি
             * নেই — দুইটাই খতিয়ানে বসে থাকা আবর্জনা।
             */
            'against_type' => ['nullable', 'string', 'max:32', 'required_with:against_id'],
            'against_id' => ['nullable', 'integer', 'required_with:against_type'],
        ];
    }

    /**
     * জাবেদার সারিগুলো নিয়ে দুইটা কথা, যা এক-একটা সারি দেখে বলা যায় না।
     */
    public function after(): array
    {
        return [
            /*
             * ⭐ বিলের সারি (চুক্তি §৪): প্রতিটা পক্ষের খোলা বিল, ≤ তার বকেয়া; যোগফল ≤ মোট (টাকা + AIT + VDS — পক্ষের খাতা যতটা কমে)।
             * ⓘ হিসাব [[VoucherAllocations::resolve()]]-এর, যে সেবা লেখার আগে আবার চালায়; পোস্টে তালাসহ আরেকবার।
             */
            function (Validator $validator): void {
                $rows = $this->input('bills');

                if (! is_array($rows) || $rows === [] || $validator->errors()->hasAny(['bills', 'bills.*', 'amount', 'gross_amount'])) {
                    return;
                }

                // ⓘ কম-বেশিও পক্ষের খাত নড়ায় — ছাড় বা রাউন্ডিংয়ের অঙ্কটুকু বিলেও বসতে পারে (cb-ma-5)
                $gross = bcadd(bcadd(bcadd(self::moneyOf($this->input('amount')) ?? '0', self::moneyOf($this->input('ait_amount')) ?? '0', 4),
                    self::moneyOf($this->input('vds_amount')) ?? '0', 4), self::moneyOf($this->input('difference_amount')) ?? '0', 4);
                $partyId = (int) $this->input('party_id', 0);
                $result = app(VoucherAllocations::class)
                    ->resolve($this->input('party_type'), $partyId > 0 ? $partyId : null, $rows, $gross);

                foreach ($result['errors'] as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            },

            /*
             * ⭐ কম-বেশির নিয়ম (দফা ৪; Core [[\App\Core\Support\Settlement]], আদায়ের একই): অঙ্ক থাকলে ধরন লাগে; কেবল রসিদ আর পরিশোধে; রাউন্ডিং
             * কোম্পানির সীমার (`sales.collection.rounding_limit`, ডিফল্ট ৳১০) বেশি নয় — বেশি হলে সেটা ছাড়, মালিকের সইয়ে।
             */
            function (Validator $validator): void {
                $amount = self::moneyOf($this->input('difference_amount'));

                if ($amount === null || bccomp($amount, '0', 4) <= 0 || $validator->errors()->hasAny(['difference_kind', 'difference_amount'])) {
                    return;
                }

                if (! in_array($this->input('type'), [Voucher::RECEIPT, Voucher::PAYMENT], true)) {
                    $validator->errors()->add('difference.amount', __('accounts::validation.difference_only_money'));

                    return;
                }

                $kind = $this->input('difference_kind');

                if ($kind === null) {
                    $validator->errors()->add('difference.kind', __('accounts::validation.difference_needs_kind'));

                    return;
                }

                $limit = Settlement::limit(app(SettingsService::class));

                if ($kind === 'rounding' && bccomp($amount, $limit, 4) > 0) {
                    $validator->errors()->add('difference.amount', __('accounts::validation.difference_over_limit', [
                        'amount' => Money::format($amount), 'limit' => Money::format($limit),
                    ]));

                    return;
                }

                /*
                 * ⛔ হিসাবের সীমা — কম-বেশি যা মেটায় তার বেশি নয় (fe, ২৫ অক্টোবর ২০২৬; শতাংশের সীমা নেই, প্রতিটা ছাড়ে মালিকের সই-ই সীমা):
                 * পক্ষের খাত যতটা নড়ে (টাকা + AIT + VDS) আর কম-বেশি মিলে বাছা বিলগুলোর বাকি ছাড়ায় না; বিল না বাছলে পক্ষের মোট বকেয়া
                 * (মাথার অঙ্কের একই উৎস, [[AccountsFacts::dueFrom()]])। ⓘ ছাড় দিয়ে পক্ষের স্থিতি কখনো উল্টো দিকে যায় না।
                 * ⓘ বিলের বাকি বিলের মালিক মডিউলের একমাত্র নিয়মে (চুক্তির `outstanding` = dueAmount()/dueSql())।
                 */
                $moved = bcadd(bcadd(self::moneyOf($this->input('amount')) ?? '0', self::moneyOf($this->input('ait_amount')) ?? '0', 4),
                    self::moneyOf($this->input('vds_amount')) ?? '0', 4);
                $partyType = PhoneInput::posted($this, 'party_type', '');
                $partyId = (int) $this->input('party_id', 0);
                $rows = $this->input('bills');

                if (is_array($rows) && $rows !== []) {
                    $resolved = app(VoucherAllocations::class)->resolve($partyType, $partyId > 0 ? $partyId : null, $rows);
                    $settles = array_reduce($resolved['rows'], fn (string $sum, array $row) => bcadd($sum, (string) $row['due'], 4), '0');
                } else {
                    $due = $partyId > 0 && $partyType !== '' ? (string) app(AccountsFacts::class)->dueFrom($partyType, $partyId) : '0';
                    // ⓘ রসিদ মেটায় তিনি যা দেবেন (ধনাত্মক), পরিশোধ মেটায় আমরা যা দেব (ঋণাত্মকের আকার)
                    $settles = $this->input('type') === Voucher::RECEIPT ? $due : bcmul($due, '-1', 4);
                }

                $settles = bccomp($settles, '0', 4) > 0 ? $settles : '0';

                if (bccomp(bcadd($moved, $amount, 4), $settles, 4) > 0) {
                    $room = bcsub($settles, $moved, 4);
                    $validator->errors()->add('difference.amount', __('accounts::validation.difference_over_due', [
                        'room' => Money::format(bccomp($room, '0', 4) > 0 ? $room : '0'), 'due' => Money::format($settles),
                    ]));
                }
            },

            /*
             * ⭐ মোট টাকার চার নিয়ম (চুক্তি §৪): মোট আছে আর শূন্যের বেশি; AIT + VDS মোটের কম (নিট > ০); মোট আর নিট একসাথে নয় —
             * দুটো এলে কোনটা মানা হবে বলা যায় না, আর দুটো না মিললে পক্ষের খাতা আর হাতের টাকা আলাদা গল্প বলত।
             */
            function (Validator $validator): void {
                if (! $this->grossPath) {
                    return;
                }

                if ($this->netAlsoSent) {
                    $validator->errors()->add('amount', __('accounts::validation.gross_or_net_not_both'));

                    return;
                }

                $gross = self::moneyOf($this->input('gross_amount'));

                if ($gross === null || bccomp($gross, '0', 4) <= 0) {
                    $validator->errors()->add('gross_amount', __('accounts::validation.gross_required'));

                    return;
                }

                if (bccomp((string) $this->netOfGross(), '0', 4) <= 0) {
                    $validator->errors()->add('gross_amount', __('accounts::validation.withheld_not_below_gross', [
                        'gross' => Money::format($gross),
                        'withheld' => Money::format(bcadd(self::moneyOf($this->input('ait_amount')) ?? '0', self::moneyOf($this->input('vds_amount')) ?? '0', 4)),
                    ]));
                }
            },

            /*
             * বাকিতে খরচ হলে পক্ষ ছাড়া চলে না।
             *
             * ── কেন ─────────────────────────────────────────────────
             * ⛔ কারো কাছে **দেনা** হতে হলে "কার কাছে" জানতেই হবে।
             * পক্ষ ছাড়া লিখলে প্রদেয়ের ঘরে একটা টাকা বসে থাকত **যার
             * কোনো মালিক নেই**, আর *"কাকে কত দিতে হবে"* তালিকার যোগফল
             * স্থিতিপত্রের সাথে মিলত না।
             *
             * ⓘ নগদে খরচে পক্ষ ঐচ্ছিক — চা-নাস্তা বা রিকশাভাড়ায় "কাকে
             * দিলাম" লেখার দরকার নেই।
             *
             * ⚠️ নিয়মটা `rules()`-এ বসানো যেত না: এটা নির্ভর করে কোন
             * খাত বাছা হয়েছে তার উপর, আর খাতটা প্রদেয় কিনা তা জানতে
             * ডাটাবেসে দেখতে হয়।
             */
            function (Validator $validator): void {
                if ($this->isJournal() || blank($this->input('from_account_id'))) {
                    return;
                }

                /*
                 * ⚠️ দুইটা আকৃতিই মানতে হবে, আর কারণটা ১৪ সেপ্টেম্বর
                 * ২০২৬-এ তৈরি হয়েছে।
                 *
                 * আগে সহজ ফর্ম পক্ষটা পাঠাত `party` ঘরে `type:id`
                 * আকারে। মালিকের চাওয়া "Received From Type" বসানোর পর
                 * ঘরটা **দুইটা হয়েছে** — `party_type` আর `party_id`,
                 * আর `party` ঘরটা আর নেই।
                 *
                 * ⛔ কেবল `filled('party')` দেখলে নিয়মটা তখন **উল্টো
                 * দিকে ভাঙত**: ব্যবহারকারী পক্ষ বেছে দিয়েছেন, তবু
                 * "পক্ষ ছাড়া বাকিতে খরচ চলে না" বলে আটকে দিত — অর্থাৎ
                 * একটা সঠিক ভাউচার সেভই করা যেত না।
                 *
                 * ⓘ `party` ঘরটা তবু দেখা হয়, কারণ জাবেদার পথ ও
                 * পুরনো API অনুরোধ এখনো ওটাই পাঠায়।
                 */
                if (filled($this->input('party'))) {
                    return;
                }

                if (filled($this->input('party_type')) && filled($this->input('party_id'))) {
                    return;
                }

                /*
                 * ⛔ ── এখানে ভুল ধ্রুবক মানে নিয়মটা নিভে যাওয়া ──────────
                 *
                 * **কোড ধরে একটা খাত খুঁজলে `PAYABLE`; গোটা পরিবার চাইলে
                 * `PAYABLE_GROUP`।** ⓘ যে পোস্ট করে সে একটা ঘর চায়; যে
                 * তালিকা বা যাচাই করে সে পরিবার চায়।
                 *
                 * ⚠️ এখানে `PAYABLE` লেখা ছিল, আর প্রদেয় চার ঘরে ভাগ
                 * হওয়ার দিন সেটা `2111`-এ নেমে গেল। ফল **পর্দা সরু হওয়া
                 * নয় — একটা নিয়ম নিভে যাওয়া**: পরিবহন (২১১৬) বা
                 * হাম্মালির (২১১৭) দেনায় ক্রেডিট করলে যাচাইটা আর চলত না,
                 * আর পক্ষ ছাড়াই বাকিতে খরচ সেভ হয়ে যেত।
                 *
                 * ⛔ আর সরু পর্দা কেউ দেখে অভিযোগ করেন; **নিভে যাওয়া
                 * যাচাই কেউ দেখেন না** — ছয় মাস পরে প্রদেয়ের তালিকায়
                 * মালিকহীন টাকা দেখে লোকে ডাটা এন্ট্রির দোষ ভাবতেন।
                 *
                 * ⓘ নিচের মন্তব্যটা পড়ুন: **এই ফাঁদে এটা দ্বিতীয়বার** —
                 * আর প্রথমবারও কোনো টেস্ট ধরেনি।
                 */
                $payable = StandardChart::find(StandardChart::PAYABLE_GROUP);

                if ($payable === null) {
                    return;
                }

                /*
                 * ⚠️ **পুরো বংশ, কেবল ২১১০ নয়।**
                 *
                 * `2110` একটা গ্রুপ — ব্যবহারকারী বাছেন তার সন্তানদের
                 * একটাকে (পরিবহন · হাম্মালি · সরবরাহকারী · সেবা)। কেবল
                 * বাবার id মেলালে **নিয়মটা কোনোদিন চলতই না**, আর পক্ষ
                 * ছাড়াই বাকিতে খরচ সেভ হয়ে যেত।
                 *
                 * ⓘ ঠিক এটাই ঘটেছিল প্রথমবার — ব্রাউজারে সেভ করে দেখা
                 * গেছে, টেস্টে নয়।
                 */
                $payableIds = $payable->selfAndDescendants()
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                if (in_array((int) $this->input('from_account_id'), $payableIds, true)) {
                    $validator->errors()->add('party', __('accounts::validation.credit_needs_a_party'));
                }
            },

            /*
             * ⭐ দুই পাশে কোন ধরনের খাত — সার্ভারও জানে (গ৪, Accounts-Finance অডিট, ৪ অক্টোবর ২০২৬)।
             *
             * ⛔ আগে পর্দার তালিকাই ছিল একমাত্র বেড়া: হাতে বানানো অনুরোধে পরিশোধ "পাওনা খাত থেকে", রসিদ "খরচের
             * খাতে" বসত — খরচ আর পরিশোধের অনুমোদন এড়িয়ে। ⓘ নিয়ম পর্দার তালিকারই হুবহু
             * ([[DepositFormOptions::sidesFor()]]); যেখানে পর্দা সব খাত দেখায়, সেখানে এখানেও বাধা নেই।
             */
            function (Validator $validator): void {
                if ($this->isJournal() || $validator->errors()->hasAny(['from_account_id', 'to_account_id'])) {
                    return;
                }

                $from = Account::query()->find((int) $this->input('from_account_id'));
                $to = Account::query()->find((int) $this->input('to_account_id'));

                if ($from === null || $to === null) {
                    return;
                }

                $money = fn (Account $a): bool => $a->isMoney();
                $expense = fn (Account $a): bool => $a->type === Account::EXPENSE;
                $moneyOrOwed = function (Account $a) use ($money): bool {
                    $payable = StandardChart::find(StandardChart::PAYABLE_GROUP);

                    // ⓘ কর্মীর বেলায় অন্য পাশ 1131 কর্মীর অগ্রিম (fe-র সিদ্ধান্ত ৩) — কেবল খরচের নিজের দুই পদ্ধতিতে
                    $employeeSide = in_array($this->input('instrument'), Voucher::EXPENSE_ONLY_INSTRUMENTS, true)
                        && (string) $a->code === StandardChart::EMPLOYEE_ADVANCE;

                    return $money($a) || $employeeSide || ($payable !== null && $payable->selfAndDescendants()->contains('id', $a->id));
                };

                $type = $this->route('voucher')?->type ?? $this->input('type');

                [$fromRule, $toRule] = match ($type) {
                    Voucher::RECEIPT => [null, [$money, 'account_must_be_money']],
                    Voucher::PAYMENT => [[$money, 'account_must_be_money'], null],
                    Voucher::EXPENSE => [[$moneyOrOwed, 'account_must_be_money_or_owed'], [$expense, 'account_must_be_expense']],
                    Voucher::CONTRA => [[$money, 'account_must_be_money'], [$money, 'account_must_be_money']],
                    default => [null, null],
                };

                foreach (['from_account_id' => [$fromRule, $from], 'to_account_id' => [$toRule, $to]] as $field => [$rule, $account]) {
                    if ($rule !== null && ! $rule[0]($account)) {
                        $validator->errors()->add($field, __('accounts::validation.'.$rule[1], ['account' => $account->label()]));
                    }
                }
            },

            /*
             * ⛔ গ্রাহকের রসিদ গ্রাহকের খাতে, সরবরাহকারীর পরিশোধ সরবরাহকারীর খাতে — লাইভ, ৪ ডিসেম্বর ২০২৬।
             *
             * ⓘ ফোন থেকে আসা ৮টা রসিদে (RCV-0665…0672, ৳৩,১৫,৬৪০) মাথায় গ্রাহক, অথচ অন্য পাশে "কর্মীর অগ্রিম" (১১৩১) — ঐ খাত গ্রাহক
             * রাখে না, তাই খাতায় পক্ষ বসেনি আর গ্রাহকের লেজারে টাকাটা আসেনি। [[fillAccountFromParty()]] পাঠানো খাত থাকলে নিজে ভরে
             * না, আর এখানেও কেউ মেলাত না। ⭐ এখন পক্ষের খাত ([[Account::takesParty()]]) না হলে বাংলায় থামে — চুপচাপ ভুল খাতে বসার চেয়ে।
             */
            function (Validator $validator): void {
                if ($this->isJournal() || $validator->errors()->hasAny(['from_account_id', 'to_account_id', 'party_id'])) {
                    return;
                }

                $type = $this->route('voucher')?->type ?? $this->input('type');
                $party = trim(PhoneInput::posted($this, 'party_type', ''));

                $field = match ([$type, $party]) {
                    [Voucher::RECEIPT, 'customer'] => 'from_account_id',
                    [Voucher::PAYMENT, 'supplier'] => 'to_account_id',
                    default => null,
                };

                if ($field === null || (int) $this->input('party_id', 0) <= 0) {
                    return;
                }

                $account = Account::query()->find((int) $this->input($field));

                if ($account !== null && ! $account->takesParty($party)) {
                    $validator->errors()->add($field, __('accounts::validation.account_must_hold_party', [
                        'account' => $account->label(),
                        'party' => __('accounts::validation.party_kind_'.$party),
                    ]));
                }
            },

            /*
             * ⭐ মাথার পক্ষ এই কোম্পানির, আর সত্যিই আছে (গ৪) — জাবেদার সারির পক্ষ যেমন [[checkParty()]]-এ।
             *
             * ⛔ আগে সহজ ফর্মের পক্ষ যাচাই হত না: অন্য কোম্পানির বা ভুয়া গ্রাহকের নামে পাওনা বসত।
             */
            function (Validator $validator): void {
                if ($this->isJournal()) {
                    return;
                }

                $type = trim(PhoneInput::posted($this, 'party_type', ''));
                $id = (int) $this->input('party_id', 0);

                if ($type !== '' && $id > 0 && ! app(PartyRegistry::class)->exists($type, $id)) {
                    $validator->errors()->add('party_id', __('accounts::validation.party_unknown'));
                }
            },

            function (Validator $validator): void {
                if (! $this->isJournal()) {
                    return;
                }

                $debit = '0';
                $credit = '0';
                $filled = 0;

                foreach ((array) $this->input('lines', []) as $index => $line) {
                    // ⓘ ফাঁকা বা অ-সংখ্যা → ০; ভুলটা "numeric" নিয়মই বলে (ডেমোর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬: অ-সংখ্যায় bccomp ৫০০ দিত)
                    $d = self::moneyOf(is_array($line) ? ($line['debit'] ?? null) : null) ?? '0';
                    $c = self::moneyOf(is_array($line) ? ($line['credit'] ?? null) : null) ?? '0';

                    $hasMoney = bccomp($d, '0', 4) > 0 || bccomp($c, '0', 4) > 0;

                    if ($hasMoney && blank($line['account_id'] ?? null)) {
                        $validator->errors()->add("lines.{$index}.account_id",
                            __('accounts::validation.line_needs_account'));
                    }

                    // একই সারিতে দুই দিকেই টাকা মানে আসলে দুইটা সারি —
                    // মিলিয়ে লিখলে লেজারে ওই খাতের প্রকৃত চলাচল হারায়
                    if (bccomp($d, '0', 4) > 0 && bccomp($c, '0', 4) > 0) {
                        $validator->errors()->add("lines.{$index}.debit",
                            __('accounts::validation.line_both_sides'));
                    }

                    $this->checkParty($validator, $index, $line);

                    if ($hasMoney) {
                        $filled++;
                        $debit = bcadd($debit, $d, 4);
                        $credit = bcadd($credit, $c, 4);
                    }
                }

                if ($filled < 2) {
                    $validator->errors()->add('lines', __('accounts::validation.journal_needs_two_lines'));

                    return;
                }

                if (bccomp($debit, $credit, 4) !== 0) {
                    $validator->errors()->add('lines', __('accounts::validation.not_balanced', [
                        'debit' => Money::format($debit),
                        'credit' => Money::format($credit),
                    ]));
                }
            },

            /*
             * ⭐ খরচের দুই নিজের পদ্ধতি — বাকিতে আর কর্মী দিলেন (fe-র সিদ্ধান্ত ১, ২৪ অক্টোবর ২০২৬)।
             *   · কেবল খরচে — অন্য ভাউচারে এই দুই মানের মানে নেই
             *   · বাকিতে: পক্ষ কেবল সরবরাহকারী বা কর্মী, আর শেষ দিন বাধ্যতামূলক (§২.৭); অন্য পাশ টাকার খাত নয় — দেনার খাত
             *   · কর্মী দিলেন: কোন কর্মী, বলতেই হবে (টাকাটা তাঁর পাওনায় বসে)
             */
            function (Validator $validator): void {
                $instrument = $this->input('instrument');

                if (! in_array($instrument, Voucher::EXPENSE_ONLY_INSTRUMENTS, true)) {
                    return;
                }

                $type = $this->route('voucher')?->type ?? $this->input('type');

                if ($type !== Voucher::EXPENSE) {
                    $validator->errors()->add('instrument', __('accounts::validation.expense_only_method'));

                    return;
                }

                if ($instrument === Voucher::ON_CREDIT) {
                    if (! in_array($this->input('party_type'), Voucher::ON_CREDIT_PARTIES, true) || (int) $this->input('party_id', 0) <= 0) {
                        $validator->errors()->add('party', __('accounts::validation.credit_party_supplier_or_employee'));
                    }

                    if (blank($this->input('due_date'))) {
                        $validator->errors()->add('due_date', __('accounts::validation.credit_needs_due_date'));
                    }

                    $from = Account::query()->find((int) $this->input('from_account_id'));
                    if ($from !== null && $from->isMoney()) {
                        $validator->errors()->add('from_account_id', __('accounts::validation.credit_side_not_money', ['account' => $from->label()]));
                    }
                }

                if ($instrument === Voucher::BY_EMPLOYEE && (int) $this->input('employee_id', 0) <= 0) {
                    $validator->errors()->add('employee_id', __('accounts::validation.employee_paid_needs_employee'));
                }
            },
        ];
    }

    /**
     * সারির পক্ষটা সত্যিই আছে কি না, আর অর্ধেক লেখা নয় তো।
     *
     * ── কেন "অর্ধেক" আলাদা করে দেখা হয় ──────────────────────────────
     * ধরন দিয়ে নাম না দিলে (বা উল্টোটা) খতিয়ানে একটা আধা-পক্ষ বসত।
     * বকেয়ার রিপোর্ট `party_type` **আর** `party_id` দুইটা মিলিয়ে
     * খোঁজে, তাই ওই সারিটা কোনো ডিলারের নামের নিচে আসত না — অথচ
     * ভাউচারটা দেখতে ঠিকই থাকত, আর টাকাটা কার সেটা আর জানা যেত না।
     *
     * @param  array<string, mixed>  $line
     */
    /** নিট = মোট − AIT − VDS, পয়সায় নির্ভুল (bcmath); মোট সংখ্যা না হলে `null` */
    private function netOfGross(): ?string
    {
        $gross = self::moneyOf($this->input('gross_amount'));

        if ($gross === null) {
            return null;
        }

        return bcsub(bcsub($gross, self::moneyOf($this->input('ait_amount')) ?? '0', 4), self::moneyOf($this->input('vds_amount')) ?? '0', 4);
    }

    /** ⓘ টাকার ঘর → ৪ দশমিকের string; ফাঁকা বা অ-সংখ্যা `null` (তখন নিয়মই বলে কী ভুল) */
    private static function moneyOf(mixed $value): ?string
    {
        $value = str_replace(',', '', trim((string) ($value ?? '')));

        return preg_match('/^-?\d+(\.\d+)?$/', $value) === 1 ? bcadd($value, '0', 4) : null;
    }

    private function checkParty(Validator $validator, int|string $index, array $line): void
    {
        $type = trim((string) ($line['party_type'] ?? ''));
        $id = (int) ($line['party_id'] ?? 0);

        if ($type === '' && $id === 0) {
            return;
        }

        if ($type === '' || $id === 0) {
            $validator->errors()->add("lines.{$index}.party_id",
                __('accounts::validation.party_half_written'));

            return;
        }

        if (! app(PartyRegistry::class)->exists($type, $id)) {
            $validator->errors()->add("lines.{$index}.party_id",
                __('accounts::validation.party_unknown'));
        }
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'trx_date' => __('accounts::field.date'),
            'from_account_id' => __('accounts::field.from_account'),
            'to_account_id' => __('accounts::field.to_account'),
            'amount' => __('accounts::field.amount'),
            'narration' => __('core.table.narration'),
        ];
    }
}
