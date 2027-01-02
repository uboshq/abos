<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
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
        $band = in_array($request->query('band'), CustomerHealth::BANDS, true) ? PhoneInput::text($request, 'band') : null;
        $base = CustomerHealthRow::query()->where('company_id', CompanyContext::id())
            ->whereIn('customer_id', Customer::query()->inViewedBranch()->select('customers.id'));

        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — দল এখন প্যানেলে (?band= আগের মতোই, গোনাসহ), সাজানো (কম স্কোর আগে), পাতা
        $list = fn () => clone $base;
        $filters = Columns::set([
            Columns::is('band', __('crm::health.band'), 'band',
                collect(CustomerHealth::BANDS)->mapWithKeys(fn ($b) => [$b => __('crm::health.bands.'.$b)])->all()),
        ]);
        // ⓘ গ্রাহকের নামের পাশে পয়েন্ট আর শাখা — গোটা পাতার জন্য একবারে ([[Customer::placeVia()]])
        $query = $list()->with(['customer', ...Customer::placeVia('customer')]);
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', of: ['customer_id']));
        $filters->apply($query, $request);

        return view('crm::health.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $list, $request),
            'rows' => ListSort::apply($query, $request, ['amount_low' => [['score', 'asc'], ['customer_id', 'asc']], 'amount_high' => ['score', 'desc']])
                ->tap(fn ($q) => FindBox::offer($q, ['customer']))->paginate(PerPage::of())->withQueryString(),
            'totals' => collect(CustomerHealth::BANDS)->mapWithKeys(fn ($b) => [$b => (clone $base)->where('band', $b)->count()])->all(),
            'average' => (int) (clone $base)->selectRaw('ROUND(AVG(score)) as a')->value('a'),
            'band' => $band,
            'fresh' => now()->subDays(7),
        ]);
    }
}
