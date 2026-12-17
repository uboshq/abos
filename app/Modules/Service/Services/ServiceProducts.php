<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের বিলের সেবা পণ্য — মজুরি, রোগনির্ণয়ের ফি, আনা-নেওয়া, সেবা চুক্তি (CO/মালিক, ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ সেটিংয়ে কোড ফাঁকা থাকলে প্রথমবার দরকারেই নিজে একটা সেবা পণ্য খোলে আর কোডটা সেটিংয়ে বসায় — হাতে কিছু বসাতে হয় না।
 * ⓘ কোম্পানির সারিতে তালা দিয়ে, তালার ভিতরে সেটিং আবার পড়ে — দুই কাউন্টার একসাথে চাইলেও একটাই পণ্য খোলে।
 * ⓘ ঠিক সেই কোডের সেবা পণ্য আগে থেকে থাকলে সেটাই নেয়; কোডটা মালপত্রের হলে পাশে নতুন কোড (-2, -3…)।
 * ⛔ আগের কোনো পণ্যে হাত দেয় না। মালিক নিজে কোড বসালে সেটাই মানে — সে কোড ভুল হলে থামে, নিজে বদলায় না।
 */
final class ServiceProducts
{
    /** @var array<string, array{0: string, 1: string, 2: string}> সেটিং → [কোড, ইংরেজি নাম, বাংলা নাম] */
    public const DEFAULTS = [
        'service.labour_code' => ['SVC-LABOUR', 'Repair labour', 'মেরামতের মজুরি'],
        'service.diagnosis_code' => ['SVC-DIAG', 'Diagnosis fee', 'রোগনির্ণয়ের ফি'],
        'service.trip_code' => ['SVC-TRIP', 'Pickup and drop-off', 'যন্ত্র আনা-নেওয়া'],
        'service.contract_code' => ['SVC-AMC', 'Service contract', 'সেবা চুক্তি'],
        'service.storage_code' => ['SVC-STORE', 'Storage of an uncollected device', 'নিতে না আসা যন্ত্র রাখার খরচ'],
    ];

    public function __construct(private readonly SettingsService $settings) {}

    public function for(string $key, string $errorField = 'bill'): Product
    {
        if (! isset(self::DEFAULTS[$key])) {
            throw new \InvalidArgumentException("Not a service product setting: {$key}");
        }

        $found = $this->configured($key, $errorField);

        return $this->withTax($found ?? DB::transaction(function () use ($key, $errorField): Product {
            Company::query()->whereKey(CompanyContext::id())->lockForUpdate()->first();

            return $this->configured($key, $errorField) ?? $this->open($key);
        }));
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ২৪ (১৯ ডিসেম্বর ২০২৬) — মজুরি, রোগনির্ণয়ের ফি আর আনা-নেওয়ার খরচে ভ্যাট: সেটিং `service.tax_code`-এ
     *   কর-তালিকার কোড দিলে সেবা পণ্যে সেই কর বসে, তাই কাউন্টারের বিল আর মূসকের হিসাব নিজে থেকেই ভ্যাট ধরে।
     *   ⛔ আগে সার্ভিসের নিজে খোলা সেবা পণ্যে কোনো কর থাকত না — মজুরির ভ্যাট বিলে উঠত না।
     *   ⓘ কেবল ফাঁকা হলে বসায় — কেউ হাতে কর বেছে রাখলে সেটা বদলায় না। কোড না মিললে কিছু করে না।
     */
    private function withTax(Product $product): Product
    {
        $code = trim((string) $this->settings->get('service.tax_code', ''));
        if ($code === '' || $product->tax_id !== null) {
            return $product;
        }

        $tax = \App\Modules\MasterData\Models\Tax::query()->where('code', $code)->where('is_active', true)->first();
        if ($tax !== null) {
            $product->forceFill(['tax_id' => $tax->id])->save();
        }

        return $product;
    }

    /** ⓘ সেটিংয়ে কোড থাকলে সেই পণ্য; ফাঁকা হলে null */
    private function configured(string $key, string $errorField): ?Product
    {
        $code = trim((string) $this->settings->get($key, ''));
        if ($code === '') {
            return null;
        }
        $product = Product::query()->where('code', $code)->first();
        if ($product === null || ! $product->isService()) {
            throw ValidationException::withMessages([$errorField => __('service::validation.service_product_missing', [
                'setting' => __('service::settings.'.str_replace('service.', '', $key)),
            ])]);
        }

        return $product;
    }

    private function open(string $key): Product
    {
        [$base, $en, $bn] = self::DEFAULTS[$key];

        $code = $base;
        for ($n = 2; ; $n++) {
            $same = Product::query()->where('code', $code)->first();
            if ($same === null) {
                $product = Product::query()->create([
                    'code' => $code, 'name_en' => $en, 'name_bn' => $bn, 'is_service' => true,
                    'status' => DocumentStatus::CONFIRMED, 'is_active' => true, 'created_by' => auth()->id(),
                ]);
                break;
            }
            if ($same->isService()) {
                $product = $same;
                break;
            }
            $code = $base.'-'.$n;
        }

        $this->settings->set($key, $code);

        return $product;
    }
}
