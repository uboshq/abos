<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Retention;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * ⭐ বিউটি B4 — হারিয়ে যাওয়া গ্রাহক: শেষ হয়ে-যাওয়া ভিজিট ৬০/৯০/১২০ দিনের বেশি আগে, আর সামনে কোনো বুকিং নেই।
 * ⓘ দাগগুলো ক্রমে: ৬০ = ৬০–৮৯ দিন, ৯০ = ৯০–১১৯, ১২০ = ১২০ বা তার বেশি — একজন একটাই দাগে।
 */
final class LapsedGuests
{
    public const BANDS = [60, 90, 120];

    /** এক ক্লিকে বড়জোর এতজন — বড় তালিকা পরের দিন আবার (চাবি দিনে একবার) */
    public const MAX_SEND = 2000;

    /** @return Builder<Customer> শেষ ভিজিটসহ (`last_visit`), পুরোনোটা আগে */
    public function query(int $band, ?CarbonImmutable $today = null): Builder
    {
        $today ??= CarbonImmutable::today();
        $band = in_array($band, self::BANDS, true) ? $band : self::BANDS[0];
        $next = self::BANDS[array_search($band, self::BANDS, true) + 1] ?? null;

        $last = fn ($q) => $q->selectRaw('MAX(a.starts_at)')->from('bw_appointments as a')
            ->whereColumn('a.customer_id', 'customers.id')->where('a.state', BookingFlow::COMPLETED);

        return Customer::query()
            ->where('customers.company_id', CompanyContext::id())
            ->select('customers.*')
            ->selectSub($last, 'last_visit')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('bw_appointments as a')->whereColumn('a.customer_id', 'customers.id')
                ->where('a.state', BookingFlow::COMPLETED))
            // ⓘ সামনে বা পরে কোনো চালু বুকিং থাকলে হারানো নয়
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bw_appointments as b')->whereColumn('b.customer_id', 'customers.id')
                ->where('b.starts_at', '>=', $today->subDays($band)->startOfDay())
                ->whereNotIn('b.state', [BookingFlow::CANCELLED, BookingFlow::NO_SHOW, BookingFlow::RESCHEDULED]))
            ->when($next !== null, fn ($q) => $q->whereExists(fn ($w) => $w->selectRaw('1')->from('bw_appointments as c')
                ->whereColumn('c.customer_id', 'customers.id')->where('c.state', BookingFlow::COMPLETED)
                ->where('c.starts_at', '>=', $today->subDays($next)->startOfDay())))
            ->orderBy('last_visit');
    }
}
