<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Core\ListFilter\Facets;
use App\Core\Support\DateFormat;
use App\Core\Support\PhoneInput;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ⭐ দামের ইতিহাসের দুই পাতার ছাঁকনি — কবে আর কে বদলেছেন (মালিক, ৩১ ডিসেম্বর ২০২৬: "প্রতিটা তালিকায় ফিল্টার")।
 *
 * ⓘ সারি অডিট-খাতা থেকে গড়া, এক পণ্যের কয়েকটা — তাই ছাঁকা হয় গড়া সারিতেই, নতুন কোয়েরি নয়।
 */
final class PriceHistoryFilter
{
    /**
     * @param  iterable<int, object>  $rows  `when` (তারিখ-সময় বা null) আর `user` (নাম বা null) থাকা সারি
     * @return array{rows: Collection<int, object>, filters: array<string, mixed>}
     */
    public static function on(iterable $rows, Request $request, string $who): array
    {
        $rows = Collection::make($rows);
        $names = $rows->map(fn (object $row): string => (string) data_get($row, 'user'))->filter()->unique()->sort()->values()->all();
        $from = DateFormat::plainDay($request->query('from'));
        $to = DateFormat::plainDay($request->query('to'));
        $name = PhoneInput::text($request, 'who');

        $shown = $rows->filter(function (object $row) use ($from, $to, $name, $names): bool {
            $when = data_get($row, 'when');
            $day = $when === null ? null : Carbon::parse($when)->toDateString();

            return ($from === null || ($day !== null && $day >= $from))
                && ($to === null || ($day !== null && $day <= $to))
                && (! in_array($name, $names, true) || data_get($row, 'user') === $name);
        })->values();

        return ['rows' => $shown, 'filters' => Facets::panel([
            Facets::dates(__('core.list_filter.date')),
            Facets::pick('who', $who, array_combine($names, $names)),
        ], $request)];
    }
}
