<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\FilterSet;
use App\Core\Support\PhoneInput;
use App\Modules\Beauty\Models\QueueTicket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * ⭐ আজকের ওয়াক-ইন লাইনের ছাঁকনি ([[QueueController::index()]]) — অবস্থা (অপেক্ষায় / সেবায় / শেষ / চলে গেছেন), খোঁজা টোকেন-নাম-ফোনে।
 * ⓘ অপেক্ষার ক্রম লাইন-ইঞ্জিনের (অগ্রাধিকার, তারপর নম্বর) — তাই সারিগুলো আগে সাজানো আসে, প্যানেল গোনা ছাড়া ([[Panel::plain()]]),
 *   বাছা সারিতে খাটে ([[keep()]])।
 */
final class QueueListFilters
{
    public const STATES = ['waiting', 'serving', 'done', 'left'];

    public static function set(): FilterSet
    {
        $tone = ['waiting' => 'amber', 'serving' => 'green', 'done' => 'teal', 'left' => 'red'];
        $options = [];
        foreach (self::STATES as $s) {
            $options[$s] = ['label' => __('beauty::list.queue.'.$s), 'tone' => $tone[$s], 'apply' => fn (Builder $q) => $q];
        }

        return new FilterSet([(new ChoiceFacet('qstate', __('beauty::list.filter.state'), $options, counted: false))->look('amber', '●')]);
    }

    /** টিকিটের তালিকার ঘর — "ডাকা হয়েছে" অপেক্ষারই অংশ */
    public static function stateOf(QueueTicket $t): string
    {
        return match ($t->state) {
            QueueTicket::SERVING => 'serving',
            QueueTicket::DONE => 'done',
            QueueTicket::LEFT => 'left',
            default => 'waiting',
        };
    }

    /**
     * @param  Collection<int, QueueTicket>  $rows
     * @return Collection<int, QueueTicket>
     */
    public static function keep(Collection $rows, Request $request): Collection
    {
        $raw = $request->query('qstate');
        $states = array_values(array_intersect(is_array($raw) ? array_map('strval', $raw) : (is_scalar($raw) && $raw !== '' ? [(string) $raw] : []), self::STATES));
        $q = mb_strtolower(trim(PhoneInput::text($request, 'q', '')));

        return $rows->filter(function (QueueTicket $t) use ($states, $q): bool {
            if ($states !== [] && ! in_array(self::stateOf($t), $states, true)) {
                return false;
            }

            return $q === '' || str_contains(mb_strtolower($t->token().' '.$t->name.' '.$t->phone), $q);
        })->values();
    }
}
