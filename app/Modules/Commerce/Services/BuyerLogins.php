<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Services\DuplicateGuard;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\BuyerCode;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ক্রেতার লগইন — ফোনে এককালীন কোড (OTP), D5খ (22 Dec 2026)।
 *
 * ⓘ ক্রেতা = ABOS-এর গ্রাহক, দোকানের শাখায় ফোনে চেনা ([[WebBuyers::known()]]) — আলাদা পাসওয়ার্ড বা ব্যবহারকারী নেই।
 *    লগইন মানে সেশনে "এই দোকানে এই গ্রাহক" ([[SESSION]] + দোকানের id); অ্যাপের ব্যবহারকারীর লগইনের সাথে কোনো যোগ নেই।
 * ⛔ কোড কোথাও সরাসরি নেই — HMAC (অ্যাপের চাবি, দোকান আর ফোনসহ); ১০ মিনিট, ৫ ভুল চেষ্টায় শেষ, একবারই।
 * ⛔ ফোন আন্দাজ ঠেকানো: চেনা হোক বা না হোক উত্তর একই; SMS কেবল চেনা ফোনে। একই ফোনে ১৫ মিনিটে ৩টার বেশি কোড নয়।
 * ⓘ SMS কোম্পানির নিজের SMS সারিতে ([[SmsOutboxService]]) — কোম্পানির ফোন সেটা পাঠায়।
 */
final class BuyerLogins
{
    public const SESSION = 'commerce_buyer.';

    public const MINUTES = 10;

    public const TRIES = 5;

    public const CODES_PER_WINDOW = 3;

    public const WINDOW_MINUTES = 15;

    public function __construct(
        private readonly WebBuyers $buyers,
        private readonly SmsOutboxService $sms,
        private readonly TradeMembers $members,
    ) {}

    /** @param  bool  $anyPhone গ্যাপ ৬১ — বড় COD-র কোড: অচেনা (নতুন) ক্রেতার ফোনেও যায় */
    public function sendCode(Storefront $shop, string $phone, ?string $ip, bool $anyPhone = false): void
    {
        $needle = DuplicateGuard::normalisePhone($phone);

        if (strlen($needle) < 9) {
            throw ValidationException::withMessages(['phone' => __('commerce::checkout.refuse.phone')]);
        }

        $recent = BuyerCode::query()->where('storefront_id', $shop->id)->where('phone', $needle)
            ->where('created_at', '>=', now()->subMinutes(self::WINDOW_MINUTES))->count();

        if ($recent >= self::CODES_PER_WINDOW) {
            throw ValidationException::withMessages(['phone' => __('commerce::account.refuse.too_many_codes')]);
        }

        $code = (string) random_int(100000, 999999);

        $row = BuyerCode::query()->create([
            'company_id' => CompanyContext::id(),
            'storefront_id' => $shop->id,
            'phone' => $needle,
            'code_hash' => $this->hash($shop, $needle, $code),
            'expires_at' => now()->addMinutes(self::MINUTES),
            'ip' => $ip,
        ]);

        if ($anyPhone) {
            // ⓘ $needle শেষ ৯ অঙ্ক (মেলানোর চাবি) — SMS যায় লেখা পুরো নম্বরে
            $this->sms->queue(substr((string) preg_replace('/\D+/', '', $phone), 0, 20), __('commerce::cod_check.sms', ['shop' => $shop->name(), 'code' => $code, 'minutes' => self::MINUTES]),
                'commerce_cod_code', $row->id);

            return;
        }

        $customer = $this->buyers->known($shop, $phone);
        // ⭐ গ্যাপ ৫ — B2B প্রতিষ্ঠানের লোক নিজের ফোনে ([[TradeMembers::byPhone()]]); কোড যায় তাঁর ফোনেই
        $member = $customer === null ? $this->members->byPhone($shop, $phone) : null;
        $to = $member !== null ? $member->phone : (string) $customer?->phone;
        $customer ??= $member?->customer;

        // ⓘ অচেনা বা বন্ধ ফোনে SMS নেই — উত্তর তবু একই ([[sendCode()]]-এর ডাকে কোনো পার্থক্য নেই)
        if ($customer !== null && (bool) $customer->is_active) {
            $this->sms->queue($to, __('commerce::account.sms', ['shop' => $shop->name(), 'code' => $code, 'minutes' => self::MINUTES]),
                'commerce_login', $row->id);
        }
    }

    public function verify(Storefront $shop, string $phone, string $code): Customer
    {
        $wrong = fn () => ValidationException::withMessages(['code' => __('commerce::account.refuse.code_wrong')]);
        $ok = $this->confirm($shop, $phone, $code);

        $customer = $ok ? ($this->buyers->known($shop, $phone) ?? $this->members->byPhone($shop, $phone)?->customer) : null;

        if ($customer === null || ! (bool) $customer->is_active) {
            throw $wrong();
        }

        return $customer;
    }

    /** ⓘ কোডটা এই ফোনের, মেয়াদে আর আগে খাটানো নয় — মিললে খাটানো হয় (একবারই); গ্যাপ ৬১-এর COD কোডও এটা */
    public function confirm(Storefront $shop, string $phone, string $code): bool
    {
        $needle = DuplicateGuard::normalisePhone($phone);

        return DB::transaction(function () use ($shop, $needle, $code) {
            $row = BuyerCode::query()->where('storefront_id', $shop->id)->where('phone', $needle)
                ->whereNull('used_at')->where('expires_at', '>', now())->latest('id')->lockForUpdate()->first();

            if ($row === null || $row->tries >= self::TRIES) {
                return false;
            }

            $match = hash_equals($row->code_hash, $this->hash($shop, $needle, trim($code)));
            $row->forceFill($match ? ['used_at' => now(), 'tries' => $row->tries + 1] : ['tries' => $row->tries + 1])->save();

            return $match;
        });
    }

    public function logIn(Request $request, Storefront $shop, Customer $customer): void
    {
        // ⓘ লগইনে নতুন সেশন-আইডি — আগের আইডি কেউ জানলেও কাজে লাগে না
        $request->session()->regenerate();
        $request->session()->put(self::SESSION.$shop->id, $customer->id);
    }

    public function logOut(Request $request, Storefront $shop): void
    {
        $request->session()->forget([self::SESSION.$shop->id, TradeMembers::SESSION.$shop->id]);
        $request->session()->regenerateToken();
    }

    /** ⓘ এই দোকানে লগইন করা ক্রেতা — গ্রাহক বন্ধ হলে বা অন্য শাখায় সরলে আর নয় */
    public function current(Request $request, Storefront $shop): ?Customer
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION.$shop->id) : null;

        if (! is_int($id)) {
            return null;
        }

        $customer = Customer::query()->whereKey($id)->where('branch_id', $shop->branch_id)->first();

        if ($customer === null || ! (bool) $customer->is_active) {
            return null;
        }

        // ⛔ গ্যাপ ৫ — প্রতিষ্ঠানের লোক হিসেবে ঢোকা: লোক বন্ধ বা সরানো হলে, বা প্রতিষ্ঠান আর B2B না থাকলে, আর লগইন নেই
        //    (নইলে বন্ধ লোক "প্রতিষ্ঠান নিজে" হয়ে অনুমোদন দিতে পারতেন)
        if (is_int($request->session()->get(TradeMembers::SESSION.$shop->id))
            && ($this->members->current($request, $shop, $customer) === null || ! app(TradeBuyers::class)->isTrade($shop, $customer))) {
            return null;
        }

        return $customer;
    }

    private function hash(Storefront $shop, string $phone, string $code): string
    {
        return hash_hmac('sha256', $shop->id.'|'.$phone.'|'.$code, (string) config('app.key'));
    }
}
