<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Services\SpeedToLead;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** ⭐ CRM চতুর্থ ফাঁক ২২ — স্পিড-টু-লিড (crm.speed.view; [[SpeedToLead]]) */
class SpeedToLeadController extends Controller implements HasMiddleware
{
    public const MOST_DAYS = 92;

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly SpeedToLead $speed,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.speed.view')];
    }

    public function index(Request $request): View
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'owner' => ['nullable', 'integer']]);
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'])->startOfDay() : CarbonImmutable::today();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : $to->subDays(29);
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > self::MOST_DAYS) {
            $from = $to->subDays(self::MOST_DAYS);
        }
        $people = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
        $owner = isset($data['owner'], $people[(int) $data['owner']]) ? (int) $data['owner'] : null;

        $found = $this->speed->report($request->user(), $from, $to, $owner);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $waiting = new LengthAwarePaginator(array_slice($found['rows'], ($page - 1) * 25, 25), count($found['rows']), 25, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('crm::speed.index', [
            'menu' => $this->menu->forUser($request->user()),
            'waiting' => $waiting,
            'board' => $found['people'],
            'all' => $found['all'],
            'from' => $from,
            'to' => $to,
            'owner' => $owner,
            'people' => $people,
        ]);
    }
}
