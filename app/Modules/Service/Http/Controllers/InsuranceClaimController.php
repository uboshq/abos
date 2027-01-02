<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\InsuranceClaim;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫৮ — বিমা কোম্পানির দাবি (ফোন/ল্যাপটপের বিমা; ServiceTitan-এর "insurance claim")।
 *   ⛔ শুধু খাতা: বিল, জমা বা হিসাবের কোনো সারি বানায় না, বদলায় না (CO, ১৯ ডিসেম্বর)।
 *   ⓘ অনুমোদিত ≤ চাওয়া; গ্রাহকের ভাগ ≤ অনুমোদিত; অনুমোদিত/টাকা-এল হলে অনুমোদিত অঙ্ক লাগে; নাকচে অঙ্ক থাকে না;
 *   নাকচ আর টাকা-এল শেষ ধাপ — আর বদলায় না। অনুমতি: কাজ দেখা + service.job.bill (টাকার দাবি বিলের লোকের)।
 */
final class InsuranceClaimController extends Controller implements HasMiddleware
{
    private const MONEY = 'regex:/^\d{1,9}(\.\d{1,4})?$/';

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:service.job.bill'),
            new Middleware('can:view,job', only: ['save']),
        ];
    }

    public function index(Request $request): View
    {
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->select('svc_job_cards.id');
        $all = InsuranceClaim::query()->whereIn('job_card_id', $jobs);
        $state = in_array($request->query('state'), InsuranceClaim::STATES, true) ? PhoneInput::text($request, 'state') : null;

        // ⭐ ছাঁকনি — অবস্থা আগের চাবিতেই (`state`, উপরের কার্ডও সেটাই), সাথে জমার তারিখ আর বিমা কোম্পানি
        $term = trim(PhoneInput::text($request, 'q', ''));
        $filters = Columns::set([
            Columns::between(__('core.list_filter.date'), 'filed_on'),
            Facets::pick('state', (string) __('service::field.insurance_state'), (array) __('service::field.insurance_state_is')),
            Columns::is('insurer', (string) __('service::field.insurance_insurer'), 'insurer', (clone $all)->distinct()->orderBy('insurer')->pluck('insurer', 'insurer')->filter()->all()),
        ]);
        $list = (clone $all)->when($state, fn ($q) => $q->where('state', $state))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('policy_no', 'like', '%'.$term.'%')
                ->orWhereHas('job', fn ($j) => $j->where(fn ($o) => $o->where('document_no', 'like', '%'.$term.'%')->orWhere('customer_name', 'like', '%'.$term.'%')))));
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, by: 'created_by'));
        $filters->apply($list, $request);

        return view('service::insurance.index', [
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'menu' => $this->menu->forUser($request->user()),
            'claims' => $list->with('job:id,document_no,customer_name')
                ->tap(fn ($q) => HeaderSort::offer($q, 'filed_on', null))->latest('filed_on')->latest('id')->paginate(PerPage::of())->withQueryString(),
            'totals' => (clone $all)->selectRaw('state, COUNT(*) AS n, SUM(claimed_amount) AS claimed, SUM(COALESCE(approved_amount, 0)) AS approved')
                ->groupBy('state')->get()->keyBy('state'),
            'state' => $state,
        ]);
    }

    public function save(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'insurer' => ['required', 'string', 'max:120'],
            'policy_no' => ['required', 'string', 'max:60'],
            'claim_no' => ['nullable', 'string', 'max:60'],
            'state' => ['required', Rule::in(InsuranceClaim::STATES)],
            'claimed_amount' => ['required', self::MONEY],
            'approved_amount' => ['nullable', self::MONEY],
            'excess' => ['nullable', self::MONEY],
            'filed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        DB::transaction(function () use ($job, $data, $request): void {
            /* ⓘ abos-64 — আগে কাজের সারিতে তালা: প্রথম দাবি দুজন একসাথে দিলে দ্বিতীয়জন 500 নয়, আগেরটা দেখেন */
            JobCard::acrossBranches()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $claim = InsuranceClaim::query()->where('job_card_id', $job->id)->lockForUpdate()->first();
            $from = $claim?->state ?? 'filed';
            if ($claim !== null && ! in_array($data['state'], InsuranceClaim::NEXT[$from], true)) {
                throw ValidationException::withMessages(['state' => __('service::validation.insurance_state')]);
            }
            if ($claim === null && $data['state'] !== 'filed') {
                throw ValidationException::withMessages(['state' => __('service::validation.insurance_state')]);
            }
            $approved = $data['state'] === 'rejected' ? null : ($data['approved_amount'] ?? null);
            if (in_array($data['state'], ['approved', 'paid'], true) && ($approved === null || bccomp((string) $approved, '0', 4) <= 0)) {
                throw ValidationException::withMessages(['approved_amount' => __('service::validation.insurance_needs_approved')]);
            }
            if ($approved !== null && bccomp((string) $approved, (string) $data['claimed_amount'], 4) > 0) {
                throw ValidationException::withMessages(['approved_amount' => __('service::validation.insurance_over_claim')]);
            }
            $excess = $data['excess'] ?? null;
            if ($excess !== null && bccomp((string) $excess, (string) ($approved ?? $data['claimed_amount']), 4) > 0) {
                throw ValidationException::withMessages(['excess' => __('service::validation.insurance_excess_over')]);
            }
            $values = [
                'insurer' => trim($data['insurer']), 'policy_no' => trim($data['policy_no']), 'claim_no' => $data['claim_no'] ?? null,
                'state' => $data['state'], 'claimed_amount' => $data['claimed_amount'], 'approved_amount' => $approved, 'excess' => $excess,
                'filed_on' => $data['filed_on'], 'note' => $data['note'] ?? null,
                'decided_on' => $data['state'] === 'filed' ? null : ($claim?->decided_on ?? now()->toDateString()),
            ];
            $claim === null
                ? InsuranceClaim::query()->create([...$values, 'job_card_id' => $job->id, 'created_by' => $request->user()?->id])
                : $claim->fill($values)->save();
        });

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.insurance_saved'));
    }
}
