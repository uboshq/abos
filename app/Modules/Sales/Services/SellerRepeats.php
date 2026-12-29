<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Services\SettingsService;
use App\Modules\Sales\Models\TradeIn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ একই NID দিয়ে অল্প দিনে বারবার পুরনো ফোন — চোরাই মালের চেনা লক্ষণ (পুরনো-পণ্য-বিক্রেতা-পরিকল্পনা, ধাপ ৪; ২৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কেবল সতর্কতা — কেনা থামে না; কাউন্টারে লাল লেখা, ম্যানেজারের সইয়ের পাতায় এক সারি, আর বিক্রেতার তালিকায় ছাঁকনি।
 * ⓘ শুরুতে বন্ধ (`sales.seller_repeat_limit` = ০); দোকান নিজে সংখ্যা আর দিন বসায়।
 * ⛔ গোনা সব শাখা আর সব গ্রাহক-নাম মিলিয়ে — শাখা বা নাম বদলে একই মানুষ যেন চোখ এড়াতে না পারে; ফেরে কেবল সংখ্যা, কাগজ নয়।
 */
final class SellerRepeats
{
    /** ⓘ ফাঁক বা হাইফেন দিয়ে লেখা একই নম্বর — একই NID */
    private const PLAIN = "REPLACE(REPLACE(seller_nid, ' ', ''), '-', '')";

    public function __construct(private readonly SettingsService $settings) {}

    public function limit(): int
    {
        return max(0, (int) ($this->settings->get('sales.seller_repeat_limit', 0) ?: 0));
    }

    public function days(): int
    {
        return max(1, (int) ($this->settings->get('sales.seller_repeat_days', 30) ?: 30));
    }

    /**
     * এই NID থেকে আরেকটা কিনলে সীমা ছাড়ায় কি — ছাড়ালে লেখাটা, নইলে `null`।
     */
    public function warning(?string $nid): ?string
    {
        $limit = $this->limit();
        $nid = self::plain($nid);
        if ($limit === 0 || $nid === '') {
            return null;
        }

        $n = $this->recent()->whereRaw(self::PLAIN.' = ?', [$nid])->count();

        return $n < $limit ? null : (string) __('sales::used_seller.repeat_warning', ['n' => $n, 'days' => $this->days(), 'limit' => $limit]);
    }

    /**
     * তালিকার ছাঁকনি — যে গ্রাহকের কোনো NID এই ক'দিনে সীমার বেশি বার এসেছে।
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $customers
     */
    public function onlyRepeated(Builder $customers): void
    {
        $often = $this->recent()->whereNotNull('seller_nid')->where('seller_nid', '!=', '')
            ->groupBy(DB::raw(self::PLAIN))->havingRaw('COUNT(*) > ?', [$this->limit()])
            ->selectRaw(self::PLAIN.' AS nid')->pluck('nid');

        $customers->whereIn('customers.id', TradeIn::query()->whereIn(DB::raw(self::PLAIN), $often)->select('customer_id'));
    }

    private static function plain(?string $nid): string
    {
        return str_replace([' ', '-'], '', trim((string) $nid));
    }

    /** @return Builder<TradeIn> */
    private function recent(): Builder
    {
        return TradeIn::acrossBranches()->withoutGlobalScope(TradeIn::DEALER_WALL)
            ->whereIn('status', [TradeIn::SPENT, TradeIn::DONE])
            ->where('trx_date', '>=', now()->subDays($this->days())->toDateString());
    }
}
