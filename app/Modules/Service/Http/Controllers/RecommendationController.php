<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\VisitRecommendation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ সার্ভিসের ফাঁক ৩৫৩ — ভিজিট থেকে টেকনিশিয়ানের পরামর্শ ([[VisitRecommendation]]): পৌঁছানোর পরে বা শেষ হলে লেখা যায়।
 */
final class RecommendationController extends Controller implements HasMiddleware
{
    use \App\Core\Concerns\GrandTotals;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:collect,visit', only: ['store']),
            new Middleware('can:service.report.view', only: ['index', 'csv']), // ⭐ ফাঁক ৩৫৪ / ৩৫৬
            new Middleware('can:service.field.manage', only: ['decide']), // ⭐ ফাঁক ৩৫৫
        ];
    }

    public function store(Request $request, FieldVisit $visit): RedirectResponse
    {
        abort_unless(in_array($visit->state, [FieldVisit::ARRIVED, FieldVisit::DONE], true), 422);
        $data = $request->validate([
            'rec_work' => ['required', 'string', 'max:300'],
            'rec_amount' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'rec_urgency' => ['required', 'string', \Illuminate\Validation\Rule::in(VisitRecommendation::URGENCY)],
        ]);
        $visit->loadMissing('job');
        VisitRecommendation::query()->create([
            'branch_id' => $visit->branch_id, 'field_visit_id' => $visit->id, 'job_card_id' => $visit->job_card_id,
            'equipment_id' => $visit->job?->equipment_id, 'technician_id' => $visit->technician_id, 'work' => $data['rec_work'],
            'est_amount' => ($data['rec_amount'] ?? '') === '' ? null : (string) $data['rec_amount'], 'urgency' => $data['rec_urgency'],
            'state' => VisitRecommendation::OPEN, 'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('service.field.show', ['visit' => $visit->id])->with('saved', __('service::message.recommendation_saved'));
    }

    /**
     * ⭐ ফাঁক ৩৫৪ — পরামর্শের তালিকা (ServiceTitan-এর "open recommendations" — বিক্রির লোকের কাজের তালিকা): খোলা/বিক্রি/না, খোঁজ;
     *   দেখার শাখার; নতুন আগে; পাতা ধরে, নিচে সব পাতার আনুমানিক দামের মোট।
     */
    public function index(Request $request): \Illuminate\View\View
    {
        $state = (string) $request->query('state', VisitRecommendation::OPEN);
        $state = in_array($state, [VisitRecommendation::OPEN, VisitRecommendation::WON, VisitRecommendation::DECLINED, 'all'], true) ? $state : VisitRecommendation::OPEN;
        $q = trim((string) $request->query('q', ''));
        $rows = \App\Core\Support\ViewedBranch::narrow(VisitRecommendation::query(), 'svc_visit_recommendations.branch_id')
            ->when($state !== 'all', fn ($w) => $w->where('state', $state))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('work', 'like', '%'.$q.'%')
                ->orWhereHas('job', fn ($j) => $j->where('document_no', 'like', '%'.$q.'%')->orWhere('customer_name', 'like', '%'.$q.'%'))))
            ->with(['job:id,document_no,customer_name,customer_phone', 'equipment:id,name', 'technician.user'])->orderByDesc('id');
        $grand = $this->grandTotals($rows, ['est_amount' => 't.est_amount']);

        return view('service::recommendation.index', ['menu' => $this->menu->forUser($request->user()), 'state' => $state, 'q' => $q,
            'rows' => $rows->paginate(\App\Core\Support\PerPage::of())->withQueryString(), 'grand' => $grand]);
    }

    /**
     * ⭐ ফাঁক ৩৫৫ — পরামর্শের ফল: বিক্রি হলো, না গ্রাহক "না" বললেন (কারণসহ); একবারই — খোলা থাকলেই।
     */
    public function decide(Request $request, VisitRecommendation $recommendation): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'string', \Illuminate\Validation\Rule::in([VisitRecommendation::WON, VisitRecommendation::DECLINED])],
            'decided_note' => ['nullable', 'string', 'max:200', 'required_if:decision,declined'],
        ]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($recommendation, $data, $request): void {
            $locked = VisitRecommendation::query()->lockForUpdate()->findOrFail($recommendation->id);
            if ($locked->state !== VisitRecommendation::OPEN) {
                throw \Illuminate\Validation\ValidationException::withMessages(['decision' => __('service::validation.recommendation_decided')]);
            }
            $locked->forceFill(['state' => $data['decision'], 'decided_note' => $data['decided_note'] ?? null, 'decided_at' => now(), 'decided_by' => $request->user()?->id])->save();
        });

        return back()->with('saved', __('service::message.recommendation_decided'));
    }

    /**
     * ⭐ ফাঁক ৩৫৬ — সময়ের পরামর্শ CSV-তে (বিক্রির দলকে দেওয়া বা ফোন করার তালিকা): দিন, কাজ নং, গ্রাহক, ফোন, যন্ত্র, কাজ, টেকনিশিয়ান,
     *   কত তাড়াতাড়ি, আনুমানিক দাম, অবস্থা, টীকা; দেখার শাখার। Excel-এর বাংলার জন্য BOM, সূত্র-ঢোকানো আটকাতে ' আগে।
     */
    public function csv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$from, $to] = KpiController::span($request);
        $query = \App\Core\Support\ViewedBranch::narrow(VisitRecommendation::query(), 'svc_visit_recommendations.branch_id')
            ->whereBetween('created_at', [$from, $to])->with(['job', 'equipment', 'technician.user'])->orderBy('id');
        app(\App\Core\Services\ExportJournal::class)->wrote((clone $query)->count());
        $safe = fn (mixed $v): string => preg_match('/^[=+\-@\t\r]/', ltrim((string) $v, ' ')) === 1 ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($query, $safe): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $k): string => (string) __('service::field.rec_csv.'.$k), ['on', 'job', 'customer', 'phone', 'equipment', 'work', 'technician', 'urgency', 'amount', 'state', 'note']));
            foreach ($query->lazy(500) as $r) {
                fputcsv($out, array_map($safe, [$r->created_at?->format('Y-m-d'), $r->job?->document_no, $r->job?->customer_name, $r->job?->customer_phone, $r->equipment?->name,
                    $r->work, $r->technician?->name(), __('service::field.rec_urgency_is.'.$r->urgency), $r->est_amount === null ? '' : (string) $r->est_amount,
                    __('service::field.rec_state_is.'.$r->state), $r->decided_note]));
            }
            fclose($out);
        }, 'recommendations-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
