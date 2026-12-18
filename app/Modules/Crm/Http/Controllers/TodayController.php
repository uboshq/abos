<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Crm\Services\TodayList;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩১ — আজকের কাজ ([[TodayList]]; চাবি crm.today.view)।
 *
 * ⓘ কর্মী দেখেন কেবল নিজের দিন। যাঁর crm.activity.manage আছে (কাজের পাতার মতোই) তিনি দলের কারো দিন বাছতে পারেন — তবু
 *   তালিকায় আসে কেবল যা তিনি নিজে দেখতে পান (দেয়াল দর্শকের)।
 */
class TodayController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly TodayList $today,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.today.view')];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $all = $user->can('crm.activity.manage');
        /* ⓘ দলে কেবল তাঁরা, যাঁদের শাখার নাগাল দর্শকের দেখার শাখার সাথে মেলে (abos-64-এর পর্যালোচনা, ১৮ ডিসেম্বর ২০২৬) */
        $scope = app(DataScope::class);
        $view = $scope->viewBranchIds($user);
        $team = $all
            ? User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->where('is_active', true)
                ->orderBy('name')->get()
                ->filter(fn (User $u) => $u->can('crm.today.view') && ($view === null
                    || ($reach = $scope->idsFor($u, UserDataScope::BRANCH)) === null || array_intersect($reach, $view) !== []))
                ->mapWithKeys(fn (User $u) => [(int) $u->id => (string) $u->name])->all()
            : [(int) $user->id => (string) $user->name];
        $team[(int) $user->id] ??= (string) $user->name;
        $asked = (int) $request->query('who');
        $who = $all && isset($team[$asked]) ? $asked : (int) $user->id;

        $found = $this->today->for($user, $who);
        $per = PerPage::of();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator(array_slice($found['rows'], ($page - 1) * $per, $per), count($found['rows']), $per, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('crm::today.index', [
            'menu' => $this->menu->forUser($user),
            'rows' => $rows,
            'counts' => $found['counts'],
            'who' => $who,
            'team' => $team,
            'all' => $all,
        ]);
    }
}
