<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ S5 — পড়ে থাকা যন্ত্র (পরিকল্পনার অংশ ৯): প্রস্তুত, কিন্তু অনেক দিন কেউ নিতে আসেননি।
 * ⓘ তালিকায় সব প্রস্তুত যন্ত্র, পুরনোটা আগে, কত দিন আর কতবার মনে করানো হয়েছে; `service.abandon_days` পেরোলে "পরিত্যক্ত" চিহ্ন দেওয়া যায়।
 * ⛔ চিহ্ন কেবল খবর — যন্ত্র বিক্রি বা নষ্ট করার সিদ্ধান্ত দোকানের নিয়মে, মানুষের হাতে; শর্তাবলিতে লেখা থাকে।
 */
class AbandonedController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.JobCard::class, only: ['index']),
            new Middleware('can:bill,job', only: ['mark', 'stockForm', 'stock']),
            // ⭐ ফাঁক ৬৯ — পরিত্যক্ত যন্ত্র মজুদে তোলা: আলাদা চাবি
            new Middleware('can:service.abandoned.stock', only: ['stockForm', 'stock']),
        ];
    }

    public function index(Request $request, SettingsService $settings): View
    {
        $jobs = JobCard::query()->where('status', JobCard::READY)
            ->when($request->boolean('abandoned'), fn ($q) => $q->whereNotNull('abandoned_at'))
            ->orderBy('stage_since')->tap(fn ($w) => \App\Core\ListFilter\ListDates::narrow($w, $request))
                ->tap(Standard::on(picks: ['status' => [__('core.list_filter.status'), 'status', 'service::field.state_is.']], branch: 'branch_id', of: ['customer_id', 'technician_id'], by: 'created_by'))->paginate(PerPage::of())->withQueryString();

        return view('service::abandoned.index', [
            'menu' => $this->menu->forUser($request->user()),
            'jobs' => $jobs,
            'limit' => (int) $settings->get('service.abandon_days', 90),
        ]);
    }

    /** ⭐ ফাঁক ৬৯ — পরিত্যক্ত যন্ত্র পুরনো মাল হিসেবে মজুদে ([[AbandonedToStock]]): মডেল, গ্রেড, গুদাম বাছা */
    public function stockForm(Request $request, JobCard $job): View
    {
        abort_unless($job->abandoned_at !== null && $job->stocked_at === null && $job->status === JobCard::READY, 404);
        $guess = trim((string) $job->model);
        $products = \App\Modules\Inventory\Models\Product::query()->where('track_serial', true)->whereNull('used_twin_of')
            ->when($guess !== '', fn ($q) => $q->orderByRaw('CASE WHEN name_en LIKE ? OR name_bn LIKE ? THEN 0 ELSE 1 END', ['%'.$guess.'%', '%'.$guess.'%']))
            ->orderBy('name_en')->limit(300)->get()->mapWithKeys(fn ($p) => [$p->id => $p->name().' · '.$p->code])->all();

        return view('service::abandoned.stock', [
            'menu' => $this->menu->forUser($request->user()), 'job' => $job, 'products' => $products,
            'grades' => \App\Modules\Inventory\Models\UsedGrade::query()->where('is_active', true)->orderBy('sort')->get()
                ->mapWithKeys(fn ($g) => [$g->id => $g->name_bn ?: $g->name_en])->all(),
            'warehouses' => \App\Modules\Inventory\Models\Warehouse::query()->where('is_active', true)
                ->where(fn ($q) => $q->where('branch_id', $job->branch_id)->orWhereNull('branch_id'))->orderByDesc('is_default')->get()
                ->mapWithKeys(fn ($w) => [$w->id => (string) ($w->name_en ?: $w->name_bn)])->all(),
            'parts' => app(\App\Modules\Service\Services\JobParts::class)->partsOf($job),
            'price' => app(\App\Modules\Service\Services\AbandonedToStock::class)->priceHints($job), // ⭐ ফাঁক ১৪৭
        ]);
    }

    public function stock(Request $request, JobCard $job, \App\Modules\Service\Services\AbandonedToStock $stocker): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'grade_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
        ]);
        $done = $stocker->take($job, (int) $data['product_id'], (int) $data['grade_id'], (int) $data['warehouse_id']);

        return redirect()->route('service.abandoned.index')->with('saved', __('service::message.abandoned_stocked', [
            'no' => $done->document_no, 'cost' => \App\Core\Support\Money::format((string) $done->stocked_cost),
        ]));
    }

    public function mark(JobCard $job, SettingsService $settings): RedirectResponse
    {
        $limit = (int) $settings->get('service.abandon_days', 90);
        // ⓘ রিভিউ ১৯ ডিসেম্বর — শর্তগুলো তালার ভেতরে আবার দেখা (একই সময়ে হাতে দেওয়া বা ধাপ বদল হলে পুরোনো সারি ধরে চিহ্ন পড়ত)
        $job = \Illuminate\Support\Facades\DB::transaction(function () use ($job, $limit): JobCard {
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            abort_unless($locked->abandoned_at === null && $locked->stage_since !== null && $locked->stage_since->diffInDays(now()) >= $limit, 422);
            // ⭐ ফাঁক ৪৯ — লোনার বাইরে থাকলে পরিত্যক্ত নয় (২১৫৬-এর জামানত খোলা থেকে যেত)
            if ($locked->openLoaner() !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['job' => __('service::validation.close_with_loaner_out')]);
            }
            $locked->forceFill(['abandoned_at' => Carbon::now()]);
            $locked->forgetPasscode(); // ⭐ ফাঁক ২৫
            $locked->save();

            return $locked;
        });

        return redirect()->route('service.abandoned.index')->with('saved', __('service::message.abandoned_marked', ['no' => $job->document_no]));
    }
}
