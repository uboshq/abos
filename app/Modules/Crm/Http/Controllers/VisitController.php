<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\SiteView;
use App\Modules\Crm\Models\SiteVisitor;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৮ — সম্মতি দেওয়া দর্শকেরা আর তাঁদের দেখা পাতা (crm.visits.view)।
 * ⛔ শাখার দেয়াল মডেলেই ([[ScopedToUserBranch]]) — অন্য শাখার উইজেটের দর্শক দেখা যায় না।
 */
class VisitController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.visits.view')];
    }

    public function index(Request $request): View
    {
        $base = SiteVisitor::query()->where('company_id', CompanyContext::id());

        return view('crm::visits.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => (clone $base)->with('widget')->orderByDesc('last_seen_at')->orderByDesc('id')
                ->paginate(PerPage::of())->withQueryString(),
            'totals' => [
                'visitors' => (clone $base)->count(),
                'chatted' => (clone $base)->whereNotNull('conversation_id')->count(),
                'views_30' => SiteView::query()->where('company_id', CompanyContext::id())->where('at', '>=', now()->subDays(30))->count(),
            ],
        ]);
    }

    public function show(Request $request, int $visitor): View
    {
        $row = SiteVisitor::query()->where('company_id', CompanyContext::id())->with('widget')->findOrFail($visitor);

        return view('crm::visits.show', [
            'menu' => $this->menu->forUser($request->user()),
            'visitor' => $row,
            'pages' => SiteView::query()->where('visitor_id', $row->id)->orderByDesc('at')->orderByDesc('id')
                ->paginate(PerPage::of())->withQueryString(),
        ]);
    }
}
