<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Services\SettingsService;
use App\Modules\SalesIntel\Models\Entry;
use Illuminate\Support\Carbon;

/**
 * এন্ট্রির নিয়ম — কোন ধরনে কোন পথ খোলা (মালিক, ১ ডিসেম্বর ২০২৬: *"একটা সুইচ রাখতে হবে যদি কেউ ম্যান্ডেটরি দিতে চায়"*)।
 *
 * - প্রাইমারি: `sales_intel.primary_product_required` চালু → কেবল পণ্য ধরে; বন্ধ → পণ্য ধরে বা মোট টাকায়।
 * - সেকেন্ডারি: `sales_intel.secondary_product_required` — একই, আলাদা সুইচ।
 * - ডেলিভারি আর ফেরত: সবসময় পণ্য ধরে (কোন মাল পৌঁছাল/ফিরল — টাকায় প্রশ্নটার উত্তর হয় না)।
 * - আদায়: সবসময় মোট টাকায় (টাকার হিসাব, পণ্য নেই)।
 * ⛔ একই দিনে একই ডিস্ট্রিবিউটরের একই ধরনের এন্ট্রিতে দুই পথ মেশে না ([[mixesModes()]]) — মোট টাকা আর পণ্যের যোগফল
 *    একসাথে বসলে পণ্যের রিপোর্ট আর মোট আর মিলত না।
 */
final class EntryRules
{
    public function __construct(private readonly SettingsService $settings) {}

    /** @return list<string> এই ধরনে যে পথগুলো খোলা */
    public function modesFor(string $kind): array
    {
        return match ($kind) {
            'primary' => $this->settings->get('sales_intel.primary_product_required') ? ['product'] : ['product', 'value'],
            'secondary' => $this->settings->get('sales_intel.secondary_product_required') ? ['product'] : ['product', 'value'],
            'delivery', 'return' => ['product'],
            'collection' => ['value'],
            default => [],
        };
    }

    public function allows(string $kind, string $mode): bool
    {
        return in_array($mode, $this->modesFor($kind), true);
    }

    /** একই দিন, একই ডিস্ট্রিবিউটর, একই ধরন — অন্য পথের (বাতিল নয় এমন) এন্ট্রি আছে কি */
    public function mixesModes(string $kind, string $mode, int $distributorId, Carbon|string $date, ?int $ignoreId = null): bool
    {
        return Entry::query()
            ->where('kind', $kind)
            ->where('distributor_id', $distributorId)
            ->whereDate('entry_date', $date)
            ->where('mode', '!=', $mode)
            ->where('status', '!=', 'rejected')
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }
}
