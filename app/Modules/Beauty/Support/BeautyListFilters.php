<?php

namespace App\Modules\Beauty\Support;

use App\Core\ListFilter\Facets;
use App\Modules\Beauty\Models\Academy\Batch;
use App\Modules\Beauty\Models\Franchise\CrossRedemption;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Beauty\Models\ShopFloor\Incident;
use App\Modules\Beauty\Models\ShopFloor\ShopChecklist;
use Illuminate\Http\Request;

/**
 * ⭐ বিউটির প্রতিটা তালিকার ছাঁকনির প্যানেল — ABOS-এর এক ছাঁচ ([[x-ui.filter-layout]], [[Facets::panel()]]); মালিক, ১৯ ডিসেম্বর ২০২৬:
 * "আমাদের নিয়মে ফিল্টারের বারটাও দেও নাই কোনো জায়গায়"।
 *
 * ⓘ ছাঁকাটা কন্ট্রোলারেই, আগের চাবিতে (`state`, `kind`, `branch`, `from`/`to`, `period`, `day`) — প্যানেল সেগুলোই ঠিকানায় পাঠায়।
 *   তাই পুরনো লিংক, হোমের সারি আর বুকমার্ক একই তালিকা খোলে, আর প্যানেলের টিক ও তালিকা কখনো দুই কথা বলে না।
 */
final class BeautyListFilters
{
    /** @param array<int, string> $branches */
    public static function batches(Request $r, array $branches): array
    {
        return Facets::panel([
            Facets::pick('state', __('beauty::academy.f.state'), self::labels(Batch::STATES, 'beauty::academy.state.')),
            self::branchPick($branches),
            Facets::dates(__('beauty::academy.f.starts_on')),
        ], $r);
    }

    public static function agreements(Request $r): array
    {
        return Facets::panel([
            Facets::pick('state', __('beauty::franchise.f.state'), self::labels(FranchiseAgreement::STATES, 'beauty::franchise.state.')),
            Facets::pick('type', __('beauty::franchise.f.type'), self::labels(FranchiseAgreement::TYPES, 'beauty::franchise.type.')),
            Facets::dates(__('beauty::franchise.f.starts_on')),
        ], $r);
    }

    /** @param array<int, string> $branches @param array<int, string> $checklists */
    public static function inspections(Request $r, array $branches, array $checklists): array
    {
        return Facets::panel([
            self::branchPick($branches),
            Facets::pick('checklist', __('beauty::franchise.insp.f.checklist'), $checklists),
            Facets::dates(__('beauty::franchise.insp.f.inspected_at')),
        ], $r);
    }

    /** @param array<int, string> $companies */
    public static function redemptions(Request $r, array $companies): array
    {
        return Facets::panel([
            Facets::month('period', __('beauty::franchise.xr.f.period')),
            Facets::pick('to_company', __('beauty::franchise.xr.f.to_company'), $companies),
            Facets::pick('open', __('beauty::franchise.xr.f.state'), ['open' => __('beauty::franchise.xr.open'), 'settled' => __('beauty::franchise.xr.settled')]),
            Facets::dates(__('beauty::franchise.xr.f.redeemed_on')),
        ], $r);
    }

    /** @param array<int, string> $branches */
    public static function commission(Request $r, string $period, array $branches): array
    {
        return Facets::panel([
            Facets::month('period', __('beauty::commission.period'), $period),
            self::branchPick($branches),
            Facets::pick('state', __('beauty::commission.f.state'), (array) __('beauty::commission.state')),
            Facets::pick('source', __('beauty::commission.f.source'), (array) __('beauty::commission.source')),
        ], $r);
    }

    public static function statement(Request $r, string $period): array
    {
        return Facets::panel([
            Facets::month('period', __('beauty::commission.period'), $period),
            Facets::pick('state', __('beauty::commission.f.state'), (array) __('beauty::commission.state')),
            Facets::pick('source', __('beauty::commission.f.source'), (array) __('beauty::commission.source')),
        ], $r);
    }

    /** @param array<int, string> $branches @param array<int, string> $checklists */
    public static function checks(Request $r, array $branches, int $branch, array $checklists): array
    {
        return Facets::panel([
            Facets::one('branch', __('beauty::lists.branch'), $branches, (string) $branch),
            Facets::pick('checklist', __('beauty::shopfloor.f.checklist'), $checklists),
            Facets::dates(__('beauty::shopfloor.f.day')),
        ], $r);
    }

    public static function checklists(Request $r): array
    {
        return Facets::panel([
            Facets::pick('kind', __('beauty::shopfloor.f.kind'), self::labels(ShopChecklist::KINDS, 'beauty::shopfloor.kinds.')),
            Facets::pick('active', __('beauty::shopfloor.f.active'), ['1' => __('beauty::shopfloor.yes'), '0' => __('beauty::shopfloor.no')]),
        ], $r);
    }

    /** @param array<int, string> $branches */
    public static function incidents(Request $r, array $branches): array
    {
        return Facets::panel([
            Facets::pick('state', __('beauty::shopfloor.f.state'), ['open' => __('beauty::shopfloor.states.open'), 'closed' => __('beauty::shopfloor.states.closed')]),
            Facets::pick('kind', __('beauty::shopfloor.f.kind'), self::labels(Incident::KINDS, 'beauty::shopfloor.incident_kinds.')),
            Facets::pick('severity', __('beauty::shopfloor.f.severity'), self::labels(Incident::SEVERITIES, 'beauty::shopfloor.severities.')),
            self::branchPick($branches),
            Facets::dates(__('beauty::shopfloor.f.occurred_at')),
        ], $r);
    }

    /** @param array<int, string> $branches @param list<string> $kinds */
    public static function linen(Request $r, array $branches, int $branch, array $kinds): array
    {
        return Facets::panel([
            Facets::one('branch', __('beauty::lists.branch'), $branches, (string) $branch),
            Facets::pick('kind', __('beauty::linen.f.kind'), self::labels($kinds, 'beauty::linen.kinds.')),
            Facets::dates(__('beauty::linen.f.day')),
        ], $r);
    }

    /** @param array<int, string> $branches */
    public static function backbar(Request $r, array $branches, int $branch): array
    {
        return Facets::panel([
            Facets::one('branch', __('beauty::lists.branch'), $branches, (string) $branch),
        ], $r);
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
    public static function journeys(Request $r, array $branches, int $branch): array
    {
        return Facets::panel([Facets::one('branch', __('beauty::lists.branch'), $branches, (string) $branch)], $r);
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

    /** @param array<int, string> $branches */
    private static function branchPick(array $branches): ?\App\Core\ListFilter\Facet
    {
        return count($branches) > 1 ? Facets::pick('branch', __('beauty::lists.branch'), $branches)->look('teal', '🏬') : null;
    }

    /** @param list<string> $values @return array<string, string> */
    private static function labels(array $values, string $prefix): array
    {
        return collect($values)->mapWithKeys(fn ($v) => [(string) $v => __($prefix.$v)])->all();
    }
}
