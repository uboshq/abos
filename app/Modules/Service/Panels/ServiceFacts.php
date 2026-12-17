<?php

declare(strict_types=1);

namespace App\Modules\Service\Panels;

use App\Core\Contracts\ContributesFacts;
use App\Core\Panels\Fact;
use App\Modules\Service\Models\PackageSale;
use Illuminate\Support\Carbon;

/**
 * গ্রাহকের পাতায় সার্ভিসের কথা — গ্রাহক মডিউল সার্ভিসের নাম জানে না ([[FactRegistry]])।
 * ⭐ ফাঁক ১০৯: চালু প্যাকেজ আর কয়বার বাকি ("স্ক্রিন প্রোটেক্টর ২/৩")।
 */
final class ServiceFacts implements ContributesFacts
{
    public static function factsFor(string $entity, int $id): array
    {
        if ($entity !== 'customer' || ! (auth()->user()?->can('service.job.view') ?? false)) {
            return [];
        }

        $live = PackageSale::query()->with('package')->where('customer_id', $id)->where('status', 'active')->where('uses_left', '>', 0)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', Carbon::today()->toDateString()))
            ->orderBy('id')->limit(5)->get();

        return [new Fact(
            label: 'service::field.package_left_fact',
            value: $live->isEmpty() ? null : $live->map(fn (PackageSale $s) => $s->package?->name().' '.$s->uses_left.'/'.$s->uses_total)->implode(' · '),
            url: route('service.package.index', ['customer' => $id]),
            sort: 45,
        )];
    }
}
