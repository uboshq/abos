<?php

namespace App\Modules\Beauty\Support;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\FieldsFacet;
use App\Core\ListFilter\FilterSet;
use App\Modules\Beauty\Models\Academy\Batch;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Beauty\Models\ShopFloor\Incident;
use App\Modules\Beauty\Models\ShopFloor\ShopChecklist;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * ⭐ বিউটির প্রতিটা তালিকার ছাঁকনি — ABOS-এর এক ছাঁচ ([[FilterSet]], [[Panel::of()]], [[x-ui.filter-layout]]); মালিক, ১৯ ডিসেম্বর ২০২৬:
 * "আমাদের নিয়মে ফিল্টারের বারটাও দেও নাই কোনো জায়গায়"।
 *
 * ⓘ প্রতিটা বিকল্প নিজের শর্ত বয় — কন্ট্রোলার `$set->apply()` দিয়ে তালিকা ছাঁকে, আর [[Panel::of()]] একই শর্তে প্রতিটা বিকল্পের পাশের
 *   সংখ্যা গোনে (কন্ট্রোলারের `$base` — কোম্পানি আর শাখার দেয়াল সেখানেই)। তাই সংখ্যা আর তালিকা কখনো দুই কথা বলে না।
 * ⓘ চাবিগুলো আগের ঠিকানার মতোই (`state`, `kind`, `branch`, `from`/`to`, `period`) — পুরনো লিংক আর হোমের সারি একই তালিকা খোলে।
 * ⓘ যে পাতা কোয়েরি নয়, হিসাবের সারি দেখায় (হাজিরা, দিন-শেষ, গ্রুপ, চুক্তির পাতা, রোস্টার), তার প্যানেল [[Facets::panel()]] — সংখ্যা ছাড়া।
 */
final class BeautyListFilters
{
    /** @param array<int, string> $branches */
    public static function batches(array $branches): FilterSet
    {
        return new FilterSet(array_values(array_filter([
            BeautyLists::choice('state', __('beauty::academy.f.state'), self::labels(Batch::STATES, 'beauty::academy.state.'), 'state', 'violet'),
            self::branch($branches),
            BeautyLists::dates('starts_on', __('beauty::academy.f.starts_on')),
        ])));
    }

    /** ব্যাচের ছাত্র */
    public static function students(): FilterSet
    {
        return new FilterSet([
            BeautyLists::choice('state', __('beauty::academy.f.state'), self::labels(['active', 'completed', 'dropped'], 'beauty::academy.state.'), 'state', 'violet'),
            BeautyLists::choice('certified', __('beauty::academy.certificate'), ['1' => __('beauty::shopfloor.yes'), '0' => __('beauty::shopfloor.no')], 'certificate_no', 'green', '✓',
                fn (Builder $q, string $v) => $v === '1' ? $q->whereNotNull('certificate_no') : $q->whereNull('certificate_no')),
        ]);
    }

    public static function courses(): FilterSet
    {
        return new FilterSet([
            BeautyLists::choice('active', __('beauty::shopfloor.f.active'), ['1' => __('beauty::shopfloor.yes'), '0' => __('beauty::shopfloor.no')], 'active', 'green', '✓'),
        ]);
    }

    public static function agreements(): FilterSet
    {
        return new FilterSet([
            BeautyLists::choice('state', __('beauty::franchise.f.state'), self::labels(FranchiseAgreement::STATES, 'beauty::franchise.state.'), 'state', 'violet'),
            BeautyLists::choice('type', __('beauty::franchise.f.type'), self::labels(FranchiseAgreement::TYPES, 'beauty::franchise.type.'), 'type', 'blue'),
            BeautyLists::dates('starts_on', __('beauty::franchise.f.starts_on')),
        ]);
    }

    /** @param array<int, string> $branches @param array<int, string> $checklists */
    public static function inspections(array $branches, array $checklists): FilterSet
    {
        return new FilterSet(array_values(array_filter([
            self::branch($branches),
            BeautyLists::choice('checklist', __('beauty::franchise.insp.f.checklist'), $checklists, 'checklist_id', 'violet', '☑'),
            BeautyLists::dates('inspected_at', __('beauty::franchise.insp.f.inspected_at')),
        ])));
    }

    /** @param array<int, string> $companies */
    public static function redemptions(array $companies): FilterSet
    {
        return new FilterSet([
            self::month('period', __('beauty::franchise.xr.f.period'), null, true),
            BeautyLists::choice('to_company', __('beauty::franchise.xr.f.to_company'), $companies, 'to_company_id', 'teal', '🏢'),
            BeautyLists::choice('open', __('beauty::franchise.xr.f.state'), ['open' => __('beauty::franchise.xr.open'), 'settled' => __('beauty::franchise.xr.settled')], 'settled_at', 'amber', '●',
                fn (Builder $q, string $v) => $v === 'open' ? $q->whereNull('settled_at') : $q->whereNotNull('settled_at')),
            BeautyLists::dates('redeemed_at', __('beauty::franchise.xr.f.redeemed_on')),
        ]);
    }

    /** @param array<int, string> $branches */
    public static function commission(string $period, array $branches): FilterSet
    {
        return new FilterSet(array_values(array_filter([
            self::month('period', __('beauty::commission.period'), $period, false),
            self::branch($branches),
            BeautyLists::choice('state', __('beauty::commission.f.state'), (array) __('beauty::commission.state'), 'state', 'violet'),
            BeautyLists::choice('source', __('beauty::commission.f.source'), (array) __('beauty::commission.source'), 'source', 'blue', '◆'),
        ])));
    }

    public static function statement(string $period): FilterSet
    {
        return new FilterSet([
            self::month('period', __('beauty::commission.period'), $period, false),
            BeautyLists::choice('state', __('beauty::commission.f.state'), (array) __('beauty::commission.state'), 'state', 'violet'),
            BeautyLists::choice('source', __('beauty::commission.f.source'), (array) __('beauty::commission.source'), 'source', 'blue', '◆'),
        ]);
    }

    /** কমিশনের হার — কর্মী ধরে */
    public static function rates(): FilterSet
    {
        return new FilterSet([
            BeautyLists::choice('engagement', __('beauty::commission.f.engagement'), (array) __('beauty::commission.engagement'), 'engagement', 'violet'),
        ]);
    }

    /** @param array<int, string> $branches @param array<int, string> $checklists */
    public static function checks(array $branches, int $branch, array $checklists): FilterSet
    {
        return new FilterSet([
            Facets::one('branch', __('beauty::lists.branch'), $branches, (string) $branch),
            BeautyLists::choice('checklist', __('beauty::shopfloor.f.checklist'), $checklists, 'checklist_id', 'violet', '☑'),
            BeautyLists::dates('day', __('beauty::shopfloor.f.day')),
        ]);
    }

    public static function checklists(): FilterSet
    {
        return new FilterSet([
            BeautyLists::choice('kind', __('beauty::shopfloor.f.kind'), self::labels(ShopChecklist::KINDS, 'beauty::shopfloor.kinds.'), 'kind', 'violet'),
            BeautyLists::choice('active', __('beauty::shopfloor.f.active'), ['1' => __('beauty::shopfloor.yes'), '0' => __('beauty::shopfloor.no')], 'active', 'green', '✓'),
        ]);
    }

    /** @param array<int, string> $branches */
    public static function incidents(array $branches): FilterSet
    {
        return new FilterSet(array_values(array_filter([
            BeautyLists::choice('state', __('beauty::shopfloor.f.state'), ['open' => __('beauty::shopfloor.states.open'), 'closed' => __('beauty::shopfloor.states.closed')], 'state', 'amber'),
            BeautyLists::choice('kind', __('beauty::shopfloor.f.kind'), self::labels(Incident::KINDS, 'beauty::shopfloor.incident_kinds.'), 'kind', 'violet'),
            BeautyLists::choice('severity', __('beauty::shopfloor.f.severity'), self::labels(Incident::SEVERITIES, 'beauty::shopfloor.severities.'), 'severity', 'red', '!'),
            self::branch($branches),
            BeautyLists::dates('occurred_at', __('beauty::shopfloor.f.occurred_at')),
        ])));
    }

    /** @param array<int, string> $branches @param list<string> $kinds */
    public static function linen(array $branches, int $branch, array $kinds): FilterSet
    {
        return new FilterSet([
            Facets::one('branch', __('beauty::lists.branch'), $branches, (string) $branch),
            BeautyLists::choice('kind', __('beauty::linen.f.kind'), self::labels($kinds, 'beauty::linen.kinds.'), 'kind', 'violet'),
            BeautyLists::dates('day', __('beauty::linen.f.day')),
        ]);
    }

    /** @param array<int, string> $branches */
    public static function backbar(Request $r, array $branches, int $branch): array
    {
        return Facets::panel([Facets::one('branch', __('beauty::lists.branch'), $branches, (string) $branch)], $r);
    }

    /** @param array<int, string> $branches */
    public static function attendance(Request $r, array $branches, int $branch, string $from, string $to): array
    {
        return Facets::panel([
            Facets::one('branch', __('beauty::lists.branch'), $branches, (string) $branch),
            Facets::pick('outcome', __('beauty::rota.att.outcome'), (array) __('beauty::rota.att.outcomes')),
            Facets::dates(__('beauty::rota.att.date')),
        ], $r, ['from' => $from, 'to' => $to]);
    }

    /** @param array<int, string> $branches */
    public static function dayEnd(Request $r, array $branches, int $branch, string $day): array
    {
        return Facets::panel([
            Facets::one('branch', __('beauty::lists.branch'), $branches, (string) $branch),
            Facets::day('day', __('beauty::dayend.day'), $day),
        ], $r);
    }

    public static function group(Request $r, string $from, string $to): array
    {
        return Facets::panel([Facets::dates(__('beauty::lists.dates'))], $r, ['from' => $from, 'to' => $to]);
    }

    /** চুক্তির পাতা — রয়্যালটির মাস আর পরিদর্শনের দিন একই পরিসরে */
    public static function agreementPage(Request $r): array
    {
        return Facets::panel([Facets::dates(__('beauty::lists.dates'))], $r);
    }

    /** @param array<int, string> $branches */
    private static function branch(array $branches): ?ChoiceFacet
    {
        return count($branches) > 1 ? BeautyLists::choice('branch', __('beauty::lists.branch'), $branches, 'branch_id', 'teal', '🏬') : null;
    }

    /** মাস — `$applies` হলে তালিকা ছাঁকে, নইলে কন্ট্রোলার মাস ধরে চলে আর ঘর কেবল দেখায় */
    private static function month(string $key, string $label, ?string $shown, bool $applies): FieldsFacet
    {
        return (new FieldsFacet($key, $label, [['key' => $key, 'label' => $label, 'type' => 'month', 'default' => $shown]],
            $applies ? fn (Builder $q, array $v) => $q->where($key, $v[$key]) : fn (Builder $q, array $v) => $q,
            fn (array $v) => $label.': '.$v[$key]))->look('sky', '🗓');
    }

    /** @param list<string> $values @return array<string, string> */
    private static function labels(array $values, string $prefix): array
    {
        return collect($values)->mapWithKeys(fn ($v) => [(string) $v => __($prefix.$v)])->all();
    }
}
