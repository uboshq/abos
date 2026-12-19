<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Services\Digital\LastMinuteOffers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Beauty plan row 51 - a branch's regular off-peak prices for online bookings: up to LastMinuteOffers::MAX_RULES rules of
 * weekdays, from-to (the branch's own time) and a percent off. Kept on the branch profile (bw_branch_profiles.off_peak,
 * audited with it); read only by [[LastMinuteOffers::best()]], where the bigger of off-peak and last-minute wins.
 */
final class OffPeakController extends Controller
{
    public function edit(Request $request, MenuBuilder $menu): View
    {
        $branches = Branch::query()->orderBy('id')->get();
        $asked = is_string($request->query('branch')) ? $branches->firstWhere('public_id', $request->query('branch')) : null;
        $branch = $asked ?? $branches->firstWhere('id', CompanyContext::branchId()) ?? $branches->first();
        $profile = $branch !== null ? BranchProfile::query()->where('branch_id', $branch->id)->first() : null;

        return view('beauty::digital.off-peak', [
            'menu' => $menu->forUser($request->user()),
            'branches' => $branches,
            'branch' => $branch,
            'profile' => $profile,
            'rules' => $profile !== null ? LastMinuteOffers::rules($profile) : [],
            // ⭐ ছাঁকনির বার (ডেমো অডিট, CO ২০ ডিসেম্বর ২০২৬) — শাখা, আগের `branch` চাবি (public_id); নিয়মগুলো এক শাখার, তাই গোনা নেই
            'filters' => \App\Core\ListFilter\Facets::panel(array_values(array_filter([
                $branches->count() > 1 && $branch !== null
                    ? \App\Core\ListFilter\Facets::one('branch', __('beauty::booking.off_peak.branch'), $branches->mapWithKeys(fn ($b) => [(string) $b->public_id => $b->name()])->all(), (string) $branch->public_id)
                    : null,
            ])), $request),
        ]);
    }

    public function update(Request $request, string $branch): RedirectResponse
    {
        $row = Branch::query()->where('public_id', $branch)->firstOrFail();
        $profile = BranchProfile::query()->where('branch_id', $row->id)->firstOrFail();
        $data = $request->validate([
            'rule' => ['nullable', 'array', 'max:'.LastMinuteOffers::MAX_RULES],
            'rule.*.days' => ['nullable', 'array', 'max:7'],
            'rule.*.days.*' => ['integer', 'between:0,6'],
            'rule.*.from' => ['nullable', 'date_format:H:i'],
            'rule.*.to' => ['nullable', 'date_format:H:i'],
            'rule.*.percent' => ['nullable', 'numeric', 'gt:0', 'max:'.LastMinuteOffers::MAX_PERCENT],
        ]);

        $rules = [];
        foreach (array_values((array) ($data['rule'] ?? [])) as $i => $r) {
            $days = array_values(array_unique(array_map('intval', (array) ($r['days'] ?? []))));
            $from = (string) ($r['from'] ?? '');
            $to = (string) ($r['to'] ?? '');
            $percent = (string) ($r['percent'] ?? '');
            if ($days === [] && $from === '' && $to === '' && $percent === '') {
                continue;
            }
            // a rule half-filled, or ending before it starts, is refused - never guessed into a price
            if ($days === [] || $from === '' || $to === '' || $percent === '' || $to <= $from) {
                throw ValidationException::withMessages(['rule.'.$i => __('beauty::booking.off_peak.rule_bad')]);
            }
            sort($days);
            $rules[] = ['days' => $days, 'from' => $from, 'to' => $to, 'percent' => bcadd($percent, '0', 2)];
        }

        $profile->forceFill(['off_peak' => $rules === [] ? null : json_encode($rules)])->save();

        return redirect()->route('beauty.off_peak', ['branch' => $row->public_id])->with('status', __('beauty::booking.off_peak.saved'));
    }
}
