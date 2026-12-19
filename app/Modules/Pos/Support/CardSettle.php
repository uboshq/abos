<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Services\CardClearing;
use App\Modules\Sales\Services\CardSettlements;
use Illuminate\Support\Collection;

/**
 * ⭐ রিটেইলের "কার্ড ও বিকাশের টাকা মেলানো" — কোন পদ্ধতি আসে, আর সারিটা কখন দেখা যায় (CO, ২১ ডিসেম্বর ২০২৬; মালিকের বিকল্প খ, ১৩ ডিসেম্বর)।
 *
 * ⓘ কাউন্টারের কার্ড/MFS রসিদ clearing-এ বসে ([[CardClearing]]); ব্যাংকে তোলার ইঞ্জিন বিক্রয়ের [[CardSettlements]]। কমার্সের মেলানোর
 *   পাতা কেবল গেটওয়ে আর কুরিয়ারের পদ্ধতি নেয়, আর কমার্স Managio-তে বন্ধ — তাই কাউন্টারের টাকার নিজের পাতা রিটেইলে।
 * ⓘ সারি দেখা যায় যখন চালু কার্ড/MFS পদ্ধতি আছে, বা কোনো পদ্ধতির টাকা clearing-এ অপেক্ষায় (পদ্ধতি পরে বন্ধ হলেও)।
 */
final class CardSettle
{
    /** @return Collection<int, PaymentMethod> পাতার পদ্ধতি — চালু কার্ড/MFS, আর বন্ধ হলেও যার টাকা এখনো clearing-এ */
    public static function methods(): Collection
    {
        $clearing = app(CardClearing::class);
        $settlements = app(CardSettlements::class);

        return PaymentMethod::query()->whereIn('kind', PaymentMethod::SETTLES_LATER)->orderBy('code')->get()
            ->filter(fn (PaymentMethod $m) => $clearing->settlesLater($m)
                && ($m->is_active || $settlements->waitingReceipts($m)->isNotEmpty()))
            ->values();
    }

    /** ⓘ মেনুর সারি — `shown_when` */
    public static function shown(): bool
    {
        return PaymentMethod::query()->whereIn('kind', PaymentMethod::SETTLES_LATER)->whereNotNull('account_id')
            ->where('is_active', true)->exists()
            || self::methods()->isNotEmpty();
    }
}
