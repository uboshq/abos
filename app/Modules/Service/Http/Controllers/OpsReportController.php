<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\OpsReports;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** ⭐ সার্ভিসের দশম তালিকা — কাজ চালানোর রিপোর্ট ([[OpsReports]]) */
final class OpsReportController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.report.view', only: ['aging'])];
    }

    /** ⭐ ফাঁক ২৪৬ — খোলা কাজের বয়স */
    public function aging(Request $request, OpsReports $reports): View
    {
        return view('service::report.aging', ['menu' => $this->menu->forUser($request->user()), 'aging' => $reports->aging()]);
    }
}
