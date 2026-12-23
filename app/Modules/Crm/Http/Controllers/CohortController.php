<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Facets;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\Cohort;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৪ — কোহর্ট রিপোর্ট ([[Cohort]]): crm.cohort.view + customer.view।
 * ⓘ ৬ বা ১২ মাসের ছক — তালিকা নয়, তাই পাতা-ভাগ নেই; মাথায় মোট (দলে কতজন, কতজন ফিরে কিনেছেন)।
 */
class CohortController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly Cohort $cohort,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.cohort.view'), new Middleware('can:customer.view')];
    }

    public function index(Request $request): View
    {
        $span = $this->span($request);

        return view('crm::cohort.index', [
            'menu' => $this->menu->forUser($request->user()),
            'span' => $span,
            // ⭐ ABOS-এর তালিকার ছাঁচ (ba3, 20 Dec 2026) — ছক মুহূর্তে গোনা, তাই প্যানেল গোনা ছাড়া; ঘর পুরোনো `months` চাবিই
            'filters' => Facets::panel([$this->spanFacet($span)], $request),
            'report' => $this->cohort->build($span),
        ]);
    }

    /** ⭐ এক দলের গ্রাহক — কোহর্টের সারি থেকে খোলা (ba3, 20 Dec 2026); প্রতিটা গ্রাহক নিজের পাতায় খোলে */
    public function month(Request $request, string $month): View
    {
        $span = $this->span($request);
        $report = $this->cohort->build($span);
        abort_unless(in_array($month, $report['months'], true), 404);
        $members = $report['members'][$month] ?? [];
        $back = PhoneInput::text($request, 'back', '');
        $ids = array_keys(in_array($back, ['1', '0'], true) ? array_filter($members, fn (bool $b) => $b === ($back === '1')) : $members);

        return view('crm::cohort.month', [
            'menu' => $this->menu->forUser($request->user()),
            'span' => $span,
            'month' => $month,
            'members' => $members,
            'filters' => Facets::panel([
                $this->spanFacet($span),
                Facets::pick('back', __('crm::cohort.came_back'), ['1' => __('crm::cohort.yes'), '0' => __('crm::cohort.no')], __('crm::cohort.everyone')),
            ], $request),
            'rows' => Customer::query()->inViewedBranch()->whereIn('customers.id', $ids ?: [0])->with(Customer::PLACE)
                ->orderBy('customers.id')->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    private function span(Request $request): int
    {
        $span = (int) $request->query('months', 12);

        return in_array($span, Cohort::SPANS, true) ? $span : 12;
    }

    private function spanFacet(int $span): ChoiceFacet
    {
        return Facets::one('months', __('crm::cohort.span'), collect(Cohort::SPANS)->mapWithKeys(fn (int $s) => [(string) $s => __('crm::cohort.months', ['n' => $s])])->all(), (string) $span);
    }
}
