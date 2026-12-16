<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\CustomerMark;
use App\Modules\Crm\Models\Mark;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * গ্রাহকের গায়ে চিহ্ন দেওয়া আর সরানো (CRM ধাপ C1)।
 *
 * ⓘ একই চিহ্ন দুবার দেওয়া হয় না। বন্ধ করা চিহ্ন নতুন করে দেওয়া যায় না, তবে আগের দেওয়াগুলো থাকে।
 * ⓘ দেওয়া আর সরানো দুটোই অডিটের খাতায় যায় ([[IsAudited]]), তাই "কে VIP বানাল" প্রশ্নের উত্তর থাকে।
 */
final class CustomerMarks
{
    public function give(Customer $customer, Mark $mark, ?int $by = null): CustomerMark
    {
        if (! $mark->is_active) {
            throw new InvalidArgumentException('This mark is switched off.');
        }

        return CustomerMark::query()->firstOrCreate(
            ['customer_id' => $customer->getKey(), 'mark_id' => $mark->getKey()],
            ['marked_by' => $by ?? auth()->id()],
        );
    }

    public function take(Customer $customer, Mark $mark): void
    {
        CustomerMark::query()->where('customer_id', $customer->getKey())->where('mark_id', $mark->getKey())
            ->get()->each->delete();
    }

    /** @return Collection<int, Mark> */
    public function of(Customer $customer): Collection
    {
        return Mark::query()
            ->whereIn('id', CustomerMark::query()->where('customer_id', $customer->getKey())->select('mark_id'))
            ->orderBy('code')->get();
    }
}
