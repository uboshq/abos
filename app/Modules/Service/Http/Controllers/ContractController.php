<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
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
    use AuthorizesResource;
    use GrandTotals;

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
        $q = trim(PhoneInput::text($request, 'q', ''));
        // ⭐ ফাঁক ১০৩ — "শিগগির শেষ": চালু, নবায়ন হয়নি, শেষ সেটিংয়ের দিনের ভেতরে (০ হলে ৩০)
        $ending = $request->boolean('ending');
        $days = (int) app(SettingsService::class)->get('service.contract_remind_days', 0);
        $contracts = Contract::query()->with(['customer', 'items', ...Customer::placeVia('customer')])
            ->when($ending, fn ($w) => $w->where('status', Contract::ACTIVE)->whereNull('renewed_by_id')
                ->whereDate('ends_on', '<=', today()->addDays($days > 0 ? $days : 30)))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('document_no', 'like', "%{$q}%")->orWhere('title', 'like', "%{$q}%")
                ->orWhereHas('items', fn ($i) => $i->where('code', 'like', "%{$q}%"))))
            ->when($ending, fn ($w) => $w->orderBy('ends_on'), fn ($w) => $w->orderByDesc('id'))
            ->tap(Standard::on(dates: 'starts_on', picks: ['status' => [__('core.list_filter.status'), 'status', 'service::field.contract_state_is.'], 'kind' => [__('core.list_filter.kind'), 'kind', 'service::field.contract_kind_is.']], branch: 'branch_id', of: ['customer_id'], by: 'created_by'));
        $grand = $this->grandTotals($contracts, ['price' => 't.price']);
        $contracts = $contracts->paginate(PerPage::of())->withQueryString();

        return view('service::contract.index', ['menu' => $this->menu->forUser($request->user()), 'contracts' => $contracts, 'ending' => $ending, 'grand' => $grand]);
    }

    public function visits(Request $request): View
    {
        $visits = ContractVisit::query()->with(['contract.customer', ...Customer::placeVia('contract.customer')])->where('state', ContractVisit::DUE)
            ->whereDate('due_on', '<=', today()->addDays(14))->orderBy('due_on')
            ->tap(Standard::on(dates: 'created_at', picks: ['state' => [__('core.list_filter.status'), 'state', 'service::field.visit_state_is.']]))->paginate(PerPage::of());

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
}
