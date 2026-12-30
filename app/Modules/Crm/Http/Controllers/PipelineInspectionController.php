<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Services\PipelineInspection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** ⭐ CRM চতুর্থ ফাঁক ২১ — পাইপলাইন পরিদর্শন: কী বদলাল, ধাপের গতি, ঝুঁকি (crm.pipeline.inspect; [[PipelineInspection]]) */
class PipelineInspectionController extends Controller implements HasMiddleware
{
    /** একবারে বড়জোর এক কোয়ার্টার */
    public const MOST_DAYS = 92;

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly PipelineInspection $inspection,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.pipeline.inspect')];
    }

    public function index(Request $request): View
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'owner' => ['nullable', 'integer'],
        ]);
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'])->startOfDay() : CarbonImmutable::today();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : $to->subDays(6);
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > self::MOST_DAYS) {
            $from = $to->subDays(self::MOST_DAYS);
        }
        $people = $this->people();
        $owner = isset($data['owner'], $people[(int) $data['owner']]) ? (int) $data['owner'] : null;

        $found = $this->inspection->inspect($request->user(), $from, $to, $owner);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator(array_slice($found['deals'], ($page - 1) * 25, 25), count($found['deals']), 25, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        // ⓘ ঘরে সেই সময়টাই, যেটা সত্যি গোনা হয়েছে — বেশি চাইলে পাতা তিন মাসে থামে ([[MOST_DAYS]]), চাওয়া তারিখ দেখালে সংখ্যা আর পর্দা দুই কথা বলত
        $counted = $request->duplicate();
        $counted->query->set('from', $from->toDateString());
        $counted->query->set('to', $to->toDateString());

        return view('crm::pipeline.inspect', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'velocity' => $found['velocity'],
            'age' => $found['age'],
            'overdue' => array_slice($found['overdue'], 0, 20),
            'pushed' => $found['pushed'],
            'totals' => $found['totals'],
            'from' => $from,
            'to' => $to,
            // ⭐ ছাঁকনি — সময় আর কার ডিল (আগের চাবি `from`, `to`, `owner`); না বাছলে শেষ সাত দিন, সবার
            'filters' => Facets::panel([
                Facets::dates((string) __('core.list_filter.date')),
                Facets::pick('owner', (string) __('crm::pipeline.owner'), $people, (string) __('crm::pipeline.everyone')),
            ], $counted),
        ]);
    }

    /** @return array<int, string> */
    private function people(): array
    {
        return User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
    }
}
