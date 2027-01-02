<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Lease;
use App\Modules\Finance\Models\RentalContract;
use App\Modules\Finance\Services\LeaseService;
use App\Modules\Finance\Support\LeaseMath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ ইজারা (IFRS 16) — তালিকা, আর এক ভাড়ার চুক্তির ইজারার পাতা (২ জানুয়ারি ২০২৭; [[LeaseService]])।
 *
 * ⓘ চাবি ভাড়ার চুক্তিরই: দেখা, মাস বসানো; ধরা, নতুন করে মাপা আর শেষ করা চুক্তি শেষের চাবিতে — তিনটাই স্থিতিপত্রে বড় অঙ্ক নড়ায়।
 */
final class LeaseController extends Controller implements HasMiddleware
{
    use GrandTotals;

    private const RATE = ['required', 'numeric', 'regex:/^\d+(\.\d{1,4})?$/', 'min:0', 'max:100'];

    public function __construct(private readonly LeaseService $leases, private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:finance.rental.view', only: ['index', 'show']),
            new Middleware('can:finance.rental.create', only: ['run']),
            new Middleware('can:finance.rental.close', only: ['recognise', 'remeasure', 'end']),
        ];
    }

    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'closed' ? 'closed' : 'running';
        $base = fn () => Lease::query()->inViewedBranch()->where('status', $tab === 'closed' ? Lease::ENDED : Lease::ACTIVE);
        $query = $base()->with(['contract', 'months.voucher'])
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($q, $term) => $q->whereHas('contract', fn ($c) => $c->where(
                fn ($w) => $w->where('document_no', 'like', "%{$term}%")->orWhere('counterparty', 'like', "%{$term}%")->orWhere('subject', 'like', "%{$term}%"))))
            ->tap(fn ($q) => ListSort::apply($q, $request, [
                'due_soon' => ['ends_on', 'asc'], 'newest' => ['id', 'desc'], 'oldest' => ['id', 'asc'],
                'amount_high' => ['first_liability', 'desc'], 'amount_low' => ['first_liability', 'asc'],
            ]));
        $filters = Columns::set([Columns::between(__('finance::field.rental_ends_on'), 'ends_on', bar: false)])
            ->plus(Standard::facets($base(), branch: 'branch_id', by: 'created_by', money: 'first_liability'));
        $filters->apply($query, $request);

        return view('finance::lease.index', [
            'menu' => $this->menu->forUser($request->user()),
            'on' => $this->leases->isOn(),
            'tab' => $tab,
            'filters' => Panel::of($filters, $base, $request),
            'grand' => $this->grandTotals($query, ['first_liability' => 't.first_liability', 'asset_cost' => 't.asset_cost']),
            'leases' => $query->paginate(PerPage::of())->withQueryString(),
            'counts' => [
                'running' => Lease::query()->inViewedBranch()->active()->count(),
                'closed' => Lease::query()->inViewedBranch()->where('status', Lease::ENDED)->count(),
            ],
        ]);
    }

    public function show(Request $request, RentalContract $contract): View
    {
        $lease = Lease::acrossBranches()->where('rental_contract_id', $contract->id)->with(['months.voucher', 'contract'])->orderByDesc('id')->first();
        $ask = $request->validate([
            'annual_rate' => ['nullable', ...array_slice(self::RATE, 1)],
            'lease_from' => ['nullable', 'date_format:Y-m'],
            'pays_at' => ['nullable', Rule::in(LeaseMath::PAYS_AT)],
        ]);
        $plan = null;

        // ⓘ লেখার আগে দেখা — হার আর মাস দিলে অঙ্কগুলো একই পাতায়, খাতায় কিছু বসে না
        if ($this->leases->isOn() && ! $lease?->isActive() && filled($ask['annual_rate'] ?? null) && filled($ask['lease_from'] ?? null)) {
            $plan = $this->leases->preview($contract, Carbon::createFromFormat('Y-m-d', $ask['lease_from'].'-01')->startOfDay(), (string) $ask['annual_rate'], $ask['pays_at'] ?? LeaseMath::START);
        }

        return view('finance::lease.show', [
            'menu' => $this->menu->forUser($request->user()),
            'on' => $this->leases->isOn(),
            'contract' => $contract,
            'lease' => $lease,
            'plan' => $plan,
            'ask' => $ask,
            'next' => $lease?->isActive() ? $lease->months->first(fn ($m) => ! $m->isBooked()) : null,
        ]);
    }

    public function recognise(Request $request, RentalContract $contract): RedirectResponse
    {
        $data = $request->validate([
            'annual_rate' => self::RATE,
            'lease_from' => ['required', 'date_format:Y-m'],
            'pays_at' => ['required', Rule::in(LeaseMath::PAYS_AT)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->leases->recognise($contract, [
            'from' => $this->month($data['lease_from']), 'annual_rate' => (string) $data['annual_rate'], 'pays_at' => $data['pays_at'], 'note' => $data['note'] ?? null,
        ]);

        return redirect()->route('finance.lease.show', $contract)->with('saved', __('finance::lease.saved.recognised'));
    }

    public function run(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $done = $this->leases->run($this->month($data['month']));
        $back = back()->with('saved', __('finance::lease.saved.months', ['count' => $done['booked']]));

        return $done['failed'] === [] ? $back : $back->withErrors(['month' => $done['failed']]);
    }

    public function remeasure(Request $request, RentalContract $contract): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', 'date_format:Y-m'], 'annual_rate' => self::RATE]);
        $this->leases->remeasure($this->running($contract), $this->month($data['from']), (string) $data['annual_rate']);

        return redirect()->route('finance.lease.show', $contract)->with('saved', __('finance::lease.saved.remeasured'));
    }

    public function end(Request $request, RentalContract $contract): RedirectResponse
    {
        $data = $request->validate(['ended_on' => ['required', 'date', 'before_or_equal:today']]);
        $this->leases->end($this->running($contract), Carbon::parse($data['ended_on'])->startOfDay());

        return redirect()->route('finance.lease.show', $contract)->with('saved', __('finance::lease.saved.ended'));
    }

    private function running(RentalContract $contract): Lease
    {
        return Lease::acrossBranches()->active()->where('rental_contract_id', $contract->id)->firstOrFail();
    }

    private function month(string $month): Carbon
    {
        return Carbon::parse($month.'-01')->startOfDay();
    }
}
