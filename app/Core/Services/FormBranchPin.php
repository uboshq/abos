<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * ⛔ ফর্ম যে শাখায় খোলা, জমাও সেই শাখায় — RCV-0143 / মালিক: "কোনোভাবেই অন্য শাখায় নয়" (ec, ১৯ অক্টোবর ২০২৬)।
 *
 * ── কী ঘটেছিল ────────────────────────────────────────────────────────
 * উপরের শাখা-বাছাই একজন মানুষের সব ট্যাবে একটাই (`users.current_branch_id`)। এক ট্যাবে Lion-এ রসিদ খুলে আরেক ট্যাবে
 * Super বাছলে, প্রথম ট্যাবের Save সেবার হাতে `CompanyContext::branchId()` = Super দিত — কাগজ বসত Super-এ।
 *
 * ── ⭐ যা করে ──────────────────────────────────────────────────────────
 * `@csrf` এখন `_once`-এর পাশে `_branch` বসায় — পাতা আঁকার মুহূর্তের কাজের শাখার `public_id` (শাখা না থাকলে
 * [[NONE]])। ⓘ ১৪৭টা ফর্মের কোনোটায় হাতে কিছু লিখতে হয় না, `_once`-এর একই যুক্তি ([[FormIsNotSubmittedTwice]])।
 * [[App\Http\Middleware\KeepsAFormInItsOwnBranch]] জমার সময় মেলায়; না মিললে থামায় আর "X-এই জমা দিন" বোতাম দেয়।
 *
 * ⚠️ "সব শাখা" দেখা কাজের শাখা বদলায় না ([[WorkspaceController::switchBranch()]]) — সেবাগুলো কাজের শাখাই নেয়, তাই
 * ছাপটাও কাজের শাখার। দেখা বদলালে কাগজের শাখা বদলায় না, তাই সেটা অমিলও নয়।
 */
final class FormBranchPin
{
    /** ফর্মে যে ঘরটা শাখার ছাপ বয়ে আনে। */
    public const FIELD = '_branch';

    /** "খোলার শাখাতেই জমা দিন" বোতামের সই-করা চিরকুট। */
    public const CONFIRM = '_branch_confirm';

    /** কাজের কোনো শাখা ছিল না — খালি ঘর নয়, কারণ খালি ঘর `null` হয়ে "ছাপ নেই"-র সাথে গুলিয়ে যেত। */
    public const NONE = 'none';

    /** থামানোর পর পাতায় যা দেখানো হয় (বার্তা, বোতাম) — [[shell.branch-pin]]। */
    public const OFFER = 'branch_pin_offer';

    /** এক লাইনের খবর — ছাড়ের জানালায় ছাপহীন জমা, বা খোলার শাখায় জমার ফল। */
    public const NOTICE = 'branch_pin_notice';

    /** বোতামটা কতক্ষণ চলে। */
    public const CONFIRM_MINUTES = 30;

    /**
     * ⛔ যে ঘরগুলো কখনো পাতায় ফেরে না — `bootstrap/app.php`-এর `dontFlash` আর Laravel-এর নিজের তালিকা।
     * ⓘ বোতামের ফর্ম আগের ইনপুট লুকানো ঘরে বসায়; পাসওয়ার্ড সেখানে গেলে পাতার উৎসেই পড়া যেত।
     */
    public const NEVER_FLASHED = ['password', 'password_confirmation', 'current_password', 'approver_password'];

    /** যন্ত্রের ঘর — ইনপুট নয়, তাই বোতামের ফর্মে আবার যায় না (নিজের নতুন `@csrf` নিজেই বসায়)। */
    private const META = ['_token', FormIsNotSubmittedTwice::FIELD, self::FIELD, self::CONFIRM, '_method'];

    public function __construct(private readonly FormIsNotSubmittedTwice $forms) {}

    /** ফর্মে বসার লুকানো ঘরটা — `@csrf` এটাই ডাকে। */
    public function field(): string
    {
        return '<input type="hidden" name="'.self::FIELD.'" value="'.e($this->stamp()).'">';
    }

    /**
     * এই মুহূর্তের কাজের শাখার ছাপ।
     *
     * ⓘ কর্মী ছাড়া (লগইন পাতা, গ্রাহকের পোর্টাল) [[NONE]] — পাহারাটা কেবল কর্মীর, আর তাতে কোনো কোয়েরিও যায় না।
     * ⓘ খোলসের ছাপার মাথা এমনিতেই `currentBranch` পড়ে, তাই সাধারণ পাতায় এটা বাড়তি কোয়েরি আনে না।
     */
    public function stamp(): string
    {
        $branchId = CompanyContext::branchId();
        $user = auth()->user();

        if ($branchId === null || ! $user instanceof User) {
            return self::NONE;
        }

        if ((int) $user->current_branch_id === $branchId) {
            $branch = $user->currentBranch;

            if ($branch !== null && (int) $branch->id === $branchId) {
                return (string) $branch->public_id;
            }
        }

        return (string) (Branch::acrossAllCompanies()->whereKey($branchId)->value('public_id') ?? self::NONE);
    }

    /**
     * শাখাহীন `*.store` — উপরের শাখা কখনো পড়ে না: সংযুক্তি নিজের কাগজের (আর ফাইল বোতামে আবার যায় না), তালিকার
     * সংরক্ষিত দৃশ্য মানুষের নিজের।
     */
    // ⓘ `passkey.store` — নিজের আঙুল/মুখের চাবি, কোনো শাখার কাগজ নয়; JSON ডাকে শাখার ছাপ থাকে না, তাই "সব শাখা" বা যেকোনো
    //    শাখায় ৪০৯ পেত (demo, ৮ ডিসেম্বর ২০২৬, লগইনের নমুনা পর্দা ২৭)
    public const BRANCHLESS = ['attachment.store', 'views.store', 'passkey.store'];

    /**
     * ⛔ নতুন কাগজ বানায় বা টাকা নাড়ায়, অথচ নাম `*.store` নয় — হাতে দেখা তালিকা, ঢিলা ছাঁচ নয় (ec, ১৯ অক্টোবর ২০২৬)।
     *
     * ⓘ বাকি প্রতিটা প্যারামিটারহীন POST কেন বাদ, তার এক লাইনের কারণ [[EveryNewPaperFormCarriesItsBranchTest::EXCLUDED]]-এ;
     * নতুন দরজা দুই তালিকার কোনোটায় না থাকলে সেই দাবি লাল হয়।
     */
    public const CREATE_DOORS = [
        // ⭐ Production Suite (Tab3, 23 Dec 2026) — each writes rows of the work being done now: the plan's orders and purchase
        //   requests, a closed capacity day, a breakdown, a maintenance plan
        'production.mrp.make',
        'production.mrp.buy',
        'production.capacity.close',
        'production.maintenance.breakdown',
        'production.maintenance.plan_store',
        'pos.card_settle.submit',             // ⭐ কার্ড/MFS নিষ্পত্তি — নিষ্পত্তির কাগজ আর টাকার দাখিলা বসায় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)
        'promotion.points.liability.true_up', // ⭐ পয়েন্টের দায় মেলানো (IFRS 15, ২১৬৩) — ভাউচার বসায় (CO, ba4, ১৯ ডিসেম্বর ২০২৬)
        // ⭐ CRM (Architecture red ba4, CO, ১৯ ডিসেম্বর ২০২৬) — শাখার সারি লেখে, তাই ফর্মটা যে শাখায় ভরা সেখানেই বসুক
        'crm.bulk.apply',                     // বাছা সারিগুলোয় একসাথে বদল (মালিক, ধাপ, ট্যাগ)
        'crm.calendar.make',                  // ক্যালেন্ডারের নতুন ঘটনা
        'crm.crosssell.task',                 // ক্রস-সেলের ধারণা থেকে নতুন কাজ
        'crm.doc.share',                      // নতুন ভাগ-করা নথি (ফাইলসহ)
        'crm.duplicates.dismiss',             // "একই নয়" — জোড়া খাতায় লেখা
        'crm.email.send',                     // গ্রাহককে মেইল — পাঠানো মেইলের সারি
        'crm.forecast.call',                  // পূর্বাভাসে নিজের ডাক
        'crm.forecast.lock',                  // পূর্বাভাসের শেষ অঙ্ক তালা দেওয়া
        'crm.goal.set',                       // কর্মীর লক্ষ্য
        'crm.team.add',                       // সুযোগের দলে নতুন সদস্য
        // Digital Commerce (Architecture red ba4, CO, 20 Dec 2026) - a new card settlement paper in the working branch, and it posts money
        'commerce.payment.submit',            // gateway settlement: receipts to bank, fee, refunds (CardSettlements::submit, branch_id = working branch)
        'sales.pos.checkout',                 // কাউন্টারের বিক্রি — বিল, মাল বেরোনো, টিলে টাকা
        'sales.pos.park',                     // কাউন্টারের বিল তুলে রাখা — খসড়া বিল
        'sales.pos.return',                   // কাউন্টারে ফেরত — ফেরতের কাগজ আর টিল থেকে টাকা
        'sales.shift.open',                   // ক্যাশিয়ারের পালা খোলা — খোলার নগদ
        'service.claim.book',                 // ⭐ সার্ভিস ফাঁক ২০১ — ওয়ারেন্টি দাবির টাকার খসড়া রসিদ
        'service.costs.book',                 // ⭐ সার্ভিস ফাঁক ২০৭–২০৮ — বাইরের মেরামত আর কমিশনের খসড়া পেমেন্ট
        'inventory.stock.opening.cart',       // অনেক পণ্যের প্রারম্ভিক মজুদ — মজুদ আর খাতার সারি
        'inventory.stock.opening.scan',       // ⭐ স্ক্যান করে প্রারম্ভিক মজুদ (IMEI/সিরিয়াল) — মজুদ, নম্বর আর খাতার সারি (১৪ ডিসেম্বর ২০২৬)
        'pos.gift_cards.breakage',            // ⭐ মেয়াদ-ফুরানো কার্ডের দায় আয়ে — টাকার ভাউচার খোলার শাখায় (CO, ba4 ২০ ডিসেম্বর ২০২৬)
        'pos.gift_cards.sell',                // ⭐ উপহার কার্ড বেচা — টাকা এই শাখার ক্যাশে/ব্যাংকে, কার্ডের দেনা (abos-64, fc20)
        'pos.store_credit.give',              // ⭐ স্টোর ক্রেডিট দেওয়া — গ্রাহকের নামে দেনা, এই শাখায় (abos-64, fc20)
        'executive.dayclose.close',           // ⭐ দেখা দিনটা বন্ধ — গোনা নগদ আর ফারাক সেই শাখার দিনে; অন্য ট্যাবে শাখা বদলালে ভুল শাখার দিন বন্ধ হত (fc20)
        'executive.dayclose.reopen',          // ⭐ বন্ধ দিন খোলা, কারণসহ — একই কারণে খোলার শাখার ছাপ লাগে (fc20)
        'sales.pos.buy_back',                 // ⭐ কাউন্টারে পুরনো ফোন কেনা — পিস মজুদে, নগদ বা দেনা, ভাউচার (গ্যাজেট কাউন্টার, ১১ ডিসেম্বর ২০২৬)
        'accounts.asset.deferred_tax.draft',  // বিলম্বিত করের জাবেদা (IAS 12) — ভাউচারের খসড়া
        'finance.lease.run',  // মাসের ইজারার দাখিলা (IFRS 16)
        'credit_control.loss.provision',      // সম্ভাব্য ক্ষতির ভাতার জাবেদা — ভাউচার
        'credit_control.loss.write_off',      // অনাদায়ী পাওনা বাদ — ভাউচারের খসড়া
        'purchase.payment_schedule.propose',  // সরবরাহকারীর পরিশোধের প্রস্তাব — পরিশোধের খসড়া
        'accounts.voucher.bulk_post',         // বাছাই করা খসড়া ভাউচার একসাথে পোস্ট বা অনুমোদনে — খাতার সারি
        'assistant.draft.reorder',            // কোপাইলটের খসড়া — ক্রয়ের চাহিদাপত্র (খসড়া), মানুষের চাপে
        'service.package.sell',               // ⭐ সার্ভিস প্যাকেজ বেচা — বিক্রির সারি আর টাকা এই শাখার ক্যাশে (সার্ভিস, sv24a)
        'service.report.commission.pay',      // ⭐ টেকনিশিয়ানের কমিশন দেওয়া — দেওয়ার ভাউচার, দেখা শাখার টাকা থেকে (সার্ভিস, sv24a)
        'service.report.reorder',             // ⭐ যন্ত্রাংশের চাহিদা থেকে ক্রয়ের চাহিদাপত্র — দেখা শাখায় খসড়া (সার্ভিস ফাঁক ১২৭, sv24a)
        'branch.colour',                      // চলতি শাখার বারের রং (মালিক, ৬ ডিসেম্বর ২০২৬) — কাগজ নয়, কিন্তু "চলতি শাখা"-কেই বদলায়:
        //   অন্য ট্যাবে শাখা বদলালে ভুল শাখা রঙিন হত, তাই খোলার শাখার ছাপ লাগে
        'beauty.rota.copy',                   // Beauty rota: last week's shifts copied into the header branch's week
        'beauty.consent.send',                // Beauty consent: opens a consent paper in the viewed branch and sends its link
        // Beauty: the rest of the module's parameterless POST forms are pinned too - a page opened in one branch never
        // lands in another (stronger than an excuse row; each form carries @csrf, so the stamp is there)
        'beauty.commission.close',            // closes the commission month
        'beauty.commission.approve',          // approves the month's commission lines
        'beauty.commission.terms',            // a person's commission terms
        'beauty.consent.form.save',           // the consent form's questions
        'beauty.franchise.redemptions.settle', // a cross-redemption statement for one partner month
        'beauty.lapsed.call',                 // messages to lapsed guests
        'beauty.offer.winback',               // win-back messages with a coupon code
        'beauty.linen.move',                  // a linen move in the branch named on the form
        'beauty.my_calendar.issue',           // the stylist's own calendar link
        'beauty.my_calendar.revoke',          // removes that link
        'beauty.pms.settings.update',         // the hotel link of the branch named on the form
        'beauty.rota.save',                   // one shift
        'beauty.rota.remove',                 // removes one shift
    ];

    /** পাহারা কোন অনুরোধে — কেবল নতুন কাগজের POST (`*.store` আর [[CREATE_DOORS]]); সম্পাদনা (PUT/PATCH) কাগজের নিজের শাখায় থাকে। */
    public function guards(Request $request): bool
    {
        $route = (string) $request->route()?->getName();

        return $request->isMethod('POST')
            && (str_ends_with($route, '.store') || in_array($route, self::CREATE_DOORS, true))
            && ! in_array($route, self::BRANCHLESS, true);
    }

    /**
     * ছাপহীন জমার ছাড় এখনো খোলা কি না — `abos.branch_pin.grace_until` (ISO তারিখ-সময়)।
     *
     * ⓘ খালি = কড়া, আর সেটাই ডিফল্ট। ⚠️ ভুল লেখা তারিখও কড়া — ছাড় কেবল স্পষ্ট করে দিলে।
     */
    public function inGrace(): bool
    {
        $until = trim((string) config('abos.branch_pin.grace_until', ''));

        if ($until === '') {
            return false;
        }

        try {
            return now()->lessThan(Carbon::parse($until));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * বোতামের চিরকুট — এই মানুষ, এই কোম্পানি, এই দরজা, এই শাখা; একবারই, ৩০ মিনিট।
     *
     * ⭐ এনক্রিপ্ট করা (Laravel-এর AES + MAC, `APP_KEY`) — বদলালে খোলে না, তাই অন্য শাখার নাম বসিয়ে বানানো যায় না।
     * একবারের নিশ্চয়তা `submitted_forms`-এর ইউনিক টোকেনে, `_once`-এর একই যন্ত্র ([[spend()]])।
     */
    public function offer(User $user, int $companyId, int $branchId, string $route, string $path): string
    {
        return Crypt::encryptString((string) json_encode([
            'u' => (int) $user->id,
            'c' => $companyId,
            'b' => $branchId,
            'r' => $route,
            'p' => $path,
            'n' => $this->forms->newToken(),
            'e' => now()->addMinutes(self::CONFIRM_MINUTES)->getTimestamp(),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * চিরকুটটা এই অনুরোধের কি না — হলে তার ভিতরটা, নইলে `null`। ⚠️ খরচ করে না; সেটা [[spend()]]।
     *
     * @return array{u: int, c: int, b: int, r: string, p: string, n: string, e: int}|null
     */
    public function read(string $token, User $user, int $companyId, string $route, string $path): ?array
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 4, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        if (! is_array($payload) || ! is_int($payload['b'] ?? null) || ! is_string($payload['n'] ?? null)) {
            return null;
        }

        $mine = (int) ($payload['u'] ?? 0) === (int) $user->id
            && (int) ($payload['c'] ?? 0) === $companyId
            && ($payload['r'] ?? null) === $route
            && ($payload['p'] ?? null) === $path
            && (int) ($payload['e'] ?? 0) >= now()->getTimestamp();

        /** @var array{u: int, c: int, b: int, r: string, p: string, n: string, e: int} $payload */
        return $mine ? $payload : null;
    }

    /** চিরকুট খরচ — প্রথমবার `true`, আবার এলে `false`। */
    public function spend(array $payload, User $user, string $route): bool
    {
        return $this->forms->claim((string) $payload['n'], (int) $user->id, 'branch_pin:'.$route);
    }

    /**
     * আগের ইনপুট লুকানো ঘর হিসেবে — `lines[0][qty]` ধাঁচের নাম, যাতে PHP ঠিক একই গড়ন ফিরে পায়।
     *
     * @param  array<array-key, mixed>  $input
     * @return list<array{0: string, 1: string}>
     */
    public function hiddenFields(array $input, string $prefix = ''): array
    {
        $fields = [];

        foreach ($input as $key => $value) {
            if ($prefix === '' && (in_array($key, self::META, true) || in_array($key, self::NEVER_FLASHED, true))) {
                continue;
            }

            $name = $prefix === '' ? (string) $key : $prefix.'['.$key.']';

            if (is_array($value)) {
                array_push($fields, ...$this->hiddenFields($value, $name));

                continue;
            }

            if ($value === null || is_scalar($value)) {
                $fields[] = [$name, is_bool($value) ? ($value ? '1' : '0') : (string) $value];
            }
        }

        return $fields;
    }

    /** শাখার নাম মানুষের ভাষায় — শাখা না থাকলে "কোনো শাখা নয়"। */
    public function nameOf(?int $branchId): string
    {
        $branch = $branchId === null ? null : Branch::acrossAllCompanies()->whereKey($branchId)->first();

        return $branch instanceof Branch ? $branch->name() : __('core.branch_pin.no_branch');
    }
}
