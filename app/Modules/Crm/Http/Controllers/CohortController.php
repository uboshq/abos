<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\Cohort;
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
        $span = (int) $request->query('months', 12);

        return view('crm::cohort.index', [
            'menu' => $this->menu->forUser($request->user()),
            'span' => in_array($span, Cohort::SPANS, true) ? $span : 12,
            'report' => $this->cohort->build($span),
        ]);
    }
}
