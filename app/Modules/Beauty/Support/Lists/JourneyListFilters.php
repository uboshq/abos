<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\FilterSet;
use App\Core\Support\PhoneInput;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * ⭐ ডেস্কের "এখন কোথায়"-এর ছাঁকনি ([[JourneyController::desk()]]) — শাখা আর অবস্থা (এখন চলছে / পরের ধাপের অপেক্ষায় / শেষ)।
 * ⓘ তালিকাটা কোয়েরি নয়, আজকের যাত্রার সারি ([[SpaJourney::today()]]) — তাই প্যানেল গোনা ছাড়া ([[Panel::plain()]]),
 *   আর বাছাটা [[keep()]] সারিতে খাটায়। ঘরের নাম পুরনো চাবিই (`branch`)।
 */
final class JourneyListFilters
{
    /** @param  array<int, string>  $branches */
    public static function set(array $branches, int $here): FilterSet
    {
        $branch = [];
        foreach ($branches as $id => $name) {
            $branch[(string) $id] = ['label' => $name, 'apply' => fn (Builder $q) => $q];
        }

        return new FilterSet([
            (new ChoiceFacet('branch', __('beauty::list.filter.branch'), $branch, multi: false, default: (string) $here, counted: false))->look('teal', '◈'),
            (new ChoiceFacet('jstate', __('beauty::list.filter.state'), [
                'now' => ['label' => __('beauty::journey.states.now'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q],
                'waiting' => ['label' => __('beauty::journey.waiting'), 'tone' => 'amber', 'apply' => fn (Builder $q) => $q],
                'done' => ['label' => __('beauty::journey.states.done'), 'tone' => 'slate', 'apply' => fn (Builder $q) => $q],
            ], counted: false))->look('green', '●'),
        ]);
    }

    /**
     * অবস্থা আর খোঁজা সারিতে।
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<int, Customer>  $guests
     * @return list<array<string, mixed>>
     */
    public static function keep(array $rows, Request $request, $guests): array
    {
        $raw = $request->query('jstate');
        $states = array_values(array_intersect(is_array($raw) ? array_map('strval', $raw) : (is_scalar($raw) && $raw !== '' ? [(string) $raw] : []), ['now', 'waiting', 'done']));
        $q = mb_strtolower(trim(PhoneInput::text($request, 'q', '')));

        return array_values(array_filter($rows, function (array $j) use ($states, $q, $guests): bool {
            $state = $j['current'] !== null ? 'now' : ($j['next'] !== null ? 'waiting' : 'done');
            if ($states !== [] && ! in_array($state, $states, true)) {
                return false;
            }
            if ($q === '') {
                return true;
            }
            $g = $guests->get($j['appointment']->customer_id);

            return $g !== null && (str_contains(mb_strtolower((string) $g->name()), $q) || str_contains((string) $g->phone, $q));
        }));
    }
}
