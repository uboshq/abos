<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PartyMessages;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\ContractVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\ContractService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** ⭐ S6 — সেবা চুক্তি (AMC) আর বাড়তি ওয়ারেন্টি, রক্ষণাবেক্ষণের সূচিসহ ([[ContractService]]) */
class ContractController extends Controller implements HasMiddleware
{
    use \App\Core\Concerns\GrandTotals;

    use AuthorizesResource;

    public function __construct(private readonly MenuBuilder $menu, private readonly ContractService $contracts) {}

    public static function middleware(): array
    {
        return [
            ...static::resourcePermissions(Contract::class, 'contract'),
            new Middleware('can:manage,contract', only: ['activate', 'cancel', 'renew']),
            new Middleware('can:service.contract.manage', only: ['visit']),
            new Middleware('can:viewAny,'.Contract::class, only: ['visits']),
        ];
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        // ⭐ ফাঁক ১০৩ — "শিগগির শেষ": চালু, নবায়ন হয়নি, শেষ সেটিংয়ের দিনের ভেতরে (০ হলে ৩০)
        $ending = $request->boolean('ending');
        $days = (int) app(\App\Core\Services\SettingsService::class)->get('service.contract_remind_days', 0);
        $contracts = Contract::query()->with(['customer', 'items', ...\App\Modules\Customer\Models\Customer::placeVia('customer')])
            ->withCount(['equipment' => fn ($q) => $q->where('is_active', true)]) // ⭐ ফাঁক ৩০৩ — আওতার চালু যন্ত্র
            ->when($ending, fn ($w) => $w->where('status', Contract::ACTIVE)->whereNull('renewed_by_id')
                ->whereDate('ends_on', '<=', today()->addDays($days > 0 ? $days : 30)))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('document_no', 'like', "%{$q}%")->orWhere('title', 'like', "%{$q}%")
                ->orWhereHas('items', fn ($i) => $i->where('code', 'like', "%{$q}%"))))
            ->when($ending, fn ($w) => $w->orderBy('ends_on'), fn ($w) => $w->orderByDesc('id'));
        $grand = $this->grandTotals($contracts, ['price' => 't.price']);
        $contracts = $contracts->paginate(PerPage::of())->withQueryString();

        return view('service::contract.index', ['menu' => $this->menu->forUser($request->user()), 'contracts' => $contracts, 'ending' => $ending, 'grand' => $grand]);
    }

    public function visits(Request $request): View
    {
        $visits = ContractVisit::query()->with(['contract.customer', ...\App\Modules\Customer\Models\Customer::placeVia('contract.customer')])->where('state', ContractVisit::DUE)
            ->whereDate('due_on', '<=', today()->addDays(14))->orderBy('due_on')->paginate(PerPage::of());

        return view('service::contract.visits', ['menu' => $this->menu->forUser($request->user()), 'visits' => $visits]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Contract(['kind' => Contract::AMC, 'covers' => Contract::LABOUR,
            'starts_on' => today(), 'ends_on' => today()->addYear()->subDay(), 'visits_per_year' => 2]));
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $items] = $this->validated($request);
        $contract = $this->contracts->save(null, $data, $items);

        return redirect()->route('service.contract.show', ['contract' => $contract->id])->with('saved', __('service::message.contract_saved'));
    }

    public function show(Request $request, Contract $contract): View
    {
        return view('service::contract.show', [
            'menu' => $this->menu->forUser($request->user()),
            'contract' => $contract->load(['customer', 'items', 'visits.job', 'invoice']),
            'jobs' => JobCard::query()->where('contract_id', $contract->id)->latest('received_at')->limit(30)->get(),
            'equipment' => $equipment = $contract->equipment()->with('openDowntime')->orderByDesc('is_active')->orderBy('next_service_on')->limit(200)->get(),
            'uptime' => $this->uptime($contract, $equipment), // ⭐ ফাঁক ৩৪৩
            'warehouses' => Warehouse::query()->get()->mapWithKeys(fn ($w) => [$w->id => $w->name()])->all(),
        ]);
    }

    public function edit(Request $request, Contract $contract): View
    {
        return $this->form($request, $contract->load(['customer', 'items']));
    }

    public function update(Request $request, Contract $contract): RedirectResponse
    {
        [$data, $items] = $this->validated($request);
        $this->contracts->save($contract, $data, $items);

        return redirect()->route('service.contract.show', ['contract' => $contract->id])->with('saved', __('service::message.contract_saved'));
    }

    public function activate(Request $request, Contract $contract): RedirectResponse
    {
        $data = $request->validate(['warehouse_id' => ['nullable', 'integer', Rule::in(Warehouse::query()->pluck('id')->all())]]);
        $this->contracts->activate($contract, isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null);

        return back()->with('saved', __('service::message.contract_active'));
    }

    /** ⭐ ফাঁক ১০৩ — এক চাপে নবায়নের খসড়া */
    public function renew(Request $request, Contract $contract): RedirectResponse
    {
        $new = $this->contracts->renew($contract);

        return redirect()->route('service.contract.show', ['contract' => $new->id])->with('saved', __('service::message.contract_renewed'));
    }

    public function cancel(Request $request, Contract $contract): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:300']]);
        $this->contracts->cancel($contract, $data['cancel_reason']);

        return back()->with('saved', __('service::message.contract_cancelled'));
    }

    public function visit(Request $request, ContractVisit $visit): RedirectResponse
    {
        $data = $request->validate(['state' => ['required', Rule::in([ContractVisit::DONE, ContractVisit::SKIPPED])], 'note' => ['nullable', 'string', 'max:300']]);
        $this->contracts->closeVisit($visit, $data['state'], $data['note'] ?? null);

        return back()->with('saved', __('service::message.visit_saved'));
    }

    private function form(Request $request, Contract $contract): View
    {
        return view('service::contract.form', ['menu' => $this->menu->forUser($request->user()), 'contract' => $contract]);
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(Contract::KINDS)],
            'customer' => ['required', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:160'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'covers' => ['required', Rule::in(Contract::COVERS)],
            'visits_per_year' => ['nullable', 'integer', 'min:0', 'max:52'],
            // ⭐ ফাঁক ৭৩ — চুক্তির SLA, ঘণ্টায় (খালি = দোকানের ধাপের ঘণ্টা)
            'sla_respond_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'sla_fix_hours' => ['nullable', 'integer', 'min:1', 'max:2160'],
            'terms' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'max:200'],
            'items.*.code' => ['nullable', 'string', 'max:60'],
            'items.*.device_type' => ['nullable', Rule::in(JobCard::DEVICE_TYPES)],
            'items.*.brand' => ['nullable', 'string', 'max:60'],
            'items.*.model' => ['nullable', 'string', 'max:120'],
            'items.*.location' => ['nullable', 'string', 'max:200'],
        ]);

        // ⓘ গ্রাহক কোড দিয়ে, নাহলে ফোনে (এই শাখায়, একজনই মিললে) — চুক্তি সবসময় খাতার গ্রাহকের সাথে, হাঁটা-গ্রাহকে নয়
        $key = trim($data['customer']);
        $customer = Customer::query()->inViewedBranch()->where('code', $key)->first();
        if ($customer === null && ($phone = PartyMessages::phone($key)) !== null) {
            $hits = Customer::query()->inViewedBranch()->where('phone', 'like', '%'.substr($phone, -10))->get(['id', 'phone'])
                ->filter(fn (Customer $c) => PartyMessages::phone($c->phone) === $phone);
            $customer = $hits->count() === 1 ? $hits->first() : null;
        }
        if ($customer === null) {
            throw ValidationException::withMessages(['customer' => __('service::validation.contract_customer_unknown')]);
        }

        $items = $data['items'];
        unset($data['items'], $data['customer']);

        return [[...$data, 'customer_id' => $customer->id, 'visits_per_year' => (int) ($data['visits_per_year'] ?? 0)], array_values($items)];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Modules\Service\Models\Equipment>  $equipment
     * @return array{hours: int, pct: ?string} ⭐ ফাঁক ৩৪৩ — চুক্তির সময়ে (শুরু থেকে আজ বা শেষ দিন পর্যন্ত) আওতার চালু যন্ত্রগুলো কত ঘণ্টা বন্ধ ছিল,
     *   আর কত শতাংশ সময় চালু (চুক্তির "uptime" কথা রাখা হচ্ছে কি না)
     */
    private function uptime(Contract $contract, \Illuminate\Support\Collection $equipment): array
    {
        $active = $equipment->where('is_active', true);
        $from = $contract->starts_on?->copy()->startOfDay();
        if ($from === null || $active->isEmpty() || $from->isFuture()) {
            return ['hours' => 0, 'pct' => null];
        }
        $to = $contract->ends_on !== null && $contract->ends_on->copy()->endOfDay()->lt(now()) ? $contract->ends_on->copy()->endOfDay() : now();
        $hours = (int) \App\Modules\Service\Models\EquipmentDowntime::query()->whereIn('equipment_id', $active->pluck('id'))
            ->where('down_at', '<=', $to)->where(fn ($q) => $q->whereNull('up_at')->orWhere('up_at', '>=', $from))->get()
            ->sum(fn ($d) => $d->hours($from, $to));
        $span = max(1, (int) floor($from->diffInMinutes($to) / 60)) * $active->count();
        $pct = bcsub('100', bcdiv(bcmul((string) $hours, '100', 4), (string) $span, 4), 1);

        return ['hours' => $hours, 'pct' => bccomp($pct, '0', 1) < 0 ? '0.0' : $pct];
    }
}
