<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PartyRegistry;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Crm\Models\CustomerTier;
use App\Modules\Crm\Models\Mark;
use App\Modules\Crm\Models\Segment;
use App\Modules\Crm\Models\SegmentMember;
use App\Modules\Crm\Services\Segments;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * CRM C5 — গ্রাহকের ভাগ (সেগমেন্ট): নিয়মে (dynamic) বা হাতে বাছা (static)। নিয়ম সব [[Segments]]-এ।
 * ⓘ চাবি: দেখা crm.campaign.view, বাকি crm.campaign.manage — ভাগ প্রচারণার জন্যই।
 * ⛔ হাতে যোগ — কেবল দেখার শাখার গ্রাহক (মালিকের নিয়ম: শাখার গ্রাহক আলাদা); অন্যটা চুপচাপ বাদ।
 * ⓘ কতজন — দেখার শাখায় (সব শাখা দেখলে সবখানে), প্রচারণা যেমন গোনে।
 */
class SegmentController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly Segments $segments,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.campaign.view'),
            new Middleware('can:crm.campaign.manage', only: ['create', 'store', 'edit', 'update', 'add', 'remove', 'retire']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা, সাজানো, প্যানেল (গোনাসহ)
        $base = fn () => Segment::query()
            ->when(! $request->boolean('retired'), fn ($q) => $q->whereNull('retired_at'))
            ->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([]);
        $query = $base();
        $filters = $filters->plus(Standard::facets($base(), dates: 'created_at', picks: ['kind' => [__('core.list_filter.kind'), 'kind', 'crm::segment.kinds.']], by: 'created_by'));
        $filters->apply($query, $request);
        $segments = ListSort::apply($query, $request, ['name_az' => ['name', 'asc'], 'name_za' => ['name', 'desc'], 'newest' => ['id', 'desc']])
            ->paginate(PerPage::of())->withQueryString();

        return view('crm::segment.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $base, $request),
            'segments' => $segments,
            'counts' => $segments->getCollection()->mapWithKeys(fn (Segment $s) => [(int) $s->id => $this->segments->count($s, CompanyContext::branchId())]),
        ]);
    }

    public function create(Request $request): View
    {
        return view('crm::segment.form', ['segment' => new Segment(['kind' => 'dynamic', 'rules' => []])] + $this->choices($request));
    }

    public function store(Request $request): RedirectResponse
    {
        [$name, $kind, $rules] = $this->read($request);
        $segment = $this->guard(fn () => $this->segments->save((int) CompanyContext::id(), $name, $kind, $rules, (int) $request->user()->id));

        return redirect()->route('crm.segment.edit', $segment->id)->with('saved', __('crm::campaign.saved'));
    }

    public function edit(Request $request, int $segment): View
    {
        $record = Segment::query()->findOrFail($segment);
        $members = $record->kind === 'static'
            ? Customer::query()->inViewedBranch()->whereIn('id', SegmentMember::query()->where('segment_id', $record->id)->select('customer_id'))
                ->orderBy('name_en')->limit(500)->get()
            : collect();

        return view('crm::segment.form', ['segment' => $record, 'members' => $members,
            'count' => $this->segments->count($record, CompanyContext::branchId())] + $this->choices($request));
    }

    public function update(Request $request, int $segment): RedirectResponse
    {
        $record = Segment::query()->findOrFail($segment);
        [$name, $kind, $rules] = $this->read($request);
        /* ⛔ ধরন বদলায় না — হাতে বাছা মানুষগুলো নিয়মের ভাগে চুপচাপ হারাত */
        if ($kind !== $record->kind) {
            throw ValidationException::withMessages(['kind' => __('crm::segment.kind_fixed')]);
        }
        $this->guard(fn () => $this->segments->save((int) CompanyContext::id(), $name, $kind, $rules, null, $record));

        return back()->with('saved', __('crm::campaign.saved'));
    }

    public function add(Request $request, int $segment): RedirectResponse
    {
        $record = Segment::query()->findOrFail($segment);
        $data = $request->validate(['customer_id' => ['required', 'integer']]);
        $id = Customer::query()->inViewedBranch()->whereKey((int) $data['customer_id'])->value('id');
        if ($id === null) {
            throw ValidationException::withMessages(['customer_id' => __('crm::segment.not_yours')]);
        }
        $this->guard(fn () => $this->segments->add($record, [(int) $id]));

        return back()->with('saved', __('crm::campaign.saved'));
    }

    public function remove(Request $request, int $segment, int $customer): RedirectResponse
    {
        $record = Segment::query()->findOrFail($segment);
        abort_unless(Customer::query()->inViewedBranch()->whereKey($customer)->exists(), 404);
        $this->segments->remove($record, $customer);

        return back()->with('saved', __('crm::campaign.saved'));
    }

    public function retire(Request $request, int $segment): RedirectResponse
    {
        $this->segments->retire(Segment::query()->findOrFail($segment));

        return redirect()->route('crm.segment.index')->with('saved', __('crm::segment.retired_now'));
    }

    /** @return array{0:string, 1:string, 2:list<array{rule:string, value:mixed}>} */
    private function read(Request $request): array
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::in(['dynamic', 'static'])],
            'rules' => ['nullable', 'array'],
            'rules.branch' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'rules.customer_type' => ['nullable', 'string', 'max:40'],
            'rules.mark' => ['nullable', 'integer'],
            'rules.tier' => ['nullable', 'integer'],
            'rules.has_phone' => ['nullable', Rule::in(['1', '0'])],
            'rules.has_email' => ['nullable', Rule::in(['1', '0'])],
            'rules.created_within_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'rules.bought_within_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'rules.not_bought_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            // ⭐ অন্য মডিউলের নিয়ম (পরিকল্পনা ৭১) — ধরন দেখে ([[Segments::contributedRules()]])
            ...collect($this->segments->contributedRules($companyId))->mapWithKeys(fn (array $r, string $key): array => ['rules.'.$key => match ($r['kind']) {
                'days' => ['nullable', 'integer', 'min:1', 'max:3650'],
                'money' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
                default => ['nullable', Rule::in(array_map('strval', array_keys($r['options'] ?? [])))],
            }])->all(),
        ]);

        $rules = [];
        foreach ((array) ($data['rules'] ?? []) as $rule => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $rules[] = ['rule' => (string) $rule, 'value' => in_array($rule, ['has_phone', 'has_email'], true) ? $value === '1' : $value];
        }

        return [(string) $data['name'], (string) $data['kind'], $rules];
    }

    private function guard(callable $work): mixed
    {
        try {
            return $work();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }
    }

    /** @return array<string, mixed> */
    private function choices(Request $request): array
    {
        $picker = [];
        foreach (app(PartyRegistry::class)->forPicker() as $group) {
            if (($group['type'] ?? null) === 'customer') {
                $picker = $group['options'];
            }
        }

        return [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()]),
            'marks' => Mark::query()->where('is_active', true)->orderBy('name_en')->get()->mapWithKeys(fn (Mark $m) => [$m->id => $m->name()]),
            'tiers' => CustomerTier::query()->where('is_active', true)->orderBy('rank')->get()->mapWithKeys(fn (CustomerTier $t) => [$t->id => $t->name()]),
            'customers' => $picker,
            'contributed' => $this->segments->contributedRules((int) CompanyContext::id()),
            'members' => collect(),
            'count' => null,
        ];
    }
}
