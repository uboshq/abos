<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Services\ForecastBoard;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * পূর্বাভাস — নমুনা v4-এর পর্দা ১৭ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)। হিসাব [[ForecastBoard]]-এ।
 *
 * ট্যাব: সেকেন্ডারি · প্রাইমারি · আদায়। মাথায় পাঁচ সংখ্যা (এ পর্যন্ত, দিনের গতিতে মাস শেষে, গত ৩ মাসের গড়, লক্ষ্য, গতিতে লক্ষ্যের %);
 * নিচে এক তলার সারি (স্তর: বিভাগ/অঞ্চল/এলাকা/টেরিটরি) আর ঐচ্ছিক গাছের ঘর ("বিভাগ: ঢাকা")।
 */
final class ForecastController implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ForecastBoard $board,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.report')];
    }

    public function index(Request $request): View
    {
        $kind = in_array($request->query('tab'), ForecastBoard::KINDS, true) ? PhoneInput::text($request, 'tab') : 'secondary';
        $level = in_array($request->query('level'), ForecastBoard::LEVELS, true) ? PhoneInput::text($request, 'level') : 'area';
        $units = GeoUnit::query()->where('is_active', true)->orderBy('code')->get();
        $under = $request->integer('under') ?: null;
        if ($under !== null && ! $units->contains('id', $under)) {
            $under = null;
        }

        $result = $this->board->build($kind, $level, $under);
        $rows = $this->paginate($result['rows'], $request);

        return view('sales_intel::forecast.index', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            'level' => $level,
            'under' => $under,
            'rows' => $rows,
            'total' => $result['total'],
            'daysPassed' => $result['days_passed'],
            'daysInMonth' => $result['days_in_month'],
            // ⓘ "বিভাগ: ঢাকা" — বাছা তলার উপরের যেকোনো ঘর
            'parents' => $units->filter(fn (GeoUnit $g) => array_search($g->level, ForecastBoard::LEVELS, true) < array_search($level, ForecastBoard::LEVELS, true))
                ->mapWithKeys(fn (GeoUnit $g) => [$g->id => __('sales_intel::geo.level_'.$g->level).' · '.($g->name_bn ?: $g->name_en ?: $g->code)])->all(),
        ]);
    }

    /**
     * ⓘ সারিগুলো হিসাব থেকে আসে (প্রশ্ন নয়), তাই হাতে ভাগ — পাতার আকার সব তালিকার মতো [[PerPage]]।
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function paginate(array $rows, Request $request): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage();
        $per = PerPage::of();

        return new LengthAwarePaginator(array_slice($rows, ($page - 1) * $per, $per), count($rows), $per, $page,
            ['path' => $request->url(), 'query' => $request->query()]);
    }
}
