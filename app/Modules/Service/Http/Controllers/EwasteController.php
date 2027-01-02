<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\EwasteLot;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫৬ — ই-বর্জ্যের খাতা (বাংলাদেশের ই-বর্জ্য বিধিমালা ২০২১: বর্জ্য অনুমোদিত রিসাইক্লারকে, হিসাব রেখে)।
 *   ⓘ অপেক্ষায় = হাতে দেওয়া কাজের "ফেলে দেওয়া" পুরোনো যন্ত্রাংশ, যা এখনো কোনো চালানে যায়নি (দেখা শাখার)।
 *   ⛔ এক সারি একবারই; ওজন শূন্যের বেশি; দিন আজকের পরে নয়। অনুমতি service.technician.manage।
 */
final class EwasteController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.technician.manage')];
    }

    public function index(Request $request): View
    {
        $term = trim(PhoneInput::text($request, 'q', ''));
        $filters = Columns::set([Columns::between(__('core.list_filter.date'), 'handed_on')]);
        $lots = EwasteLot::query()->inViewedBranch()->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('recycler', 'like', '%'.$term.'%')->orWhere('certificate_no', 'like', '%'.$term.'%')));
        $whole = clone $lots;
        $filters = $filters->plus(Standard::facets(clone $whole, branch: 'branch_id', by: 'created_by'));
        $filters->apply($lots, $request);

        return view('service::ewaste.index', [
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'menu' => $this->menu->forUser($request->user()),
            'pending' => $this->pending()->with('jobCard:id,document_no')->orderBy('id')->limit(500)->get(),
            'lots' => $lots->withCount('lines')->tap(fn ($q) => HeaderSort::offer($q, 'handed_on', null))->latest('handed_on')->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'line_ids' => ['required', 'array', 'min:1', 'max:500'],
            'line_ids.*' => ['integer'],
            'recycler' => ['required', 'string', 'max:120'],
            'certificate_no' => ['nullable', 'string', 'max:60'],
            'weight_kg' => ['required', 'regex:/^\d{1,6}(\.\d{1,3})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'handed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $ids = array_values(array_unique(array_map('intval', $data['line_ids'])));

        DB::transaction(function () use ($ids, $data, $request): void {
            $lines = $this->pending()->whereKey($ids)->lockForUpdate()->get();
            if ($lines->count() !== count($ids)) {
                throw ValidationException::withMessages(['line_ids' => __('service::validation.ewaste_line_taken')]);
            }
            $lot = EwasteLot::query()->create([
                'branch_id' => CompanyContext::branchId() ?? $request->user()->current_branch_id,
                'recycler' => trim($data['recycler']), 'certificate_no' => $data['certificate_no'] ?? null,
                'weight_kg' => $data['weight_kg'], 'handed_on' => $data['handed_on'], 'note' => $data['note'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            foreach ($lines as $line) {
                $line->forceFill(['ewaste_lot_id' => $lot->id])->save();
            }
        });

        return redirect()->route('service.ewaste.index')->with('saved', __('service::message.ewaste_saved'));
    }

    /** @return Builder<QuoteLine> */
    private function pending(): Builder
    {
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('status', JobCard::DELIVERED)->select('svc_job_cards.id');

        return QuoteLine::query()->where('kind', QuoteLine::PART)->where('old_part', 'scrapped')
            ->whereNull('ewaste_lot_id')->whereIn('job_card_id', $jobs);
    }
}
