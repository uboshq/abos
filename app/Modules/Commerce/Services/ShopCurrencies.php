<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\Money;
use App\Core\Support\PhoneInput;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\MasterData\Models\Currency;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * ⭐ D6 মাল্টি-কারেন্সি (30 Dec 2026) — দেখানোর মুদ্রা।
 *
 * ⓘ হার মাস্টার ডেটার নিজের ([[Currency::rateOn()]]: ১ বিদেশি = কত টাকা); আজ হার না থাকলে সেই মুদ্রা দেখানো হয় না।
 * ⛔ দাম, অর্ডার, বিল, পেমেন্ট সবই টাকায় — এখানে কেবল দেখানো (≈) আর অর্ডারে "কী দেখেছিলেন" লেখা।
 */
final class ShopCurrencies
{
    /** @return Collection<int, Currency> দোকানে চালু, আজ হার আছে এমন মুদ্রা */
    public function options(Storefront $shop): Collection
    {
        $codes = array_values(array_filter((array) ($shop->show_currencies ?? [])));

        // ⓘ মাস্টার ডেটার "একাধিক মুদ্রা" বন্ধ থাকলে হারের পর্দাও বন্ধ — দোকানেও নয়
        if ($codes === [] || ! (bool) app(SettingsService::class)->get('master_data.multi_currency_enabled')) {
            return collect();
        }

        return Currency::query()->where('is_active', true)->where('is_default', false)->whereIn('code', $codes)->orderBy('code')->get()
            ->filter(fn (Currency $c) => ($r = $this->rate($c)) !== null && bccomp($r, '0', 6) > 0)->values();
    }

    /** ⓘ ?cur=USD সেশনে মনে রাখা; ?cur=BDT বা অচেনা = দোকানের মুদ্রা */
    public function remember(Request $request, Storefront $shop): void
    {
        if (! $request->has('cur')) {
            return;
        }

        $code = strtoupper(substr(PhoneInput::text($request, 'cur'), 0, 3));
        $key = 'commerce.cur.'.$shop->id;
        $this->options($shop)->contains('code', $code) ? $request->session()->put($key, $code) : $request->session()->forget($key);
    }

    public function chosen(Request $request, Storefront $shop): ?Currency
    {
        $code = $request->session()->get('commerce.cur.'.$shop->id);

        return is_string($code) ? $this->options($shop)->firstWhere('code', $code) : null;
    }

    /** ⓘ টাকা → বিদেশি মুদ্রা (দেখানোর জন্য, মুদ্রার দশমিকে) */
    public function show(string $amount, Currency $currency): string
    {
        $rate = (string) $this->rate($currency);
        $places = max(0, min(4, (int) $currency->decimal_places));

        // ⓘ বিদেশি মুদ্রা — হাজারে কমা (1,234,567.89), লাখের ধাঁচ নয়; float ছাড়া (bcmath)
        $rounded = Money::round(bcdiv($amount, $rate, $places + 2), $places);
        $negative = str_starts_with($rounded, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($rounded, '-'), 2), 2, '');

        return ($negative ? '-' : '').strrev(implode(',', str_split(strrev($whole), 3))).($places > 0 ? '.'.$fraction : '');
    }

    /**
     * ⓘ হার প্রতি অনুরোধে প্রতি মুদ্রায় একবারই পড়া (abos-64: ৫০০ পণ্যের পাতায় প্রতিটা দামে আবার পড়া হতো)।
     *    মনে রাখা অনুরোধের নিজের ঝুলিতে — পরের অনুরোধ বা সারির কাজ পুরনো হার পায় না।
     */
    public function rate(Currency $currency): ?string
    {
        $memo = request()->attributes->get('commerce.rates', []);
        $key = $currency->id.'|'.today()->toDateString();

        if (! array_key_exists($key, $memo)) {
            $r = $currency->rateOn();
            $memo[$key] = $r === null ? null : (string) $r;
            request()->attributes->set('commerce.rates', $memo);
        }

        return $memo[$key];
    }

    /** ⓘ অর্ডারে লেখা: ক্রেতা কোন মুদ্রা আর হারে দেখেছিলেন (বিল টাকাতেই) */
    public function stamp(Request $request, Storefront $shop, OnlineOrder $order): void
    {
        $currency = $this->chosen($request, $shop);

        if ($currency !== null) {
            $order->forceFill(['shown_currency' => $currency->code, 'shown_rate' => (string) $this->rate($currency)])->save();
        }
    }
}
