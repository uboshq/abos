<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Services\DealCredits;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * CRM C7 — মাসের জেতা চুক্তির কৃতিত্ব কার কত ([[DealCredits]])।
 *
 * ⛔ crm.credit.view: কেবল নিজের সারি (অন্যের কৃতিত্ব দেখা যায় না); crm.credit.manage: সবার, আর "কারো নামে নয়"।
 * ⓘ দেখার শাখা বাছা থাকলে সেই শাখার চুক্তি।
 */
final class DealCreditController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly DealCredits $credits,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.credit.view')];
    }

    public function index(Request $request): View
    {
        $raw = PhoneInput::text($request, 'month', '');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d', $raw.'-01')->startOfDay()
            : CarbonImmutable::now()->startOfMonth();
        $all = $request->user()->can('crm.credit.manage');

        $figures = $this->credits->month((int) CompanyContext::id(), $month, $all ? null : (int) $request->user()->id, CompanyContext::branchId());
        $names = User::query()->whereKey(array_column($figures['rows'], 'user_id'))->pluck('name', 'id');

        return view('crm::credit.index', [
            'menu' => $this->menu->forUser($request->user()),
            'ym' => $month->format('Y-m'),
            'rows' => collect($figures['rows'])->map(fn (array $r) => $r + ['name' => $names[$r['user_id']] ?? '-']),
            'unassigned' => $figures['unassigned'],
            'total' => $figures['total'],
            'canManage' => $all,
        ]);
    }
}
