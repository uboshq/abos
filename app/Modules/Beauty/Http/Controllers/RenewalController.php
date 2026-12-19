<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Services\DataScope;
use App\Core\Services\ListExport;
use App\Core\Services\MenuBuilder;
use App\Core\Support\Money;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Services\MembershipRenewals;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Beauty\Support\BranchWall;
use App\Core\Support\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — ডেস্কের নবায়নের তালিকা ([[MembershipRenewals::desk()]]): বাকি, grace-এ, থেমে গেছে, আটকে আছে; আর একজনকে এখনই পে-লিংক পাঠানো।
 * ⓘ উপরের শাখা মানা ([[DataScope::viewBranchIds()]]) — একটা শাখা বাছা থাকলে কেবল সেটা; লিংক পাঠানো কেবল নিজের নাগালের শাখার সদস্যপদে ([[BranchWall]])।
 */
final class RenewalController extends Controller
{
    public const TABS = [MembershipRenewals::DUE, MembershipRenewals::GRACE, MembershipRenewals::STOPPED, MembershipRenewals::STUCK];

    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request, MembershipRenewals $renewals): View
    {
        $tab = (string) ($request->validate(['tab' => ['nullable', Rule::in(self::TABS)]])['tab'] ?? MembershipRenewals::DUE);
        $branches = app(DataScope::class)->viewBranchIds($request->user());
        $rows = $renewals->desk($tab, BranchClock::today($branches !== null && count($branches) === 1 ? $branches[0] : CompanyContext::branchId()), $branches);
        $this->capture($tab, $rows);

        return view('beauty::renewal.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab, 'rows' => $rows,
            'auto' => $renewals->on(), 'daysBefore' => $renewals->daysBefore(), 'grace' => $renewals->graceDays(),
            'total' => array_reduce($rows, fn (string $sum, array $r): string => bcadd($sum, (string) $r['price'], 4), '0'),
        ]);
    }

    public function ask(Request $request, Membership $membership, MembershipRenewals $renewals): RedirectResponse
    {
        BranchWall::guard($request->user(), $membership->sold_branch_id);
        $renewal = $renewals->ask($membership, $request->user()?->id);

        return back()->with('status', __($renewal !== null ? 'beauty::renewal.asked' : 'beauty::renewal.cannot_ask'));
    }

    /** @param list<array<string, mixed>> $rows */
    private function capture(string $tab, array $rows): void
    {
        $export = app(ListExport::class);
        if (! $export->wanted()) {
            return;
        }

        $export->describe(['title' => __('beauty::renewal.title').' — '.__('beauty::renewal.tab.'.$tab), 'title_en' => '', 'period' => CarbonImmutable::today()->format('d/m/Y'), 'facts' => []]);
        $export->numeric(['price']);
        $export->capture([
            ['key' => 'customer', 'label' => __('beauty::renewal.customer'), 'render' => null],
            ['key' => 'phone', 'label' => __('beauty::renewal.phone'), 'render' => null],
            ['key' => 'plan', 'label' => __('beauty::renewal.plan'), 'render' => null],
            ['key' => 'ends_on', 'label' => __('beauty::renewal.ends_on'), 'render' => null],
            ['key' => 'price', 'label' => __('beauty::renewal.price'), 'render' => null],
            ['key' => 'asked', 'label' => __('beauty::renewal.asked_col'), 'render' => null],
        ], $rows, fn (array $row, array $column): string => match ($column['key']) {
            'ends_on' => $row['ends_on']->format('d/m/Y'),
            'price' => $export->isPaper() ? Money::format($row['price']) : Money::round($row['price']),
            'asked' => $row['problem'] ?? ($row['asked_at']?->format('d/m/Y') ?? ''),
            default => (string) ($row[$column['key']] ?? ''),
        });
    }
}
