<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\CustomerHealthRow;
use App\Modules\Crm\Services\CustomerHealth;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১২ — গ্রাহকের স্বাস্থ্য: ঝুঁকিতে আগে (crm.health.view + customer.view)।
 * ⛔ তালিকা দেখার শাখার গ্রাহকেই ([[Customer::scopeInViewedBranch()]]) — রাতের ছবি সব শাখার, দেখা নিজের নাগালের।
 */
class HealthController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.health.view'), new Middleware('can:customer.view')];
    }

    public function index(Request $request): View
    {
        $band = in_array($request->query('band'), CustomerHealth::BANDS, true) ? (string) $request->query('band') : null;
        $base = CustomerHealthRow::query()->where('company_id', CompanyContext::id())
            ->whereIn('customer_id', Customer::query()->inViewedBranch()->select('customers.id'));

        return view('crm::health.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => (clone $base)->when($band !== null, fn ($q) => $q->where('band', $band))->with('customer')
                ->orderBy('score')->orderBy('customer_id')->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'totals' => collect(CustomerHealth::BANDS)->mapWithKeys(fn ($b) => [$b => (clone $base)->where('band', $b)->count()])->all(),
            'average' => (int) (clone $base)->selectRaw('ROUND(AVG(score)) as a')->value('a'),
            'band' => $band,
            'fresh' => now()->subDays(7),
        ]);
    }
}
