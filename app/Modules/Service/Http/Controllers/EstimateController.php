<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Core\ListFilter\ListDates;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\Estimate;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PriceItem;
use App\Modules\Service\Services\PartsMarkup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৬ — যন্ত্র ছাড়াই দাম জানতে চাইলে দ্রুত এস্টিমেট (RepairDesk estimates)।
 *
 * ⓘ দামের তালিকার কাজ বাছলে মজুরি আর যন্ত্রাংশের দাম নিজে বসে; হাতে লেখা সারিও চলে। মেয়াদ প্রস্তাবের মেয়াদের সেটিং থেকে।
 * ⓘ "যন্ত্র এসেছে" চাপলে জব কার্ডের ফর্ম গ্রাহক, যন্ত্র, সমস্যা আর আনুমানিক খরচে ভরা খোলে ([[JobCardController::from()]]);
 *   জমা হলে এস্টিমেট সেই কাজে বাঁধা ([[JobCardService::receive()]])। ⛔ মেয়াদ গেলে খরচটা ভরা হয় না — নতুন করে বলতে হয়।
 */
class EstimateController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.JobCard::class, only: ['index', 'show', 'print']),
            new Middleware('can:create,'.JobCard::class, only: ['create', 'store', 'convert']),
        ];
    }

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $estimates = Estimate::query()->with('job')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('document_no', 'like', '%'.$q.'%')
                ->orWhere('customer_name', 'like', '%'.$q.'%')->orWhere('customer_phone', 'like', '%'.$q.'%')))
            ->tap(fn ($w) => ListDates::narrow($w, $request))
            ->orderByDesc('id')
            ->tap(Standard::on(branch: 'branch_id', by: 'created_by', money: 'total'));

        return view('service::estimate.index', [
            'menu' => $this->menu->forUser($request->user()),
            'q' => $q,
            // ⓘ sv24a — টাকার তালিকার নিচে সব পাতার মোট ([[GrandTotals]])
            'grand' => $this->grandTotals($estimates, ['total' => 't.total']),
            'estimates' => $estimates->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('service::estimate.form', [
            'menu' => $this->menu->forUser($request->user()),
            'items' => PriceItem::query()->where('is_active', true)->with('part')->orderBy('device_type')->orderBy('name')->limit(300)->get(),
        ]);
    }

    public function store(Request $request, SettingsService $settings): RedirectResponse
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:200'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'device_type' => ['required', Rule::in(JobCard::DEVICE_TYPES)],
            'brand' => ['nullable', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:120'],
            'problem' => ['nullable', 'string', 'max:2000'],
            'price_items' => ['nullable', 'array', 'max:10'], 'price_items.*' => ['integer'],
            'lines' => ['nullable', 'array', 'max:10'],
            'lines.*.description' => ['nullable', 'string', 'max:200'],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);

        $lines = [];
        foreach (PriceItem::query()->where('is_active', true)->with('part')->whereKey($data['price_items'] ?? [])->get() as $item) {
            $lines[] = ['description' => $item->name, 'amount' => Money::round((string) $item->labour_price)];
            foreach ($item->partLines() as $p) { // ⭐ ফাঁক ৯৪ — কিটসহ
                $lines[] = ['description' => $p['product']->name().(bccomp($p['qty'], '1', 4) === 0 ? '' : ' × '.rtrim(rtrim($p['qty'], '0'), '.')),
                    'amount' => Money::round(bcmul(app(PartsMarkup::class)->price($p['product']), $p['qty'], 4))]; // ⭐ ফাঁক ১১৫
            }
        }
        foreach ($data['lines'] ?? [] as $i => $line) {
            $text = trim((string) ($line['description'] ?? ''));
            if ($text === '' && ($line['amount'] ?? null) === null) {
                continue;
            }
            if ($text === '' || ($line['amount'] ?? null) === null) {
                throw ValidationException::withMessages(["lines.$i.description" => __('service::validation.estimate_line_half')]);
            }
            $lines[] = ['description' => $text, 'amount' => Money::round((string) $line['amount'])];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['price_items' => __('service::validation.estimate_empty')]);
        }
        $lines = array_slice($lines, 0, Estimate::MAX_LINES);
        $days = (int) $settings->get('service.quote_valid_days', 7);

        $estimate = Estimate::query()->create([
            ...collect($data)->only(['customer_name', 'customer_phone', 'device_type', 'brand', 'model', 'problem'])->map(fn ($v) => is_string($v) ? trim($v) : $v)->all(),
            'branch_id' => CompanyContext::branchId(), 'lines' => $lines,
            'total' => array_reduce($lines, fn (string $s, array $l) => bcadd($s, (string) $l['amount'], 4), '0'),
            'valid_until' => $days > 0 ? Carbon::today()->addDays($days) : null, 'created_by' => $request->user()->id,
        ]);
        $estimate->forceFill(['document_no' => 'EST-'.str_pad((string) $estimate->id, 6, '0', STR_PAD_LEFT)])->save();

        return redirect()->route('service.estimate.show', ['estimate' => $estimate->id])->with('saved', __('service::message.estimate_saved'));
    }

    public function show(Request $request, Estimate $estimate): View
    {
        return view('service::estimate.show', ['menu' => $this->menu->forUser($request->user()), 'estimate' => $estimate->load('job')]);
    }

    public function print(Estimate $estimate, PrintEngine $print): Response
    {
        $pdf = $print->render(template: 'service::print.estimate', data: ['title' => (string) $estimate->document_no, 'estimate' => $estimate], paper: PaperSize::A4);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$estimate->document_no.'.pdf"']);
    }

    /** ⓘ যন্ত্র এসেছে — জব কার্ডের ফর্ম ভরে খোলে; জমা দেওয়া কাউন্টারের হাতে, আগের মতোই */
    public function convert(Estimate $estimate): RedirectResponse
    {
        if ($estimate->job_card_id !== null) {
            return redirect()->route('service.job.show', ['job' => $estimate->job_card_id]);
        }

        return redirect()->route('service.job.create', array_filter([
            'source' => JobCard::FROM_ESTIMATE, 'source_ref' => $estimate->public_id,
            'name' => $estimate->customer_name, 'phone' => $estimate->customer_phone, 'problem' => $estimate->problem,
            'device_type' => $estimate->device_type, 'brand' => $estimate->brand, 'model' => $estimate->model,
            'estimate' => $estimate->expired() ? null : bcadd((string) $estimate->total, '0', 2),
        ], fn ($v) => $v !== null && $v !== ''));
    }
}
