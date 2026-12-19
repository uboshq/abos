<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\CustomerTimeline;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪৮ — গ্রাহকের পুরো টাইমলাইন: ধরন আর তারিখে ছাঁকা, পাতায় পাতায় ([[CustomerTimeline]])।
 * ⛔ গ্রাহক দেখা শাখার আর ডিলারের দেয়ালের ভিতরে (inViewedBranch + নিজের scope); না হলে ৪০৪।
 */
class CustomerTimelineController extends Controller implements HasMiddleware
{
    /** ⓘ পাতায় ভাগের আগে যত সারি পড়া হয় — প্রতিটা উৎস থেকে এতগুলো, তারপর মিশিয়ে */
    public const MOST = 1000;

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly CustomerTimeline $timeline,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.timeline.view'), new Middleware('can:customer.view')];
    }

    public function show(Request $request, int $customer): View
    {
        $record = Customer::query()->inViewedBranch()->findOrFail($customer);
        $data = $request->validate([
            'kinds' => ['nullable', 'array'],
            'kinds.*' => ['string'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $kinds = array_values(array_intersect(CustomerTimeline::KINDS, (array) ($data['kinds'] ?? [])));
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : null;
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : null;

        $all = $this->timeline->for($record, $from, $to, self::MOST, $kinds === [] ? null : $kinds);
        $per = \App\Core\Support\PerPage::of();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator($all->forPage($page, $per)->values(), $all->count(), $per, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('crm::timeline.show', [
            'menu' => $this->menu->forUser($request->user()),
            'customer' => $record,
            'entries' => $rows,
            'kinds' => $kinds,
            // ⭐ ABOS-এর তালিকার ছাঁচ (ba3, 20 Dec 2026) — টাইমলাইন কয়েক জায়গা থেকে মুহূর্তে জোড়া, তাই প্যানেল গোনা ছাড়া; ঘর পুরোনো চাবিই
            'filters' => \App\Core\ListFilter\Facets::panel([
                \App\Core\ListFilter\Facets::many('kinds', __('crm::timeline.filter_kinds'),
                    collect(CustomerTimeline::KINDS)->mapWithKeys(fn (string $k) => [$k => __('crm::timeline.kind.'.$k)])->all()),
                \App\Core\ListFilter\Facets::dates(__('crm::timeline.when')),
            ], $request),
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'totals' => ['rows' => $all->count(), 'by_kind' => $all->countBy('kind')->all()],
        ]);
    }
}
